<?php

namespace App\Http\Requests\Api\V1;

use App\Models\SalesPerson;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create (POST) and update (PATCH) of a sales person, optionally linked to a user account. */
class SalesPersonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can($this->isMethod('POST') ? 'create' : 'update', $this->route('salesPerson') ?? SalesPerson::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $some = $this->isMethod('POST') ? [] : ['sometimes'];

        return [
            'code' => [...$some, 'required', 'string', 'max:30', 'regex:/^[A-Za-z0-9._\-\/]+$/', Rule::unique('sales_persons', 'code')->whereNull('deleted_at')->ignore($this->route('salesPerson'))],
            'name' => [...$some, 'required', 'string', 'max:120'],
            'user_id' => ['nullable', 'integer', 'exists:users,id', Rule::unique('sales_persons', 'user_id')->whereNull('deleted_at')->ignore($this->route('salesPerson'))],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:255'],
            'active' => ['sometimes', 'boolean'],
        ];
    }
}
