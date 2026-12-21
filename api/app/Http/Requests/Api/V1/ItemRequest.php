<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Item;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create (POST) and update (PATCH) of an item; update takes only the fields sent. Spec values go through ItemSpecsRequest. */
class ItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can($this->isMethod('POST') ? 'create' : 'update', $this->route('item') ?? Item::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $some = $this->isMethod('POST') ? [] : ['sometimes'];
        $live = fn (string $table) => ['nullable', 'integer', Rule::exists($table, 'id')->whereNull('deleted_at')];

        return [
            'code' => [...$some, 'required', 'string', 'max:30', 'regex:/^[A-Za-z0-9._\-\/]+$/', Rule::unique('items', 'code')->whereNull('deleted_at')->ignore($this->route('item'))],
            'name' => [...$some, 'required', 'string', 'max:200'],
            'item_template_id' => $live('item_templates'),
            'item_category_id' => $live('item_categories'),
            'principal_id' => $live('principals'),
            'unit_id' => $live('units'),
            'hazard_class_id' => $live('hazard_classes'),
            'packing_type_id' => $live('packing_types'),
            'warranty_period_id' => $live('warranty_periods'),
            'hs_code' => ['nullable', 'string', 'max:20', 'regex:/^[0-9.]+$/'],
            'description' => ['nullable', 'string', 'max:2000'],
            'active' => ['sometimes', 'boolean'],
        ];
    }
}
