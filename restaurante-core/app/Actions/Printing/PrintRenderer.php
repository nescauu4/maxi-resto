<?php

namespace App\Actions\Printing;

use App\Models\CashSession;
use App\Models\Device;
use App\Models\Establishment;
use App\Models\Invoice;
use App\Models\KitchenTicket;
use App\Models\PrinterSetting;
use App\Models\PrintJob;
use App\Models\Sale;
use App\Models\TaxRate;
use App\Models\User;
use App\Support\EscPos;
use App\Support\Money;
use Brick\Math\BigDecimal;

/**
 * DEV-A: the paper for one print job, with the same content as the browser copy (print/document.blade.php): internal
 * receipt (not fiscal), invoice or credit note, kitchen ticket or the printer's test page; a «drawer» job is only the
 * pulse. Reprints carry the mark and the original's time.
 */
final class PrintRenderer
{
    public function render(PrintJob $job, PrinterSetting $setting): string
    {
        $paper = new EscPos($setting->columns, $setting->encoding);
        if ($job->document_type === 'drawer') {
            return $paper->drawer($setting->drawer_pin ?? 2)->bytes();
        }
        $copies = PrintJob::where('establishment_id', $job->establishment_id)->where('document_type', $job->document_type)
            ->where('document_id', $job->document_id)->orderBy('copy_number')->get();
        if ($job->copy_kind === 'reprint') {
            $original = $copies->where('copy_kind', 'original')->first(fn (PrintJob $copy) => in_array($copy->state, PrintJob::DONE, true)) ?? $copies->first();
            $paper->bold()->center('*** REIMPRESSÃO N.º '.($job->copy_number - 1).' ***')->bold(false)
                ->center('Original de '.$this->time($original->requested_at, 'd/m/Y H:i'));
        }
        match ($job->document_type) {
            'sale_receipt' => $this->receipt($paper, $job),
            'invoice' => $this->invoice($paper, $job),
            'kitchen_ticket', 'snack_bar_ticket' => $this->kitchen($paper, $job),
            'printer_test' => $this->test($paper, $job, $setting),
        };
        $paper->line()->center($job->label().' · impresso '.$this->time(now(), 'd/m/Y H:i'))->feed(3);

        return ($setting->cut ? $paper->cut() : $paper)->bytes();
    }

    private function receipt(EscPos $paper, PrintJob $job): void
    {
        $establishment = Establishment::findOrFail($job->establishment_id);
        $sale = Sale::where('establishment_id', $job->establishment_id)->with(['lines', 'payments', 'serviceAccount'])->findOrFail($job->document_id);
        $session = CashSession::with('device')->find($sale->cash_session_id);
        $paper->bold()->center($establishment->legal_name ?: $establishment->name)->bold(false);
        foreach ([$establishment->address, $establishment->contact] as $detail) {
            if ($detail) {
                $paper->center($detail);
            }
        }
        $paper->line()->bold()->center('COMPROVATIVO INTERNO')->bold(false)->center('Não é fatura nem documento fiscal')->line()
            ->line('Venda #'.$sale->id.' · '.$this->time($sale->confirmed_at, 'd/m/Y H:i'))
            ->line('Operador: '.(User::find($sale->operator_id)?->name ?? '').($session?->device ? ' · '.$session->device->name : ''));
        if ($sale->serviceAccount) {
            $paper->line($sale->serviceAccount->label());
        }
        $paper->rule();
        foreach ($sale->lines as $line) {
            $paper->pair(Money::quantityDisplay($line->quantity).' '.$line->name, Money::display($line->total_cents));
        }
        $paper->rule();
        if ($sale->discount_cents > 0) {
            $paper->pair('Desconto incluído', Money::display($sale->discount_cents));
        }
        if ($sale->adjusted_cents) {
            $paper->pair('Correções', Money::display($sale->adjusted_cents));
        }
        $paper->bold()->pair('Total', Money::display($sale->netTotal()))->bold(false);
        foreach ($sale->payments->where('state', 'confirmed') as $payment) {
            $paper->pair(__('pos.'.$payment->method).($payment->method !== 'cash' ? ' · '.$payment->external_reference : ''), Money::display($payment->amount_cents));
            if ($payment->method === 'cash') {
                $paper->pair('Entregue / troco', Money::display($payment->tendered_cents).' / '.Money::display($payment->change_cents));
            }
        }
        if ($sale->refunded_cents) {
            $paper->pair('Reembolsado', Money::display($sale->refunded_cents));
        }
        $paper->bold()->pair($sale->balance() > 0 ? 'Por pagar' : 'Pago', Money::display($sale->balance() > 0 ? $sale->balance() : $sale->netPaid()))->bold(false)
            ->line()->center('Obrigado pela preferência.');
    }

