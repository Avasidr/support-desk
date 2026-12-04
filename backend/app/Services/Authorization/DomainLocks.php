<?php

namespace App\Services\Authorization;

use Illuminate\Support\Facades\DB;

/** All callers hold a transaction. Acquire ticket rows first, then user keys, then department keys. */
final class DomainLocks
{
    public static function users(array $shared, array $exclusive = []): void
    {
        self::acquire('user', $shared, $exclusive);
    }

    public static function departments(array $shared, array $exclusive = []): void
    {
        self::acquire('department', $shared, $exclusive);
    }

    private static function acquire(string $scope, array $shared, array $exclusive): void
    {
        $keys = array_unique(array_filter(array_merge($shared, $exclusive)));
        sort($keys, SORT_NUMERIC);
        foreach ($keys as $id) {
            $function = in_array($id, $exclusive) ? 'pg_advisory_xact_lock' : 'pg_advisory_xact_lock_shared';
            DB::selectOne("SELECT $function(hashtextextended(?, 0))", ["desk:$scope:$id"], false);
        }
    }
}
