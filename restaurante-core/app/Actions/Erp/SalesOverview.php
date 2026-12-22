<?php

namespace App\Actions\Erp;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Figures of the management home page: net sales (confirmed sales less corrections, the same rule as the sales report)
 * of the last 7 days against the 7 before, the last 6 months, and today's best sellers and best margins.
 */
final class SalesOverview
{
    public function __construct(private Reports $reports) {}

    /**
     * @return array{chart: array{labels: list<string>, current: list<int>, previous: list<int>}, days: list<array{0: CarbonImmutable, 1: int, 2: int}>, months: list<array{0: CarbonImmutable, 1: int}>, sold: list<array{0: string, 1: string, 2: int}>, margins: list<array{0: string, 1: int, 2: string|null}>}
     */
    public function build(int $establishment): array
    {
        $today = CarbonImmutable::now(Reports::ZONE)->startOfDay();
        $firstMonth = $today->startOfMonth()->subMonths(5);
        $net = $this->netByDay($establishment, $firstMonth->min($today->subDays(13)));
        $days = [];
        for ($back = 6; $back >= 0; $back--) {
            $day = $today->subDays($back);
            $days[] = [$day, $net[$day->toDateString()] ?? 0, $net[$day->subDays(7)->toDateString()] ?? 0];
        }
        $months = [];
        for ($back = 5; $back >= 0; $back--) {
            $month = $today->startOfMonth()->subMonths($back);
            $months[] = [$month, array_sum(array_filter($net, fn (string $day) => str_starts_with($day, $month->format('Y-m')), ARRAY_FILTER_USE_KEY))];
        }
        $products = collect(collect($this->reports->build('vendas', $establishment, $today, $today))->firstWhere('key', 'vendas.produtos')['rows']);

        return [
            'chart' => ['labels' => array_map(fn (array $day) => $day[0]->format('d/m'), $days), 'current' => array_column($days, 1), 'previous' => array_column($days, 2)],
            'days' => $days,
            'months' => $months,
            'sold' => $products->filter(fn (array $row) => $row[5] > 0)->sortByDesc(fn (array $row) => (float) $row[1])->take(4)->map(fn (array $row) => [$row[0], (string) $row[1], $row[5]])->values()->all(),
            'margins' => $products->filter(fn (array $row) => $row[8] !== null && $row[7] === Reports::COST_STATUS['known'])->sortByDesc(8)->take(4)->map(fn (array $row) => [$row[0], $row[8], $row[9]])->values()->all(),
        ];
    }

    /** @return array<string, int> net cents by Maputo day; days without movement are absent */
    private function netByDay(int $establishment, CarbonImmutable $from): array
    {
        $offset = $from->format('P');
        $sum = fn (string $table, string $moment, string $column) => DB::table($table)->where('establishment_id', $establishment)->where($moment, '>=', $from->utc())
            ->selectRaw("DATE(CONVERT_TZ($moment, '+00:00', ?)) AS day, SUM($column) AS cents", [$offset])->groupBy('day')->pluck('cents', 'day');
        $net = $sum('sales', 'confirmed_at', 'total_cents')->map(fn ($cents) => (int) $cents)->all();
        foreach ($sum('sale_adjustments', 'created_at', 'amount_cents') as $day => $cents) {
            $net[$day] = ($net[$day] ?? 0) - (int) $cents;
        }

        return $net;
    }
}
