<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** The user list's search, sort and filters, shared by the list and its CSV export. */
final class UserList
{
    /** @return Builder<User> */
    public static function query(Request $request): Builder
    {
        return ListQuery::apply(
            User::query(),
            $request,
            search: ['name', 'email'],
            sortable: ['name', 'email', 'created_at'],
            filters: ['status' => fn (Builder $q, string $status) => $status === 'suspended' ? $q->whereNotNull('suspended_at') : $q->whereNull('suspended_at')],
        );
    }
}
