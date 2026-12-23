<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreUserImageRequest;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;
use App\Services\MediaService;
use Illuminate\Support\Facades\Gate;

class UserImageController extends Controller
{
    /**
     * Upload a user's photo
     *
     * Multipart field `image` (jpeg, png or webp). Replaces the current photo.
     */
    public function store(StoreUserImageRequest $request, User $user, MediaService $media): UserResource
    {
        return $this->save($user, $media, $media->store($request->file('image'), 'users'));
    }

    /** Remove a user's photo */
    public function destroy(User $user, MediaService $media): UserResource
    {
        Gate::authorize('update', $user);

        return $this->save($user, $media, null);
    }

    private function save(User $user, MediaService $media, ?string $path): UserResource
    {
        $previous = $user->image;
        $user->forceFill(['image' => $path])->save();
        $media->delete($previous);

        return new UserResource($user->load('roles'));
    }
}
