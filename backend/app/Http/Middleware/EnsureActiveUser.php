<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user, 401);

        $revoked = $request->hasSession() && (int) $request->session()->get('account_version', 0) !== (int) $user->session_version;
        if (! $user->is_active || $revoked) {
            if ($request->hasSession()) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            abort($revoked ? 401 : 403);
        }

        return $next($request);
    }
}
