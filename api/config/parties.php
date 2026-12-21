<?php

/*
| Buyers, principals and sales persons. Our own dummy formats, adjusted per trader.
*/

return [

    // Days before an expiry date (Bangladesh Bank permission, certificates) when a warning starts.
    'expiry_warning_days' => (int) env('PARTY_EXPIRY_WARNING_DAYS', 60),

    'buyer_statuses' => ['prospect', 'active', 'inactive'],

    'principal_statuses' => ['active', 'inactive'],

    // Default layouts of a proforma invoice, chosen per principal (FI8 draws them).
    'pi_formats' => ['standard' => 'Standard', 'compact' => 'Compact', 'detailed' => 'Detailed, with item specifications'],

];
