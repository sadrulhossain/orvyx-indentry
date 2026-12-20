<?php

namespace App\Models;

/** Master data list "payment_terms" (config/master_data.php). */
class PaymentTerm extends MasterModel
{
    public const LIST = 'payment_terms';

    protected $table = 'payment_terms';
}
