<?php
declare(strict_types=1);

/*
 * Validasi server-side. Setiap fungsi membaca SATU field dari $_POST,
 * menulis pesan ke $errors[field] jika gagal, dan mengembalikan nilai bersih
 * (atau null). Handler hanya memakai field yang ia minta (allowlist), jadi
 * field tambahan seperti role/status/user_id diabaikan.
 */

function v_text(array &$errors, string $field, string $label, int $min, int $max, bool $required = true, bool $multiline = false): ?string
{
    $value = input($field);
    if ($multiline) {
        $value = str_replace("\r\n", "\n", $value);
    }
    if ($value === '') {
        if ($required) {
            $errors[$field] = "{$label} wajib diisi.";
        }
        return null;
    }
    $forbidden = $multiline ? '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/' : '/[\x00-\x1F\x7F]/';
    if (!mb_check_encoding($value, 'UTF-8') || preg_match($forbidden, $value) === 1) {
        $errors[$field] = "{$label} berisi karakter yang tidak diizinkan.";
        return null;
    }
    $length = mb_strlen($value);
    if ($length < $min || $length > $max) {
        $errors[$field] = "{$label} harus antara {$min} dan {$max} karakter.";
        return null;
    }
    return $value;
}

function v_int(array &$errors, string $field, string $label, int $min, int $max, bool $required = true): ?int
{
    $value = input($field);
    if ($value === '') {
        if ($required) {
            $errors[$field] = "{$label} wajib diisi.";
        }
        return null;
    }
    if (preg_match('/^\d{1,9}$/', $value) !== 1 || (int) $value < $min || (int) $value > $max) {
        $errors[$field] = "{$label} harus bilangan bulat antara {$min} dan {$max}.";
        return null;
    }
    return (int) $value;
}

function v_enum(array &$errors, string $field, string $label, array $allowed): ?string
{
    $value = input($field);
    if (!in_array($value, $allowed, true)) {
        $errors[$field] = "{$label} tidak valid.";
        return null;
    }
    return $value;
}

function v_email(array &$errors, string $field = 'email', string $label = 'Email'): ?string
{
    $value = mb_strtolower(input($field));
    if ($value === '') {
        $errors[$field] = "{$label} wajib diisi.";
        return null;
    }
    if (strlen($value) > 190 || filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
        $errors[$field] = "{$label} tidak valid.";
        return null;
    }
    return $value;
}

function v_phone(array &$errors, string $field = 'phone'): ?string
{
    $value = preg_replace('/[\s-]+/', '', input($field)) ?? '';
    if ($value === '') {
        return null;
    }
    if (preg_match('/^\+?[0-9]{8,15}$/', $value) !== 1) {
        $errors[$field] = 'Nomor telepon harus 8 sampai 15 digit (boleh diawali +).';
        return null;
    }
    return $value;
}

/** ISBN-10 atau ISBN-13 dengan checksum yang benar. Disimpan tanpa tanda hubung. */
function v_isbn(array &$errors, string $field = 'isbn'): ?string
{
    $value = strtoupper(preg_replace('/[\s-]+/', '', input($field)) ?? '');
    if ($value === '') {
        return null;
    }
    if (!isbn_is_valid($value)) {
        $errors[$field] = 'ISBN harus ISBN-10 atau ISBN-13 yang valid.';
        return null;
    }
    return $value;
}

function isbn_is_valid(string $isbn): bool
{
    if (preg_match('/^\d{13}$/', $isbn) === 1) {
        $sum = 0;
        for ($i = 0; $i < 12; $i++) {
            $sum += (int) $isbn[$i] * ($i % 2 === 0 ? 1 : 3);
        }
        return (10 - $sum % 10) % 10 === (int) $isbn[12];
    }
    if (preg_match('/^\d{9}[\dX]$/', $isbn) === 1) {
        $sum = 0;
        for ($i = 0; $i < 10; $i++) {
            $digit = $isbn[$i] === 'X' ? 10 : (int) $isbn[$i];
            $sum += $digit * (10 - $i);
        }
        return $sum % 11 === 0;
    }
    return false;
}

