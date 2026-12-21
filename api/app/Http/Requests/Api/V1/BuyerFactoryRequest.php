<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

/** A factory of a buyer: allowed to whoever may update the buyer (403 comes before validation). */
class BuyerFactoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        $buyer = $this->route('buyer') ?? $this->route('factory')?->buyer;

        return $buyer !== null && ($this->user()?->can('update', $buyer) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $some = $this->isMethod('POST') ? [] : ['sometimes'];

        return [
            'name' => [...$some, 'required', 'string', 'max:160'],
            'address' => ['nullable', 'string', 'max:500'],
            'contact_name' => ['nullable', 'string', 'max:120'],
            'contact_phone' => ['nullable', 'string', 'max:40'],
        ];
    }
}
