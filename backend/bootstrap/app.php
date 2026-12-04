<?php

use App\Http\Middleware\EnsureActiveUser;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

// The parallel coordinator boots this file before any PHPUnit test case.
if (PHP_SAPI === 'cli' && ! empty($_SERVER['LARAVEL_PARALLEL_TESTING'])) {
    throw new RuntimeException('Support Desk requires single-process database tests.');
}

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();
        $middleware->prependToPriorityList(SubstituteBindings::class, EnsureActiveUser::class);
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api/*') ? null : route('login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());
        $exceptions->respond(function (Response $response, Throwable $error, Request $request) {
            if ($request->is('api/tickets', 'api/tickets/*', 'api/notifications', 'api/notifications/*', 'api/realtime/*', 'api/broadcasting/*', 'api/dashboard/*', 'api/admin/*') && $response instanceof JsonResponse && ! $error instanceof ValidationException) {
                $status = $response->getStatusCode();
                $response->setData(['message' => Response::$statusTexts[$status] ?? ($status === 419 ? 'Session or CSRF token expired.' : 'Request failed.')]);
            }

            return $response;
        });
    })->create();
