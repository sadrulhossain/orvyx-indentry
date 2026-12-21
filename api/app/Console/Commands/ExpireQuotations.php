<?php

namespace App\Console\Commands;

use App\Models\Quotation;
use Illuminate\Console\Command;

/** Marks sent quotations whose validity has ended as expired (run daily by the scheduler). */
class ExpireQuotations extends Command
{
    protected $signature = 'quotations:expire';

    protected $description = 'Mark sent quotations past their validity date as expired';

    public function handle(): int
    {
        $count = 0;

        Quotation::query()->where('status', 'sent')->whereDate('valid_until', '<', today())->each(function (Quotation $q) use (&$count): void {
            $q->update(['status' => 'expired']);
            $count++;
        });

        $this->info("Expired {$count} quotation(s).");

        return self::SUCCESS;
    }
}
