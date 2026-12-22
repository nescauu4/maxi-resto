<?php

namespace App\Actions\Printing;

use App\Models\Category;
use App\Models\Device;
use App\Models\Establishment;
use App\Models\PrinterSetting;
use App\Models\PrintJob;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * DEV-A in the ADM: how each printer is reached, which printer each POS/KDS uses, the automatic printer of the
 * kitchen and of the snack bar, and the test page. Only private network addresses and Windows printer shares are accepted, so the print service cannot
 * be pointed at other services or files.
 */
final class ManagePrinters
{
    public function __construct(private PrintQueue $queue) {}

    public function configure(User $actor, int $deviceId, array $data): PrinterSetting
    {
        return $this->locked($actor, function () use ($actor, $deviceId, $data) {
            $printer = Device::where('establishment_id', $actor->establishment_id)->where('kind', 'PRINT')->findOrFail($deviceId);
            $setting = PrinterSetting::where('device_id', $printer->id)->first() ?? new PrinterSetting(['version' => 0]);
            $valid = Validator::make($data, [
                'version' => ['required', 'integer', 'min:0'],
                'connection' => ['required', Rule::in(array_keys(PrinterSetting::CONNECTIONS))],
                'target' => ['required', 'string', 'max:200'],
                'columns' => ['required', 'integer', Rule::in(array_keys(PrinterSetting::COLUMNS))],
                'encoding' => ['required', Rule::in(array_keys(PrinterSetting::ENCODINGS))],
                'cut' => ['required', 'boolean'], 'station' => ['nullable', Rule::in(array_keys(Category::STATIONS))],
                'drawer_pin' => ['nullable', 'integer', Rule::in(array_keys(PrinterSetting::DRAWER_PINS))],
                'reason' => ['required', 'string', 'min:5', 'max:500'],
            ], [], ['target' => 'endereço da impressora', 'columns' => 'papel', 'encoding' => 'caracteres', 'drawer_pin' => 'gaveta', 'station' => 'pedidos automáticos'])->validate();
            abort_if((int) $valid['version'] !== $setting->version, 409, 'Esta impressora foi alterada por outra pessoa. Recarregue a página.');
            $valid['target'] = trim($valid['target']);
            if (! self::validTarget($valid['connection'], $valid['target'])) {
                throw ValidationException::withMessages(['target' => $valid['connection'] === 'network'
                    ? 'Indique o IP da impressora na rede local, por exemplo 192.168.1.50 ou 192.168.1.50:9100.'
                    : 'Indique a impressora partilhada no formato \\\\computador\\nome, por exemplo \\\\SERVIDOR\\Recibos.']);
            }
            if ($valid['station'] ?? null) {
                $other = Device::where('establishment_id', $actor->establishment_id)->where('kind', 'PRINT')->whereKeyNot($printer->id)
                    ->whereHas('printerSetting', fn ($query) => $query->where('station', $valid['station']))->first();
                if ($other) {
                    throw ValidationException::withMessages(['station' => 'Os pedidos de «'.Category::STATIONS[$valid['station']].'» já saem na impressora '.$other->name.'. Altere-a primeiro.']);
                }
            }
            $fields = ['connection', 'target', 'columns', 'encoding', 'cut', 'station', 'drawer_pin'];
            $before = $setting->exists ? $setting->only($fields) : [];
            $setting->fill(collect($valid)->only($fields)->all()
                + ['establishment_id' => $actor->establishment_id, 'device_id' => $printer->id, 'updated_by' => $actor->id]);
            $setting->version = $setting->version + 1;
            $setting->save();
            Audit::entity($actor, 'printers.configured', 'devices', $printer->id, $before,
                $setting->only($fields), $valid['reason']);

            return $setting;
        });
    }

