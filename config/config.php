<?php
// ---------------------------------------------------------------
//  config/config.php  —  Variables d'environnement
//  Renommer .env.example en .env et ne jamais committer .env
// ---------------------------------------------------------------
return [
    'db' => [
        'host'    => getenv('DB_HOST')    ?: 'localhost',
        'port'    => getenv('DB_PORT')    ?: '3306',
        'name'    => getenv('DB_NAME')    ?: 'hubspot',
        'user'    => getenv('DB_USER')    ?: 'root',
        'pass'    => getenv('DB_PASS')    ?: '',
        'charset' => 'utf8mb4',
    ],
    'jwt' => [
        'secret'  => getenv('JWT_SECRET') ?: 'change-this-secret-in-production',
        'ttl'     => (int)(getenv('JWT_TTL') ?: 31536000), // secondes (365 j) — renouvelé à chaque ouverture de l'app via POST /auth/refresh
        'issuer'  => getenv('APP_URL')    ?: 'https://hubspot.local',
    ],
    'app' => [
        'url'       => getenv('APP_URL')       ?: 'http://localhost',
        'env'       => getenv('APP_ENV')       ?: 'production',
        'debug'     => getenv('APP_DEBUG')     === 'true',
        'cors_origin' => getenv('CORS_ORIGIN') ?: 'http://localhost:5173',
        // Who can create an account (REGISTRATION in .env):
        //   open   → anyone (public app)
        //   invite → first account is free, then only a logged-in user can create one (default)
        //   closed → nobody once the first account exists
        'registration' => getenv('REGISTRATION') ?: 'invite',
        // Days between "delete my account" and the real deletion (the user can cancel meanwhile).
        'deletion_grace_days' => max(0, (int)(getenv('DELETION_GRACE_DAYS') !== false && getenv('DELETION_GRACE_DAYS') !== '' ? getenv('DELETION_GRACE_DAYS') : 14)),
        // Fallback timezone for users who haven't sent theirs yet.
        'timezone'     => getenv('APP_TIMEZONE') ?: 'Africa/Porto-Novo',
    ],
    // Sender of emails sent with PHP mail() (forgot password). On shared hosting the
    // address must exist on your domain (e.g. no-reply@avd-cg.org).
    'mail' => [
        'from' => getenv('MAIL_FROM') ?: 'no-reply@' . (parse_url(getenv('APP_URL') ?: 'http://localhost', PHP_URL_HOST) ?: 'localhost'),
        'name' => getenv('MAIL_FROM_NAME') ?: 'Personal OS',
    ],
    'upload' => [
        'path'     => getenv('UPLOAD_PATH') ?: ROOT . '/uploads',
        'max_size' => 5 * 1024 * 1024, // 5 Mo
        'allowed'  => ['image/jpeg', 'image/png', 'image/gif', 'image/webp'],
    ],
    'gemini' => [
        'key' => getenv('GEMINI_API_KEY') ?: '',
    ],
];
