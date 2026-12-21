<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\Attachment;
use App\Models\Buyer;
use App\Models\Inspection;
use App\Models\Lead;
use App\Models\LetterOfCredit;
use App\Models\Principal;
use App\Models\Shipment;
use App\Support\Licence;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CalendarController extends Controller
{
    /**
     * Calendar feed
     *
     * One list of dated events between `from` and `to` (at most 62 days): activities by due date, lead expected close dates and
     * expiring Bangladesh Bank permissions and party files. Each source is included only if the user may view it.
     * `?sales_person_id=` narrows activities and leads to one sales person.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $input = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'sales_person_id' => ['sometimes', 'nullable', 'integer'],
        ]);
        if (Carbon::parse($input['from'])->diffInDays(Carbon::parse($input['to'])) > config('crm.calendar_max_days')) {
            throw ValidationException::withMessages(['to' => 'Ask for at most '.config('crm.calendar_max_days').' days at a time.']);
        }

        $from = $input['from'];
        $to = $input['to'];
        $person = $input['sales_person_id'] ?? null;
        $events = [];

        if (Gate::allows('viewAny', Activity::class)) {
            $rows = Activity::query()->with(['lead', 'buyer'])->whereDate('due_at', '>=', $from)->whereDate('due_at', '<=', $to)
                ->when($person, fn ($q, $id) => $q->where('sales_person_id', $id))->get();

            foreach ($rows as $a) {
                $events[] = ['kind' => 'activity', 'date' => $a->due_at->toDateString(), 'at' => $a->due_at->toIso8601String(), 'title' => $a->subject, 'type' => $a->type, 'state' => $a->state(),
                    'link' => $a->lead_id ? ['type' => 'lead', 'id' => $a->lead_id] : ['type' => 'buyer', 'id' => $a->buyer_id], 'with' => $a->lead->title ?? $a->buyer?->name];
            }
        }

        if (Gate::allows('viewAny', Lead::class)) {
            $rows = Lead::query()->whereNotIn('stage', ['won', 'lost'])->whereDate('expected_close_on', '>=', $from)->whereDate('expected_close_on', '<=', $to)
                ->when($person, fn ($q, $id) => $q->where('sales_person_id', $id))->get();

            foreach ($rows as $l) {
                $events[] = ['kind' => 'lead_close', 'date' => $l->expected_close_on->toDateString(), 'at' => null, 'title' => "Expected close: {$l->title}", 'type' => null, 'state' => $l->stage, 'link' => ['type' => 'lead', 'id' => $l->id], 'with' => $l->code];
            }
        }

        if (Gate::allows('viewAny', Principal::class)) {
            foreach (Principal::query()->whereDate('bb_permission_expires_on', '>=', $from)->whereDate('bb_permission_expires_on', '<=', $to)->get() as $p) {
                $events[] = ['kind' => 'expiry', 'date' => $p->bb_permission_expires_on->toDateString(), 'at' => null, 'title' => "Bangladesh Bank permission expires: {$p->name}", 'type' => null, 'state' => null, 'link' => ['type' => 'principal', 'id' => $p->id], 'with' => $p->code];
            }
        }

        $owners = [Principal::class => 'principal', Buyer::class => 'buyer'];

        foreach (Attachment::query()->whereDate('expires_on', '>=', $from)->whereDate('expires_on', '<=', $to)->whereIn('attachable_type', array_keys($owners))->with('attachable')->get() as $file) {
            $owner = $file->attachable;

            if ($owner instanceof Buyer || $owner instanceof Principal) {
                if (! Gate::allows('view', $owner)) {
                    continue;
                }

                $events[] = ['kind' => 'expiry', 'date' => $file->expires_on->toDateString(), 'at' => null, 'title' => "{$file->name} expires: {$owner->name}", 'type' => null, 'state' => null,
                    'link' => ['type' => $owners[$file->attachable_type], 'id' => $file->attachable_id], 'with' => $owner->code];
            }
        }

        if (Licence::enabled('approvals') && Gate::allows('viewAny', Inspection::class)) {
            $rows = Inspection::query()->with(['buyer', 'quotation'])->where('status', 'planned')->whereDate('scheduled_on', '>=', $from)->whereDate('scheduled_on', '<=', $to)->get();

            foreach ($rows as $i) {
                $events[] = ['kind' => 'inspection', 'date' => $i->scheduled_on->toDateString(), 'at' => null, 'title' => "Inspection {$i->code}: ".(config("approvals.inspection_types.{$i->type}") ?? $i->type),
                    'type' => $i->type, 'link' => ['type' => 'inspection', 'id' => $i->id], 'with' => $i->buyer->name];
            }
        }

        if (Licence::enabled('orders') && Gate::allows('viewAny', LetterOfCredit::class)) {
            $open = LetterOfCredit::query()->with('order')->whereNotIn('status', ['expired', 'closed']);

            foreach ((clone $open)->whereDate('expiry_date', '>=', $from)->whereDate('expiry_date', '<=', $to)->get() as $lc) {
                $events[] = ['kind' => 'lc', 'date' => $lc->expiry_date->toDateString(), 'at' => null, 'title' => "LC {$lc->lc_number} expires", 'type' => 'expiry',
                    'link' => ['type' => 'order', 'id' => $lc->order_id], 'with' => $lc->order->code];
            }

            foreach ((clone $open)->whereDate('latest_shipment_date', '>=', $from)->whereDate('latest_shipment_date', '<=', $to)->get() as $lc) {
                $events[] = ['kind' => 'lc', 'date' => $lc->latest_shipment_date->toDateString(), 'at' => null, 'title' => "Latest shipment under LC {$lc->lc_number}", 'type' => 'shipment',
                    'link' => ['type' => 'order', 'id' => $lc->order_id], 'with' => $lc->order->code];
            }
        }

        if (Licence::enabled('shipments') && Gate::allows('viewAny', Shipment::class)) {
            $open = Shipment::query()->with('order')->whereIn('status', ['planned', 'booked', 'shipped']);

            foreach ((clone $open)->whereIn('status', ['planned', 'booked'])->whereDate('etd', '>=', $from)->whereDate('etd', '<=', $to)->get() as $s) {
                $events[] = ['kind' => 'shipment', 'date' => $s->etd->toDateString(), 'at' => null, 'title' => "Shipment {$s->code} departs", 'type' => 'etd', 'link' => ['type' => 'shipment', 'id' => $s->id], 'with' => $s->order->code];
            }

            foreach ((clone $open)->whereDate('eta', '>=', $from)->whereDate('eta', '<=', $to)->get() as $s) {
                $events[] = ['kind' => 'shipment', 'date' => $s->eta->toDateString(), 'at' => null, 'title' => "Shipment {$s->code} arrives", 'type' => 'eta', 'link' => ['type' => 'shipment', 'id' => $s->id], 'with' => $s->order->code];
            }
        }

        usort($events, fn (array $a, array $b) => [$a['date'], $a['at'] ?? ''] <=> [$b['date'], $b['at'] ?? '']);

        return response()->json(['data' => $events]);
    }
}
