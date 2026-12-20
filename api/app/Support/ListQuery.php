<?php

namespace App\Support;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Server-side search, sort and filters for list and export endpoints. Only what the endpoint names is
 * accepted: `?search=`, `?sort=name` or `?sort=-name`, one query key per filter, `?per_page=` (max 100).
 */
final class ListQuery
{
    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<string>  $search  columns matched case-insensitively
     * @param  list<string>  $sortable
     * @param  array<string, Closure(Builder<TModel>, string): mixed>  $filters
     * @return Builder<TModel>
     */
    public static function apply(Builder $query, Request $request, array $search = [], array $sortable = [], array $filters = [], string $default = 'id'): Builder
    {
        $input = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'sort' => ['sometimes', 'nullable', 'string', Rule::in([...$sortable, ...array_map(fn (string $c) => "-{$c}", $sortable)])],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
            ...array_map(fn () => ['sometimes', 'nullable', 'string', 'max:100'], $filters),
        ]);

        $term = trim((string) ($input['search'] ?? ''));

        if ($term !== '' && $search !== []) {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $query->where(function (Builder $q) use ($search, $like): void {
                foreach ($search as $column) {
                    $q->orWhere($column, 'ilike', $like);
                }
            });
        }

        foreach ($filters as $name => $filter) {
            if (($input[$name] ?? '') !== '') {
                $filter($query, (string) $input[$name]);
            }
        }

        $sort = (string) ($input['sort'] ?? $default);
        $column = ltrim($sort, '-');
        $query->orderBy($column, str_starts_with($sort, '-') ? 'desc' : 'asc');

        // A stable order across pages when the sort column has ties.
        if ($column !== 'id') {
            $query->orderBy($query->getModel()->getKeyName());
        }

        return $query;
    }

    public static function perPage(Request $request, int $default = 15): int
    {
        return $request->integer('per_page', $default);
    }
}
