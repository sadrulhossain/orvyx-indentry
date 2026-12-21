<?php

namespace Database\Seeders;

use App\Models\Currency;
use App\Support\MasterData;
use Illuminate\Support\Facades\DB;

/**
 * Sample master data: dummy values designed from general trade practice, adjusted per trader afterwards.
 * Keyed on the code (firstOrCreate), so re-seeding never overwrites an edit or adds a duplicate.
 */
class MasterDataModuleSeeder extends ModuleSeeder
{
    public function run(): void
    {
        parent::run();

        DB::transaction(function (): void {
            $this->rows('units', [['pc', 'Piece'], ['set', 'Set'], ['kg', 'Kilogram'], ['tonne', 'Tonne'], ['litre', 'Litre'], ['drum', 'Drum']]);
            $this->rows('currencies', [['USD', 'US dollar', '$', 2], ['EUR', 'Euro', '€', 2], ['CNY', 'Chinese yuan', '¥', 2], ['INR', 'Indian rupee', '₹', 2], ['JPY', 'Japanese yen', '¥', 0], ['BDT', 'Bangladeshi taka', '৳', 2]], ['code', 'name', 'symbol', 'decimals']);
            $this->rows('countries', [['BD', 'Bangladesh'], ['CN', 'China'], ['IN', 'India'], ['JP', 'Japan'], ['DE', 'Germany'], ['IT', 'Italy'], ['KR', 'South Korea'], ['TR', 'Turkey'], ['CH', 'Switzerland'], ['US', 'United States']]);
            $this->rows('ports', [
                ['BDCGP', 'Chattogram', 'BD'], ['BDDAC', 'Dhaka (air)', 'BD', 'air'], ['CNSHA', 'Shanghai', 'CN'], ['CNNGB', 'Ningbo', 'CN'],
                ['INNSA', 'Nhava Sheva', 'IN'], ['JPYOK', 'Yokohama', 'JP'], ['DEHAM', 'Hamburg', 'DE'], ['ITGOA', 'Genoa', 'IT'], ['KRPUS', 'Busan', 'KR'],
            ], ['code', 'name', 'country', 'mode']);
            $this->rows('payment_terms', [
                ['TT-ADV', 'Telegraphic transfer in advance', 0], ['TT-30', 'Telegraphic transfer, 30 days', 30],
                ['LC-SIGHT', 'Letter of credit at sight', 0], ['LC-90', 'Letter of credit, 90 days usance', 90],
            ], ['code', 'name', 'days']);
            $this->rows('shipping_terms', [['EXW', 'Ex works'], ['FOB', 'Free on board'], ['CFR', 'Cost and freight'], ['CIF', 'Cost, insurance and freight'], ['CIP', 'Carriage and insurance paid to'], ['DAP', 'Delivered at place']]);
            $this->rows('buyer_categories', [['SPINNING', 'Spinning mill'], ['WEAVING', 'Weaving factory'], ['KNITTING', 'Knitting factory'], ['DYEING', 'Dyeing and finishing'], ['TRADER', 'Trader or distributor']]);
            $this->rows('packing_types', [['DRUM', 'Steel drum'], ['CARTON', 'Carton'], ['PALLET', 'Pallet'], ['BAG', 'Bag'], ['IBC', 'Intermediate bulk container'], ['WOOD', 'Wooden case']]);
            $this->rows('hazard_classes', [
                ['3', 'Flammable liquids'], ['5.1', 'Oxidizing substances'], ['6.1', 'Toxic substances'], ['8', 'Corrosive substances'], ['9', 'Miscellaneous dangerous goods'], ['NONE', 'Not dangerous'],
            ]);
            $this->rows('warranty_periods', [['6 months', 6], ['12 months', 12], ['24 months', 24]], ['name', 'months']);
            $this->rows('banks', [['SBL', 'Sample Bank Ltd', 'SMPLBDDH', 'BD'], ['DEMO', 'Demo Commercial Bank', 'DEMOBDDH', 'BD']], ['code', 'name', 'swift', 'country']);
            $this->rows('hs_codes', [
                ['8445', 'Machines for preparing textile fibres; spinning, doubling or twisting machines'],
                ['8446', 'Weaving machines (looms)'], ['8447', 'Knitting machines'], ['8448', 'Auxiliary machinery for textile machines; parts and accessories'],
                ['3204', 'Synthetic organic colouring matter (dyes)'], ['3402', 'Surface-active agents, washing and cleaning preparations'], ['3809', 'Finishing agents and dye carriers used in the textile industry'],
            ], ['code', 'description']);

            $this->categories();
            $this->rates();
        });
    }

