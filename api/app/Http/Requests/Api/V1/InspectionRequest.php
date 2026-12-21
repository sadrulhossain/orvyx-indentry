<?php

namespace App\Http\Requests\Api\V1;

use App\Models\BuyerFactory;
use App\Models\Inspection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Create (POST) and update (PATCH) of an inspection. The code and the status are not set here; use the complete and cancel actions.
 * `lines` (the checklist), when sent, replaces the existing ones. A finished or cancelled inspection is read-only.
 */
class InspectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can($this->isMethod('POST') ? 'create' : 'update', $this->route('inspection') ?? Inspection::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $some = $this->isMethod('POST') ? [] : ['sometimes'];
        $live = fn (string $table) => ['nullable', 'integer', Rule::exists($table, 'id')->whereNull('deleted_at')];

        return [
            'type' => [...$some, 'required', Rule::in(array_keys(config('approvals.inspection_types')))],
            'quotation_id' => $live('quotations'),
            'buyer_id' => [...$some, 'required', 'integer', Rule::exists('buyers', 'id')->whereNull('deleted_at')],
            'principal_id' => $live('principals'),
            'buyer_factory_id' => $live('buyer_factories'),
            'inspector_name' => ['nullable', 'string', 'max:120'],
            'scheduled_on' => [...$some, 'required', 'date_format:Y-m-d'],
            'location' => ['nullable', 'string', 'max:255'],
            'findings' => ['nullable', 'string', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['sometimes', 'array', 'max:100'],
            'lines.*.description' => ['required', 'string', 'max:255'],
            'lines.*.qty_inspected' => ['nullable', 'numeric', 'gte:0', 'lt:100000000000'],
            'lines.*.qty_accepted' => ['nullable', 'numeric', 'gte:0', 'lt:100000000000'],
            'lines.*.qty_rejected' => ['nullable', 'numeric', 'gte:0', 'lt:100000000000'],
            'lines.*.remark' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $inspection = $this->route('inspection');

            if ($inspection instanceof Inspection && $inspection->status !== 'planned') {
                $validator->errors()->add('status', 'Only a planned inspection can be edited.');

                return;
            }

            $buyerId = $this->input('buyer_id', $inspection?->buyer_id);
            $factoryId = $this->input('buyer_factory_id', $inspection?->buyer_factory_id);

            if ($factoryId && ! BuyerFactory::query()->whereKey($factoryId)->where('buyer_id', $buyerId)->exists()) {
                $validator->errors()->add('buyer_factory_id', 'That factory does not belong to this buyer.');
            }

            foreach ((array) $this->input('lines', []) as $i => $line) {
                $inspected = $line['qty_inspected'] ?? null;

                if (is_numeric($inspected) && $inspected >= 0 && (float) ($line['qty_accepted'] ?? 0) + (float) ($line['qty_rejected'] ?? 0) > (float) $inspected) {
                    $validator->errors()->add("lines.$i.qty_accepted", 'Accepted plus rejected cannot be more than the quantity inspected.');
                }
            }
        }];
    }
}
