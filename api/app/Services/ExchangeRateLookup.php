<?php

namespace App\Services;

use App\Models\Currency;
use App\Models\ExchangeRate;
use RuntimeException;

/**
 * The rate a document saves: entered by hand, never fetched. The rate on the day, or the latest one before it;
 * a missing rate is an error, never 1.
 */
final class ExchangeRateLookup
{
    /** @return string decimal text, up to 8 decimals */
    public function rate(string $fromCode, string $toCode, string $date): string
    {
        if ($fromCode === $toCode) {
            return '1.00000000';
        }

        $from = Currency::query()->where('code', $fromCode)->value('id');
        $to = Currency::query()->where('code', $toCode)->value('id');

        $rate = ($from && $to)
            ? ExchangeRate::query()->where(['from_currency_id' => $from, 'to_currency_id' => $to])->where('rate_date', '<=', $date)->orderByDesc('rate_date')->value('rate')
            : null;

        return $rate ?? throw new RuntimeException("No exchange rate from {$fromCode} to {$toCode} on or before {$date}. Add one under Currencies.");
    }
}
