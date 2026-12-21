<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Activity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create (POST) and update (PATCH) of an activity; it belongs to a lead, a buyer or both. */
class ActivityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can($this->isMethod('POST') ? 'create' : 'update', $this->route('activity') ?? Activity::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $some = $this->isMethod('POST') ? [] : ['sometimes'];
        $live = fn (string $table) => ['nullable', 'integer', Rule::exists($table, 'id')->whereNull('deleted_at')];

        return [
            'type' => [...$some, 'required', Rule::in(array_keys(config('crm.activity_types')))],
            'subject' => [...$some, 'required', 'string', 'max:200'],
            'lead_id' => $live('leads'),
            'buyer_id' => $live('buyers'),
            'sales_person_id' => $live('sales_persons'),
            'due_at' => [...$some, 'required', 'date'],
            'outcome' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function ($validator): void {
            $current = $this->route('activity');
            $lead = $this->has('lead_id') ? $this->input('lead_id') : $current?->lead_id;
            $buyer = $this->has('buyer_id') ? $this->input('buyer_id') : $current?->buyer_id;

            if ($lead === null && $buyer === null) {
                $validator->errors()->add('lead_id', 'An activity belongs to a lead or a buyer.');
            }
        }];
    }
}
