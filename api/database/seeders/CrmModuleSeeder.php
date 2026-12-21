<?php

namespace Database\Seeders;

use App\Models\Activity;
use App\Models\Buyer;
use App\Models\Currency;
use App\Models\Item;
use App\Models\Lead;
use App\Models\SalesPerson;
use App\Models\Unit;

/**
 * Sample CRM data: dummy leads and activities (no real names). Keyed on the lead code and the activity subject (firstOrCreate),
 * so re-seeding never overwrites an edit or adds a duplicate. Needs the catalogue (items) and parties, and the lead number series.
 */
class CrmModuleSeeder extends ModuleSeeder
{
    public function run(): void
    {
        parent::run();

        (new NumberSeriesModuleSeeder)->run();
        (new CatalogueModuleSeeder)->run();

        $person = fn (string $code) => SalesPerson::query()->where('code', $code)->value('id');
        $usd = Currency::query()->where('code', 'USD')->value('id');
        $item = fn (string $code) => Item::query()->where('code', $code)->first();

        $leads = [
            ['LD-DEMO-1', 'Sample ring frame enquiry', 'new', 'S01', 'Sample Garments Ltd', 'Sample Purchaser', 'referral', 250000, 25],
            ['LD-DEMO-2', 'Demo wetting agent trial order', 'qualified', 'S02', 'Demo Textiles Co', 'Demo Manager', 'visit', 8000, 10],
            ['LD-DEMO-3', 'Example spare parts supply', 'quoted', 'S01', null, null, 'phone', 12000, 5],
            ['LD-DEMO-4', 'Sample softener enquiry', 'lost', 'S02', 'Example Dyeing Works', 'Example Buyer', 'web', 3000, -10],
        ];

        foreach ($leads as [$code, $title, $stage, $owner, $company, $contact, $source, $value, $days]) {
            $lead = Lead::query()->firstOrCreate(['code' => $code], [
                'title' => $title, 'stage' => $stage, 'sales_person_id' => $person($owner), 'company_name' => $company, 'contact_name' => $contact, 'source' => $source,
                'phone' => $contact ? '+880 1700 000 000' : null, 'email' => $contact ? strtolower($code).'@example.test' : null,
                'expected_value' => $value, 'currency_id' => $usd, 'expected_close_on' => now()->addDays($days)->toDateString(),
                'lost_reason' => $stage === 'lost' ? 'Chose another supplier' : null,
            ]);

            if ($lead->wasRecentlyCreated && $code === 'LD-DEMO-4') {
                $lead->update(['buyer_id' => Buyer::query()->orderBy('id')->value('id')]);
            }
        }

        $first = Lead::query()->where('code', 'LD-DEMO-1')->first();

        if ($first->items()->doesntExist()) {
            $first->items()->create(['item_id' => $item('I-SP-100')->id, 'qty' => 2, 'unit_id' => $item('I-SP-100')->unit_id, 'note' => 'With automatic doffing']);
        }

        $second = Lead::query()->where('code', 'LD-DEMO-2')->first();

        if ($second->items()->doesntExist()) {
            $second->items()->create(['item_id' => $item('I-CH-001')->id, 'qty' => 500, 'unit_id' => Unit::query()->where('code', 'kg')->value('id')]);
        }

        $buyer = Buyer::query()->orderBy('id')->value('id');
        $activities = [
            ['call', 'Call the purchaser about the enquiry', $first->id, null, 'S01', now()->addDay()->setTime(10, 0), null],
            ['visit', 'Factory visit with the principal', $second->id, null, 'S02', now()->addDays(4)->setTime(11, 0), null],
            ['email', 'Send the trial price (overdue)', $second->id, null, 'S02', now()->subDays(2)->setTime(9, 0), null],
            ['meeting', 'Quarterly review with the buyer', null, $buyer, 'S01', now()->addDays(8)->setTime(14, 0), null],
            ['call', 'Thank-you call after delivery', null, $buyer, 'S01', now()->subDays(5)->setTime(15, 0), now()->subDays(5)->setTime(15, 20)],
        ];

        foreach ($activities as [$type, $subject, $leadId, $buyerId, $owner, $due, $done]) {
            $activity = Activity::query()->firstOrCreate(['subject' => $subject], [
                'type' => $type, 'lead_id' => $leadId, 'buyer_id' => $buyerId, 'sales_person_id' => $person($owner), 'due_at' => $due,
            ]);

            if ($activity->wasRecentlyCreated && $done !== null) {
                $activity->forceFill(['done_at' => $done, 'outcome' => 'Spoke to the manager; all fine.'])->save();
            }
        }
    }

    protected function menus(): array
    {
        return [
            ['title' => 'CRM', 'sort' => 25, 'children' => [
                ['title' => 'Leads', 'permission' => 'leads.view', 'path' => '/leads', 'icon' => 'list', 'sort' => 10],
                ['title' => 'Pipeline', 'permission' => 'leads.view', 'path' => '/pipeline', 'icon' => 'list', 'sort' => 20],
                ['title' => 'Activities', 'permission' => 'activities.view', 'path' => '/activities', 'icon' => 'list', 'sort' => 30],
                ['title' => 'Calendar', 'permission' => 'calendar.view', 'path' => '/calendar', 'icon' => 'list', 'sort' => 40],
            ]],
        ];
    }
}
