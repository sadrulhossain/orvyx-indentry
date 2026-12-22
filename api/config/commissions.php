<?php

/*
| Commission on shipped goods, and its billing.
*/

return [

    'statuses' => ['accrued', 'cancelled'],

    // Commission invoice statuses. Paid, part paid and unpaid are worked out from the receipts.
    'invoice_statuses' => ['draft', 'issued', 'cancelled'],

    // Days after the invoice date that payment is due, unless set.
    'due_days' => 30,

    'methods' => ['bank_transfer' => 'Bank transfer', 'cheque' => 'Cheque', 'cash' => 'Cash', 'other' => 'Other'],

];
