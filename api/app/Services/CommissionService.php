<?php

namespace App\Services;

use App\Models\Commission;
use App\Models\CommissionRule;
use App\Models\Shipment;
use App\Models\ShipmentLine;
use App\Support\Licence;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonInterface;

/**
 * Commission accrual. When a shipment has left, each of its lines earns commission under the most specific rule that applies; when it is
 * cancelled, what it earned is cancelled. An accrual keeps the rule name and rates it was made under, so editing a rule never rewrites it.
 */
final class CommissionService
{
    /** Bring a shipment's accruals in step with its status: accrue once it has sailed, cancel when it is cancelled. Does nothing with the module off. */
    public static function sync(Shipment $shipment): void
    {
        if (! Licence::enabled('commission')) {
            return;
        }

        if ($shipment->status === 'cancelled') {
            Commission::query()->where('shipment_id', $shipment->id)->where('status', 'accrued')->whereNull('commission_invoice_id')->update(['status' => 'cancelled']);

            return;
        }

        if (in_array($shipment->status, config('shipments.sailed'), true)) {
            self::accrue($shipment, false);
        }
    }

    /**
     * Accrue the lines of a sailed shipment that have no accrual yet. With `$refresh`, accruals still open are redone under today's rules.
     *
     * @return int number of accruals written
     */
    public static function accrue(Shipment $shipment, bool $refresh): int
    {
        $on = $shipment->shipped_on ?? today();
        $written = 0;
        $shipment->loadMissing('order');

        foreach ($shipment->lines()->with('orderLine.item')->get() as $line) {
            $existing = Commission::query()->where('shipment_line_id', $line->id)->first();

            if ($existing !== null && ! ($refresh && $existing->status === 'accrued' && $existing->commission_invoice_id === null)) {
                continue;
            }

            $row = self::calculate($shipment, $line, $on);

            if ($row === null) {
                $existing?->delete();

                continue;
            }

            Commission::query()->updateOrCreate(['shipment_line_id' => $line->id], $row + ['status' => 'accrued']);
            $written++;
        }

        return $written;
    }

    /**
     * The commission a shipment line earns, or null when it has no principal or no rule applies.
     *
     * @return array<string, mixed>|null
     */
    public static function calculate(Shipment $shipment, ShipmentLine $line, CarbonInterface $on): ?array
    {
        $order = $shipment->order;
        $orderLine = $line->orderLine;
        $principalId = $orderLine->item->principal_id ?? $order->principal_id;

        if ($principalId === null) {
            return null;
        }

        $rule = self::ruleFor($principalId, $orderLine->item?->item_category_id, $on);

        if ($rule === null) {
            return null;
        }

        $base = BigDecimal::of((string) $line->qty)->multipliedBy((string) $orderLine->unit_price)
            ->multipliedBy(BigDecimal::of(100)->minus((string) $orderLine->discount_percent))->dividedBy(100, 2, RoundingMode::HalfUp);
        $amount = $base->multipliedBy((string) $rule->rate_percent)->dividedBy(100, 2, RoundingMode::HalfUp);
        $share = $amount->multipliedBy((string) $rule->sales_share_percent)->dividedBy(100, 2, RoundingMode::HalfUp);

        return [
            'shipment_id' => $shipment->id, 'order_id' => $order->id, 'principal_id' => $principalId,
            'sales_person_id' => $order->sales_person_id, 'commission_rule_id' => $rule->id, 'rule_name' => $rule->name, 'currency_id' => $order->currency_id,
            'base_amount' => $base->toString(), 'rate_percent' => $rule->rate_percent, 'amount' => $amount->toString(),
            'sales_share_percent' => $order->sales_person_id === null ? 0 : $rule->sales_share_percent,
            'sales_amount' => $order->sales_person_id === null ? '0.00' : $share->toString(), 'accrued_on' => $on->toDateString(),
        ];
    }

    /** The rule that applies: active, in date, for this principal (or any) and category (or any); the most specific wins, then the newest. */
    public static function ruleFor(int $principalId, ?int $categoryId, CarbonInterface $on): ?CommissionRule
    {
        $rules = CommissionRule::query()->where('active', true)
            ->where(fn ($q) => $q->whereNull('principal_id')->orWhere('principal_id', $principalId))
            ->where(fn ($q) => $q->whereNull('item_category_id')->when($categoryId, fn ($q2, $id) => $q2->orWhere('item_category_id', $id)))
            ->where(fn ($q) => $q->whereNull('valid_from')->orWhereDate('valid_from', '<=', $on))
            ->where(fn ($q) => $q->whereNull('valid_to')->orWhereDate('valid_to', '>=', $on))
            ->get();

        return $rules->sortByDesc(fn (CommissionRule $r) => [($r->principal_id !== null ? 2 : 0) + ($r->item_category_id !== null ? 1 : 0), $r->id])->first();
    }
}
