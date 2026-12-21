<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Buyer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Turn a lead's prospect into a buyer. Needs both leads.convert and buyers.create. */
class LeadConvertRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return ($user?->can('convert', $this->route('lead')) ?? false) && $user->can('create', Buyer::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'code' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9._\-\/]+$/', Rule::unique('buyers', 'code')->whereNull('deleted_at')],
        ];
    }
}
