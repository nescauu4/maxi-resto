<?php

namespace App\Http\Controllers\Adm;

use App\Actions\Mvl\TableQr;
use App\Http\Controllers\Controller;
use App\Models\QrSession;
use App\Models\RestaurantTable;
use App\Support\QrCode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Table QR codes for customers (MVL-B, MVL-02): issue, renew, revoke and print. */
final class QrController extends Controller
{
    public function index(Request $request): mixed
    {
        $establishment = $request->user()->establishment_id;
        $tables = RestaurantTable::where('establishment_id', $establishment)->with('hall')->orderBy('code')->get();
        $sessions = QrSession::where('establishment_id', $establishment)->whereNull('closed_at')->selectRaw('restaurant_table_id, COUNT(*) AS total')
            ->groupBy('restaurant_table_id')->pluck('total', 'restaurant_table_id');

        return view('adm.qr.index', ['tables' => $tables, 'sessions' => $sessions, 'base' => $this->base($request)]);
    }

    public function change(Request $request, int $id, string $operation, TableQr $qr): mixed
    {
        $data = $request->validate(['current_password' => ['required', 'current_password'], 'reason' => ['required', 'string', 'min:5', 'max:500'],
            'version' => ['required', 'integer', 'min:1']]);
        $table = $operation === 'emitir' ? $qr->issue($request->user(), $id, $data) : $qr->revoke($request->user(), $id, $data);

        return redirect()->route('adm.qr.index')->with('status', $operation === 'emitir'
            ? 'Código QR de '.$table->name.' emitido. O código anterior deixou de funcionar; imprima o novo.'
            : 'Código QR de '.$table->name.' revogado.');
    }

    /** Printable sheet. The address is the one the phones use to reach this server on the restaurant network. */
    public function print(Request $request): mixed
    {
        $request->validate(['mesa' => ['nullable', 'integer'], 'endereco' => ['nullable', 'string', 'max:200']]);
        $base = $this->base($request);
        $tables = RestaurantTable::where('establishment_id', $request->user()->establishment_id)->whereNotNull('qr_token_hash')->where('active', true)
            ->when($request->filled('mesa'), fn ($query) => $query->whereKey($request->integer('mesa')))->with('hall')->orderBy('code')->get();
        $codes = $tables->map(fn (RestaurantTable $table) => ['table' => $table, 'url' => $base['url'].'/m/'.$table->qr_token,
            'svg' => QrCode::svg($base['url'].'/m/'.$table->qr_token, 'Código QR de '.$table->name)]);
        DB::table('audit_events')->insert(['establishment_id' => $request->user()->establishment_id, 'actor_id' => $request->user()->id,
            'action' => 'tables.qr_printed', 'target_type' => null, 'target_id' => null, 'created_at' => now(),
            'context' => json_encode(['tables' => $tables->pluck('code')->all(), 'address' => $base['url']], JSON_THROW_ON_ERROR)]);

        return response()->view('adm.qr.print', ['codes' => $codes, 'base' => $base])->header('Cache-Control', 'no-store');
    }

    /**
     * Address printed in the QR: «endereco» if given (http(s)://host[:port]), otherwise the one used to open the ADM.
     * A loopback address only works on the server itself, so it is flagged. With HTTPS by a domain (DEC-019), APP_URL is
     * the address the certificate covers: a different one in the QR is flagged as well.
     *
     * @return array{url: string, local: bool, error: ?string, expected: ?string}
     */
    private function base(Request $request): array
    {
        $given = trim((string) $request->query('endereco', ''));
        $error = null;
        if ($given !== '') {
            $parts = parse_url($given);
            if (is_array($parts) && in_array($parts['scheme'] ?? '', ['http', 'https'], true) && isset($parts['host']) && ! isset($parts['user'])
                && in_array($parts['path'] ?? '', ['', '/'], true) && ! isset($parts['query'])) {
                $url = $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
            } else {
                $error = 'Endereço inválido. Use, por exemplo, http://192.168.1.10:8000.';
            }
        }
        $url ??= $request->getSchemeAndHttpHost();
        $host = parse_url($url, PHP_URL_HOST);

        $configured = rtrim((string) config('app.url'), '/');
        $expected = str_starts_with($configured, 'https://') && strcasecmp($configured, $url) !== 0 ? $configured : null;

        return ['url' => $url, 'local' => in_array($host, ['localhost', '127.0.0.1', '::1', '[::1]'], true), 'error' => $error, 'expected' => $expected];
    }
}
