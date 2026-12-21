<?php

/*
| Orders, proforma invoices, purchase orders and letters of credit.
*/

return [

    'statuses' => ['draft', 'confirmed', 'in_progress', 'completed', 'cancelled'],

    // Orders in these states can still be edited. Editing a confirmed order refreshes its draft proforma invoice and cancels an issued one.
    'editable' => ['draft', 'confirmed'],

    // A payment term whose code starts with this is paid by letter of credit: the order cannot be confirmed until an accepted LC exists.
    'lc_payment_prefix' => 'LC',

    'lc_statuses' => ['received', 'accepted', 'amendment_requested', 'amended', 'expired', 'closed'],

    // LC statuses that count as "the buyer's bank has opened a usable credit".
    'lc_usable' => ['accepted', 'amended'],

    // LC status => the statuses it may move to by hand (expiry is set by the daily command).
    'lc_moves' => [
        'received' => ['accepted', 'amendment_requested', 'closed'],
        'amendment_requested' => ['accepted', 'closed'],
        'accepted' => ['amendment_requested', 'closed'],
        'amended' => ['accepted', 'amendment_requested', 'closed'],
        'expired' => ['closed'],
        'closed' => [],
    ],

    'pi_validity_days' => 30,

];
