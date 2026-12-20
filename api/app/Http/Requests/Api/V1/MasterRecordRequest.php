<?php

namespace App\Http\Requests\Api\V1;

use App\Models\ItemCategory;
use App\Models\MasterModel;
use App\Support\MasterData;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validates a master data record from its list's column definitions (config/master_data.php). */
abstract class MasterRecordRequest extends FormRequest
{
    abstract protected function ability(): string;

    abstract protected function partial(): bool;

    public function authorize(): bool
    {
        $spec = MasterData::spec((string) $this->route('list'));

        return $this->user()?->can($this->ability(), $this->current() ?? $spec['model']) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $spec = MasterData::spec((string) $this->route('list'));
        $rules = MasterData::rules($spec, $this->current(), $this->partial());

        // One rate per currency pair and day: the key columns together are unique among live rows.
        if (isset($spec['import_key'])) {
            $first = $spec['import_key'][0];
            $rules[$first][] = Rule::unique((new $spec['model'])->getTable(), $first)->whereNull('deleted_at')->ignore($this->current()?->getKey())
                ->where(function ($q) use ($spec): void {
                    foreach (array_slice($spec['import_key'], 1) as $c) {
                        $q->where($c, $this->input($c, $this->current()?->{$c}));
                    }
                });
        }

        // A category cannot be moved under itself or one of its own descendants.
        if ($spec['key'] === 'item_categories') {
            $rules['parent_id'][] = function (string $attribute, mixed $value, \Closure $fail): void {
                $self = $this->current()?->getKey();

                for ($id = $value; $self !== null && $id !== null; $id = ItemCategory::withTrashed()->whereKey($id)->value('parent_id')) {
                    if ((int) $id === $self) {
                        $fail('A category cannot sit under itself.');

                        return;
                    }
                }
            };
        }

        return $rules;
    }

    protected function current(): ?MasterModel
    {
        $record = $this->route('record');

        return $record instanceof MasterModel ? $record : null;
    }
}
