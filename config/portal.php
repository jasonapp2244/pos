<?php

return [
    // Obscure URL prefix for the admin panel, e.g. "cp-x7k2" → /cp-x7k2/...
    'admin_path' => trim((string) env('ADMIN_PATH', 'cp-admin'), '/'),

    // Used only by the database seeder to create the first admin account.
    'admin_email' => env('ADMIN_EMAIL'),
    'admin_password' => env('ADMIN_PASSWORD'),

    // Local development only: show one-click demo logins on the sign-in page.
    // Ignored unless APP_ENV=local, so it can never leak in production.
    'show_demo_logins' => (bool) env('SHOW_DEMO_LOGINS', false),
    'demo_user_email' => env('DEMO_USER_EMAIL'),
    'demo_user_password' => env('DEMO_USER_PASSWORD'),

    // Failed logins allowed per minute for one email + IP pair.
    'login_attempts_per_minute' => 5,
];