/** Kata dasar yang terlalu umum, dicocokkan setelah angka, simbol, dan leetspeak dibuang. */
const COMMON_PASSWORD_WORDS = [
    'abcdef', 'abcdefgh', 'abcdefghij', 'admin', 'administrator', 'agustus', 'akusayangkamu', 'alhamdulillah', 'allahuakbar', 'android',
    'anggota', 'apache', 'april', 'arema', 'arsenal', 'asdfghjkl', 'assalamualaikum', 'astagfirullah', 'autumn', 'avengers',
    'ayahku', 'bahagia', 'bali', 'bandung', 'barcelona', 'baseball', 'basketball', 'batman', 'belajar', 'bidadari',
    'binus', 'binusian', 'binusuniversity', 'bismillah', 'buku', 'bukuku', 'changeme', 'charlie', 'chelsea', 'cinta',
    'cintaku', 'coba', 'cobacoba', 'computer', 'daniel', 'database', 'default', 'denpasar', 'desember', 'developer',
    'doraemon', 'dragon', 'dragonball', 'facebook', 'februari', 'football', 'freedom', 'freefire', 'ganti', 'gantipassword',
    'garuda', 'google', 'guest', 'harley', 'hello', 'helloworld', 'hockey', 'hunter', 'ibuku', 'iloveyou',
    'indonesia', 'indonesiaraya', 'instagram', 'insyaallah', 'internet', 'iphone', 'ironman', 'jakarta', 'januari', 'jennifer',
    'jessica', 'jordan', 'jumat', 'kamis', 'kampus', 'katasandi', 'keluarga', 'keluargaku', 'killer', 'komputer',
    'kuliah', 'laptop', 'letmein', 'librarian', 'library', 'liverpool', 'localhost', 'login', 'loveyou', 'mahasiswa',
    'makassar', 'malaikat', 'mamaku', 'manchester', 'manchesterunited', 'maret', 'master', 'matthew', 'medan', 'member',
    'merdeka', 'michael', 'microsoft', 'minecraft', 'minggu', 'mobilelegend', 'mobilelegends', 'monkey', 'muhammad', 'mustang',
    'mysql', 'naruto', 'november', 'oktober', 'pangeran', 'papaku', 'passwd', 'password', 'perpustakaan', 'persib',
    'persija', 'petugas', 'phpmyadmin', 'pinjam', 'pinjambuku', 'pokemon', 'princess', 'programmer', 'programming', 'pubgmobile',
    'pustakawan', 'putri', 'qazwsxedc', 'qwerty', 'qwertyuiop', 'rabu', 'rahasia', 'ranger', 'realmadrid', 'root',
    'sabtu', 'samsung', 'sandi', 'sasuke', 'sayang', 'sayangkamu', 'sayangku', 'secret', 'secure', 'secureprogramming',
    'security', 'sekolah', 'selamat', 'selamatdatang', 'selasa', 'semangat', 'semarang', 'senin', 'september', 'shadow',
    'sipustaka', 'soccer', 'spiderman', 'spring', 'starwars', 'subhanallah', 'sukses', 'summer', 'sunshine', 'superman',
    'surabaya', 'telegram', 'test', 'tester', 'testing', 'thomas', 'tiktok', 'trustno', 'twitter', 'ujicoba',
    'universitas', 'user', 'valorant', 'welcome', 'whatever', 'whatsapp', 'windows', 'winter', 'xampp', 'yogyakarta',
    'youtube', 'zxcvbnm',
];

/** Menolak "P@ssw0rd123!", "Admin-2026!!", "1234567890", "aaaaaaaaaa", dan sejenisnya. */
function is_common_password(string $password): bool
{
    $lower = mb_strtolower($password);
    if (preg_match('/^\d+$/', $lower) === 1 || preg_match('/^(.{1,4})\1+$/us', $lower) === 1) {
        return true; // hanya angka, atau pola pendek yang diulang
    }
    $leet = ['@' => 'a', '4' => 'a', '3' => 'e', '1' => 'i', '0' => 'o', '$' => 's', '5' => 's', '7' => 't'];
    $stem = preg_replace('/^[\d\W_]+|[\d\W_]+$/', '', $lower) ?? '';
    foreach ([$lower, $stem, strtr($stem, $leet), strtr($lower, $leet)] as $candidate) {
        if (in_array(preg_replace('/[^a-z]+/', '', $candidate), COMMON_PASSWORD_WORDS, true)) {
            return true;
        }
    }
    return false;
}

/**
 * Password baru: 10 sampai 72 byte (batas bcrypt), bukan password umum,
 * dan sama dengan field konfirmasi. Password tidak di-trim.
 */
function v_new_password(array &$errors, string $field = 'password', string $confirmField = 'password_confirm'): ?string
{
    $value = input_raw($field);
    $confirm = input_raw($confirmField);
    if (strlen($value) < 10) {
        $errors[$field] = 'Password minimal 10 karakter.';
        return null;
    }
    if (strlen($value) > 72) {
        $errors[$field] = 'Password maksimal 72 byte.';
        return null;
    }
    if (!mb_check_encoding($value, 'UTF-8') || is_common_password($value)) {
        $errors[$field] = 'Password terlalu mudah ditebak. Gunakan kalimat atau kombinasi yang lebih panjang.';
        return null;
    }
    if (!hash_equals($value, $confirm)) {
        $errors[$confirmField] = 'Konfirmasi password tidak sama.';
        return null;
    }
    return $value;
}

function hash_password(#[\SensitiveParameter] string $password): string
{
    return password_hash($password, PASSWORD_DEFAULT, PASSWORD_OPTIONS);
}

/** Password sementara untuk akun yang dibuat/di-reset admin (ditampilkan sekali). */
function temp_password(): string
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
    $result = '';
    for ($i = 0; $i < 16; $i++) {
        $result .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
    return $result;
}
