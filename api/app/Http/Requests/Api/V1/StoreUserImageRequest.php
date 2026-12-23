<?php

namespace App\Http\Requests\Api\V1;

use App\Services\MediaService;
use Illuminate\Foundation\Http\FormRequest;

/** A user's photo: multipart field `image`. Own photo for anyone signed in, another user's needs the right to edit them. */
class StoreUserImageRequest extends FormRequest
{
    public function authorize(): bool
    {
        $target = $this->route('user');

        return $target === null ? $this->user() !== null : ($this->user()?->can('update', $target) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['image' => ['required', ...MediaService::imageRules()]];
    }
}
