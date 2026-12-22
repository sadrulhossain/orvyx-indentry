<?php

use App\Models\Commission;
use App\Models\CommissionInvoice;
use App\Models\Currency;
use App\Models\Menu;
use App\Models\Principal;
use App\Models\SalesPerson;
use App\Models\Shipment;
use Database\Seeders\CommissionBillingModuleSeeder;

const CB_ALL = [
    'commission_invoices.view', 'commission_invoices.create', 'commission_invoices.update', 'commission_invoices.delete', 'commission_invoices.issue',
    'money_receipts.view', 'money_receipts.create', 'money_receipts.void', 'payment_vouchers.view', 'payment_vouchers.create', 'payment_vouchers.void',
    'ledgers.view', 'commissions.view', 'shipments.view', 'shipments.update',
];

beforeEach(function () {
    $this->seed(CommissionBillingModuleSeeder::class);
    // The seeder's demo accrual is not what these tests count.
    Commission::query()->delete();
});

function cbUsd(): int
{
    return Currency::where('code', 'USD')->value('id');
}

/** Accrued commission of the sample principal, in USD, on a line of the sample shipment (the sales person's share is part of the amount). */
function cbCommission(string $amount, string $share = '0.00', ?int $principalId = null): Commission
{
    $base = Shipment::query()->firstOrFail();
    $shipment = new Shipment;
    $shipment->forceFill(['code' => 'CB-'.uniqid(), 'order_id' => $base->order_id, 'status' => 'shipped'])->save();
    $line = $shipment->lines()->create(['order_line_id' => $base->lines()->value('order_line_id'), 'qty' => 1]);

    return Commission::query()->create([
        'shipment_id' => $shipment->id, 'shipment_line_id' => $line->id, 'order_id' => $shipment->order_id, 'principal_id' => $principalId ?? Principal::query()->value('id'),
        'sales_person_id' => SalesPerson::query()->value('id'), 'rule_name' => 'Test', 'currency_id' => cbUsd(), 'base_amount' => '1000.00', 'rate_percent' => 5, 'amount' => $amount,
        'sales_share_percent' => 30, 'sales_amount' => $share, 'accrued_on' => today()->toDateString(), 'status' => 'accrued',
    ]);
}

/** A draft invoice of the sample principal through the API. */
function cbInvoice(object $test, array $over = []): array
{
    return $test->postJson('/api/v1/commission-invoices', $over + ['principal_id' => Principal::query()->value('id'), 'currency_id' => cbUsd()])->assertCreated()->json('data');
}

function cbIssued(object $test): array
{
    $invoice = cbInvoice($test);

    return $test->postJson("/api/v1/commission-invoices/{$invoice['id']}/issue")->assertOk()->json('data');
}

function cbReceipt(object $test, array $invoice, string $amount)
{
    return $test->postJson("/api/v1/commission-invoices/{$invoice['id']}/receipts", ['amount' => $amount]);
}

it('refuses anonymous and permission-less callers', function () {
    foreach (['commission-invoices', 'money-receipts', 'payment-vouchers'] as $path) {
        $this->getJson("/api/v1/{$path}")->assertUnauthorized();
    }

    actingAsRole('cb-none', ['commissions.view']);
    $this->getJson('/api/v1/commission-invoices')->assertForbidden();
    $this->postJson('/api/v1/commission-invoices', ['principal_id' => 1, 'currency_id' => 1])->assertForbidden();
    $this->getJson('/api/v1/money-receipts')->assertForbidden();
    $this->getJson('/api/v1/payment-vouchers')->assertForbidden();
    $this->postJson('/api/v1/payment-vouchers', [])->assertForbidden();
    $this->getJson('/api/v1/ledgers/principals/'.Principal::query()->value('id'))->assertForbidden();
});

it('bills all open commission of a principal and currency, once', function () {
    actingAsRole('cb-all', CB_ALL);
    cbCommission('100.00');
    cbCommission('50.50');

    $invoice = cbInvoice($this);
    expect($invoice['total'])->toBe('150.50')->and($invoice['status'])->toBe('draft')->and($invoice['lines'])->toHaveCount(2)->and($invoice['code'])->toStartWith('CI-');
    expect(Commission::query()->whereNull('commission_invoice_id')->count())->toBe(0);

    $this->postJson('/api/v1/commission-invoices', ['principal_id' => Principal::query()->value('id'), 'currency_id' => cbUsd()])
        ->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['commission_ids']]]);
});

