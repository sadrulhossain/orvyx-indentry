<?php

namespace App\Services;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * The arithmetic of a quotation, in exact decimals (no floats). Line total = qty x price less the line discount, rounded to the currency's
 * decimals; the quotation discount comes off the subtotal; tax is a percentage of what is left.
 */
final class QuotationCalculator
{
    /**
     * @param  list<array{qty: numeric-string|int|float, unit_price: numeric-string|int|float, discount_percent?: numeric-string|int|float|null}>  $lines
     * @return array{lines: list<string>, subtotal: string, discount_amount: string, tax_amount: string, total: string}
     */
    public static function totals(array $lines, int $decimals, string|int|float $discount = 0, string|int|float $taxPercent = 0): array
    {
        $totals = [];
        $subtotal = BigDecimal::zero();

        foreach ($lines as $line) {
            $total = self::lineTotal($line['qty'], $line['unit_price'], $line['discount_percent'] ?? 0, $decimals);
            $totals[] = $total->toString();
            $subtotal = $subtotal->plus($total);
        }

        $discount = BigDecimal::of($discount)->toScale($decimals, RoundingMode::HalfUp);
        $discount = $discount->isGreaterThan($subtotal) ? $subtotal : $discount;
        $taxable = $subtotal->minus($discount);
        $tax = $taxable->multipliedBy(BigDecimal::of($taxPercent))->dividedBy(100, $decimals, RoundingMode::HalfUp);

        return [
            'lines' => $totals,
            'subtotal' => $subtotal->toString(),
            'discount_amount' => $discount->toString(),
            'tax_amount' => $tax->toString(),
            'total' => $taxable->plus($tax)->toString(),
        ];
    }

    public static function lineTotal(string|int|float $qty, string|int|float $price, string|int|float|null $discountPercent, int $decimals): BigDecimal
    {
        $gross = BigDecimal::of($qty)->multipliedBy(BigDecimal::of($price));
        $net = $gross->multipliedBy(BigDecimal::of(100)->minus(BigDecimal::of($discountPercent ?? 0)))->dividedBy(100, 10, RoundingMode::HalfUp);

        return $net->toScale($decimals, RoundingMode::HalfUp);
    }

    /** Margin as a percentage of the selling price after discount; null when there is no cost or no price. */
    public static function marginPercent(string|int|float $netPrice, string|int|float|null $cost): ?string
    {
        $price = BigDecimal::of($netPrice);

        if ($cost === null || $price->isZero()) {
            return null;
        }

        return $price->minus(BigDecimal::of($cost))->multipliedBy(100)->dividedBy($price, 1, RoundingMode::HalfUp)->toString();
    }
}
