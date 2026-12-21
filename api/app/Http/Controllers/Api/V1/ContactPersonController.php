<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ContactPersonRequest;
use App\Http\Resources\Api\V1\ContactPersonResource;
use App\Models\Buyer;
use App\Models\ContactPerson;
use App\Models\Principal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Contact persons of buyers (`buyers/{id}/contacts`) and principals (`principals/{id}/contacts`); one is the primary. */
class ContactPersonController extends Controller
{
    /** List a party's contact persons (primary first) */
    public function index(string $party, int $id): AnonymousResourceCollection
    {
        $owner = $this->owner($party, $id);
        Gate::authorize('view', $owner);

        return ContactPersonResource::collection($owner->contacts()->get());
    }

    /** Add a contact person (the first one becomes primary) */
    public function store(ContactPersonRequest $request, string $party, int $id): JsonResponse
    {
        $owner = $this->owner($party, $id);
        Gate::authorize('update', $owner);

        $contact = DB::transaction(function () use ($request, $owner): ContactPerson {
            $data = $request->validated();
            $data['is_primary'] = ($data['is_primary'] ?? false) || ! $owner->contacts()->exists();

            if ($data['is_primary']) {
                $owner->contacts()->where('is_primary', true)->get()->each->update(['is_primary' => false]);
            }

            return $owner->contacts()->create($data);
        });

        return (new ContactPersonResource($contact))->response()->setStatusCode(201);
    }

    /** Update a contact person (making it primary demotes the previous primary) */
    public function update(ContactPersonRequest $request, ContactPerson $contact): ContactPersonResource
    {
        Gate::authorize('update', $this->ownerOf($contact));

        DB::transaction(function () use ($request, $contact): void {
            $data = $request->validated();

            // The primary contact cannot be demoted by itself; promote another one instead.
            if (($data['is_primary'] ?? true) === false && $contact->is_primary) {
                unset($data['is_primary']);
            }

            if (($data['is_primary'] ?? false) && ! $contact->is_primary) {
                $this->ownerOf($contact)->contacts()->where('is_primary', true)->get()->each->update(['is_primary' => false]);
            }

            $contact->update($data);
        });

        return new ContactPersonResource($contact->refresh());
    }

    /** Remove a contact person (when it was the primary, the next one by name takes over) */
    public function destroy(ContactPerson $contact): Response
    {
        /** @var Buyer|Principal $owner */
        $owner = $contact->contactable;
        Gate::authorize('update', $owner);

        DB::transaction(function () use ($contact, $owner): void {
            $wasPrimary = $contact->is_primary;
            $contact->delete();

            if ($wasPrimary) {
                $owner->contacts()->first()?->update(['is_primary' => true]);
            }
        });

        return response()->noContent();
    }

    private function ownerOf(ContactPerson $contact): Buyer|Principal
    {
        /** @var Buyer|Principal */
        return $contact->contactable;
    }

    private function owner(string $party, int $id): Buyer|Principal
    {
        $class = ['buyers' => Buyer::class, 'principals' => Principal::class][$party] ?? null;
        abort_if($class === null, 404);

        return $class::query()->findOrFail($id);
    }
}
