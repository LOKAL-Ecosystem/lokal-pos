<?php

use Laravel\Fortify\Features;

return [
    'guard' => 'web',
    'passwords' => 'users',
    'username' => 'email',
    'email' => 'email',
    'lowercase_usernames' => true,
    'home' => '/',

    // Headless: JSON endpoints under api/v1/auth, no server-rendered views.
    'prefix' => 'api/v1/auth',
    'domain' => null,
    'middleware' => ['web'],
    'views' => false,

    'limiters' => [
        'login' => 'login',
    ],

    // Accounts are created by administrators, so there is no public registration.
    'features' => [
        Features::resetPasswords(),
    ],
];
