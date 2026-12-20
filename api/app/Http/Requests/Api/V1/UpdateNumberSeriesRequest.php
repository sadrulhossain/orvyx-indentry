<?php

namespace App\Http\Requests\Api\V1;

use App\Models\NumberSeries;
use Illuminate\Foundation\Http\FormRequest;

/** The document type is fixed; the next number can only go up, so a number is never issued twice. */
class UpdateNumberSeriesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', NumberSeries::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var NumberSeries $series */
        $series = $this->route('numberSeries');

        return [
            'prefix' => ['sometimes', 'nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9\-_\/.]*$/'],
            'year_reset' => ['sometimes', 'boolean'],
            'padding' => ['sometimes', 'integer', 'between:1,10'],
            'next_number' => ['sometimes', 'integer', 'min:'.$series->next_number, 'max:9999999999'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['next_number.min' => 'The next number cannot be lowered; a number is never reused.'];
    }

    /** @return array<string, mixed> */
    public function validated($key = null, $default = null): mixed
    {
        $data = parent::validated($key, $default);

        if (is_array($data) && array_key_exists('prefix', $data)) {
            $data['prefix'] = (string) $data['prefix'];
        }

        return $data;
    }
}
