<?php

namespace App\Models;

/** Master data list "warranty_periods" (config/master_data.php). */
class WarrantyPeriod extends MasterModel
{
    public const LIST = 'warranty_periods';

    protected $table = 'warranty_periods';
}
