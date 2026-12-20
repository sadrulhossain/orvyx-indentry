<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\MasterModel;
use App\Support\Csv;
use App\Support\CsvImport;
use App\Support\MasterData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MasterDataCsvController extends Controller
{
    /** Export a list as CSV (same search and filters as the list; references are written as the other row's code) */
    public function export(Request $request, string $list): StreamedResponse
    {
        $spec = MasterData::spec($list);
        Gate::authorize('viewAny', $spec['model']);

        $request->query->remove('per_page');
        $request->query->remove('all');
        $query = $spec['model']::query()->with(array_column(array_column(MasterData::refs($spec), 'ref'), 'as'));
        $query = app(MasterDataController::class)->filtered($query, $request, $spec);

        $headers = array_map(fn (string $column, array $def) => MasterData::csvName($column, $def), array_keys($spec['columns']), $spec['columns']);

        return Csv::download("{$list}.csv", $headers, $query->lazy()->map(fn (MasterModel $row) => array_map(
            fn (string $column, array $def) => match ($def['type']) {
                'ref' => $row->{$def['ref']['as']}?->code,
                'bool' => $row->{$column} ? 'yes' : 'no',
                default => $row->{$column},
            },
            array_keys($spec['columns']),
            $spec['columns'],
        )));
    }

    /**
     * Import a list from CSV
     *
     * The first line names the columns (the same as the export). All or nothing: `errors` lists each bad line with its
     * column and problem. Lists with a natural key (exchange rates) update the existing row instead of failing.
     */
    public function import(Request $request, string $list): JsonResponse
    {
        $spec = MasterData::spec($list);
        Gate::authorize('create', $spec['model']);
        $file = $request->validate(['file' => ['required', 'file', 'extensions:csv', 'max:1024']])['file'];

        $rules = [];
        $unique = [];

        foreach ($spec['columns'] as $column => $def) {
            $name = MasterData::csvName($column, $def);
            $rules[$name] = $this->importRules($spec, $column, $def);

            if (($def['unique'] ?? false) && $def['type'] !== 'ref') {
                $unique[] = $name;
            }
        }

        $report = CsvImport::run($file, $rules, function (array $row) use ($spec): void {
            $values = [];

            foreach ($spec['columns'] as $column => $def) {
                $value = $row[MasterData::csvName($column, $def)] ?? null;
                $values[$column] = match ($def['type']) {
                    'ref' => MasterData::idByCode($def['ref']['list'], $value),
                    'bool' => $value === null ? true : in_array(strtolower($value), ['1', 'yes', 'true'], true),
                    default => $value,
                };
            }

            if (isset($spec['import_key'])) {
                $spec['model']::query()->updateOrCreate(array_intersect_key($values, array_flip($spec['import_key'])), $values);
            } else {
                $spec['model']::query()->create($values);
            }
        }, unique: $unique);

        return response()->json(['data' => $report], $report['errors'] === [] ? 200 : 422);
    }

    /**
     * @param  array<string, mixed>  $spec
     * @param  array<string, mixed>  $def
     * @return list<mixed>
     */
    private function importRules(array $spec, string $column, array $def): array
    {
        $rules = [$def['required'] ? 'required' : 'nullable'];

        switch ($def['type']) {
            case 'ref':
                $other = MasterData::model($def['ref']['list']);
                $rules[] = Rule::exists((new $other)->getTable(), 'code')->whereNull('deleted_at');

                foreach ($def['rules'] ?? [] as $rule) {
                    // "different:from_currency_id" names an input column; in a CSV that column is called from_currency_code.
                    if (is_string($rule) && str_starts_with($rule, 'different:')) {
                        $rules[] = 'different:'.MasterData::csvName(substr($rule, 10), $spec['columns'][substr($rule, 10)]);
                    }
                }

                return $rules;
            case 'bool':
                return [...$rules, 'in:1,0,yes,no,true,false'];
            case 'int':
                $rules[] = 'integer';
                break;
            case 'date':
                $rules[] = 'date_format:Y-m-d';
                break;
            case 'decimal':
                $rules[] = 'numeric';
                break;
            default:
                $rules[] = 'string';
        }

        foreach ($def['rules'] ?? [] as $rule) {
            $rules[] = $rule;
        }

        if (($def['unique'] ?? false)) {
            $rules[] = Rule::unique((new $spec['model'])->getTable(), $column)->whereNull('deleted_at');
        }

        return array_values(array_filter($rules, fn ($r) => ! ($r === 'boolean')));
    }
}
