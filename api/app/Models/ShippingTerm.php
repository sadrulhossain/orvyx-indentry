<?php

namespace App\Models;

/** Master data list "shipping_terms" (config/master_data.php). */
class ShippingTerm extends MasterModel
{
    public const LIST = 'shipping_terms';

    protected $table = 'shipping_terms';
}
