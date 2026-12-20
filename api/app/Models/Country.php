<?php

namespace App\Models;

/** Master data list "countries" (config/master_data.php). */
class Country extends MasterModel
{
    public const LIST = 'countries';

    protected $table = 'countries';
}