it('bills only the chosen commission and refuses ones that are not open', function () {
    actingAsRole('cb-all', CB_ALL);
    $a = cbCommission('100.00');
    $b = cbCommission('40.00');

    $invoice = cbInvoice($this, ['commission_ids' => [$a->id]]);
    expect($invoice['total'])->toBe('100.00');
    $this->postJson('/api/v1/commission-invoices', ['principal_id' => $a->principal_id, 'currency_id' => cbUsd(), 'commission_ids' => [$a->id, $b->id]])->assertUnprocessable();
    expect(cbInvoice($this, ['commission_ids' => [$b->id]])['total'])->toBe('40.00');
});

it('edits and deletes a draft, which frees its commission', function () {
    actingAsRole('cb-all', CB_ALL);
    cbCommission('100.00');
    $invoice = cbInvoice($this);

    $this->patchJson("/api/v1/commission-invoices/{$invoice['id']}", ['notes' => 'Q4', 'due_date' => today()->addDays(10)->toDateString()])->assertOk()->assertJsonPath('data.notes', 'Q4');
    $this->patchJson("/api/v1/commission-invoices/{$invoice['id']}", ['principal_id' => 1])->assertUnprocessable();
    $this->deleteJson("/api/v1/commission-invoices/{$invoice['id']}")->assertNoContent();
    expect(Commission::query()->whereNull('commission_invoice_id')->count())->toBe(1);
});

it('fixes an issued invoice with its bank and can cancel it while nothing is received', function () {
    actingAsRole('cb-all', CB_ALL);
    cbCommission('100.00');
    $invoice = cbIssued($this);

    expect($invoice['status'])->toBe('issued')->and($invoice['payment_status'])->toBe('unpaid');
    $this->patchJson("/api/v1/commission-invoices/{$invoice['id']}", ['notes' => 'x'])->assertUnprocessable();
    $this->deleteJson("/api/v1/commission-invoices/{$invoice['id']}")->assertUnprocessable();
    $this->postJson("/api/v1/commission-invoices/{$invoice['id']}/issue")->assertUnprocessable();
    $this->getJson("/api/v1/commission-invoices/{$invoice['id']}/document")->assertOk()->assertJsonPath('data.doc.title', 'Commission invoice')->assertJsonPath('data.lines.0.line_total', '100.00');

    $this->postJson("/api/v1/commission-invoices/{$invoice['id']}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
    expect(Commission::query()->whereNull('commission_invoice_id')->count())->toBe(1);
});

it('records receipts up to the outstanding amount and voids them', function () {
    actingAsRole('cb-all', CB_ALL);
    cbCommission('100.00');
    $draft = cbInvoice($this);
    cbReceipt($this, $draft, '10')->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['status']]]);
    $this->postJson("/api/v1/commission-invoices/{$draft['id']}/issue")->assertOk();

    cbReceipt($this, $draft, '0')->assertUnprocessable();
    cbReceipt($this, $draft, '100.01')->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['amount']]]);

    $first = cbReceipt($this, $draft, '40')->assertCreated()->assertJsonPath('data.code', fn ($c) => str_starts_with($c, 'MR-'))->json('data');
    $this->getJson("/api/v1/commission-invoices/{$draft['id']}")->assertJsonPath('data.payment_status', 'partial')->assertJsonPath('data.outstanding', '60.00');
    cbReceipt($this, $draft, '60')->assertCreated();
    $this->getJson("/api/v1/commission-invoices/{$draft['id']}")->assertJsonPath('data.payment_status', 'paid');
    $this->postJson("/api/v1/commission-invoices/{$draft['id']}/cancel")->assertUnprocessable();

    $this->postJson("/api/v1/money-receipts/{$first['id']}/void")->assertOk()->assertJsonPath('data.status', 'void');
    $this->postJson("/api/v1/money-receipts/{$first['id']}/void")->assertUnprocessable();
    $this->getJson("/api/v1/commission-invoices/{$draft['id']}")->assertJsonPath('data.paid_amount', '60.00')->assertJsonPath('data.payment_status', 'partial');
    $this->getJson('/api/v1/money-receipts?status=void')->assertOk()->assertJsonCount(1, 'data');
});

