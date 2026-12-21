<?php

/*
| Quotations.
*/

return [

    'statuses' => ['draft', 'sent', 'accepted', 'rejected', 'expired', 'cancelled'],

    // A quotation can be revised from these statuses (a new draft with the next revision number).
    'revisable' => ['sent', 'rejected', 'expired'],

    // Days a new quotation stays valid by default.
    'default_validity_days' => 30,

];
