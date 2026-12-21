<?php

namespace App\Http\Requests\Api\V1;

use App\Models\ApprovalRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create (POST) and update (PATCH) of an approval rule; update takes only the fields sent. */
class ApprovalRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can($this->isMethod('POST') ? 'create' : 'update', $this->route('approval_rule') ?? ApprovalRule::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $some = $this->isMethod('POST') ? [] : ['sometimes'];
        $percent = in_array($this->input('trigger', $this->route('approval_rule')?->trigger), ['discount_percent_over', 'margin_percent_under'], true);

        return [
            'name' => [...$some, 'required', 'string', 'max:120'],
            'document_type' => [...$some, 'required', Rule::in(array_keys(config('approvals.document_types')))],
            'trigger' => [...$some, 'required', Rule::in(array_keys(config('approvals.triggers')))],
            'threshold' => [...$some, 'required', 'numeric', 'gte:0', $percent ? 'lte:100' : 'lt:1000000000000000'],
            'active' => ['sometimes', 'boolean'],
        ];
    }
}
