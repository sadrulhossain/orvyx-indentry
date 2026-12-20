<?php

namespace App\Models;

/** Master data list "hazard_classes" (config/master_data.php). */
class HazardClass extends MasterModel
{
    public const LIST = 'hazard_classes';

    protected $table = 'hazard_classes';
}
