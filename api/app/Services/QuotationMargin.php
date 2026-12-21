<?php

namespace App\Services;

use App\Models\Quotation;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** Margin of a whole quotation (before tax), from its line costs. */
final class QuotationMargin
{
    /** Percentage with one decimal; null unless every line has a cost that can be converted into the quotation's currency. */
    public static function overall(Quotation $quotation): ?string
    {
        $date = $quotation->quote_date->toDateString();
        $revenue = BigDecimal::zero();
        $cost = BigDecimal::zero();

        foreach ($quotation->lines as $line) {
            $converted = $line->cost_price === null || $line->cost_currency_id === null ? null
                : CurrencyConverter::convert((string) $line->cost_price, $line->cost_currency_id, $quotation->currency_id, $date, 6);

            if ($converted === null) {
                return null;
            }

            $revenue = $revenue->plus((string) $line->line_total);
            $cost = $cost->plus(BigDecimal::of($converted)->multipliedBy((string) $line->qty));
        }

        return $revenue->isZero() ? null : $revenue->minus($cost)->multipliedBy(100)->dividedBy($revenue, 1, RoundingMode::HalfUp)->toString();
    }
}
