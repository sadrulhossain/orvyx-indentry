<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SerialRecordRequest;
use App\Http\Resources\Api\V1\SerialRecordResource;
use App\Models\SerialRecord;
use App\Services\AfterShipment;
use App\Support\ListQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SerialRecordController extends Controller
{
    private const WITH = ['line.shipment', 'line.orderLine.item'];

    /**
     * List serial records
     *
     * `?search=` (serial number, site), `?sort=`, `?shipment_id=`, `?shipment_line_id=`, `?installation_status=`, `?warranty=active|expired`, `?per_page=` (max 100).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', SerialRecord::class);

        return SerialRecordResource::collection(ListQuery::apply(
            SerialRecord::query()->with(self::WITH),
            $request,
            search: ['serial_number', 'site'],
            sortable: ['serial_number', 'installation_status', 'installed_on', 'created_at'],
            filters: [
                'shipment_id' => fn (Builder $q, string $v) => $q->whereHas('line', fn ($l) => $l->where('shipment_id', (int) $v)),
                'shipment_line_id' => fn (Builder $q, string $v) => $q->where('shipment_line_id', (int) $v),
                'installation_status' => fn (Builder $q, string $v) => $q->where('installation_status', $v),
                'warranty' => fn (Builder $q, string $v) => $this->warranty($q, $v),
            ],
            default: '-created_at',
        )->paginate(ListQuery::perPage($request)));
    }

    /** Show a serial record */
    public function show(SerialRecord $serialRecord): SerialRecordResource
    {
        Gate::authorize('view', $serialRecord);

        return new SerialRecordResource($serialRecord->load(self::WITH));
    }

    /** Record a serial number for a unit on a shipment line (the shipment must be booked or later) */
    public function store(SerialRecordRequest $request): SerialRecordResource
    {
        $data = $request->validated();
        $line = AfterShipment::openLine((int) $data['shipment_line_id']);
        AfterShipment::checkSerial($line, $data['serial_number'], null);
        $this->checkInstallation($data);
        $data['warranty_months'] ??= AfterShipment::defaultWarranty($line);
        $data += ['installation_status' => 'pending'];

        return new SerialRecordResource(SerialRecord::query()->create($data)->load(self::WITH));
    }

    /** Update a serial record: installation details, warranty months, notes */
    public function update(SerialRecordRequest $request, SerialRecord $serialRecord): SerialRecordResource
    {
        $data = $request->validated();
        $serialRecord->loadMissing(self::WITH);

        if (isset($data['serial_number'])) {
            AfterShipment::checkSerial($serialRecord->line, $data['serial_number'], $serialRecord->id);
        }

        $this->checkInstallation($data + $serialRecord->only(['installation_status', 'installed_on']));
        $serialRecord->update($data);

        return new SerialRecordResource($serialRecord->load(self::WITH));
    }

    /** Delete a serial record that has no spares supplied against it */
    public function destroy(SerialRecord $serialRecord): Response
    {
        Gate::authorize('delete', $serialRecord);

        if ($serialRecord->spares()->exists()) {
            throw ValidationException::withMessages(['serial_record' => 'Spares are recorded for this unit. Remove them first.']);
        }

        $serialRecord->delete();

        return response()->noContent();
    }

    /** @param array<string, mixed> $data */
    private function checkInstallation(array $data): void
    {
        $status = $data['installation_status'] ?? 'pending';
        $on = $data['installed_on'] ?? null;

        if ($status !== 'pending' && $on === null) {
            throw ValidationException::withMessages(['installed_on' => 'Give the installation date for an installed or commissioned unit.']);
        }

        if ($status === 'pending' && $on !== null) {
            throw ValidationException::withMessages(['installation_status' => 'A unit with an installation date is installed.']);
        }
    }

    /** @param Builder<SerialRecord> $query */
    private function warranty(Builder $query, string $value): void
    {
        $end = "(coalesce(serial_records.installed_on, (select s.delivered_on from shipment_lines l join shipments s on s.id = l.shipment_id where l.id = serial_records.shipment_line_id)) + (serial_records.warranty_months * interval '1 month'))::date";

        match ($value) {
            'active' => $query->whereNotNull('warranty_months')->whereRaw("$end >= current_date"),
            'expired' => $query->whereNotNull('warranty_months')->whereRaw("$end < current_date"),
            default => null,
        };
    }
}
