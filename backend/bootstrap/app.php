<?php

use App\Shared\Domain\DomainException;
use App\Shared\Http\Middleware\RequestContextMiddleware;
use App\Shared\Infrastructure\Http\ProblemDetails;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Sentry\Laravel\Integration;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        apiPrefix: '',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(RequestContextMiddleware::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        Integration::handles($exceptions);
        $exceptions->render(function (DomainException $e, Request $request) {
            return ProblemDetails::fromDomainException($e, $request);
        });
    })->create();
