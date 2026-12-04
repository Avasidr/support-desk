<?php

namespace App\Providers;

use App\Policies\AdministrationPolicy;
use App\Services\Authorization\TicketAccess;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('administer', [AdministrationPolicy::class, 'manage']);
        RateLimiter::for('attachment-uploads', fn (Request $request) => Limit::perMinute(10)->by($request->user()->id));
        Route::bind('ticket', function (string $publicId) {
            return app(TicketAccess::class)->visibleTickets(request()->user())
                ->where('public_id', strtoupper($publicId))->firstOrFail();
        });
    }
}
