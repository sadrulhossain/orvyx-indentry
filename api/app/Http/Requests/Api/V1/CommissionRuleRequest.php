<?php

namespace App\Http\Requests\Api\V1;

use App\Models\CommissionRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create (POST) and update (PATCH) of a commission rule; update takes only the fields sent. */
class CommissionRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can($this->isMethod('POST') ? 'create' : 'update', $this->route('commission_rule') ?? CommissionRule::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $some = $this->isMethod('POST') ? [] : ['sometimes'];

        return [
            'name' => [...$some, 'required', 'string', 'max:120'],
            'principal_id' => ['nullable', Rule::exists('principals', 'id')->whereNull('deleted_at')],
            'item_category_id' => ['nullable', Rule::exists('item_categories', 'id')],
            'rate_percent' => [...$some, 'required', 'numeric', 'gt:0', 'lte:100'],
            'sales_share_percent' => ['sometimes', 'numeric', 'gte:0', 'lte:100'],
            'valid_from' => ['nullable', 'date'],
            'valid_to' => ['nullable', 'date', 'after_or_equal:valid_from'],
            'active' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
