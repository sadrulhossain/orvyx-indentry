<?php

use App\Models\Commission;
use App\Models\CommissionInvoice;
use App\Models\Currency;
use App\Models\Menu;
use App\Models\Order;
use App\Models\Principal;
use App\Models\SalesPerson;
use App\Models\Shipment;
use Database\Seeders\ReportsModuleSeeder;

const RP_ALL = ['dashboard.view', 'reports.view', 'commission_statement.view', 'orders.view', 'leads.view', 'quotations.view', 'shipments.view', 'commission_invoices.view'];

beforeEach(function () {
    $this->seed(ReportsModuleSeeder::class);
    Commission::query()->delete();
});

function rpCommission(string $amount, string $share, ?int $invoiceId = null): Commission
{
    $base = Shipment::query()->firstOrFail();
    $shipment = new Shipment;
    $shipment->forceFill(['code' => 'RP-'.uniqid(), 'order_id' => $base->order_id, 'status' => 'shipped'])->save();
    $line = $shipment->lines()->create(['order_line_id' => $base->lines()->value('order_line_id'), 'qty' => 1]);

    return Commission::query()->create([
        'shipment_id' => $shipment->id, 'shipment_line_id' => $line->id, 'order_id' => $shipment->order_id, 'principal_id' => Principal::query()->value('id'),
        'sales_person_id' => SalesPerson::query()->value('id'), 'rule_name' => 'Test', 'currency_id' => Currency::where('code', 'USD')->value('id'), 'base_amount' => '1000.00',
        'rate_percent' => 5, 'amount' => $amount, 'sales_share_percent' => 30, 'sales_amount' => $share, 'accrued_on' => today()->toDateString(), 'status' => 'accrued',
        'commission_invoice_id' => $invoiceId,
    ]);
}

function rpInvoice(string $total, string $paid, string $due, string $status = 'issued'): CommissionInvoice
{
    return CommissionInvoice::query()->create([
        'code' => 'CI-RP-'.uniqid(), 'principal_id' => Principal::query()->value('id'), 'currency_id' => Currency::where('code', 'USD')->value('id'), 'invoice_date' => today()->subDays(90)->toDateString(),
        'due_date' => $due, 'total' => $total, 'paid_amount' => $paid, 'status' => $status,
    ]);
}

it('refuses anonymous and permission-less callers', function () {
    foreach (['sales', 'commission', 'receivables'] as $report) {
        $this->getJson("/api/v1/reports/{$report}")->assertUnauthorized();
    }

    actingAsRole('rp-none', ['dashboard.view']);
    foreach (['sales', 'commission', 'receivables'] as $report) {
        $this->getJson("/api/v1/reports/{$report}")->assertForbidden();
    }

    actingAsRole('rp-no-orders', ['reports.view']);
    $this->getJson('/api/v1/reports/sales')->assertForbidden();
    $this->getJson('/api/v1/reports/commission')->assertForbidden();
});

it('reports sales by month, buyer, sales person and principal, from confirmed orders on', function () {
    actingAsRole('rp-all', RP_ALL);
    $orders = Order::query()->whereIn('status', ['confirmed', 'in_progress', 'completed'])->get();
    expect($orders)->not->toBeEmpty();

    $byMonth = $this->getJson('/api/v1/reports/sales?from=2000-01-01&to=2100-01-01')->assertOk()->assertJsonPath('meta.by', 'month')->json('data');
    expect(array_sum(array_column($byMonth, 'orders')))->toBe($orders->count());

    foreach (['buyer', 'sales_person', 'principal'] as $by) {
        $rows = $this->getJson("/api/v1/reports/sales?by={$by}&from=2000-01-01&to=2100-01-01")->assertOk()->json('data');
        expect(array_sum(array_column($rows, 'orders')))->toBe($orders->count());
    }

    $this->getJson('/api/v1/reports/sales?from=2000-01-01&to=2000-12-31')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/reports/sales?by=colour')->assertUnprocessable();
    $this->getJson('/api/v1/reports/sales?from=2026-05-01&to=2026-04-01')->assertUnprocessable();
});

it('downloads the sales report as csv', function () {
    actingAsRole('rp-all', RP_ALL);
    $csv = $this->get('/api/v1/reports/sales?format=csv&from=2000-01-01&to=2100-01-01', ['Accept' => 'text/csv'])->assertOk();

    expect($csv->streamedContent())->toContain('by,currency,orders,total');
});

