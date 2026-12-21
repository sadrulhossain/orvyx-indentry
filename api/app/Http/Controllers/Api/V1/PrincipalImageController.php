<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\PrincipalResource;
use App\Models\Principal;
use App\Services\MediaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The PI header image and the signature image of a principal. They are private: stored under private/ on the
 * uploads disk (nginx refuses that path) and served only through this authorised endpoint.
 */
class PrincipalImageController extends Controller
{
    private const COLUMNS = ['pi-header' => 'pi_header_image', 'pi-signature' => 'pi_signature_image'];

    /** Download the PI header image or the signature image (`pi-header` or `pi-signature`) */
    public function show(Principal $principal, string $image): StreamedResponse
    {
        Gate::authorize('view', $principal);
        $path = $principal->{$this->column($image)};
        abort_if($path === null || ! Storage::disk('uploads')->exists($path), 404);

        return Storage::disk('uploads')->response($path);
    }

    /** Upload or replace the image: multipart field `image` (jpeg, png or webp) */
    public function store(Request $request, Principal $principal, string $image): PrincipalResource
    {
        Gate::authorize('update', $principal);
        $column = $this->column($image);
        $file = $request->validate(['image' => ['required', ...MediaService::imageRules()]])['image'];

        $old = $principal->{$column};
        $path = $file->storeAs('private/principal-images', Str::lower(Str::random(40)).'.'.config('uploads.mimes')[$file->getMimeType()], 'uploads');
        $principal->forceFill([$column => $path])->save();

        if ($old !== null) {
            Storage::disk('uploads')->delete($old);
        }

        return new PrincipalResource($principal->load(['country', 'contacts']));
    }

    /** Remove the image */
    public function destroy(Principal $principal, string $image): PrincipalResource
    {
        Gate::authorize('update', $principal);
        $column = $this->column($image);

        if ($principal->{$column} !== null) {
            Storage::disk('uploads')->delete($principal->{$column});
            $principal->forceFill([$column => null])->save();
        }

        return new PrincipalResource($principal->load(['country', 'contacts']));
    }

    private function column(string $image): string
    {
        return self::COLUMNS[$image] ?? abort(404);
    }
}