it('owes the sales share only once the invoice is paid in full, and pays it out within that', function () {
    actingAsRole('cb-all', CB_ALL);
    $person = SalesPerson::query()->value('id');
    cbCommission('100.00', '30.00');
    $invoice = cbIssued($this);
    $voucher = fn (string $amount) => $this->postJson('/api/v1/payment-vouchers', ['sales_person_id' => $person, 'currency_id' => cbUsd(), 'amount' => $amount]);

    $voucher('1')->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['amount']]]);
    cbReceipt($this, $invoice, '99')->assertCreated();
    $voucher('1')->assertUnprocessable();
    cbReceipt($this, $invoice, '1')->assertCreated();

    $voucher('30.01')->assertUnprocessable();
    $made = $voucher('20')->assertCreated()->assertJsonPath('data.code', fn ($c) => str_starts_with($c, 'PV-'))->json('data');
    $voucher('10.01')->assertUnprocessable();
    $voucher('10')->assertCreated();

    $this->postJson("/api/v1/payment-vouchers/{$made['id']}/void")->assertOk()->assertJsonPath('data.status', 'void');
    $this->postJson("/api/v1/payment-vouchers/{$made['id']}/void")->assertUnprocessable();
    $voucher('20')->assertCreated();
    $this->getJson('/api/v1/payment-vouchers?status=recorded')->assertOk()->assertJsonCount(2, 'data');
});

it('builds the principal and sales person ledgers with running balances', function () {
    actingAsRole('cb-all', CB_ALL);
    $principal = Principal::query()->value('id');
    $person = SalesPerson::query()->value('id');
    cbCommission('100.00', '30.00');
    $invoice = cbIssued($this);
    cbReceipt($this, $invoice, '60')->assertCreated();

    $ledger = $this->getJson("/api/v1/ledgers/principals/{$principal}")->assertOk()->json('data');
    expect(array_column($ledger['entries'], 'kind'))->toBe(['invoice', 'receipt'])->and(array_column($ledger['entries'], 'balance'))->toBe(['100.00', '40.00'])
        ->and($ledger['balances'])->toBe([['currency' => 'USD', 'balance' => '40.00']]);

    $this->getJson("/api/v1/ledgers/sales-persons/{$person}")->assertOk()->assertJsonPath('data.entries', [])->assertJsonPath('data.balances', []);

    cbReceipt($this, $invoice, '40')->assertCreated();
    $this->postJson('/api/v1/payment-vouchers', ['sales_person_id' => $person, 'currency_id' => cbUsd(), 'amount' => '12.50'])->assertCreated();

    $sales = $this->getJson("/api/v1/ledgers/sales-persons/{$person}")->assertOk()->json('data');
    expect(array_column($sales['entries'], 'kind'))->toBe(['share', 'payout'])->and(array_column($sales['entries'], 'balance'))->toBe(['30.00', '17.50'])
        ->and($sales['balances'])->toBe([['currency' => 'USD', 'balance' => '17.50']]);
});

it('keeps a shipment with invoiced commission from being cancelled', function () {
    actingAsRole('cb-all', CB_ALL);
    $commission = cbCommission('100.00');
    $shipment = Shipment::query()->findOrFail($commission->shipment_id);
    $shipment->update(['status' => 'shipped']);
    cbInvoice($this);

    $this->postJson("/api/v1/shipments/{$shipment->id}/cancel")->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['status']]]);
});

it('is switched off with its licence modules', function () {
    actingAsRole('cb-all', CB_ALL);
    config(['licence.disabled' => ['ledgers']]);
    $this->getJson('/api/v1/ledgers/principals/'.Principal::query()->value('id'))->assertNotFound();
    $this->getJson('/api/v1/commission-invoices')->assertOk();

    config(['licence.disabled' => ['commission']]);
    $this->getJson('/api/v1/commission-invoices')->assertNotFound();
});

it('seeds its menu entries idempotently', function () {
    $this->seed(CommissionBillingModuleSeeder::class);

    foreach (['/commission-invoices', '/money-receipts', '/payment-vouchers', '/ledgers'] as $path) {
        expect(Menu::query()->where('path', $path)->count())->toBe(1);
    }

    expect(CommissionInvoice::query()->count())->toBe(0);
});
