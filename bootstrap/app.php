<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Http\Middleware\HandleCors;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        health: '/up',
        // No middleware group: intake has no sessions, cookies or CSRF.
        then: fn() => Route::group([], base_path('routes/intake.php')),
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->remove([
            // The legacy code treats "", "0" and a missing value differently, so input must arrive untouched.
            TrimStrings::class,
            ConvertEmptyStringsToNull::class,
            // Each endpoint brings its own CORS rules when it moves here.
            HandleCors::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {})
    ->create();
