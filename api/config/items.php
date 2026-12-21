<?php

/*
| Item templates, items and price lists.
*/

return [

    // Types of a spec field on an item template.
    'attribute_types' => ['text' => 'Text', 'number' => 'Number', 'select' => 'One of a list', 'bool' => 'Yes or no'],

    'price_list_types' => ['purchase' => 'Purchase (from a principal)', 'sales' => 'Sales (to buyers)'],

    'price_list_statuses' => ['draft', 'active', 'archived'],

];