    private function invoice(EscPos $paper, PrintJob $job): void
    {
        $invoice = Invoice::where('establishment_id', $job->establishment_id)->with(['lines', 'operator', 'credited'])->findOrFail($job->document_id);
        if (! $invoice->live) {
            $paper->bold()->center('*** ENSAIO ***')->center('Sem valor fiscal')->bold(false)->line();
        }
        $paper->bold()->center($invoice->issuer_name)->bold(false);
        foreach ([$invoice->issuer_trade_name, $invoice->issuer_address, $invoice->issuer_contact, 'NUIT '.$invoice->issuer_nuit] as $detail) {
            if ($detail) {
                $paper->center($detail);
            }
        }
        $paper->line()->bold()->center(mb_strtoupper(Invoice::KINDS[$invoice->kind]))->center($invoice->reference)->bold(false)
            ->center($this->time($invoice->issued_at, 'd/m/Y H:i'))->line();
        if ($invoice->credited) {
            $paper->line('Refere-se à fatura '.$invoice->credited->reference.' de '.$this->time($invoice->credited->issued_at, 'd/m/Y'))->line('Motivo: '.$invoice->reason);
        }
        $paper->line('Cliente: '.($invoice->customer_name ?? 'Consumidor final'));
        if ($invoice->customer_nuit) {
            $paper->line('NUIT: '.$invoice->customer_nuit);
        }
        if ($invoice->customer_address) {
            $paper->line($invoice->customer_address);
        }
        $paper->line('Operador: '.$invoice->operator->name.' · venda #'.$invoice->sale_id)->rule();
        foreach ($invoice->lines as $line) {
            $paper->line($line->name)->pair(Money::quantityDisplay($line->quantity).' '.$line->unit.' x '.Money::unitDisplay($line->unit_price).' ('.TaxRate::percent($line->rate_bp).')', Money::display($line->total_cents));
            if ($line->discount_cents > 0) {
                $paper->line('  desconto incluído: '.Money::display($line->discount_cents));
            }
        }
        $paper->rule();
        foreach ($invoice->taxes as $tax) {
            $paper->pair('Valor sem IVA'.(count($invoice->taxes) > 1 ? ' ('.$tax['name'].')' : ''), Money::display($tax['net_cents']));
            if ($tax['rate_bp'] > 0) {
                $paper->pair('IVA '.TaxRate::percent($tax['rate_bp']), Money::display($tax['tax_cents']));
            }
            if ($tax['note']) {
                $paper->line($tax['note']);
            }
        }
        $paper->bold()->pair('TOTAL', Money::display($invoice->total_cents))->bold(false);
        if ($invoice->kind === 'invoice') {
            $paper->rule();
            foreach ($invoice->payments as $payment) {
                $paper->pair(Invoice::paymentLabel($payment), Money::display($payment['cents']));
                if ($payment['tendered_cents'] ?? null) {
                    $paper->pair('  Entregue', Money::display($payment['tendered_cents']))->pair('  Troco', Money::display($payment['change_cents']));
                }
            }
            $paper->bold()->pair($invoice->unpaid() > 0 ? 'Por pagar' : 'Pago', Money::display($invoice->unpaid() > 0 ? $invoice->unpaid() : $invoice->paid_cents))->bold(false);
            if ($invoice->due_on) {
                $paper->line('Vencimento: '.$invoice->due_on->format('d/m/Y'));
            }
        }
        $paper->line()->center($invoice->priceNote())->center('Processada por computador');
        if ($invoice->authorization) {
            $paper->center('Autorização: '.$invoice->authorization);
        }
        if (! $invoice->live) {
            $paper->line()->bold()->center('*** ENSAIO - SEM VALOR FISCAL ***')->bold(false);
        }
    }

    private function kitchen(EscPos $paper, PrintJob $job): void
    {
        $ticket = KitchenTicket::where('establishment_id', $job->establishment_id)->with(['lines', 'latestBarPrint'])->findOrFail($job->document_id);
        $lines = $ticket->linesFor($job->document_type);
        $split = $job->document_type === 'snack_bar_ticket' || $lines->count() < $ticket->lines->count();
        if ($split) {
            $paper->big()->line($job->document_type === 'snack_bar_ticket' ? 'SNACK BAR' : 'COZINHA')->big(false);
        }
        $paper->big()->line('#'.$ticket->number)->big(false)->bold()->line($ticket->label)->bold(false)
            ->line('Enviado às '.$this->time($ticket->sent_at, 'H:i'))->rule();
        foreach ($lines as $line) {
            $unit = $line->unit === 'un' ? ' ×' : ' '.$line->unit;
            if ($line->attached()->isPositive()) {
                $paper->bold()->line(Money::quantityDisplay((string) $line->attached()).$unit.' '.$line->name)->bold(false);
                if ($line->note) {
                    $paper->line('>> '.$line->note);
                }
                if ($line->transfer_note) {
                    $paper->line($line->transfer_note);
                }
            }
            if (BigDecimal::of($line->cancelled_quantity)->isPositive()) {
                $paper->bold()->line('CANCELADO: '.Money::quantityDisplay($line->cancelled_quantity).$unit.' '.$line->name)->bold(false);
            }
        }
        $paper->rule();
        if ($lines->count() < $ticket->lines->count()) {
            $paper->line('Também tem artigos '.($job->document_type === 'snack_bar_ticket' ? 'na cozinha.' : 'no snack bar.'));
        }
    }

    private function test(EscPos $paper, PrintJob $job, PrinterSetting $setting): void
    {
        $printer = Device::findOrFail($job->document_id);
        $paper->big()->center('TESTE')->big(false)->bold()->center('Teste de impressão')->bold(false)->line()
            ->line('Impressora: '.$printer->name.' ('.$printer->code.')')
            ->line('Papel: '.PrinterSetting::COLUMNS[$setting->columns])
            ->line('Caracteres: '.PrinterSetting::ENCODINGS[$setting->encoding])
            ->line('Pedido por '.(User::find($job->requested_by)?->name ?? '').' às '.$this->time($job->requested_at, 'H:i'))->rule()
            ->line(substr(str_repeat('1234567890', 10), 0, $setting->columns))
            ->line('ÁÀÂÃ ÉÊ Í ÓÔÕ Ú Ç')->line('áàâã éê í óôõ ú ç  nº 1ª')
            ->pair('Prato do dia', Money::display(125000))->rule()
            ->line('Se a régua cabe numa linha e os acentos estão certos, a impressora está pronta. Caso contrário, mude o papel ou os caracteres no ADM.');
    }

    private function time(mixed $moment, string $format): string
    {
        return $moment ? $moment->copy()->timezone(config('restaurant.timezone'))->format($format) : '';
    }
}
