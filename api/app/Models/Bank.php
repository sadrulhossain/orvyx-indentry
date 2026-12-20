<?php

namespace App\Models;

/** Master data list "banks" (config/master_data.php). */
class Bank extends MasterModel
{
    public const LIST = 'banks';

    protected $table = 'banks';
}
