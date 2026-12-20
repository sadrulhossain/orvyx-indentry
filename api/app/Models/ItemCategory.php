<?php

namespace App\Models;

/** Master data list "item_categories" (config/master_data.php). */
class ItemCategory extends MasterModel
{
    public const LIST = 'item_categories';

    protected $table = 'item_categories';
}
