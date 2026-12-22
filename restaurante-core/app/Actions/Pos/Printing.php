<?php

namespace App\Actions\Pos;

use App\Actions\Printing\PrintQueue;
use App\Models\Device;
use App\Models\Invoice;
use App\Models\KitchenTicket;
use App\Models\PrintJob;
use App\Models\Sale;
use App\Models\User;
use App\Support\PosTerminal;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Print jobs for sale receipts and invoices (POS) and kitchen tickets (KDS). A POS/KDS with a printer set in the ADM sends the copy to
 * the print queue (DEV-A); otherwise it prints in the browser and the operator records the physical result (PR-15). A copy after one that
 * printed or may have printed is a reprint with a reason; printing never touches sales or payments.
 */
final class Printing
{
    public const DOCUMENTS = ['sale_receipt' => ['POS', 'sales.confirm'], 'invoice' => ['POS', 'sales.confirm'], 'kitchen_ticket' => ['KDS', 'kitchen.prepare'],
        'snack_bar_ticket' => ['KDS', 'kitchen.prepare']];

    /** Results a person can record for each state. */
    public const RESULTS = ['pending' => ['printed', 'failed', 'uncertain'], 'uncertain' => ['printed', 'failed'], 'queued' => ['failed'], 'sent' => ['printed', 'failed']];

    public function __construct(private ExecuteCommand $commands, private PrintQueue $queue) {}

    public function request(User $actor, PosTerminal $terminal, array $data): array
    {
        $type = $this->type($terminal, $data);

        return $this->commands->run($actor, $terminal, self::DOCUMENTS[$type][1], 'print.requested', $data, function (int $command) use ($actor, $terminal, $data, $type) {
            $document = match ($type) {
                'sale_receipt' => Sale::query(), 'invoice' => Invoice::query(), 'kitchen_ticket', 'snack_bar_ticket' => KitchenTicket::query(),
            };
            $document = $document->where('establishment_id', $actor->establishment_id)->findOrFail($data['document_id'] ?? 0);
            $jobs = PrintJob::where('establishment_id', $actor->establishment_id)->where('document_type', $type)->where('document_id', $document->id)->get();
            abort_if($jobs->contains(fn (PrintJob $job) => in_array($job->state, PrintJob::OPEN, true)), 409,
                'Há uma impressão na fila ou por confirmar. Verifique o papel e registe se saiu antes de imprimir outra cópia.');
            // Copies known not to have printed leave the next copy as the original.
            $reprint = $jobs->contains(fn (PrintJob $job) => in_array($job->state, PrintJob::DONE, true));
            if ($reprint) {
                Validator::make($data, ['reason' => ['required', 'string', 'min:5', 'max:500']], [], ['reason' => 'motivo da reimpressão'])->validate();
            }
            // The snack bar's slip always goes to its own printer; the others, to the printer of the terminal.
            $bar = $type === 'snack_bar_ticket';
            $printer = $bar ? PrintQueue::stationPrinter($actor->establishment_id, 'snack_bar') : PrintQueue::printerFor(Device::find($terminal->id));
            abort_if($bar && (! $printer || ! $document->lines()->where('station', 'snack_bar')->exists()), 409, 'Não há impressora ativa do snack bar para este pedido.');
            if ($printer) {
                $job = $this->queue->enqueue($actor, $type, $document->id, $printer, 'manual', $terminal->id, $command, $reprint ? $data['reason'] : null);

                return ['type' => 'print_job', 'id' => $job->id, 'document_type' => $type, 'document_id' => $document->id,
                    'copy_number' => $job->copy_number, 'copy_kind' => $job->copy_kind, 'queued' => true, 'printer' => $printer->name, 'sale_id' => $document->sale_id ?? $document->id];
            }
            $job = PrintJob::create(['establishment_id' => $actor->establishment_id, 'document_type' => $type, 'document_id' => $document->id,
                'copy_number' => $jobs->count() + 1, 'copy_kind' => $reprint ? 'reprint' : 'original', 'state' => 'pending', 'version' => 1,
                'reason' => $reprint ? $data['reason'] : null, 'requested_by' => $actor->id, 'device_id' => $terminal->id,
                'command_id' => $command, 'requested_at' => now()]);

            return ['type' => 'print_job', 'id' => $job->id, 'document_type' => $type, 'document_id' => $document->id,
                'copy_number' => $job->copy_number, 'copy_kind' => $job->copy_kind];
        });
    }

    /**
     * Pending → printed/failed/uncertain; an uncertain copy is settled after checking the paper. A queued copy can be
     * cancelled before the print service takes it; a copy sent to the printer can be confirmed or marked «não saiu».
     */
    public function result(User $actor, PosTerminal $terminal, array $data): array
    {
        $type = $this->type($terminal, $data);

        return $this->commands->run($actor, $terminal, self::DOCUMENTS[$type][1], 'print.result', $data, function () use ($actor, $data, $type) {
            $job = PrintJob::where('establishment_id', $actor->establishment_id)->where('document_type', $type)->lockForUpdate()->findOrFail($data['job_id'] ?? 0);
            $allowed = self::RESULTS[$job->state] ?? [];
            abort_if($allowed === [] && $job->state === 'sending', 409, 'A cópia está a ser enviada à impressora neste momento. Aguarde uns segundos.');
            ExecuteCommand::version($job, $data);
            $valid = Validator::make($data, ['state' => ['required', Rule::in(['printed', 'failed', 'uncertain'])], 'result_note' => ['nullable', 'string', 'max:300']])->validate();
            abort_unless(in_array($valid['state'], $allowed, true), 409, 'O resultado desta impressão já foi registado.');
            $before = ['state' => $job->state];
            $job->update(['state' => $valid['state'], 'result_note' => $valid['result_note'] ?? $job->result_note, 'resolved_by' => $actor->id,
                'resolved_at' => now(), 'version' => $job->version + 1]);

            return ['type' => 'print_job', 'id' => $job->id, 'recorded' => true, 'state' => $job->state, 'before' => $before,
                'document_type' => $type, 'document_id' => $job->document_id];
        });
    }

    /** The POS prints receipts and the KDS prints kitchen tickets. */
    private function type(PosTerminal $terminal, array $data): string
    {
        Validator::make($data, ['document_type' => ['required', Rule::in(array_keys(self::DOCUMENTS))]])->validate();
        abort_unless(self::DOCUMENTS[$data['document_type']][0] === $terminal->kind, 403, 'Este documento não é impresso neste dispositivo.');

        return $data['document_type'];
    }
}
