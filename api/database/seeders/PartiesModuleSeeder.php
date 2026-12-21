<?php

namespace Database\Seeders;

use App\Models\Buyer;
use App\Models\BuyerAssignment;
use App\Models\Country;
use App\Models\Principal;
use App\Models\SalesPerson;
use App\Support\MasterData;

/**
 * Sample parties: dummy buyers, principals and sales persons (no real names). Keyed on the code (firstOrCreate), so
 * re-seeding never overwrites an edit or adds a duplicate. Needs the master data seeder first (countries, categories).
 */
class PartiesModuleSeeder extends ModuleSeeder
{
    public function run(): void
    {
        parent::run();

        (new MasterDataModuleSeeder)->run();

        $sales = collect([['S01', 'Sample Salesperson One'], ['S02', 'Sample Salesperson Two']])
            ->map(fn (array $row) => SalesPerson::query()->firstOrCreate(['code' => $row[0]], ['name' => $row[1], 'phone' => '+880 1700 000 00'.substr($row[0], 1), 'email' => strtolower($row[0]).'@example.test']));

        $category = fn (string $code) => MasterData::model('buyer_categories')::query()->where('code', $code)->value('id');
        $country = fn (string $code) => Country::query()->where('code', $code)->value('id');

        $buyers = [
            ['B001', 'Sample Spinning Mills Ltd', 'SPINNING', 'BD', 'Plot 1, Sample Industrial Area, Gazipur'],
            ['B002', 'Demo Weaving Factory', 'WEAVING', 'BD', 'Plot 2, Demo Road, Narayanganj'],
            ['B003', 'Example Dyeing & Finishing Co', 'DYEING', 'BD', 'Plot 3, Example Zone, Savar'],
            ['B004', 'Sample Chemical Traders', 'TRADER', 'BD', 'Shop 4, Sample Market, Dhaka'],
        ];

        foreach ($buyers as $i => [$code, $name, $cat, $iso, $address]) {
            $buyer = Buyer::query()->firstOrCreate(['code' => $code], ['name' => $name, 'buyer_category_id' => $category($cat), 'country_id' => $country($iso), 'address' => $address, 'status' => 'active']);

            if ($buyer->wasRecentlyCreated) {
                $buyer->factories()->create(['name' => "{$name} - Unit 1", 'address' => $address, 'contact_name' => 'Sample Manager', 'contact_phone' => '+880 1800 000 00'.($i + 1)]);
                $buyer->contacts()->create(['name' => 'Sample Purchase Manager', 'designation' => 'Purchase manager', 'phone' => '+880 1900 000 00'.($i + 1), 'email' => strtolower($code).'@example.test', 'is_primary' => true]);
                BuyerAssignment::query()->create(['buyer_id' => $buyer->id, 'sales_person_id' => $sales[$i % 2]->id, 'assigned_on' => now()->startOfMonth()->toDateString()]);
            }
        }

        $principals = [
            ['P001', 'Sample Spinning Machinery Co', 'CN', 5, 'standard'],
            ['P002', 'Demo Weaving Machines GmbH', 'DE', 4, 'detailed'],
            ['P003', 'Example Dyes & Chemicals Ltd', 'IN', 4, 'compact'],
        ];

        foreach ($principals as $i => [$code, $name, $iso, $rating, $format]) {
            $principal = Principal::query()->firstOrCreate(['code' => $code], [
                'name' => $name, 'country_id' => $country($iso), 'rating' => $rating, 'status' => 'active', 'pi_required' => true, 'default_pi_format' => $format,
                'address' => 'Sample address, '.$iso, 'bb_permission_number' => 'BB/SAMPLE/'.(100 + $i), 'bb_permission_expires_on' => now()->addDays([20, 200, 400][$i])->toDateString(),
            ]);

            if ($principal->wasRecentlyCreated) {
                $principal->contacts()->create(['name' => 'Sample Export Manager', 'designation' => 'Export manager', 'phone' => '+00 000 000 000'.$i, 'email' => strtolower($code).'@example.test', 'is_primary' => true]);
            }
        }
    }

    protected function menus(): array
    {
        return [
            ['title' => 'Parties', 'sort' => 20, 'children' => [
                ['title' => 'Buyers', 'permission' => 'buyers.view', 'path' => '/buyers', 'icon' => 'list', 'sort' => 10],
                ['title' => 'Principals', 'permission' => 'principals.view', 'path' => '/principals', 'icon' => 'list', 'sort' => 20],
                ['title' => 'Sales persons', 'permission' => 'sales_persons.view', 'path' => '/sales-persons', 'icon' => 'list', 'sort' => 30],
            ]],
        ];
    }
}
