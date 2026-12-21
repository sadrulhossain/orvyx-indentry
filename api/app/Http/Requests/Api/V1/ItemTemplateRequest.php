<?php

namespace App\Http\Requests\Api\V1;

use App\Models\ItemTemplate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create (POST) and update (PATCH) of an item template; update takes only the fields sent. */
class ItemTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can($this->isMethod('POST') ? 'create' : 'update', $this->route('itemTemplate') ?? ItemTemplate::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $some = $this->isMethod('POST') ? [] : ['sometimes'];
        $live = fn (string $table) => Rule::exists($table, 'id')->whereNull('deleted_at');

        return [
            'code' => [...$some, 'required', 'string', 'max:30', 'regex:/^[A-Za-z0-9._\-\/]+$/', Rule::unique('item_templates', 'code')->whereNull('deleted_at')->ignore($this->route('itemTemplate'))],
            'name' => [...$some, 'required', 'string', 'max:160'],
            'item_category_id' => ['nullable', 'integer', $live('item_categories')],
            'default_unit_id' => ['nullable', 'integer', $live('units')],
            'default_hazard_class_id' => ['nullable', 'integer', $live('hazard_classes')],
            'description' => ['nullable', 'string', 'max:2000'],
            'active' => ['sometimes', 'boolean'],
        ];
    }
}
