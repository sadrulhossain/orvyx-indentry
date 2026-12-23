<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreUserImageRequest;
use App\Models\User;
use App\Services\MediaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MeImageController extends Controller
{
    /**
     * Upload own photo
     *
     * Multipart field `image` (jpeg, png or webp). Returns the same body as `GET /me`.
     */
    public function store(StoreUserImageRequest $request, MediaService $media, MeController $me): JsonResponse
    {
        return $this->save($request, $media, $me, $media->store($request->file('image'), 'users'));
    }

    /** Remove own photo */
    public function destroy(Request $request, MediaService $media, MeController $me): JsonResponse
    {
        return $this->save($request, $media, $me, null);
    }

    private function save(Request $request, MediaService $media, MeController $me, ?string $path): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $previous = $user->image;
        $user->forceFill(['image' => $path])->save();
        $media->delete($previous);

        return $me($request);
    }
}
