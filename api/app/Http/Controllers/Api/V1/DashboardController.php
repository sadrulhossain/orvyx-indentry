<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Role;

class DashboardController extends Controller
{
    /**
     * Dashboard counts
     *
     * Row counts for every module the user may view. Modules the user cannot view are left out.
     * With `audit.view`, `series.changes_by_day` counts audit entries for each of the last 14 days.
     */
    public function __invoke(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $counts = [];

        if ($user->can('users.view')) {
            $counts['users'] = User::query()->count();
        }

        if ($user->can('roles.view')) {
            $counts['roles'] = Role::query()->where('guard_name', 'api')->count();
        }

        $series = $user->can('audit.view') ? ['changes_by_day' => $this->changesByDay()] : [];

        return response()->json(['data' => $counts, 'series' => (object) $series]);
    }

    /** @return list<array{date: string, count: int}> oldest first, days without entries included */
    private function changesByDay(): array
    {
        $from = now()->subDays(13)->startOfDay();
        $totals = AuditLog::query()->toBase()
            ->where('created_at', '>=', $from)
            ->selectRaw('created_at::date as day, count(*) as total')
            ->groupByRaw('1')
            ->pluck('total', 'day');

        return array_map(function (int $i) use ($from, $totals): array {
            $date = $from->copy()->addDays($i)->toDateString();

            return ['date' => $date, 'count' => (int) ($totals[$date] ?? 0)];
        }, range(0, 13));
    }
}
