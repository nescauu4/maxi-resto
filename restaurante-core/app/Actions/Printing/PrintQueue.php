<?php

namespace App\Actions\Printing;

use App\Models\Device;
use App\Models\KitchenTicket;
use App\Models\PrintJob;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * DEV-A print queue (PR-15, RN-22, TS-53). Copies wait in «print_jobs» until the local print service sends them.
 * A printer that cannot be reached receives nothing, so it is tried again for a few minutes and then «Não saiu».
 * Bytes accepted by the printer are «Enviado»; a send cut halfway, or a service that stopped while sending, is
 * «Resultado incerto» and is never repeated by itself: someone checks the paper and decides (identified reprint).
 */
final class PrintQueue
{
    public const HEARTBEAT = 'print-agent:heartbeat';

    /** Attempts while the printer cannot be reached, and how long a copy may wait (a late kitchen ticket is worse than none). */
    public const MAX_ATTEMPTS = 5;

    public const MAX_WAIT_MINUTES = 3;

    /** The drawer opens now or not at all: a late pulse would open it with nobody at the till. */
    public const DRAWER_SECONDS = 15;

    /** A copy still «A enviar» after this was interrupted with the service. */
    public const STALE_SECONDS = 60;

    public function __construct(private PrintTransport $transport, private PrintRenderer $renderer) {}

    /** Active printer, with settings, that this POS/KDS sends its copies to; null prints through the browser. */
    public static function printerFor(?Device $device): ?Device
    {
        $printer = $device?->printer_id ? Device::with('printerSetting')->find($device->printer_id) : null;

        return self::ready($printer) ? $printer : null;
    }

    public static function ready(?Device $printer): bool
    {
        return $printer !== null && $printer->kind === 'PRINT' && $printer->active && $printer->printerSetting !== null;
    }

    /** Seconds since the print service last reported, or null if it never did (recently). */
    public static function serviceSeenSeconds(): ?int
    {
        $seen = Cache::get(self::HEARTBEAT);

        return is_int($seen) ? max(0, now()->getTimestamp() - $seen) : null;
    }

    /** Active printer that takes the orders of one station by itself (OP-04, DEC-027). */
    public static function stationPrinter(int $establishmentId, string $station): ?Device
    {
        return Device::where('establishment_id', $establishmentId)->where('kind', 'PRINT')->where('active', true)
            ->whereHas('printerSetting', fn ($query) => $query->where('station', $station))->with('printerSetting')->first();
    }

    /**
     * Ticket just sent to be prepared: one slip for each station with an automatic printer. Without a snack bar printer the
     * kitchen's gets the whole ticket, so nothing is left without paper.
     */
    public function enqueueKitchen(User $actor, KitchenTicket $ticket): void
    {
        $stations = $ticket->lines()->pluck('station');
        $bar = $stations->contains('snack_bar') ? self::stationPrinter($actor->establishment_id, 'snack_bar') : null;
        if ($bar) {
            $this->enqueue($actor, 'snack_bar_ticket', $ticket->id, $bar, 'auto', null, null, null);
        }
        if ($stations->contains('kitchen') || ! $bar) {
            $kitchen = self::stationPrinter($actor->establishment_id, 'kitchen');
            if ($kitchen) {
                $this->enqueue($actor, 'kitchen_ticket', $ticket->id, $kitchen, 'auto', null, null, null);
            }
        }
    }

    /** Pulse for the cash drawer plugged into the terminal's printer, once per command (DEC-026). Null without a drawer. */
    public function openDrawer(User $actor, int $deviceId, int $commandId): ?PrintJob
    {
        $printer = self::printerFor(Device::find($deviceId));

        return $printer?->printerSetting->drawer_pin
            ? $this->enqueue($actor, 'drawer', $commandId, $printer, 'auto', $deviceId, null, null) : null;
    }

    /** A copy for a printer, numbered after the previous copies of the same document. */
    public function enqueue(User $actor, string $type, int $documentId, Device $printer, string $origin, ?int $deviceId, ?int $commandId, ?string $reason): PrintJob
    {
        $copies = PrintJob::where('establishment_id', $actor->establishment_id)->where('document_type', $type)->where('document_id', $documentId)->get();
        $reprint = $copies->contains(fn (PrintJob $job) => in_array($job->state, PrintJob::DONE, true));

        return PrintJob::create(['establishment_id' => $actor->establishment_id, 'document_type' => $type, 'document_id' => $documentId,
            'copy_number' => $copies->count() + 1, 'copy_kind' => $reprint ? 'reprint' : 'original', 'origin' => $origin, 'state' => 'queued',
            'version' => 1, 'reason' => $reprint ? ($reason ?? 'Nova cópia') : null, 'requested_by' => $actor->id, 'device_id' => $deviceId,
            'printer_id' => $printer->id, 'command_id' => $commandId, 'requested_at' => now(), 'available_at' => now()]);
    }

