<?php

namespace App\Domain\Finance\Actions;

use App\Models\FinanceDocument;
use DomainException;

/**
 * Recomputes an invoice's settlement projection from the payment and
 * credit-note ledgers. The projection is derived state; the ledgers are truth.
 */
final class FinanceSettlement
{
    public static function recompute(FinanceDocument $invoice): FinanceDocument
    {
        $payments = (int) $invoice->payments()->where('kind', 'payment')->sum('amount_minor');
        $refunds = (int) $invoice->payments()->where('kind', 'refund')->sum('amount_minor');
        $credits = (int) $invoice->creditNotes()->sum('total_minor');
        $settled = $payments - $refunds + $credits;
        $balance = $invoice->total_minor - $settled;

        if ($balance < 0) {
            throw new DomainException('Settlement would exceed the invoice total.');
        }

        $status = match (true) {
            $balance === 0 && $credits >= $invoice->total_minor => 'credited',
            $balance === 0 => 'paid',
            $settled > 0 => 'partially_paid',
            default => 'issued',
        };

        FinanceDocument::allowProjectionUpdate(fn () => $invoice->forceFill([
            'settled_minor' => $settled, 'balance_minor' => $balance, 'status' => $status,
            'closed_at' => $balance === 0 ? ($invoice->closed_at ?? now()) : null,
        ])->save());

        return $invoice;
    }
}
