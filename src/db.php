<?php
declare(strict_types=1);

function db(): PDO
{
    static $pdo = null;
    return $pdo ??= db_connect((string) config('DB_USER', 'perpus_app'), (string) config('DB_PASSWORD', ''));
}

function db_connect(string $user, #[\SensitiveParameter] string $password): PDO
{
    $name = (string) config('DB_NAME', 'perpustakaan');
    $socket = (string) config('DB_SOCKET', '');
    $dsn = $socket !== ''
        ? sprintf('mysql:unix_socket=%s;dbname=%s;charset=utf8mb4', $socket, $name)
        : sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', config('DB_HOST', 'localhost'), config_int('DB_PORT', 3306), $name);

    // PHP 8.4+ memakai Pdo\Mysql::*, PHP 8.2/8.3 memakai PDO::MYSQL_ATTR_*.
    $multiStatements = class_exists('Pdo\Mysql') ? \Pdo\Mysql::ATTR_MULTI_STATEMENTS : PDO::MYSQL_ATTR_MULTI_STATEMENTS;

    $pdo = new PDO($dsn, $user, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,   // prepared statement asli di server
        $multiStatements => false,             // tolak stacked query
    ]);
    $offset = (new DateTimeImmutable('now'))->format('P');
    $pdo->exec("SET SESSION sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
    $pdo->prepare('SET time_zone = ?')->execute([$offset]);

    return $pdo;
}

/**
 * Query dengan parameter terikat. Semua SQL di aplikasi lewat sini; tidak ada
 * input pengguna yang digabung ke string SQL.
 */
function q(string $sql, array $params = []): PDOStatement
{
    $stmt = db()->prepare($sql);
    $position = 0;
    foreach ($params as $value) {
        $type = match (true) {
            is_int($value) => PDO::PARAM_INT,
            $value === null => PDO::PARAM_NULL,
            is_bool($value) => PDO::PARAM_BOOL,
            default => PDO::PARAM_STR,
        };
        $stmt->bindValue(++$position, $value, $type);
    }
    $stmt->execute();
    return $stmt;
}

function q_one(string $sql, array $params = []): ?array
{
    $row = q($sql, $params)->fetch();
    return $row === false ? null : $row;
}

function q_all(string $sql, array $params = []): array
{
    return q($sql, $params)->fetchAll();
}

function q_val(string $sql, array $params = []): mixed
{
    return q($sql, $params)->fetchColumn();
}

/**
 * Menjalankan $work di dalam transaksi. Deadlock/lock timeout dicoba ulang
 * sampai 3 kali; exception lain di-rollback lalu dilempar ulang.
 */
function db_transaction(callable $work): mixed
{
    $pdo = db();
    for ($attempt = 1; ; $attempt++) {
        $pdo->beginTransaction();
        try {
            $result = $work($pdo);
            $pdo->commit();
            return $result;
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $driverCode = $error instanceof PDOException ? (int) ($error->errorInfo[1] ?? 0) : 0;
            if (in_array($driverCode, [1213, 1205], true) && $attempt < 3) {
                usleep(random_int(20_000, 80_000));
                continue;
            }
            throw $error;
        }
    }
}

function is_duplicate_key(Throwable $error): bool
{
    return $error instanceof PDOException && (int) ($error->errorInfo[1] ?? 0) === 1062;
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

function today(): string
{
    return date('Y-m-d');
}
