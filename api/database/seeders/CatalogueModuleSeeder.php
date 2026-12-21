<?php

namespace Database\Seeders;

use App\Models\Currency;
use App\Models\Item;
use App\Models\ItemTemplate;
use App\Models\PriceList;
use App\Models\Principal;
use App\Support\MasterData;

/**
 * Sample catalogue: dummy item templates, items and one price list (no real products or prices). Keyed on the code
 * (firstOrCreate), so re-seeding never overwrites an edit or adds a duplicate. Needs master data and parties first.
 */
class CatalogueModuleSeeder extends ModuleSeeder
{
    public function run(): void
    {
        parent::run();

        (new PartiesModuleSeeder)->run();

        $id = fn (string $list, string $code) => MasterData::model($list)::query()->where('code', $code)->value('id');

        $templates = [
            ['T-MACH', 'Spinning machine', 'MACH-SPIN', 'pc', [
                ['spindles', 'Number of spindles', 'number', null, null, true],
                ['drive', 'Drive type', 'select', null, ['Belt', 'Direct', 'Servo'], false],
                ['power_kw', 'Power (kW)', 'number', null, null, false],
                ['auto_doffing', 'Automatic doffing', 'bool', null, null, false],
            ]],
            ['T-SPARE', 'Machinery spare part', 'SPARE-SPIN', 'pc', [
                ['material', 'Material', 'text', null, null, false],
                ['fits_model', 'Fits model', 'text', null, null, true],
            ]],
            ['T-CHEM', 'Textile chemical', 'CHEM-AUX', 'kg', [
                ['concentration', 'Concentration (%)', 'number', null, null, true],
                ['form', 'Form', 'select', null, ['Liquid', 'Powder', 'Paste'], false],
            ]],
        ];

        foreach ($templates as [$code, $name, $category, $unit, $fields]) {
            $template = ItemTemplate::query()->firstOrCreate(['code' => $code], [
                'name' => $name, 'item_category_id' => $id('item_categories', $category), 'default_unit_id' => $id('units', $unit), 'active' => true,
            ]);

            if ($template->wasRecentlyCreated) {
                foreach ($fields as $i => [$key, $label, $type, $unitCode, $options, $required]) {
                    $template->attributeFields()->create([
                        'key' => $key, 'label' => $label, 'type' => $type, 'unit_id' => $unitCode ? $id('units', $unitCode) : null,
                        'options' => $options, 'required' => $required, 'sort' => ($i + 1) * 10,
                    ]);
                }
            }
        }

        $principal = fn (string $code) => Principal::query()->where('code', $code)->value('id');
        $template = fn (string $code) => ItemTemplate::query()->where('code', $code)->value('id');

        $items = [
            ['I-SP-100', 'Sample ring spinning frame', 'T-MACH', 'MACH-SPIN', 'P001', 'pc', ['spindles' => 1200, 'drive' => 'Direct', 'auto_doffing' => true]],
            ['I-SP-200', 'Demo roving frame', 'T-MACH', 'MACH-SPIN', 'P001', 'pc', ['spindles' => 160, 'drive' => 'Servo']],
            ['I-SPR-001', 'Sample top roller', 'T-SPARE', 'SPARE-SPIN', 'P001', 'pc', ['fits_model' => 'SP-100', 'material' => 'Steel']],
            ['I-SPR-002', 'Demo spindle bearing', 'T-SPARE', 'SPARE-SPIN', 'P002', 'set', ['fits_model' => 'WV-300']],
            ['I-CH-001', 'Sample wetting agent', 'T-CHEM', 'CHEM-AUX', 'P003', 'kg', ['concentration' => 98, 'form' => 'Liquid']],
            ['I-CH-002', 'Demo softener', 'T-CHEM', 'CHEM-AUX', 'P003', 'kg', ['concentration' => 40, 'form' => 'Paste']],
        ];

        foreach ($items as [$code, $name, $tpl, $category, $owner, $unit, $specs]) {
            Item::query()->firstOrCreate(['code' => $code], [
                'name' => $name, 'item_template_id' => $template($tpl), 'item_category_id' => $id('item_categories', $category), 'principal_id' => $principal($owner),
                'unit_id' => $id('units', $unit), 'hs_code' => str_starts_with($code, 'I-CH') ? '3402' : '8445', 'specs' => $specs, 'active' => true,
            ]);
        }

        $list = PriceList::query()->firstOrCreate(['code' => 'PL-P003-USD'], [
            'name' => 'Sample chemicals price list (USD)', 'type' => 'purchase', 'principal_id' => $principal('P003'),
            'currency_id' => Currency::query()->where('code', 'USD')->value('id'), 'valid_from' => now()->startOfYear()->toDateString(), 'valid_to' => now()->endOfYear()->toDateString(), 'status' => 'draft',
        ]);

        if ($list->wasRecentlyCreated) {
            foreach ([['I-CH-001', 1, '2.8000', 21], ['I-CH-001', 1000, '2.5000', 21], ['I-CH-002', 1, '3.4000', 28]] as [$code, $qty, $price, $days]) {
                $item = Item::query()->where('code', $code)->first();
                $list->lines()->create(['item_id' => $item->id, 'unit_id' => $item->unit_id, 'min_qty' => $qty, 'unit_price' => $price, 'lead_time_days' => $days]);
            }

            $list->update(['status' => 'active']);
        }
    }

    protected function menus(): array
    {
        return [
            ['title' => 'Catalogue', 'sort' => 30, 'children' => [
                ['title' => 'Item templates', 'permission' => 'item_templates.view', 'path' => '/item-templates', 'icon' => 'list', 'sort' => 10],
                ['title' => 'Items', 'permission' => 'items.view', 'path' => '/items', 'icon' => 'list', 'sort' => 20],
                ['title' => 'Price lists', 'permission' => 'price_lists.view', 'path' => '/price-lists', 'icon' => 'list', 'sort' => 30],
            ]],
        ];
    }
}
