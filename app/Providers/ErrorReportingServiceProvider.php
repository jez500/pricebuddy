<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

/**
 * Works around PHP 8.4.21+ emitting E_NOTICE from tempnam() without a directory
 * argument (filesystem fallback to the system temporary directory).
 *
 * Laravel converts any E_NOTICE whose bit is set in error_reporting() into an
 * ErrorException (HandleExceptions::handleError()), and
 * HandleExceptions::bootstrap() sets error_reporting(-1). Because
 * Filesystem::replace() calls tempnam() during Blade view compilation, any page
 * render — such as /admin/login — previously resulted in an HTTP 500.
 *
 * handleError() evaluates error_reporting() & $level at the moment each error
 * occurs, not at bootstrap time. Restoring error_reporting() with E_NOTICE
 * excluded in boot() — which runs after HandleExceptions::bootstrap() — makes
 * that check false when tempnam() emits E_NOTICE later in the request, so the
 * notice is not thrown and no 500 occurs.
 *
 * The startup error_reporting level is captured in bootstrap/app.php before
 * HandleExceptions::bootstrap() overrides it, and exposed as the
 * 'php.error_reporting_startup' application instance. No Laravel core files
 * are modified.
 *
 * @see handoff.md
 */
class ErrorReportingServiceProvider extends ServiceProvider
{
    /**
     * Restore the startup error_reporting level with E_NOTICE excluded.
     *
     * Runs after HandleExceptions::bootstrap() has set error_reporting(-1), so
     * tempnam() E_NOTICE emissions during Blade view compilation later in the
     * request are not converted to ErrorException and do not produce 500s.
     */
    public function boot(): void
    {
        $startup = $this->app->make('php.error_reporting_startup');

        if (is_int($startup)) {
            error_reporting($startup & ~E_NOTICE);
        }
    }

    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }
}
