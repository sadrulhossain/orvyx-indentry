<?php

namespace App\Models;

/** Master data list "currencies" (config/master_data.php). */
class Currency extends MasterModel
{
    public const LIST = 'currencies';

    protected $table = 'currencies';
}
