<?php

declare(strict_types=1);

use App\Http\Controllers\ProntoController;
use App\Http\ProblemDetails;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        commands: __DIR__.'/../routes/console.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        health: '/up',
        then: fn () => Route::get('/pronto', ProntoController::class),
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Não há tela de login: sem isto, quem chega sem token recebe 500, e não 401.
        $middleware->redirectGuestsTo(fn () => null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        $exceptions->render(fn (Throwable $erro, Request $request) => ProblemDetails::deExcecao($erro, $request));
    })->create();
