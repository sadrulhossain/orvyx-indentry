<?php

use App\Models\Commission;
use App\Models\Order;
use Database\Seeders\DemoFlowSeeder;

it('moves the sample shipment to delivered and accrues its commission, once', function () {
    $this->seed(DemoFlowSeeder::class);

    $order = Order::query()->where('buyer_po_ref', 'SAMPLE-PO-001')->firstOrFail();
    expect($order->shipments()->where('status', 'delivered')->count())->toBe(1);

    $count = Commission::query()->count();
    expect($count)->toBeGreaterThan(0);

    $this->seed(DemoFlowSeeder::class);
    expect(Commission::query()->count())->toBe($count);
});

it('limits the report endpoints with their own throttle', function () {
    $routes = collect(app('router')->getRoutes())->filter(fn ($r) => str_starts_with($r->uri(), 'api/v1/reports/'));

    expect($routes)->toHaveCount(3);
    $routes->each(fn ($r) => expect($r->gatherMiddleware())->toContain('throttle:reports'));
});
