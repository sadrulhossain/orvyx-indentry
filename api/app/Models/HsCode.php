<?php

namespace App\Models;

/** Master data list "hs_codes" (config/master_data.php). */
class HsCode extends MasterModel
{
    public const LIST = 'hs_codes';

    protected $table = 'hs_codes';
}
