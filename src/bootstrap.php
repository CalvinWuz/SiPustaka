<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));

// Matikan tampilan error sedini mungkin; detail hanya masuk log server.
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '1');
ini_set('zend.exception_ignore_args', '1'); // argumen fungsi (mis. password) tidak ikut ke trace
error_reporting(E_ALL);

require APP_ROOT . '/src/config.php';
require APP_ROOT . '/src/http.php';
require APP_ROOT . '/src/db.php';
require APP_ROOT . '/src/security.php';
require APP_ROOT . '/src/validation.php';
require APP_ROOT . '/src/library.php';
require APP_ROOT . '/src/upload.php';
require APP_ROOT . '/src/mailer.php';
require APP_ROOT . '/src/billing.php';
require APP_ROOT . '/src/handlers/public.php';
require APP_ROOT . '/src/handlers/account.php';
require APP_ROOT . '/src/handlers/staff.php';
require APP_ROOT . '/src/handlers/admin.php';
require APP_ROOT . '/src/handlers/billing.php';
require APP_ROOT . '/src/handlers/email.php';
require APP_ROOT . '/src/routes.php';

$timezone = (string) config('APP_TIMEZONE', 'Asia/Jakarta');
date_default_timezone_set(in_array($timezone, timezone_identifiers_list(), true) ? $timezone : 'Asia/Jakarta');

set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if ((error_reporting() & $severity) === 0) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});
set_exception_handler('handle_fatal');

if (PHP_SAPI !== 'cli') {
    send_security_headers();
    session_boot();
}
