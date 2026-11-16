<?php
declare(strict_types=1);

/**
 * Membaca konfigurasi. Environment variable menang atas file .env.
 * File .env berada di luar public/ dan tidak masuk Git.
 */
function config(string $key, ?string $default = null): ?string
{
    static $file = null;

    $env = getenv($key);
    if ($env !== false) {
        return $env;
    }

    if ($file === null) {
        $file = [];
        $path = APP_ROOT . '/.env';
        if (is_readable($path)) {
            foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                $line = trim($line);
                if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
                    continue;
                }
                [$name, $value] = explode('=', $line, 2);
                $value = trim($value);
                if (strlen($value) >= 2 && ($value[0] === '"' || $value[0] === "'") && $value[-1] === $value[0]) {
                    $value = substr($value, 1, -1);
                }
                $file[trim($name)] = $value;
            }
        }
    }

    return $file[$key] ?? $default;
}

function config_int(string $key, int $default): int
{
    $value = config($key);
    return ($value !== null && preg_match('/^\d{1,9}$/', $value) === 1) ? (int) $value : $default;
}

function app_env(): string
{
    $env = config('APP_ENV', 'production');
    return in_array($env, ['production', 'development', 'test'], true) ? $env : 'production';
}
