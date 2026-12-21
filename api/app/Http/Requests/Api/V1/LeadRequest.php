<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Lead;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create (POST) and update (PATCH) of a lead; update takes only the fields sent. The code and the stage are not set here. */
class LeadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can($this->isMethod('POST') ? 'create' : 'update', $this->route('lead') ?? Lead::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $some = $this->isMethod('POST') ? [] : ['sometimes'];
        $live = fn (string $table) => ['nullable', 'integer', Rule::exists($table, 'id')->whereNull('deleted_at')];

        return [
            'title' => [...$some, 'required', 'string', 'max:200'],
            'buyer_id' => $live('buyers'),
            'company_name' => ['nullable', 'string', 'max:160'],
            'contact_name' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:255'],
            'source' => ['sometimes', Rule::in(array_keys(config('crm.lead_sources')))],
            'sales_person_id' => $live('sales_persons'),
            'expected_value' => ['nullable', 'numeric', 'gte:0', 'lt:1000000000000000'],
            'currency_id' => $live('currencies'),
            'expected_close_on' => ['nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