it('states commission by principal and sales person, counting only what is billed and paid', function () {
    actingAsRole('rp-all', RP_ALL);
    rpCommission('100.00', '30.00');
    $paid = rpInvoice('200.00', '200.00', today()->toDateString());
    rpCommission('200.00', '60.00', $paid->id);
    $open = rpInvoice('50.00', '10.00', today()->toDateString());
    rpCommission('50.00', '15.00', $open->id);

    $row = $this->getJson('/api/v1/reports/commission')->assertOk()->json('data.0');
    expect($row['currency'])->toBe('USD')->and($row['accrued'])->toBe('350.00')->and($row['invoiced'])->toBe('250.00')->and($row['paid_invoices'])->toBe('200.00')
        ->and($row['sales_share'])->toBe('105.00')->and($row['sales_earned'])->toBe('60.00');

    $person = $this->getJson('/api/v1/reports/commission?by=sales_person')->assertOk()->assertJsonPath('meta.by', 'sales_person')->json('data.0');
    expect($person['label'])->toBe(SalesPerson::query()->value('name'))->and($person['accrued'])->toBe('350.00');

    Commission::query()->where('amount', '100.00')->update(['status' => 'cancelled']);
    $this->getJson('/api/v1/reports/commission')->assertJsonPath('data.0.accrued', '250.00');
    $this->getJson('/api/v1/reports/commission?from=2000-01-01&to=2000-12-31')->assertOk()->assertJsonCount(0, 'data');
});

it('ages the commission receivable by days past due', function () {
    actingAsRole('rp-all', RP_ALL);
    rpInvoice('100.00', '0.00', today()->addDays(5)->toDateString());
    rpInvoice('200.00', '50.00', today()->subDays(10)->toDateString());
    rpInvoice('300.00', '0.00', today()->subDays(45)->toDateString());
    rpInvoice('400.00', '0.00', today()->subDays(90)->toDateString());
    rpInvoice('999.00', '999.00', today()->subDays(90)->toDateString());
    rpInvoice('888.00', '0.00', today()->subDays(90)->toDateString(), 'cancelled');

    $row = $this->getJson('/api/v1/reports/receivables')->assertOk()->json('data.0');
    expect($row['not_due'])->toBe('100.00')->and($row['d1_30'])->toBe('150.00')->and($row['d31_60'])->toBe('300.00')->and($row['d61_plus'])->toBe('400.00')->and($row['total'])->toBe('950.00');
});

it('gives the dashboard business counts and series only to those who may see them', function () {
    actingAsRole('rp-all', RP_ALL);
    rpInvoice('100.00', '0.00', today()->toDateString());

    $res = $this->getJson('/api/v1/dashboard')->assertOk();
    foreach (['leads_open', 'quotations_open', 'orders_open', 'shipments_in_transit', 'shipments_overdue', 'invoices_unpaid'] as $key) {
        $res->assertJsonStructure(['data' => [$key]]);
    }

    expect($res->json('data.invoices_unpaid'))->toBe(1)->and($res->json('series.orders_by_month'))->toHaveCount(6)
        ->and($res->json('series.receivable'))->toBe([['currency' => 'USD', 'amount' => '100.00']]);

    actingAsRole('rp-plain', ['dashboard.view']);
    $plain = $this->getJson('/api/v1/dashboard')->assertOk();
    expect(array_keys($plain->json('data')))->not->toContain('orders_open', 'invoices_unpaid');
    $plain->assertJsonMissingPath('series.orders_by_month')->assertJsonMissingPath('series.receivable');
});

it('hides the reports behind their licence modules and seeds the menu once', function () {
    actingAsRole('rp-all', RP_ALL);
    config(['licence.disabled' => ['commission_statement']]);
    $this->getJson('/api/v1/reports/receivables')->assertNotFound();
    $this->getJson('/api/v1/reports/sales')->assertOk();

    config(['licence.disabled' => ['reports']]);
    $this->getJson('/api/v1/reports/sales')->assertNotFound();

    $this->seed(ReportsModuleSeeder::class);
    expect(Menu::query()->where('path', 'like', '/reports/%')->count())->toBe(3);
});
