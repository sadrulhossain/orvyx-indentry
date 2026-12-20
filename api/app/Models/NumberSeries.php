<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One numbering series per document type. Rows are seeded from config/documents.php; users edit
 * the format and may raise the next number, never lower it (see UpdateNumberSeriesRequest).
 */
#[Fillable(['doc_type', 'prefix', 'year_reset', 'padding', 'next_number', 'period_year'])]
class NumberSeries extends Model
{
    use Auditable;

    protected $table = 'number_series';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['year_reset' => 'boolean', 'padding' => 'integer', 'next_number' => 'integer', 'period_year' => 'integer'];
    }

    public function label(): string
    {
        return config("documents.types.{$this->doc_type}.label", $this->doc_type);
    }

    /** What the next number looks like, without issuing it. */
    public function preview(?int $year = null): string
    {
        $year ??= (int) now()->format('Y');
        $number = $this->year_reset && $this->period_year !== $year ? 1 : $this->next_number;

        return $this->format($number, $year);
    }

    public function format(int $number, int $year): string
    {
        return $this->prefix.($this->year_reset ? $year.'-' : '').str_pad((string) $number, $this->padding, '0', STR_PAD_LEFT);
    }
}
