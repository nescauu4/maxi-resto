<?php

namespace App\Http\Controllers\Erp;

use App\Actions\Erp\Reports;
use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Management reports and their CSV export (ERP-F, PR-18). The establishment always comes from the signed-in user;
 * an export carries the same filters as the screen, states period, time zone and instant, and is audited (TS-58).
 */
final class ReportController extends Controller
{
    public const MAX_DAYS = 366;

    public function index(Request $request, Reports $reports): mixed
    {
        $report = is_string($request->query('relatorio')) && array_key_exists($request->query('relatorio'), Reports::REPORTS) ? $request->query('relatorio') : 'vendas';
        [$from, $to] = $this->period($request);
        $tables = $reports->build($report, $request->user()->establishment_id, $from, $to);

        return view('erp.reports', compact('report', 'tables', 'from', 'to'));
    }

    public function export(Request $request, Reports $reports): StreamedResponse
    {
        $request->validate(['tabela' => ['required', 'string', 'max:40']]);
        [$from, $to] = $this->period($request);
        $user = $request->user();
        $table = $reports->table($request->input('tabela'), $user->establishment_id, $from, $to);
        abort_unless($table, 404);
        $filters = ['tabela' => $table['key'], 'de' => $from->toDateString(), 'ate' => $to->toDateString()];
        Audit::record($user, 'report.exported', null, ['source' => http_build_query($filters + ['linhas' => count($table['rows'])])]);
        $establishment = DB::table('establishments')->where('id', $user->establishment_id)->value('name');
        $generated = CarbonImmutable::now(Reports::ZONE)->format('Y-m-d H:i:s');

        return response()->streamDownload(function () use ($table, $establishment, $from, $to, $generated, $user) {
            $stream = fopen('php://output', 'w');
            fwrite($stream, "\xEF\xBB\xBF");
            $put = fn (array $values) => fputcsv($stream, array_map(fn ($value) => self::safe($value), $values), ';', '"', '');
            foreach ([['Relatório', $table['title']], ['Estabelecimento', $establishment], ['Período', $from->toDateString().' a '.$to->toDateString().' (dias inteiros, Africa/Maputo)'],
                ['Gerado em', $generated.' (Africa/Maputo)'], ['Gerado por', $user->name], ['Fórmula', $table['formula']], ['Data de referência', $table['reference']],
                ['Exclusões', $table['excludes']], ['Valores', 'MZN com vírgula decimal; quantidades na unidade base']] as $line) {
                $put($line);
            }
            $put([]);
            $put(array_column($table['columns'], 'label'));
            foreach ($table['rows'] as $row) {
                $put(array_map(fn ($value, $column) => self::plain($value, $column['type']), $row, $table['columns']));
            }
            $put([]);
            foreach ($table['summary'] as $item) {
                $put([$item['label'], is_int($item['value']) ? self::plain($item['value'], 'money') : $item['value'], $item['note'] ?? '']);
            }
            fclose($stream);
        }, str_replace('.', '-', $table['key']).'-'.$from->format('Ymd').'-'.$to->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    /** Value as written in the CSV: money and quantities with decimal comma, no currency sign. */
    public static function plain(mixed $value, string $type): string
    {
        if ($value === null) {
            return '';
        }

        return match ($type) {
            'money' => ((int) $value < 0 ? '-' : '').str_replace('.', ',', Money::input(abs((int) $value))),
            'quantity' => str_replace('.', ',', (string) BigDecimal::of($value)->strippedOfTrailingZeros()),
            'percent' => str_replace('.', ',', (string) $value),
            default => (string) $value,
        };
    }

    /** Text that a spreadsheet would run as a formula gets a leading apostrophe; plain numbers stay numbers. */
    public static function safe(mixed $value): string
    {
        $value = (string) $value;

        return preg_match('/^-?\d+(,\d+)?$/', $value) || ! preg_match('/^[\s]*[=+\-@\t\r]/u', $value) ? $value : "'".$value;
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function period(Request $request): array
    {
        $valid = $request->validate(['de' => ['nullable', 'date_format:Y-m-d'], 'ate' => ['nullable', 'date_format:Y-m-d', ...($request->filled('de') ? ['after_or_equal:de'] : [])]]);
        $today = CarbonImmutable::now(Reports::ZONE)->startOfDay();
        $to = isset($valid['ate']) ? CarbonImmutable::parse($valid['ate'], Reports::ZONE) : $today;
        $from = isset($valid['de']) ? CarbonImmutable::parse($valid['de'], Reports::ZONE) : $to->startOfMonth();
        if ($from->gt($to)) {
            throw ValidationException::withMessages(['de' => 'A data inicial não pode ser depois da final.']);
        }
        if ($from->diffInDays($to) + 1 > self::MAX_DAYS) {
            throw ValidationException::withMessages(['ate' => 'Escolha um período até '.self::MAX_DAYS.' dias.']);
        }

        return [$from, $to];
    }
}