    protected function menus(): array
    {
        return [
            ['title' => 'Setup', 'sort' => 60, 'children' => [
                ['title' => 'Master data', 'permission' => 'master_data.view', 'path' => '/master-data', 'icon' => 'list', 'sort' => 10],
                ['title' => 'Currencies', 'permission' => 'currencies.view', 'path' => '/currencies', 'icon' => 'list', 'sort' => 20],
            ]],
        ];
    }

    /**
     * Rows as positional values, matched to the list's non-reference columns in $order (default: code, name, then the rest).
     * A reference column is given as the other row's code, under the name of its relation (e.g. "country").
     *
     * @param  list<list<mixed>>  $rows
     * @param  list<string>|null  $order
     */
    private function rows(string $list, array $rows, ?array $order = null): void
    {
        $spec = MasterData::spec($list);
        $order ??= ['code', 'name'];

        foreach ($rows as $row) {
            $values = array_combine(array_slice($order, 0, count($row)), array_slice($row, 0, count($order)));
            $attributes = [];

            foreach ($values as $key => $value) {
                $column = collect($spec['columns'])->search(fn ($def, $name) => $name === $key || ($def['type'] === 'ref' && $def['ref']['as'] === $key));
                $attributes[$column] = $spec['columns'][$column]['type'] === 'ref' ? MasterData::idByCode($spec['columns'][$column]['ref']['list'], $value) : $value;
            }

            $key = isset($attributes['code']) ? ['code' => $attributes['code']] : ['name' => $attributes['name']];
            $spec['model']::query()->firstOrCreate($key, $attributes);
        }
    }

    private function categories(): void
    {
        $model = MasterData::model('item_categories');
        $make = fn (string $code, string $name, ?string $parent = null) => $model::query()->firstOrCreate(['code' => $code], ['name' => $name, 'parent_id' => $parent ? $model::query()->where('code', $parent)->value('id') : null]);

        $make('MACH', 'Textile machinery');
        $make('MACH-SPIN', 'Spinning machinery', 'MACH');
        $make('MACH-WEAV', 'Weaving machinery', 'MACH');
        $make('MACH-KNIT', 'Knitting machinery', 'MACH');
        $make('SPARE', 'Machinery spares');
        $make('SPARE-SPIN', 'Spinning spares', 'SPARE');
        $make('SPARE-WEAV', 'Weaving spares', 'SPARE');
        $make('CHEM', 'Chemicals');
        $make('CHEM-DYE', 'Dyes', 'CHEM');
        $make('CHEM-AUX', 'Textile auxiliaries', 'CHEM');
        $make('CHEM-IND', 'Industrial chemicals', 'CHEM');
    }

    private function rates(): void
    {
        $date = now()->startOfMonth()->toDateString();
        $to = Currency::query()->where('code', 'BDT')->value('id');

        foreach (['USD' => '120.00000000', 'EUR' => '130.00000000', 'CNY' => '16.50000000', 'INR' => '1.45000000', 'JPY' => '0.80000000'] as $code => $rate) {
            $from = Currency::query()->where('code', $code)->value('id');
            MasterData::model('exchange_rates')::query()->firstOrCreate(['rate_date' => $date, 'from_currency_id' => $from, 'to_currency_id' => $to], ['rate' => $rate]);
        }
    }
}
