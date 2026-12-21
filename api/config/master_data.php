<?php

use App\Models\Bank;
use App\Models\BuyerCategory;
use App\Models\Country;
use App\Models\Currency;
use App\Models\ExchangeRate;
use App\Models\HazardClass;
use App\Models\HsCode;
use App\Models\ItemCategory;
use App\Models\PackingType;
use App\Models\PaymentTerm;
use App\Models\Port;
use App\Models\ShippingTerm;
use App\Models\Unit;
use App\Models\WarrantyPeriod;

/*
|--------------------------------------------------------------------------
| Master data lists
|--------------------------------------------------------------------------
|
| One entry per list, served by the generic MasterDataController at /api/v1/master/{list}
| (list, show, create, update, delete, CSV export and import). A list is declared here and by a
| model in app/Models (extends MasterModel) and a table in the migration; there is no per-list code.
|
|   module   permission prefix and licence key: master_data.view|create|update|delete (or currencies.*)
|   columns  name => [type, required, rules, unique, ref]
|              type  string|text|int|bool|date|decimal|ref
|              ref   [list, as]: a foreign key to another list; `as` names the relation, and the CSV
|                    column is "<as>_code" (the referenced row's code)
|   search   columns matched by ?search=
|   used_by  [list, column]: rows that stop a delete while they point at this one
|   import_key  when set, an import row with an existing key updates that row instead of failing
|
*/

$code = fn (int $max) => ['type' => 'string', 'required' => true, 'unique' => true, 'rules' => ['string', "max:$max", 'regex:/^[A-Za-z0-9._\-\/ ]+$/']];
$name = fn (int $max = 120) => ['type' => 'string', 'required' => true, 'rules' => ['string', "max:$max"]];
$active = ['type' => 'bool', 'required' => false, 'rules' => ['boolean']];

