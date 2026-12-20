<?php

namespace App\Models;

/** Master data list "exchange_rates" (config/master_data.php). */
class ExchangeRate extends MasterModel
{
    public const LIST = 'exchange_rates';

    protected $table = 'exchange_rates';
}
