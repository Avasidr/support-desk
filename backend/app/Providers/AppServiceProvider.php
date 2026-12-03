<?php

namespace App\Providers;

use App\Services\Authorization\TicketAccess;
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
        Route::bind('ticket', function (string $publicId) {
            return app(TicketAccess::class)->visibleTickets(request()->user())
                ->where('public_id', strtoupper($publicId))->firstOrFail();
        });
    }
}
