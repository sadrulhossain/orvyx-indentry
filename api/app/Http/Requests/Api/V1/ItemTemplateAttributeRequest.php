<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A spec field of an item template: allowed to whoever may update the template (403 comes before validation). */
class ItemTemplateAttributeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $template = $this->route('itemTemplate') ?? $this->route('attribute')?->template;

        return $template !== null && ($this->user()?->can('update', $template) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $some = $this->isMethod('POST') ? [] : ['sometimes'];
        $templateId = ($this->route('itemTemplate') ?? $this->route('attribute')?->template)?->id;

        return [
            'key' => [...$some, 'required', 'string', 'max:40', 'regex:/^[a-z][a-z0-9_]*$/', Rule::unique('item_template_attributes', 'key')->where('item_template_id', $templateId)->ignore($this->route('attribute'))],
            'label' => [...$some, 'required', 'string', 'max:120'],
            'type' => [...$some, 'required', Rule::in(array_keys(config('items.attribute_types')))],
            'unit_id' => ['nullable', 'integer', Rule::exists('units', 'id')->whereNull('deleted_at')],
            'options' => ['nullable', 'array', 'max:50'],
            'options.*' => ['string', 'max:80', 'distinct'],
            'required' => ['sometimes', 'boolean'],
            'sort' => ['sometimes', 'integer', 'between:0,1000'],
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function ($validator): void {
            $type = $this->input('type', $this->route('attribute')?->type);

            if ($type === 'select' && count((array) $this->input('options', $this->route('attribute')->options ?? [])) < 2) {
                $validator->errors()->add('options', 'A list needs at least two options.');
            }
        }];
    }
}
