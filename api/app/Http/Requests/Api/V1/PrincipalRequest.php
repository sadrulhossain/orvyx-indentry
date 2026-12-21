<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Principal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create (POST) and update (PATCH) of a principal; update takes only the fields sent. */
class PrincipalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can($this->isMethod('POST') ? 'create' : 'update', $this->route('principal') ?? Principal::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $some = $this->isMethod('POST') ? [] : ['sometimes'];

        return [
            'code' => [...$some, 'required', 'string', 'max:30', 'regex:/^[A-Za-z0-9._\-\/]+$/', Rule::unique('principals', 'code')->whereNull('deleted_at')->ignore($this->route('principal'))],
            'name' => [...$some, 'required', 'string', 'max:160'],
            'country_id' => ['nullable', 'integer', Rule::exists('countries', 'id')->whereNull('deleted_at')],
            'address' => ['nullable', 'string', 'max:500'],
            'rating' => ['nullable', 'integer', 'between:1,5'],
            'status' => [...$some, 'required', Rule::in(config('parties.principal_statuses'))],
            'pi_required' => [...$some, 'required', 'boolean'],
            'default_pi_format' => [...$some, 'required', Rule::in(array_keys(config('parties.pi_formats')))],
            'bb_permission_number' => ['nullable', 'string', 'max:60'],
            'bb_permission_expires_on' => ['nullable', 'date_format:Y-m-d', 'required_with:bb_permission_number'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
