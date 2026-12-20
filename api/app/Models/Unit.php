<?php

namespace App\Models;

/** Master data list "units" (config/master_data.php). */
class Unit extends MasterModel
{
    public const LIST = 'units';

    protected $table = 'units';
}
