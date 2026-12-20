<?php

namespace App\Services;

use App\Models\NumberSeries;
use Illuminate\Support\Facades\DB;

/** Issues document numbers. A number is handed out once: the row is locked, read and advanced in one transaction. */
final class NumberSeriesService
{
    public function issue(string $docType, ?int $year = null): string
    {
        $year ??= (int) now()->format('Y');

        return DB::transaction(function () use ($docType, $year): string {
            $series = NumberSeries::query()->where('doc_type', $docType)->lockForUpdate()->firstOrFail();

            if ($series->year_reset && $series->period_year !== $year) {
                $series->next_number = 1; // a new year starts again at 1
            }

            $number = $series->format($series->next_number, $year);
            $series->update(['next_number' => $series->next_number + 1, 'period_year' => $year]);

            return $number;
        });
    }
}
