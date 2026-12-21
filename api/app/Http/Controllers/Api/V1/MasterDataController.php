<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreMasterRecordRequest;
use App\Http\Requests\Api\V1\UpdateMasterRecordRequest;
use App\Http\Resources\Api\V1\MasterRecordResource;
use App\Models\MasterModel;
use App\Support\ListQuery;
use App\Support\MasterData;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Every master data list (item categories, units, currencies, ports...) through one controller.
 * What a list holds and who may use it comes from config/master_data.php; routes are /master/{list}.
 */
class MasterDataController extends Controller
{
    /**
     * List records
     *
     * `?search=`, `?sort=` (`-` for descending), `?active=1|0`, one `?<column>=` filter per reference column,
     * `?per_page=` (max 100). `?all=1` returns up to 1000 rows without paging, for pick lists.
     */
    public function index(Request $request, string $list): AnonymousResourceCollection
    {
        $spec = MasterData::spec($list);
        Gate::authorize('viewAny', $spec['model']);

        $query = $this->filtered($spec['model']::query()->with(array_column(array_column(MasterData::refs($spec), 'ref'), 'as')), $request, $spec);

        return MasterRecordResource::collection($request->boolean('all') ? $query->limit(1000)->get() : $query->paginate(ListQuery::perPage($request)));
    }

    /**
     * Search, sort and filters of the list, shared with the CSV export.
     *
     * @param  Builder<MasterModel>  $query
     * @param  array<string, mixed>  $spec
     * @return Builder<MasterModel>
     */
    public function filtered(Builder $query, Request $request, array $spec): Builder
    {
        $filters = [];

        if (isset($spec['columns']['active'])) {
            $filters['active'] = fn (Builder $q, string $v) => $q->where('active', $v === '1');
        }

        foreach (MasterData::refs($spec) as $column => $def) {
            $filters[$column] = fn (Builder $q, string $v) => $q->where($column, (int) $v);
        }

        return ListQuery::apply(
            $query,
            $request,
            search: $spec['search'],
            sortable: [...array_keys($spec['columns']), 'id'],
            filters: $filters,
            default: array_key_first($spec['columns']) === 'rate_date' ? '-rate_date' : (isset($spec['columns']['code']) ? 'code' : 'id'),
        );
    }

    /** Show a record */
    public function show(string $list, MasterModel $record): MasterRecordResource
    {
        Gate::authorize('view', $record);

        return new MasterRecordResource($record->loadMissing($this->relations($list)));
    }

    /** Create a record */
    public function store(StoreMasterRecordRequest $request, string $list): MasterRecordResource
    {
        $record = MasterData::model($list)::query()->create($request->validated());

        return new MasterRecordResource($record->load($this->relations($list)));
    }

    /** Update a record */
    public function update(UpdateMasterRecordRequest $request, string $list, MasterModel $record): MasterRecordResource
    {
        $record->update($request->validated());

        return new MasterRecordResource($record->load($this->relations($list)));
    }

    /** Delete a record (soft delete; refused while other records still point at it) */
    public function destroy(string $list, MasterModel $record): Response
    {
        Gate::authorize('delete', $record);
        $spec = MasterData::spec($list);

        // used_by names a table (a master list or a party table); soft-deleted rows do not count.
        foreach ($spec['used_by'] ?? [] as [$other, $column]) {
            abort_if(
                DB::table($other)->where($column, $record->getKey())->whereNull('deleted_at')->exists(),
                422,
                'This record is still used by '.strtolower(config("master_data.lists.{$other}.label", str_replace('_', ' ', $other))).'.',
            );
        }

        $record->delete();

        return response()->noContent();
    }

    /** @return list<string> */
    private function relations(string $list): array
    {
        return array_column(array_column(MasterData::refs(MasterData::spec($list)), 'ref'), 'as');
    }
}
