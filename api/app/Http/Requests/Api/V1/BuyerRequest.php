<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Buyer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create (POST) and update (PATCH) of a buyer; update takes only the fields sent. */
class BuyerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can($this->isMethod('POST') ? 'create' : 'update', $this->route('buyer') ?? Buyer::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $some = $this->isMethod('POST') ? [] : ['sometimes'];

        return [
            'code' => [...$some, 'required', 'string', 'max:30', 'regex:/^[A-Za-z0-9._\-\/]+$/', Rule::unique('buyers', 'code')->whereNull('deleted_at')->ignore($this->route('buyer'))],
            'name' => [...$some, 'required', 'string', 'max:160'],
            'buyer_category_id' => ['nullable', 'integer', Rule::exists('buyer_categories', 'id')->whereNull('deleted_at')],
            'country_id' => ['nullable', 'integer', Rule::exists('countries', 'id')->whereNull('deleted_at')],
            'address' => ['nullable', 'string', 'max:500'],
            'status' => [...$some, 'required', Rule::in(config('parties.buyer_statuses'))],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
