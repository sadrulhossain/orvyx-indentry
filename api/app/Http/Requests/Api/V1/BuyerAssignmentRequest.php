<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Buyer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Assign a buyer to a sales person (POST buyers/{buyer}/assignments) or transfer it (POST buyers/{buyer}/transfer). */
class BuyerAssignmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('assign', $this->route('buyer') ?? Buyer::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'sales_person_id' => ['required', 'integer', Rule::exists('sales_persons', 'id')->whereNull('deleted_at')->where('active', true)],
            'date' => ['sometimes', 'date_format:Y-m-d', 'before_or_equal:today'],
            'reason' => [$this->is('*/transfer') ? 'required' : 'nullable', 'string', 'max:500'],
        ];
    }
}
