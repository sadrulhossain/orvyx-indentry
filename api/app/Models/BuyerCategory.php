<?php

namespace App\Models;

/** Master data list "buyer_categories" (config/master_data.php). */
class BuyerCategory extends MasterModel
{
    public const LIST = 'buyer_categories';

    protected $table = 'buyer_categories';
}
