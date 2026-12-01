<?php

use App\Providers\AppServiceProvider;
use App\Providers\ErrorReportingServiceProvider;
use App\Providers\Filament\AdminPanelProvider;

return [
    AppServiceProvider::class,
    // Restores error_reporting with E_NOTICE excluded so PHP 8.4.21+ tempnam()
    // E_NOTICE (Blade compile path) is not converted to ErrorException → 500.
    ErrorReportingServiceProvider::class,
    AdminPanelProvider::class,
];
