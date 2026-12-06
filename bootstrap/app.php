<?php

use App\Exceptions\ApiException;
use App\Http\Middleware\CheckRole;
use App\Http\Middleware\EnsureCompany;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withBroadcasting(
        __DIR__.'/../routes/channels.php',
      ['prefix' => 'api', 'middleware' => ['auth:sanctum']]
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();

        $middleware->alias([
            'role' => CheckRole::class,
            'ensure.company' => EnsureCompany::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (ApiException $e, Request $request): ?Response {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'errors' => [
                    'code' => $e->errorCode->value,
                ],
            ], $e->status);
        });
    })->create();