<?php

namespace App\Models;

/** Master data list "ports" (config/master_data.php). */
class Port extends MasterModel
{
    public const LIST = 'ports';

    protected $table = 'ports';
}
