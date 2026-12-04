<?php

namespace App\Services\Notifications;

use Illuminate\Support\Facades\DB;

final class PersonalChannel
{
    public static function name(int $userId, string $sessionId): string
    {
        return 'desk.'.hash_hmac('sha256', "ticket-channel|{$userId}|{$sessionId}", config('app.key'));
    }

    public static function sessions()
    {
        return DB::table('sessions')->whereNotNull('user_id')
            ->where('last_activity', '>', now()->timestamp - 60 * config('session.lifetime'));
    }
}
