<?php

use App\Calculators\Definitions;
use App\Http\Middleware\EnsureActiveUser;
use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->web(append: [SecurityHeaders::class]);
        // Calculator texts are joined together (e.g. "First 50%" + " + rentals"), so their
        // leading/trailing spaces are meaningful and must not be trimmed.
        $textKeys = [];
        foreach (Definitions::titles() as $key => $title) {
            foreach (array_keys(Definitions::defaults($key)['texts']) as $t) {
                $textKeys["config.texts.$t"] = true;
            }
        }
        $middleware->trimStrings(except: array_keys($textKeys));
        $middleware->alias([
            'active' => EnsureActiveUser::class,
            'admin' => EnsureAdmin::class,
        ]);
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('home'));
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
