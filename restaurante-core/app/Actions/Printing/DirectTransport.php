<?php

namespace App\Actions\Printing;

use App\Models\PrinterSetting;

/**
 * DEV-A: raw bytes to a network printer (TCP, usually port 9100) or to a printer shared by Windows (\\computer\name).
 * «Accepted» means the printer or the spooler took the bytes, not that the paper came out.
 */
final class DirectTransport implements PrintTransport
{
    private const CONNECT_SECONDS = 3;

    private const WRITE_SECONDS = 10;

    public function send(PrinterSetting $setting, string $bytes): array
    {
        if ($setting->connection === 'network') {
            [$host, $port] = self::address($setting->target);
            $stream = @stream_socket_client('tcp://'.(str_contains($host, ':') ? '['.$host.']' : $host).':'.$port, $code, $message, self::CONNECT_SECONDS);
            $error = $stream ? null : 'Sem ligação à impressora ('.trim($message ?: 'erro '.$code).').';
        } else {
            $stream = @fopen($setting->target, 'wb');
            $error = $stream ? null : 'Não foi possível abrir a impressora partilhada '.$setting->target.'.';
        }
        if (! $stream) {
            return ['written' => 0, 'error' => $error];
        }
        stream_set_timeout($stream, self::WRITE_SECONDS);
        $written = 0;
        while ($written < strlen($bytes)) {
            $chunk = @fwrite($stream, substr($bytes, $written));
            if ($chunk === false || $chunk === 0) {
                $error = stream_get_meta_data($stream)['timed_out'] ? 'A impressora deixou de responder durante o envio.' : 'O envio foi interrompido.';
                break;
            }
            $written += $chunk;
        }
        @fflush($stream);
        @fclose($stream);

        return ['written' => $written, 'error' => $written === strlen($bytes) ? null : $error];
    }

    /**
     * Host and port of a network printer: «192.168.1.50», «192.168.1.50:9100» or «impressora.local:9100».
     *
     * @return array{0: string, 1: int}
     */
    public static function address(string $target): array
    {
        if (preg_match('/^\[([0-9a-fA-F:]+)\](?::(\d{1,5}))?$/', $target, $match)) {
            return [$match[1], (int) ($match[2] ?? 9100)];
        }
        $parts = explode(':', $target);

        return count($parts) === 2 ? [$parts[0], (int) $parts[1]] : [$target, 9100];
    }
}
