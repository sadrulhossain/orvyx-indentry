<?php

namespace App\Services;

use App\Models\LetterOfCredit;
use App\Models\Order;
use App\Models\OrderLine;
use App\Models\Shipment;
use App\Models\ShipmentLine;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** The quantity rules of shipments: what an order line has committed and shipped, the letter-of-credit tolerance, and keeping the order in step. */
final class ShipmentService
{
    /** The letter of credit the buyer's bank has accepted for the order (the one valid the longest), if any. */
    public static function usableLc(Order $order): ?LetterOfCredit
    {
        return $order->lettersOfCredit()->whereIn('status', config('orders.lc_usable'))->orderByDesc('expiry_date')->first();
    }

    /** The shipping tolerance in percent: that of the accepted letter of credit, else none. */
    public static function tolerance(Order $order): BigDecimal
    {
        return BigDecimal::of((string) (self::usableLc($order)->tolerance_percent ?? 0));
    }

    /** Quantity of an order line in live shipments (everything not cancelled), leaving one shipment out. */
    public static function committed(OrderLine $line, ?int $exceptShipmentId = null): BigDecimal
    {
        return self::sum($line, config('shipments.live'), $exceptShipmentId);
    }

    /** Quantity of an order line in shipments that have left. */
    public static function sailed(OrderLine $line, ?int $exceptShipmentId = null): BigDecimal
    {
        return self::sum($line, config('shipments.sailed'), $exceptShipmentId);
    }

    /** The most that can be shipped for a line: the ordered quantity plus the tolerance. */
    public static function upperLimit(OrderLine $line, BigDecimal $tolerance): BigDecimal
    {
        return BigDecimal::of((string) $line->qty)->multipliedBy(BigDecimal::of(100)->plus($tolerance))->dividedBy(100, 3, RoundingMode::HalfUp);
    }

    /** The least that counts as fully shipped: the ordered quantity less the tolerance. */
    public static function lowerLimit(OrderLine $line, BigDecimal $tolerance): BigDecimal
    {
        return BigDecimal::of((string) $line->qty)->multipliedBy(BigDecimal::of(100)->minus($tolerance))->dividedBy(100, 3, RoundingMode::HalfUp);
    }

    /** Still to be put in shipments: the ordered quantity less what live shipments hold (never below zero). */
    public static function remaining(OrderLine $line, ?int $exceptShipmentId = null): BigDecimal
    {
        $left = BigDecimal::of((string) $line->qty)->minus(self::committed($line, $exceptShipmentId));

        return $left->isNegative() ? BigDecimal::zero() : $left;
    }

    /**
     * Recompute `qty_shipped` on every line from the shipments that have left, and move the order: complete once every line is fully
     * shipped (within the tolerance), back to in progress if that stops being true.
     */
    public static function syncOrder(Order $order): void
    {
        $tolerance = self::tolerance($order);
        $done = true;
        $lines = $order->lines()->get();

        foreach ($lines as $line) {
            $sent = self::sailed($line);
            $line->update(['qty_shipped' => $sent->toScale(3, RoundingMode::HalfUp)->toString()]);
            $done = $done && $sent->isGreaterThanOrEqualTo(self::lowerLimit($line, $tolerance));
        }

        $done = $done && $lines->isNotEmpty();

        if ($order->status === 'in_progress' && $done) {
            $order->update(['status' => 'completed']);
        } elseif ($order->status === 'completed' && ! $done) {
            $order->update(['status' => 'in_progress']);
        }
    }

    /**
     * Whether, counting this shipment's lines as sailed, every order line is fully shipped. Used to tell a partial shipment from a final one.
     *
     * @param  array<int, string>  $thisQty  order line id => quantity in the shipment
     */
    public static function completesOrder(Order $order, Shipment $shipment, array $thisQty): bool
    {
        $tolerance = self::tolerance($order);

        foreach ($order->lines()->get() as $line) {
            $total = self::sailed($line, $shipment->id)->plus($thisQty[$line->id] ?? '0');

            if ($total->isLessThan(self::lowerLimit($line, $tolerance))) {
                return false;
            }
        }

        return true;
    }

    /** @param list<string> $statuses */
    private static function sum(OrderLine $line, array $statuses, ?int $exceptShipmentId): BigDecimal
    {
        $total = ShipmentLine::query()->where('order_line_id', $line->id)
            ->whereHas('shipment', fn ($q) => $q->whereIn('status', $statuses)->when($exceptShipmentId, fn ($q2, $id) => $q2->whereKeyNot($id)))
            ->sum('qty');

        return BigDecimal::of((string) $total);
    }
}
