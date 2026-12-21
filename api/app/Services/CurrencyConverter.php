<?php

namespace App\Services;

use App\Models\ExchangeRate;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Converts between currencies with the stored exchange rates (master data "exchange_rates": a rate says how many units of the
 * "to" currency one unit of the "from" currency is worth). Uses the latest rate on or before the date: the direct pair, its inverse,
 * or two rates into a common third currency (typically the base currency). Returns null when no route exists.
 */
final class CurrencyConverter
{
    public static function rate(int $from, int $to, string $date): ?BigDecimal
    {
        if ($from === $to) {
            return BigDecimal::one();
        }

        $direct = self::latest($from, $to, $date);

        if ($direct !== null) {
            return $direct;
        }

        $inverse = self::latest($to, $from, $date);

        if ($inverse !== null) {
            return BigDecimal::one()->dividedBy($inverse, 12, RoundingMode::HalfUp);
        }

        $via = ExchangeRate::query()->where('from_currency_id', $from)->pluck('to_currency_id')->unique()
            ->intersect(ExchangeRate::query()->where('from_currency_id', $to)->pluck('to_currency_id')->unique());

        foreach ($via as $middle) {
            $a = self::latest($from, (int) $middle, $date);
            $b = self::latest($to, (int) $middle, $date);

            if ($a !== null && $b !== null && ! $b->isZero()) {
                return $a->dividedBy($b, 12, RoundingMode::HalfUp);
            }
        }

        return null;
    }

    /** @return numeric-string|null the amount in the target currency, rounded to `$decimals`, or null without a rate */
    public static function convert(string|int|float $amount, int $from, int $to, string $date, int $decimals = 4): ?string
    {
        $rate = self::rate($from, $to, $date);

        return $rate === null ? null : BigDecimal::of($amount)->multipliedBy($rate)->toScale($decimals, RoundingMode::HalfUp)->toString();
    }

    private static function latest(int $from, int $to, string $date): ?BigDecimal
    {
        $rate = ExchangeRate::query()->where('from_currency_id', $from)->where('to_currency_id', $to)->whereDate('rate_date', '<=', $date)->orderByDesc('rate_date')->value('rate');

        return $rate === null ? null : BigDecimal::of($rate);
    }
}
