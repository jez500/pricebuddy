<?php

use App\Http\Middleware\KeepSsoRedirectOnSite;
use App\Services\Helpers\ScheduleHelper;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

$trustedProxies = env('TRUSTED_PROXIES', '*');

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withSchedule(function (Schedule $schedule) {
        // Register all scheduled jobs.
        ScheduleHelper::registerSchedule($schedule);
    })
    ->withMiddleware(function (Middleware $middleware) use ($trustedProxies) {
        // Trust the reverse proxy so forwarded headers (notably
        // X-Forwarded-Proto) are honoured. Without this, requests behind an
        // SSL-terminating proxy are seen as plain HTTP and absolute URLs such
        // as the Filament logout form action are generated over http://.
        $middleware->trustProxies(
            at: $trustedProxies === '*' ? '*' : explode(',', (string) $trustedProxies),
        );

        // Laravel sends guests to a route named "login", which this app does not have.
        // AuthenticateSession logs the user out after a password change, and the next
        // request then failed with "Route [login] not defined" (#236).
        $middleware->redirectGuestsTo(fn () => route('filament.admin.auth.login'));

        // The SSO plugin redirects to the Referer after a login. Keep that on this site.
        $middleware->appendToGroup('web', KeepSsoRedirectOnSite::class);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();

// Preserve the error_reporting level active at application startup. Laravel's
// HandleExceptions::bootstrap() overrides it with error_reporting(-1) during
// request bootstrapping. On PHP 8.4.21+, tempnam() in
// Illuminate\Filesystem\Filesystem::replace() — on the Blade view compilation
// hot path, hit by every page render including /admin/login — emits E_NOTICE
// ("file created in the system's temporary directory"). HandleExceptions::
// handleError() converts any E_NOTICE whose bit is set in error_reporting()
// into an ErrorException, which becomes an HTTP 500. INI-level changes cannot
// prevent this because HandleExceptions::bootstrap() calls error_reporting()
// at runtime.
//
// handleError() evaluates error_reporting() & $level at the moment each error
// occurs, not at bootstrap time. Restoring the startup level with E_NOTICE
// excluded in a service provider boot() — which runs after
// HandleExceptions::bootstrap() — makes that check false when tempnam() emits
// E_NOTICE later in the request, so the notice is not thrown and no 500
// occurs. No Laravel core files are modified.
//
// See handoff.md for the full root-cause analysis and empirical evidence.
$app->instance('php.error_reporting_startup', error_reporting());

return $app;
