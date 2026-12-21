<?php

namespace App\Http\Requests\Api\V1;

use App\Models\LetterOfCredit;
use App\Models\Order;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Record (POST, against an order) and correct (PATCH) a letter of credit. After its bank accepts it, changes are recorded as amendments instead. */
class LetterOfCreditRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can($this->isMethod('POST') ? 'create' : 'update', $this->route('letter_of_credit') ?? LetterOfCredit::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $some = $this->isMethod('POST') ? [] : ['sometimes'];
        $current = $this->route('letter_of_credit');

        return [
            'lc_number' => [...$some, 'required', 'string', 'max:60', Rule::unique('letters_of_credit', 'lc_number')->whereNull('deleted_at')->ignore($current?->id)],
            'issuing_bank' => [...$some, 'required', 'string', 'max:120'],
            'advising_bank' => ['nullable', 'string', 'max:120'],
            'amount' => [...$some, 'required', 'numeric', 'gt:0', 'lt:1000000000000000'],
            'currency_id' => [...$some, 'required', 'integer', Rule::exists('currencies', 'id')->whereNull('deleted_at')],
            'issue_date' => [...$some, 'required', 'date_format:Y-m-d'],
            'expiry_date' => [...$some, 'required', 'date_format:Y-m-d'],
            'latest_shipment_date' => ['nullable', 'date_format:Y-m-d'],
            'tolerance_percent' => ['sometimes', 'numeric', 'between:0,100'],
            'partial_shipment_allowed' => ['sometimes', 'boolean'],
            'transshipment_allowed' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $lc = $this->route('letter_of_credit');

            if ($lc instanceof LetterOfCredit) {
                if ($lc->status !== 'received') {
                    $validator->errors()->add('status', 'Only a letter of credit that has not been accepted yet can be edited. Record an amendment instead.');

                    return;
                }
            } elseif ($this->route('order') instanceof Order && in_array($this->route('order')->status, ['cancelled', 'completed'], true)) {
                $validator->errors()->add('order', 'This order is closed.');
            }

            if ($validator->errors()->hasAny(['issue_date', 'expiry_date', 'latest_shipment_date'])) {
                return;
            }

            $issue = $this->input('issue_date', $lc?->issue_date?->toDateString());
            $expiry = $this->input('expiry_date', $lc?->expiry_date?->toDateString());
            $latest = $this->has('latest_shipment_date') ? $this->input('latest_shipment_date') : $lc?->latest_shipment_date?->toDateString();

            if ($issue && $expiry && $expiry < $issue) {
                $validator->errors()->add('expiry_date', 'The expiry date cannot be before the issue date.');
            }

            if ($latest && $expiry && $latest > $expiry) {
                $validator->errors()->add('latest_shipment_date', 'The latest shipment date cannot be after the expiry date.');
            }
        }];
    }
}
