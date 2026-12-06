<?php
declare(strict_types=1);

// Deletes the accounts whose grace period is over. Run it once a day from cPanel > Cron Jobs:
//   0 3 * * *  /usr/local/bin/php /home/USER/path/to/api/cron/purge_deleted_accounts.php
// (the php path may differ on your host). Command line only: the web server answers 404.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$_SERVER['REQUEST_METHOD'] = 'CLI'; // bootstrap.php reads it
define('ROOT', dirname(__DIR__));
define('APP_ENV', getenv('APP_ENV') ?: 'production');
require ROOT . '/config/bootstrap.php';

$count = Helpers\AccountDeletion::purgeDue(Config\Database::get());
echo date('c') . " purged accounts: $count\n";
