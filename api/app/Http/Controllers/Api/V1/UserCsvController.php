<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Csv;
use App\Support\CsvImport;
use App\Support\UserList;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UserCsvController extends Controller
{
    /** Export users as CSV (same search, sort and filters as the list) */
    public function export(Request $request): StreamedResponse
    {
        Gate::authorize('viewAny', User::class);
        $query = UserList::query($request)->with('roles');

        return Csv::download('users.csv', ['name', 'email', 'status', 'roles'], $query->lazy()->map(fn (User $user) => [
            $user->name,
            $user->email,
            $user->isSuspended() ? 'suspended' : 'active',
            $user->roles->pluck('name')->implode(', '),
        ]));
    }

    /**
     * Import users from CSV
     *
     * Columns `name`, `email`, `password`. All or nothing: `errors` lists each bad line. Roles are assigned afterwards.
     */
    public function import(Request $request): JsonResponse
    {
        Gate::authorize('create', User::class);
        $file = $request->validate(['file' => ['required', 'file', 'extensions:csv', 'max:1024']])['file'];

        $report = CsvImport::run($file, [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:12', 'max:255'],
        ], fn (array $row) => User::query()->create($row), unique: ['email']);

        return response()->json(['data' => $report], $report['errors'] === [] ? 200 : 422);
    }
}
