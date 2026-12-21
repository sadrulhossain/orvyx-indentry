<?php

namespace App\Http\Controllers\Api\V1;

use App\Contracts\Attachable;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\AttachmentResource;
use App\Models\Attachment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttachmentController extends Controller
{
    /** List a record's files */
    public function index(string $type, int $id): AnonymousResourceCollection
    {
        $record = $this->record($type, $id);
        Gate::authorize('view', $record);

        return AttachmentResource::collection($record->attachments()->orderByDesc('id')->get())
            ->additional(['meta' => ['kinds' => config("attachments.kinds.{$type}", (object) [])]]);
    }

    /** Add a file to a record */
    public function store(Request $request, string $type, int $id): JsonResponse
    {
        $record = $this->record($type, $id);
        Gate::authorize('update', $record);

        // Parties (buyers, principals) take a kind and an optional expiry date, and a narrower list of file types.
        $kinds = config("attachments.kinds.{$type}");
        $extensions = $kinds === null ? config('attachments.extensions') : config('attachments.kind_extensions');
        $input = $request->validate([
            'file' => ['required', File::types($extensions)->extensions($extensions)->max(config('uploads.max_mb') * 1024)],
            'type' => $kinds === null ? ['prohibited'] : ['required', Rule::in(array_keys($kinds))],
            'expires_on' => ['nullable', 'date_format:Y-m-d', $kinds === null ? 'prohibited' : 'sometimes'],
        ]);
        $file = $input['file'];

        $path = $file->storeAs(
            config('attachments.directory'),
            Str::lower(Str::random(40)).'.'.strtolower($file->getClientOriginalExtension()),
            'uploads',
        );

        $attachment = $record->attachments()->create([
            'path' => $path,
            'name' => Str::limit(basename($file->getClientOriginalName()), 200, ''),
            'type' => $input['type'] ?? null,
            'expires_on' => $input['expires_on'] ?? null,
            'mime' => (string) $file->getMimeType(),
            'size' => $file->getSize(),
            'user_id' => $request->user()?->getAuthIdentifier(),
        ]);

        return (new AttachmentResource($attachment))->response()->setStatusCode(201);
    }

    /** Download a file */
    public function show(Attachment $attachment): StreamedResponse
    {
        Gate::authorize('view', $this->owner($attachment));
        abort_unless(Storage::disk('uploads')->exists($attachment->path), 404);

        return Storage::disk('uploads')->download($attachment->path, $attachment->name);
    }

    /** Remove a file */
    public function destroy(Attachment $attachment): Response
    {
        Gate::authorize('update', $this->owner($attachment));
        $attachment->delete();

        return response()->noContent();
    }

    private function record(string $type, int $id): Model&Attachable
    {
        $class = config("attachments.types.{$type}");
        abort_if($class === null, 404);

        $record = $class::query()->findOrFail($id);
        abort_unless($record instanceof Model && $record instanceof Attachable, 404);

        return $record;
    }

    private function owner(Attachment $attachment): Model
    {
        $owner = $attachment->attachable;
        abort_if($owner === null, 404);

        return $owner;
    }
}
