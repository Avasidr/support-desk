<?php

use App\Http\Controllers\Auth\SessionController;
use App\Http\Middleware\EnsureActiveUser;
use App\Http\Middleware\RequireSpaSession;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function () {
    Route::post('login', [SessionController::class, 'login'])
        ->middleware([RequireSpaSession::class, 'throttle:20,1']);

    Route::middleware(['auth:sanctum', RequireSpaSession::class])->group(function () {
        Route::get('me', [SessionController::class, 'me'])
            ->middleware(EnsureActiveUser::class);
        Route::post('logout', [SessionController::class, 'logout']);
    });
});
