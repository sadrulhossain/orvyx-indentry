<?php

namespace App\Support;

use App\Models\MasterModel;
use Illuminate\Validation\Rule;

/** Lookups into config/master_data.php. */
final class MasterData
{
    /** @return array<string, mixed> 404 when the list is unknown or its module is switched off by the licence */
    public static function spec(string $list): array
    {
        $spec = config("master_data.lists.{$list}");

        abort_if($spec === null || ! Licence::enabled($spec['module']), 404);

        return $spec + ['key' => $list];
    }

    /** @return class-string<MasterModel> */
    public static function model(string $list): string
    {
        return config("master_data.lists.{$list}.model");
    }

    /**
     * @param  array<string, mixed>  $spec
     * @return array<string, array<string, mixed>> columns that point at another list, by column name */
    public static function refs(array $spec): array
    {
        return array_filter($spec['columns'], fn (array $c) => $c['type'] === 'ref');
    }

    /**
     * The CSV header of a column: a reference is written as the other row's code.
     *
     * @param  array<string, mixed>  $def
     */
    public static function csvName(string $column, array $def): string
    {
        return $def['type'] === 'ref' ? $def['ref']['as'].'_code' : $column;
    }

    /**
     * Validation rules for one list from its column definitions.
     *
     * @param  array<string, mixed>  $spec
     * @return array<string, list<mixed>>
     */
    public static function rules(array $spec, ?MasterModel $current = null, bool $partial = false): array
    {
        $table = (new $spec['model'])->getTable();
        $rules = [];

        foreach ($spec['columns'] as $column => $def) {
            $list = [$partial ? 'sometimes' : null, $def['required'] ? 'required' : 'nullable'];

            $list[] = match ($def['type']) {
                'string', 'text' => 'string',
                'int', 'ref' => 'integer',
                'bool' => 'boolean',
                'date' => 'date_format:Y-m-d',
                default => 'numeric', // decimal
            };

            if ($def['type'] === 'ref') {
                $list[] = Rule::exists((new (self::model($def['ref']['list'])))->getTable(), 'id')->whereNull('deleted_at');
            }

            foreach ($def['rules'] ?? [] as $rule) {
                $list[] = $rule;
            }

            if ($def['unique'] ?? false) {
                $list[] = Rule::unique($table, $column)->whereNull('deleted_at')->ignore($current?->getKey());
            }

            $rules[$column] = array_values(array_filter($list));
        }

        return $rules;
    }

    /** Case-insensitive finder of a row by its code, for CSV references. */
    public static function idByCode(string $list, ?string $code): ?int
    {
        return $code === null ? null : self::model($list)::query()->where('code', $code)->value('id');
    }
}
