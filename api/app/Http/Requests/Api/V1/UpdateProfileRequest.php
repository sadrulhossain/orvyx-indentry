<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Changing the email or the password needs the current password.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'email' => ['sometimes', 'required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->user())],
            'current_password' => [
                Rule::requiredIf(fn () => $this->filled('password') || ($this->filled('email') && $this->input('email') !== $this->user()?->email)),
                'string', 'current_password:api',
            ],
            'password' => ['sometimes', 'string', 'min:12', 'max:255', 'confirmed', 'different:current_password'],
        ];
    }
}
