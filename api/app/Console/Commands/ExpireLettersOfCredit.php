<?php

namespace App\Console\Commands;

use App\Models\LetterOfCredit;
use Illuminate\Console\Command;

/** Marks open letters of credit past their expiry date as expired. Runs daily. */
class ExpireLettersOfCredit extends Command
{
    protected $signature = 'letters-of-credit:expire';

    protected $description = 'Mark letters of credit past their expiry date as expired';

    public function handle(): int
    {
        $count = LetterOfCredit::query()->whereIn('status', ['received', 'accepted', 'amendment_requested', 'amended'])->whereDate('expiry_date', '<', today())->update(['status' => 'expired']);
        $this->info("{$count} letter(s) of credit expired.");

        return self::SUCCESS;
    }
}