    /** Printer a POS or KDS sends its copies to; none prints through the browser. */
    public function assign(User $actor, int $deviceId, array $data): Device
    {
        return $this->locked($actor, function () use ($actor, $deviceId, $data) {
            $device = Device::where('establishment_id', $actor->establishment_id)->whereIn('kind', ['POS', 'KDS'])->findOrFail($deviceId);
            $valid = Validator::make($data, ['version' => ['required', 'integer'], 'printer_id' => ['nullable', 'integer'],
                'reason' => ['required', 'string', 'min:5', 'max:500']])->validate();
            abort_if((int) $valid['version'] !== (int) $device->version, 409, 'Este dispositivo foi alterado por outra pessoa. Recarregue a página.');
            if ($valid['printer_id'] ?? null) {
                $printer = Device::where('establishment_id', $actor->establishment_id)->with('printerSetting')->find($valid['printer_id']);
                if (! PrintQueue::ready($printer)) {
                    throw ValidationException::withMessages(['printer_id' => 'Escolha uma impressora ativa e configurada.']);
                }
            }
            $before = ['printer_id' => $device->printer_id];
            $device->printer_id = $valid['printer_id'] ?? null;
            $device->version++;
            $device->save();
            Audit::entity($actor, 'devices.printer_assigned', 'devices', $device->id, $before, ['printer_id' => $device->printer_id], $valid['reason']);

            return $device;
        });
    }

    /** Test page through the queue, as the service will print real copies. */
    public function test(User $actor, int $deviceId): PrintJob
    {
        return $this->locked($actor, function () use ($actor, $deviceId) {
            $printer = Device::where('establishment_id', $actor->establishment_id)->with('printerSetting')->findOrFail($deviceId);
            abort_unless(PrintQueue::ready($printer), 409, 'A impressora tem de estar ativa e configurada para imprimir o teste.');
            $open = PrintJob::where('document_type', 'printer_test')->where('document_id', $printer->id)->whereIn('state', ['queued', 'sending'])->exists();
            abort_if($open, 409, 'Já há uma página de teste na fila desta impressora.');
            $job = $this->queue->enqueue($actor, 'printer_test', $printer->id, $printer, 'test', null, null, null);
            // A test page is never a reprint of anything: each one is its own original.
            $job->update(['copy_kind' => 'original', 'reason' => null]);
            Audit::record($actor, 'printers.test_requested', context: ['printer' => $printer->code, 'job' => $job->id]);

            return $job;
        });
    }

    /** Open the drawer from the ADM to check the cable and the pin. */
    public function testDrawer(User $actor, int $deviceId): PrintJob
    {
        return $this->locked($actor, function () use ($actor, $deviceId) {
            $printer = Device::where('establishment_id', $actor->establishment_id)->with('printerSetting')->findOrFail($deviceId);
            abort_unless(PrintQueue::ready($printer) && $printer->printerSetting->drawer_pin, 409, 'Esta impressora não tem gaveta configurada.');
            $job = $this->queue->enqueue($actor, 'drawer', 0, $printer, 'test', null, null, null);
            $job->update(['copy_kind' => 'original', 'reason' => null]);
            Audit::record($actor, 'printers.drawer_tested', context: ['source' => $printer->code]);

            return $job;
        });
    }

    /** Network: a private IPv4 address, optionally with a port. Share: \\computer\printer, nothing deeper. */
    public static function validTarget(string $connection, string $target): bool
    {
        if ($connection === 'share') {
            return (bool) preg_match('/^\\\\\\\\[A-Za-z0-9][A-Za-z0-9._-]{0,62}\\\\[A-Za-z0-9][A-Za-z0-9 ._$-]{0,79}$/', $target);
        }
        if (! preg_match('/^(\d{1,3}(?:\.\d{1,3}){3})(?::(\d{1,5}))?$/', $target, $match)) {
            return false;
        }
        $port = (int) ($match[2] ?? 9100);
        $private = filter_var($match[1], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && ! filter_var($match[1], FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE);

        return $private && $port >= 1 && $port <= 65535 && ! in_array($port, [22, 25, 80, 443, 3306, 3307, 8000], true);
    }

    /**
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    private function locked(User $actor, callable $work): mixed
    {
        abort_unless($actor->fresh()->hasPermission('devices.manage'), 403);

        return DB::transaction(function () use ($actor, $work) {
            Establishment::whereKey($actor->establishment_id)->lockForUpdate()->firstOrFail();

            return $work();
        });
    }
}
