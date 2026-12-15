<?php

namespace App\Actions\Erp;

use App\Models\CustomerReceipt;
use App\Models\CustomerRefund;
use App\Models\FinanceObligation;
use App\Models\ObligationPayment;
use App\Models\PaymentAttempt;
use App\Models\PaymentRefund;
use App\Models\ReceiptAllocation;
use App\Models\Sale;
use App\Support\LocalDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Operational finance summary (ERP-10, RN-24). The period is [from 00:00, to + 1 day 00:00) in Africa/Maputo.
 * Sales, receipts, deposits and pending amounts are shown apart and never added together: a deposit is not a sale, a
 * pending digital payment is not received, and the balance due never deducts pending money.
 */
final class FinanceReport
{
    public const ZONE = 'Africa/Maputo';

    /** @return array<string, int|string> */
    public function summary(int $establishment, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $start = $from->setTimezone(self::ZONE)->startOfDay()->utc();
        $end = $to->setTimezone(self::ZONE)->addDay()->startOfDay()->utc();
        $in = fn ($query, string $column) => $query->where('establishment_id', $establishment)->where($column, '>=', $start)->where($column, '<', $end);

        $sales = $in(Sale::query(), 'confirmed_at')->get(['id', 'total_cents', 'adjusted_cents', 'paid_cents', 'refunded_cents']);
        $adjustments = (int) $in(DB::table('sale_adjustments'), 'created_at')->sum('amount_cents');
        $received = (int) $in(PaymentAttempt::where('state', 'confirmed'), 'verified_at')->sum('amount_cents');
        $refunds = (int) $in(PaymentRefund::where('state', 'confirmed')->where('allocated', true), 'confirmed_at')->sum('amount_cents');
        $paidOut = ObligationPayment::where('establishment_id', $establishment)->where('state', 'confirmed')
            ->whereBetween('paid_at', [$from->toDateString(), $to->toDateString()])->get(['method', 'amount_cents']);
        $open = FinanceObligation::where('establishment_id', $establishment)->where('state', 'approved')->get(['amount_cents', 'paid_cents', 'due_at', 'state']);
        $credit = Sale::where('establishment_id', $establishment)->whereNotNull('credit_due_at')->get()->filter(fn (Sale $sale) => $sale->balance() > 0);

        return [
            'from' => $from->toDateString(), 'to' => $to->toDateString(),
            'sales_cents' => (int) $sales->sum('total_cents'),
            'adjustments_cents' => $adjustments,
            'net_sales_cents' => (int) $sales->sum('total_cents') - $adjustments,
            'received_cents' => $received,
            'refunds_cents' => $refunds,
            'net_received_cents' => $received - $refunds,
            'pending_cents' => (int) $in(PaymentAttempt::where('state', 'pending'), 'created_at')->sum('amount_cents')
                + (int) $in(CustomerReceipt::where('state', 'pending'), 'created_at')->sum('amount_cents'),
            'balance_due_cents' => (int) $sales->sum(fn (Sale $sale) => $sale->balance()),
            'deposits_received_cents' => (int) $in(CustomerReceipt::where('state', 'confirmed'), 'verified_at')->sum('amount_cents'),
            'deposits_applied_cents' => (int) $in(ReceiptAllocation::query(), 'created_at')->sum('amount_cents'),
            'deposits_refunded_cents' => (int) $in(CustomerRefund::query(), 'created_at')->sum('amount_cents'),
            'customer_credit_cents' => (int) CustomerReceipt::where('establishment_id', $establishment)->where('state', 'confirmed')->get()->sum(fn (CustomerReceipt $r) => $r->available()),
            'credit_receivable_cents' => (int) $credit->sum(fn (Sale $sale) => $sale->balance()),
            'credit_overdue_cents' => (int) $credit->filter(fn (Sale $sale) => LocalDate::past($sale->credit_due_at))->sum(fn (Sale $sale) => $sale->balance()),
            'paid_out_cash_cents' => (int) $paidOut->where('method', 'cash')->sum('amount_cents'),
            'paid_out_other_cents' => (int) $paidOut->where('method', '!=', 'cash')->sum('amount_cents'),
            'payable_cents' => (int) $open->sum(fn (FinanceObligation $o) => $o->balance()),
            'payable_overdue_cents' => (int) $open->filter(fn (FinanceObligation $o) => $o->overdue())->sum(fn (FinanceObligation $o) => $o->balance()),
            'requested_cents' => (int) FinanceObligation::where('establishment_id', $establishment)->where('state', 'requested')->sum('amount_cents'),
        ];
    }
}
