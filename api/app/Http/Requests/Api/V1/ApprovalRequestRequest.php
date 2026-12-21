<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Approval;
use Illuminate\Foundation\Http\FormRequest;

/** Ask for approval of a quotation. */
class ApprovalRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('request', Approval::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['note' => ['nullable', 'string', 'max:1000']];
    }
}
