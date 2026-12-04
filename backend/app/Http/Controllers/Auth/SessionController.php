<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Resources\AuthenticatedUserResource;
use App\Models\User;
use App\Services\Authorization\DomainLocks;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SessionController extends Controller
{
    public function login(Request $request): AuthenticatedUserResource
    {
        $email = $request->input('email');
        if (is_string($email)) {
            $request->merge(['email' => Str::lower(trim($email))]);
        }

        $credentials = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:1024'],
        ]);

        $key = 'auth-login:'.hash('sha256', $credentials['email'].'|'.$request->ip());
        if (RateLimiter::tooManyAttempts($key, 5)) {
            abort(429, 'Too many login attempts.', [
                'Retry-After' => (string) RateLimiter::availableIn($key),
            ]);
        }

        $guard = Auth::guard('web');
        $user = DB::transaction(function () use ($guard, $credentials) {
            $id = User::where('email', $credentials['email'])->value('id');
            DomainLocks::users([$id]);
            if (! $guard->attempt($credentials + ['id' => $id, 'is_active' => true])) {
                return null;
            }
            $user = $guard->user();
            $user->forceFill(['last_login_at' => now()])->saveOrFail();

            return $user;
        });
        if (! $user) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages([
                'email' => [__('auth.failed')],
            ]);
        }

        $request->session()->regenerate();
        $request->session()->put('account_version', (int) $user->session_version);
        RateLimiter::clear($key);

        return new AuthenticatedUserResource($user);
    }

    public function me(Request $request): AuthenticatedUserResource
    {
        return new AuthenticatedUserResource($request->user());
    }

    public function logout(Request $request): Response
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }
}
