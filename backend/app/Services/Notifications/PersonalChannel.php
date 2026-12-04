<?php

namespace App\Services\Notifications;

use Illuminate\Support\Facades\DB;

final class PersonalChannel
{
    public static function name(int $userId, string $sessionId, int $version = 0): string
    {
        $key = "ticket-channel|{$userId}|{$sessionId}";

        return 'desk.'.hash_hmac('sha256', $version ? "$key|$version" : $key, config('app.key'));
    }

    public static function sessions()
    {
        return DB::table('sessions')->whereNotNull('user_id')
            ->where('last_activity', '>', now()->timestamp - 60 * config('session.lifetime'));
    }
}
