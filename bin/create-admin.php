<?php
declare(strict_types=1);

/*
 * Membuat akun admin dari terminal server. Tidak ada admin bawaan dan tidak ada
 * password tetap di kode. Contoh:
 *   php bin/create-admin.php "Nama Admin" admin@contoh.test
 * Password diminta tanpa ditampilkan. Jika input dari pipe (bukan terminal),
 * baris pertama dan kedua stdin dibaca sebagai password dan konfirmasinya.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/src/bootstrap.php';

function prompt_secret(string $label): string
{
    fwrite(STDOUT, $label);
    $interactive = function_exists('stream_isatty') && stream_isatty(STDIN);
    if ($interactive) {
        system('stty -echo'); // perintah konstan, tanpa input pengguna
    }
    $line = fgets(STDIN);
    if ($interactive) {
        system('stty echo');
        fwrite(STDOUT, PHP_EOL);
    }
    return rtrim((string) $line, "\r\n");
}

$name = trim($argv[1] ?? '');
$email = mb_strtolower(trim($argv[2] ?? ''));
if ($name === '' || $email === '') {
    fwrite(STDERR, "Pemakaian: php bin/create-admin.php \"Nama Admin\" email@contoh.test\n");
    exit(1);
}

// Pakai validator yang sama dengan form web.
$_POST = [
    'name' => $name,
    'email' => $email,
    'password' => prompt_secret('Password admin (min. 10 karakter): '),
    'password_confirm' => prompt_secret('Ulangi password: '),
];
$errors = [];
$name = v_text($errors, 'name', 'Nama', 2, 100);
$email = v_email($errors);
$password = v_new_password($errors);
$_POST = [];
if ($errors !== []) {
    fwrite(STDERR, implode(PHP_EOL, $errors) . PHP_EOL);
    exit(1);
}

try {
    q("INSERT INTO users (name, email, password_hash, role, status, email_verified_at) VALUES (?, ?, ?, 'admin', 'active', NOW())", [$name, $email, hash_password($password)]);
} catch (PDOException $error) {
    if (is_duplicate_key($error)) {
        fwrite(STDERR, "Email sudah dipakai akun lain.\n");
        exit(1);
    }
    throw $error;
}
$id = (int) db()->lastInsertId();
audit('admin.created_cli', 'user', $id);
fwrite(STDOUT, "Akun admin #{$id} dibuat untuk {$email}.\n");
