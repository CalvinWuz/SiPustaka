<?php
declare(strict_types=1);

// Satu-satunya file PHP yang bisa diakses dari web (front controller).

if (PHP_SAPI === 'cli-server') {
    // Server bawaan PHP: biarkan file statis di public/assets dilayani langsung.
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if (is_string($path) && preg_match('#^/assets/[A-Za-z0-9._-]+$#', $path) === 1 && is_file(__DIR__ . $path)) {
        return false;
    }
}

require dirname(__DIR__) . '/src/bootstrap.php';

dispatch(routes());
