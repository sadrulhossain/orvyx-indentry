<?php

namespace App\Services;

use App\Models\SerialRecord;
use App\Models\ShipmentBatch;
use App\Models\ShipmentLine;
use App\Models\WarrantyPeriod;
use Brick\Math\BigDecimal;
use Illuminate\Validation\ValidationException;

/** Rules shared by the after-shipment records (serial numbers, batches, spares). */
class AfterShipment
{
    /** Records can be kept once the shipment is booked; a planned or cancelled one is not final. */
    public const OPEN = ['booked', 'shipped', 'arrived', 'delivered'];

    /** The shipment line, which must belong to a shipment that is booked or later. */
    public static function openLine(int $lineId, string $field = 'shipment_line_id'): ShipmentLine
    {
        $line = ShipmentLine::query()->with(['shipment', 'orderLine.item'])->findOrFail($lineId);

        if (! in_array($line->shipment->status, self::OPEN, true)) {
            throw ValidationException::withMessages([$field => 'Records can be kept only for a shipment that is booked, shipped, arrived or delivered.']);
        }

        return $line;
    }

    /** One unit has one serial number: at most the line quantity (rounded up), and a serial number is used once per item. */
    public static function checkSerial(ShipmentLine $line, string $serial, ?int $exceptId): void
    {
        $others = SerialRecord::query()->where('shipment_line_id', $line->id)->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId));

        if ($others->count() >= (int) ceil((float) $line->qty)) {
            throw ValidationException::withMessages(['shipment_line_id' => 'This line already has a serial number for every unit.']);
        }

        $taken = SerialRecord::query()->where('serial_number', $serial)->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
            ->whereHas('line.orderLine', fn ($q) => $q->where('item_id', $line->orderLine->item_id))->exists();

        if ($taken) {
            throw ValidationException::withMessages(['serial_number' => 'This serial number is already recorded for this item.']);
        }
    }

    /** The warranty months of the item when none is given. */
    public static function defaultWarranty(ShipmentLine $line): ?int
    {
        $id = $line->orderLine->item->warranty_period_id ?? null;

        return $id === null ? null : WarrantyPeriod::query()->whereKey($id)->value('months');
    }

    /** Batches of a line add up to at most the line quantity, and each batch number appears once. */
    public static function checkBatch(ShipmentLine $line, string $batchNo, string $qty, ?int $exceptId): void
    {
        $others = ShipmentBatch::query()->where('shipment_line_id', $line->id)->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId));

        if ((clone $others)->where('batch_no', $batchNo)->exists()) {
            throw ValidationException::withMessages(['batch_no' => 'This batch number is already on the line.']);
        }

        $total = BigDecimal::of((string) $others->sum('qty'))->plus($qty);

        if ($total->isGreaterThan((string) $line->qty)) {
            throw ValidationException::withMessages(['qty' => 'The batches would add up to more than the shipped quantity of the line.']);
        }
    }

    /** True when a shipment has serial numbers or batches, so its lines must not be rewritten. */
    public static function hasRecords(int $shipmentId): bool
    {
        $lines = fn ($q) => $q->where('shipment_id', $shipmentId);

        return SerialRecord::query()->whereHas('line', $lines)->exists() || ShipmentBatch::query()->whereHas('line', $lines)->exists();
    }
}
