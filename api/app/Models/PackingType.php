<?php

namespace App\Models;

/** Master data list "packing_types" (config/master_data.php). */
class PackingType extends MasterModel
{
    public const LIST = 'packing_types';

    protected $table = 'packing_types';
}
