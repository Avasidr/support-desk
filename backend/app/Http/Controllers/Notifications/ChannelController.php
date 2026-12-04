<?php

namespace App\Http\Controllers\Notifications;

use App\Http\Controllers\Controller;
use App\Services\Notifications\PersonalChannel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;

final class ChannelController extends Controller
{
    private function channel(Request $request): string
    {
        abort_unless(config('ticket_delivery.realtime') && config('broadcasting.connections.reverb.secret')
            && config('broadcasting.connections.reverb.key') && config('broadcasting.connections.reverb.app_id'), 503);
        $origin = $request->header('Origin');
        if ($origin === null && $request->isMethod('GET')) {
            $origin = $request->getSchemeAndHttpHost();
        }
        abort_unless($request->user('web')?->is_active && $origin === config('ticket_delivery.frontend'), 403);

        return PersonalChannel::name($request->user('web')->id, $request->session()->getId(), (int) $request->user('web')->session_version);
    }

    public function show(Request $request)
    {
        return response()->json(['data' => ['channel' => $this->channel($request)]])->header('Cache-Control', 'private, no-store');
    }

    public function authorizeChannel(Request $request)
    {
        $expected = $this->channel($request);
        $request->validate(['socket_id' => ['required', 'string', 'regex:/^\d{1,20}\.\d{1,20}$/D']]);
        abort_unless($request->input('channel_name') === 'private-'.$expected, 403);
        $broadcaster = Broadcast::connection('reverb');
        $broadcaster->channel('desk.{key}', fn ($user, $key) => $user->is($request->user('web')) && hash_equals($expected, 'desk.'.$key));

        return response()->json($broadcaster->auth($request))->header('Cache-Control', 'private, no-store');
    }
}