return [

    'lists' => [
        'item_categories' => [
            'label' => 'Item categories', 'module' => 'master_data', 'model' => ItemCategory::class, 'search' => ['code', 'name'],
            'columns' => [
                'code' => $code(30), 'name' => $name(),
                'parent_id' => ['type' => 'ref', 'required' => false, 'ref' => ['list' => 'item_categories', 'as' => 'parent']],
                'active' => $active,
            ],
            'used_by' => [['item_categories', 'parent_id'], ['items', 'item_category_id'], ['item_templates', 'item_category_id']],
        ],
        'buyer_categories' => [
            'label' => 'Buyer categories', 'module' => 'master_data', 'model' => BuyerCategory::class, 'search' => ['code', 'name'],
            'columns' => ['code' => $code(30), 'name' => $name(), 'active' => $active],
            'used_by' => [['buyers', 'buyer_category_id']],
        ],
        'packing_types' => [
            'label' => 'Packing types', 'module' => 'master_data', 'model' => PackingType::class, 'search' => ['code', 'name'],
            'columns' => ['code' => $code(30), 'name' => $name(), 'active' => $active],
            'used_by' => [['items', 'packing_type_id']],
        ],
        'hazard_classes' => [
            'label' => 'Hazard classes', 'module' => 'master_data', 'model' => HazardClass::class, 'search' => ['code', 'name'],
            'columns' => ['code' => $code(30), 'name' => $name(), 'description' => ['type' => 'text', 'required' => false, 'rules' => ['string', 'max:500']], 'active' => $active],
            'used_by' => [['items', 'hazard_class_id'], ['item_templates', 'default_hazard_class_id']],
        ],
        'warranty_periods' => [
            'label' => 'Warranty periods', 'module' => 'master_data', 'model' => WarrantyPeriod::class, 'search' => ['name'],
            'columns' => [
                'name' => ['type' => 'string', 'required' => true, 'unique' => true, 'rules' => ['string', 'max:120']],
                'months' => ['type' => 'int', 'required' => true, 'rules' => ['integer', 'between:0,120']],
                'active' => $active,
            ],
            'used_by' => [['items', 'warranty_period_id']],
        ],
        'units' => [
            'label' => 'Units', 'module' => 'master_data', 'model' => Unit::class, 'search' => ['code', 'name'],
            'columns' => ['code' => $code(20), 'name' => $name(60), 'active' => $active],
            'used_by' => [['items', 'unit_id'], ['item_templates', 'default_unit_id']],
        ],
        'currencies' => [
            'label' => 'Currencies', 'module' => 'currencies', 'model' => Currency::class, 'search' => ['code', 'name'],
            'columns' => [
                'code' => ['type' => 'string', 'required' => true, 'unique' => true, 'rules' => ['string', 'size:3', 'regex:/^[A-Z]{3}$/']],
                'name' => $name(60),
                'symbol' => ['type' => 'string', 'required' => false, 'rules' => ['string', 'max:10']],
                'decimals' => ['type' => 'int', 'required' => false, 'rules' => ['integer', 'between:0,4']],
                'active' => $active,
            ],
            'used_by' => [['exchange_rates', 'from_currency_id'], ['exchange_rates', 'to_currency_id'], ['price_lists', 'currency_id'], ['leads', 'currency_id'], ['quotations', 'currency_id'], ['orders', 'currency_id'], ['proforma_invoices', 'currency_id'], ['purchase_orders', 'currency_id'], ['letters_of_credit', 'currency_id']],
        ],
        'exchange_rates' => [
            'label' => 'Exchange rates', 'module' => 'currencies', 'model' => ExchangeRate::class, 'search' => [],
            'import_key' => ['rate_date', 'from_currency_id', 'to_currency_id'],
            'columns' => [
                'rate_date' => ['type' => 'date', 'required' => true, 'rules' => ['date_format:Y-m-d']],
                'from_currency_id' => ['type' => 'ref', 'required' => true, 'ref' => ['list' => 'currencies', 'as' => 'from_currency']],
                'to_currency_id' => ['type' => 'ref', 'required' => true, 'ref' => ['list' => 'currencies', 'as' => 'to_currency'], 'rules' => ['different:from_currency_id']],
                'rate' => ['type' => 'decimal', 'required' => true, 'rules' => ['numeric', 'gt:0', 'lt:1000000000000']],
            ],
        ],
        'countries' => [
            'label' => 'Countries', 'module' => 'master_data', 'model' => Country::class, 'search' => ['code', 'name'],
            'columns' => [
                'code' => ['type' => 'string', 'required' => true, 'unique' => true, 'rules' => ['string', 'size:2', 'regex:/^[A-Z]{2}$/']],
                'name' => $name(100), 'active' => $active,
            ],
            'used_by' => [['ports', 'country_id'], ['banks', 'country_id'], ['buyers', 'country_id'], ['principals', 'country_id']],
        ],
        'ports' => [
            'label' => 'Ports', 'module' => 'master_data', 'model' => Port::class, 'search' => ['code', 'name'],
            'columns' => [
                'code' => $code(10), 'name' => $name(),
                'country_id' => ['type' => 'ref', 'required' => true, 'ref' => ['list' => 'countries', 'as' => 'country']],
                'mode' => ['type' => 'string', 'required' => false, 'rules' => ['in:sea,air,land']],
                'active' => $active,
            ],
            'used_by' => [['quotations', 'port_id'], ['orders', 'port_id'], ['shipments', 'port_of_loading_id'], ['shipments', 'port_of_discharge_id']],
        ],
        'payment_terms' => [
            'label' => 'Payment terms', 'module' => 'master_data', 'model' => PaymentTerm::class, 'search' => ['code', 'name'],
            'columns' => [
                'code' => $code(30), 'name' => $name(),
                'days' => ['type' => 'int', 'required' => false, 'rules' => ['integer', 'between:0,730']],
                'description' => ['type' => 'text', 'required' => false, 'rules' => ['string', 'max:500']],
                'active' => $active,
            ],
            'used_by' => [['quotations', 'payment_term_id'], ['orders', 'payment_term_id'], ['proforma_invoices', 'payment_term_id'], ['purchase_orders', 'payment_term_id']],
        ],
        'shipping_terms' => [
            'label' => 'Shipping terms', 'module' => 'master_data', 'model' => ShippingTerm::class, 'search' => ['code', 'name'],
            'columns' => [
                'code' => $code(10), 'name' => $name(),
                'description' => ['type' => 'text', 'required' => false, 'rules' => ['string', 'max:500']],
                'active' => $active,
            ],
            'used_by' => [['quotations', 'shipping_term_id'], ['orders', 'shipping_term_id'], ['purchase_orders', 'shipping_term_id']],
        ],
        'banks' => [
            'label' => 'Banks', 'module' => 'master_data', 'model' => Bank::class, 'search' => ['code', 'name', 'swift'],
            'columns' => [
                'code' => $code(30), 'name' => $name(),
                'swift' => ['type' => 'string', 'required' => false, 'rules' => ['string', 'max:20', 'regex:/^[A-Za-z0-9]+$/']],
                'country_id' => ['type' => 'ref', 'required' => false, 'ref' => ['list' => 'countries', 'as' => 'country']],
                'active' => $active,
            ],
        ],
        'hs_codes' => [
            'label' => 'HS codes', 'module' => 'master_data', 'model' => HsCode::class, 'search' => ['code', 'description'],
            'columns' => [
                'code' => ['type' => 'string', 'required' => true, 'unique' => true, 'rules' => ['string', 'max:15', 'regex:/^[0-9][0-9.]{3,14}$/']],
                'description' => ['type' => 'string', 'required' => true, 'rules' => ['string', 'max:255']],
                'active' => $active,
            ],
        ],
    ],

];
