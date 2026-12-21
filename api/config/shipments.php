<?php

/*
| Shipments against orders.
*/

return [

    'modes' => ['sea' => 'Sea', 'air' => 'Air', 'road' => 'Road', 'courier' => 'Courier'],

    'statuses' => ['planned', 'booked', 'shipped', 'arrived', 'delivered', 'cancelled'],

    // status => the statuses it may move to by the status action (cancelling has its own action).
    'moves' => ['planned' => ['booked'], 'booked' => ['shipped'], 'shipped' => ['arrived'], 'arrived' => ['delivered']],

    // Statuses in which the goods have left: their quantities count as shipped on the order.
    'sailed' => ['shipped', 'arrived', 'delivered'],

    // Statuses that still hold quantity against the order (everything but cancelled).
    'live' => ['planned', 'booked', 'shipped', 'arrived', 'delivered'],

    // Papers a new shipment starts with: kind => [label, required].
    'documents' => [
        'commercial_invoice' => ['Commercial invoice', true],
        'packing_list' => ['Packing list', true],
        'bill_of_lading' => ['Bill of lading or air waybill', true],
        'certificate_of_origin' => ['Certificate of origin', false],
        'insurance' => ['Insurance certificate', false],
        'inspection_certificate' => ['Inspection certificate', false],
        'other' => ['Other', false],
    ],

];
