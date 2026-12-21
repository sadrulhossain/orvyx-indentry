<?php

namespace App\Http\Requests\Api\V1;

use App\Models\ItemTemplateAttribute;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** The values of an item's template fields. Checked against the template: unknown keys, missing required values, wrong types. */
class ItemSpecsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('item')) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['specs' => ['present', 'nullable', 'array']];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $item = $this->route('item');
            $specs = (array) $this->input('specs', []);
            $fields = $item->template?->attributeFields->keyBy('key') ?? collect();

            foreach (array_diff(array_keys($specs), $fields->keys()->all()) as $key) {
                $validator->errors()->add("specs.{$key}", 'This is not a field of the item template.');
            }

            /** @var ItemTemplateAttribute $field */
            foreach ($fields as $key => $field) {
                $value = $specs[$key] ?? null;

                if ($value === null || $value === '') {
                    if ($field->required) {
                        $validator->errors()->add("specs.{$key}", "{$field->label} is required.");
                    }

                    continue;
                }

                $ok = match ($field->type) {
                    'number' => is_numeric($value),
                    'bool' => is_bool($value),
                    'select' => in_array($value, $field->options ?? [], true),
                    default => is_string($value) && mb_strlen($value) <= 500,
                };

                if (! $ok) {
                    $validator->errors()->add("specs.{$key}", "{$field->label} is not valid.");
                }
            }
        }];
    }

    /** @return array<string, mixed> The specs of the template's fields, in template order, empty values left out. */
    public function specs(): array
    {
        $given = (array) $this->input('specs', []);
        $out = [];

        foreach ($this->route('item')->template->attributeFields ?? [] as $field) {
            $value = $given[$field->key] ?? null;

            if ($value !== null && $value !== '') {
                $out[$field->key] = $field->type === 'number' ? $value + 0 : $value;
            }
        }

        return $out;
    }
}
