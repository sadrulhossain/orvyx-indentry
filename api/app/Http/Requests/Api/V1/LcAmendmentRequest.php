<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

/** Record an amendment: what changed, and any new amount or dates, which are applied to the letter of credit. */
class LcAmendmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('letter_of_credit')) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'amended_on' => ['sometimes', 'date_format:Y-m-d'],
            'description' => ['required', 'string', 'max:2000'],
            'new_amount' => ['nullable', 'numeric', 'gt:0', 'lt:1000000000000000'],
            'new_expiry_date' => ['nullable', 'date_format:Y-m-d'],
            'new_latest_shipment_date' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function ($validator): void {
            $lc = $this->route('letter_of_credit');

            if (! in_array($lc->status, ['accepted', 'amendment_requested', 'amended', 'expired'], true)) {
                $validator->errors()->add('status', 'Only a letter of credit its bank has accepted can be amended.');

                return;
            }

            if ($validator->errors()->hasAny(['new_expiry_date', 'new_latest_shipment_date'])) {
                return;
            }

            $expiry = $this->input('new_expiry_date') ?? $lc->expiry_date->toDateString();
            $latest = $this->input('new_latest_shipment_date') ?? $lc->latest_shipment_date?->toDateString();

            if ($expiry < $lc->issue_date->toDateString()) {
                $validator->errors()->add('new_expiry_date', 'The expiry date cannot be before the issue date.');
            }

            if ($latest && $latest > $expiry) {
                $validator->errors()->add('new_latest_shipment_date', 'The latest shipment date cannot be after the expiry date.');
            }

            if ($lc->status === 'expired' && $expiry < today()->toDateString()) {
                $validator->errors()->add('new_expiry_date', 'An expired letter of credit needs a new expiry date in the future.');
            }
        }];
    }
}
