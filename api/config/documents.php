<?php

/*
| Document types that carry a number: key => label. FI1 seeds one number series per type
| (NumberSeriesModuleSeeder); later phases issue numbers with App\Services\NumberSeriesService.
| Prefix, year reset, padding and the next number are settings of the series, not code.
*/

return [

    'types' => [
        'lead' => ['label' => 'Lead', 'prefix' => 'LD-'],
        'inspection' => ['label' => 'Inspection', 'prefix' => 'INS-'],
        'quotation' => ['label' => 'Quotation', 'prefix' => 'QT-'],
        'proforma_invoice' => ['label' => 'Proforma invoice', 'prefix' => 'PI-'],
        'purchase_order' => ['label' => 'Purchase order', 'prefix' => 'PO-'],
        'order' => ['label' => 'Order', 'prefix' => 'ORD-'],
        'shipment' => ['label' => 'Shipment', 'prefix' => 'SH-'],
        'commission_invoice' => ['label' => 'Commission invoice', 'prefix' => 'CI-'],
        'debit_note' => ['label' => 'Debit note', 'prefix' => 'DN-'],
        'money_receipt' => ['label' => 'Money receipt', 'prefix' => 'MR-'],
        'payment_voucher' => ['label' => 'Payment voucher', 'prefix' => 'PV-'],
    ],

];