    /**
     * One pass of the print service: settles interrupted sends and delivers what is waiting.
     *
     * @return array<string, int>
     */
    public function work(int $limit = 20): array
    {
        Cache::put(self::HEARTBEAT, now()->getTimestamp(), 600);
        $summary = ['sent' => 0, 'retry' => 0, 'failed' => 0, 'uncertain' => $this->sweep()];
        for ($i = 0; $i < $limit && ($job = $this->claim()); $i++) {
            $summary[$this->deliver($job)]++;
        }

        return $summary;
    }

    /** Copies left «A enviar» by a service that stopped: the printer may have received them, so they become uncertain. */
    public function sweep(): int
    {
        return PrintJob::where('state', 'sending')->where('claimed_at', '<', now()->subSeconds(self::STALE_SECONDS))->get()
            ->sum(fn (PrintJob $job) => (int) $this->settle($job->id, 'uncertain', 'O serviço de impressão parou durante o envio: verifique se a cópia saiu.'));
    }

    private function claim(): ?PrintJob
    {
        return DB::transaction(function () {
            $job = PrintJob::where('state', 'queued')->where(fn ($query) => $query->whereNull('available_at')->orWhere('available_at', '<=', now()))
                ->orderBy('id')->lock('for update skip locked')->first();
            if (! $job) {
                return null;
            }
            $printer = Device::with('printerSetting')->find($job->printer_id);
            if (! self::ready($printer)) {
                $job->update(['state' => 'failed', 'last_error' => 'A impressora foi desativada ou ficou sem configuração.', 'resolved_at' => now(), 'version' => $job->version + 1]);

                return $this->claim();
            }
            if ($job->document_type === 'drawer' && $job->requested_at->lessThan(now()->subSeconds(self::DRAWER_SECONDS))) {
                $job->update(['state' => 'failed', 'last_error' => 'A impressora não respondeu a tempo: a gaveta não abriu.', 'resolved_at' => now(), 'version' => $job->version + 1]);

                return $this->claim();
            }
            $job->update(['state' => 'sending', 'attempts' => $job->attempts + 1, 'claimed_at' => now(), 'version' => $job->version + 1]);

            return $job->setRelation('printer', $printer);
        });
    }

    /** @return 'sent'|'retry'|'failed'|'uncertain' */
    private function deliver(PrintJob $job): string
    {
        try {
            $bytes = $this->renderer->render($job, $job->printer->printerSetting);
        } catch (Throwable $e) {
            Log::warning('print.render_failed', ['job' => $job->id, 'error' => $e->getMessage()]);
            $this->settle($job->id, 'failed', 'Não foi possível preparar o documento para a impressora.');

            return 'failed';
        }
        try {
            $result = $this->transport->send($job->printer->printerSetting, $bytes);
        } catch (Throwable $e) {
            $result = ['written' => -1, 'error' => 'Erro inesperado durante o envio.'];
            Log::warning('print.send_failed', ['job' => $job->id, 'error' => $e->getMessage()]);
        }
        if ($result['written'] === strlen($bytes)) {
            $this->settle($job->id, 'sent', null);

            return 'sent';
        }
        if ($result['written'] !== 0) {
            $this->settle($job->id, 'uncertain', ($result['error'] ?? 'Envio interrompido.').' Parte da cópia pode ter saído.');

            return 'uncertain';
        }
        // Nothing reached the printer: safe to try again, but not forever.
        if ($job->attempts < self::MAX_ATTEMPTS && $job->requested_at->greaterThan(now()->subMinutes(self::MAX_WAIT_MINUTES))) {
            $this->settle($job->id, 'queued', $result['error'], now()->addSeconds(5 * $job->attempts));

            return 'retry';
        }
        $this->settle($job->id, 'failed', $result['error']);

        return 'failed';
    }

    private function settle(int $id, string $state, ?string $error, mixed $availableAt = null): bool
    {
        return DB::transaction(function () use ($id, $state, $error, $availableAt) {
            $job = PrintJob::lockForUpdate()->find($id);
            if (! $job || $job->state !== 'sending') {
                return false;
            }
            $job->update(['state' => $state, 'last_error' => $error !== null ? mb_substr($error, 0, 300) : null, 'version' => $job->version + 1,
                'available_at' => $availableAt ?? $job->available_at, 'sent_at' => $state === 'sent' ? now() : $job->sent_at,
                'resolved_at' => in_array($state, ['sent', 'failed', 'uncertain'], true) ? now() : null]);

            return true;
        });
    }
}
