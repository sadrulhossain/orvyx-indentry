<?php

/*
| Approvals and inspections.
*/

return [

    // What a rule can watch: trigger => [label, unit shown beside the threshold].
    'triggers' => [
        'discount_percent_over' => ['label' => 'Discount over (%)', 'unit' => '%'],
        'margin_percent_under' => ['label' => 'Margin under (%)', 'unit' => '%'],
        'total_over' => ['label' => 'Total over (base currency)', 'unit' => 'currency'],
    ],

    'document_types' => ['quotation' => 'Quotation'],

    'inspection_types' => ['pre_shipment' => 'Pre-shipment', 'factory_acceptance' => 'Factory acceptance', 'incoming' => 'Incoming goods', 'site' => 'Site'],

    'inspection_results' => ['passed' => 'Passed', 'failed' => 'Failed', 'conditional' => 'Passed with conditions'],

    // Planned inspections within this many days count as "upcoming".
    'upcoming_days' => 14,

];
