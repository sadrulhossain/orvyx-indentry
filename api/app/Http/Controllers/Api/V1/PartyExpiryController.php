<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\Buyer;
use App\Models\Principal;
use App\Support\Expiry;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class PartyExpiryController extends Controller
{
    /**
     * Expiring documents
     *
     * Bangladesh Bank permissions and party files (certificates...) that have expired or expire inside the warning window
     * (`PARTY_EXPIRY_WARNING_DAYS`, 60 by default), soonest first. Buyer files are listed only to users who may view buyers.
     */
    public function __invoke(): JsonResponse
    {
        Gate::authorize('viewAny', Principal::class);
        $until = now()->addDays(config('parties.expiry_warning_days'))->toDateString();
        $items = [];

        foreach (Principal::query()->whereNotNull('bb_permission_expires_on')->whereDate('bb_permission_expires_on', '<=', $until)->get() as $p) {
            $items[] = ['kind' => 'bb_permission', 'label' => 'Bangladesh Bank permission '.$p->bb_permission_number, 'party_type' => 'principal', 'party_id' => $p->id, 'party_name' => $p->name, 'expires_on' => $p->bb_permission_expires_on->toDateString(), 'status' => Expiry::status($p->bb_permission_expires_on)];
        }

        $owners = ['principal' => Principal::class, 'buyer' => Buyer::class];

        foreach (Attachment::query()->whereNotNull('expires_on')->whereDate('expires_on', '<=', $until)->whereIn('attachable_type', array_values($owners))->with('attachable')->get() as $file) {
            $owner = $file->attachable;

            if (! ($owner instanceof Buyer || $owner instanceof Principal) || ! Gate::allows('view', $owner)) {
                continue;
            }

            $items[] = ['kind' => 'file', 'label' => $file->name, 'party_type' => array_search($file->attachable_type, $owners, true), 'party_id' => $file->attachable_id, 'party_name' => $owner->name, 'expires_on' => $file->expires_on->toDateString(), 'status' => Expiry::status($file->expires_on)];
        }

        usort($items, fn (array $a, array $b) => [$a['expires_on'], $a['label']] <=> [$b['expires_on'], $b['label']]);

        return response()->json(['data' => $items]);
    }
}
