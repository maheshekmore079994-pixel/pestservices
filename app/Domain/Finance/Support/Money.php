<?php

namespace App\Domain\Finance\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use DomainException;

/**
 * Integer minor-unit arithmetic. Quantities are decimals with up to four
 * places; prices and totals are integers in the document currency.
 */
final class Money
{
    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @return array{lines: list<array<string, mixed>>, subtotal: int, tax: int, total: int}
     */
    public static function totalLines(array $lines): array
    {
        $subtotal = 0;
        $tax = 0;
        $computed = [];

        foreach (array_values($lines) as $index => $line) {
            $quantity = BigDecimal::of((string) $line['quantity']);
            $unitPrice = (int) $line['unit_price_minor'];
            $rate = (int) ($line['tax_rate_bp'] ?? 0);

            if ($quantity->isLessThanOrEqualTo(0)) {
                throw new DomainException('Line quantities must be greater than zero.');
            }
            if ($unitPrice < 0 || $rate < 0 || $rate > 10000) {
                throw new DomainException('Unit prices must not be negative and tax rates must be between 0 and 100 percent.');
            }

            $lineSubtotal = $quantity->multipliedBy($unitPrice)->toScale(0, RoundingMode::HalfUp)->toInt();
            $lineTax = BigDecimal::of($lineSubtotal)->multipliedBy($rate)->dividedBy(10000, 0, RoundingMode::HalfUp)->toInt();
            $computed[] = [
                'position' => $index + 1,
                'description' => trim((string) $line['description']),
                'quantity' => (string) $quantity->toScale(4, RoundingMode::HalfUp),
                'unit_code' => trim((string) $line['unit_code']),
                'unit_price_minor' => $unitPrice,
                'tax_rate_bp' => $rate,
                'line_subtotal_minor' => $lineSubtotal,
                'line_tax_minor' => $lineTax,
                'line_total_minor' => $lineSubtotal + $lineTax,
                'source_type' => $line['source_type'] ?? null,
                'source_id' => $line['source_id'] ?? null,
            ];
            $subtotal += $lineSubtotal;
            $tax += $lineTax;
        }

        return ['lines' => $computed, 'subtotal' => $subtotal, 'tax' => $tax, 'total' => $subtotal + $tax];
    }
}
