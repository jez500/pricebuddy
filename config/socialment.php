<?php

use App\Models\User;

// Config for chrisreedio/socialment, used for OIDC single sign-on.
// Providers are registered in AdminPanelProvider, see also config/oidc.php
return [
    'providers' => [],

    'view' => [
        'prompt' => 'or',
        'providers-list' => 'filament.auth.sso-providers',
        'login-error' => 'filament.auth.sso-error',
    ],

    'models' => [
        'user' => User::class,
    ],
];
