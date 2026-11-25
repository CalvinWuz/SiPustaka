<?php
declare(strict_types=1);

/*
 * Pengujian integrasi keamanan & aturan bisnis SiPustaka.
 *
 * Runner ini MENGHAPUS lalu membuat ulang database uji (nama wajib berakhiran
 * _test) dan user perpus_test_app, menjalankan aplikasi dengan server bawaan
 * PHP, lalu menguji lewat HTTP seperti penyerang/pengguna sungguhan.
 *
 *   TEST_DB_HOST=127.0.0.1 TEST_DB_PORT=3306 TEST_DB_ROOT_USER=root \
 *   TEST_DB_ROOT_PASSWORD= php tests/run.php
 *
 * KEEP_TEST_DB=1 membiarkan database uji untuk diperiksa setelah selesai.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('APP_DIR', dirname(__DIR__));
require __DIR__ . '/lib.php';
date_default_timezone_set('Asia/Jakarta');

$db = [
    'host' => getenv('TEST_DB_HOST') ?: '127.0.0.1',
    'port' => (int) (getenv('TEST_DB_PORT') ?: 3306),
    'root_user' => getenv('TEST_DB_ROOT_USER') ?: 'root',
    'root_password' => (string) getenv('TEST_DB_ROOT_PASSWORD'),
    'name' => getenv('TEST_DB_NAME') ?: 'perpustakaan_test',
    'app_user' => 'perpus_test_app',
    'app_password' => bin2hex(random_bytes(16)),
];
if (preg_match('/^[a-z0-9_]+_test$/', $db['name']) !== 1) {
    fwrite(STDERR, "TEST_DB_NAME harus diakhiri _test (pengaman agar database asli tidak terhapus).\n");
    exit(2);
}
if (!extension_loaded('gd') || !extension_loaded('curl')) {
    fwrite(STDERR, "Butuh ekstensi PHP gd dan curl.\n");
    exit(2);
}

// MySQL di container melihat koneksi dari IP gateway, jadi butuh TEST_DB_APP_HOST=%.
$appHosts = array_values(array_unique(['localhost', '127.0.0.1', getenv('TEST_DB_APP_HOST') === '%' ? '%' : 'localhost']));

echo 'PHP ' . PHP_VERSION . "\n";

/* ------------------------- 1. Siapkan database uji ------------------------ */
$root = new PDO("mysql:host={$db['host']};port={$db['port']};charset=utf8mb4", $db['root_user'], $db['root_password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
echo 'Database ' . $root->query('SELECT VERSION()')->fetchColumn() . "\n";
$root->exec("DROP DATABASE IF EXISTS `{$db['name']}`");
$root->exec("CREATE DATABASE `{$db['name']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$root->exec("USE `{$db['name']}`");
foreach (split_sql((string) file_get_contents(APP_DIR . '/database/schema.sql')) as $statement) {
    $root->exec($statement);
}
foreach ($appHosts as $host) {
    $account = "'{$db['app_user']}'@'{$host}'";
    $root->exec("DROP USER IF EXISTS {$account}");
    $root->exec("CREATE USER {$account} IDENTIFIED BY '{$db['app_password']}'");
    $grants = str_replace(['`perpustakaan`', "'perpus_app'@'localhost'"], ["`{$db['name']}`", $account], (string) file_get_contents(APP_DIR . '/database/grants.sql'));
    foreach (split_sql($grants) as $statement) {
        $root->exec($statement);
    }
    $maint = "'perpus_test_maint'@'{$host}'";
    $root->exec("DROP USER IF EXISTS {$maint}");
    $root->exec("CREATE USER {$maint} IDENTIFIED BY '{$db['app_password']}'");
    $root->exec(trim(str_replace(['`perpustakaan`', "'perpus_maint'@'localhost'"], ["`{$db['name']}`", $maint], split_sql((string) file_get_contents(APP_DIR . '/database/grants-maint.sql'))[0])));
}
$GLOBALS['__testdb'] = $root;

/* ------------------------------ 2. Data uji ------------------------------- */
$secrets = [$db['app_password']];
$password = static function () use (&$secrets): string {
    $value = 'Uji-' . bin2hex(random_bytes(8));
    $secrets[] = $value;
    return $value;
};
$memberPassword = $password();
$memberHash = password_hash($memberPassword, PASSWORD_DEFAULT, ['cost' => 12]);
$staffPassword = $password();
$staffHash = password_hash($staffPassword, PASSWORD_DEFAULT, ['cost' => 12]);

$users = [];
$addUser = static function (string $key, string $role) use (&$users, $memberHash, $memberPassword, $staffHash, $staffPassword): void {
    $staff = $role !== 'member';
    dbexec('INSERT INTO users (name, email, password_hash, role, email_verified_at) VALUES (?, ?, ?, ?, NOW())', [ucfirst($key), "{$key}@test.local", $staff ? $staffHash : $memberHash, $role]);
    $users[$key] = ['id' => (int) $GLOBALS['__testdb']->lastInsertId(), 'email' => "{$key}@test.local", 'password' => $staff ? $staffPassword : $memberPassword];
};
$addUser('admin', 'admin');
$addUser('admin2', 'admin');
$addUser('lib', 'librarian');
$addUser('lib2', 'librarian');
foreach (['alice', 'bob', 'carol', 'dave', 'dbl', 'limit', 'fine', 'loser', 'holder', 'res1', 'res2', 'same', 'sus', 'pwchg', 'rl', 'csrf', 'mass', 'timeout', 'canceler', 'prem', 'prem2', 'reset', 'exp', 'exp2'] as $key) {
    $addUser($key, 'member');
}
for ($i = 1; $i <= 8; $i++) {
    $addUser("m{$i}", 'member');
}

dbexec("INSERT INTO categories (id, name) VALUES (1, 'Uji')");
$books = [
    1 => ['Buku Konkurensi', 1], 2 => ['Buku Kuota A', 2], 3 => ['Buku Kuota B', 2], 4 => ['Buku Kuota C', 2],
    5 => ['Buku Kuota D', 2], 6 => ['Buku Kuota E', 2], 7 => ['Buku Kuota F', 2], 8 => ['Buku Alur', 3],
    9 => ['Buku IDOR', 4], 10 => ['Buku Reservasi', 1], 11 => ['Buku Denda', 3], 12 => ['Buku Approve Sama', 2],
    13 => ['Buku Lain', 3], 14 => ['Buku Sampul', 1], 15 => ['Buku Premium', 12], 16 => ['Buku Lewat Batas', 1],
];
$copyIds = [];
foreach ($books as $bookId => [$title, $count]) {
    dbexec('INSERT INTO books (id, title, author, category_id) VALUES (?, ?, ?, 1)', [$bookId, $title, 'Pengarang Uji']);
    for ($n = 1; $n <= $count; $n++) {
        $code = sprintf('B%05d-%03d', $bookId, $n);
        dbexec('INSERT INTO book_copies (book_id, code) VALUES (?, ?)', [$bookId, $code]);
        $copyIds[$code] = (int) $root->lastInsertId();
    }
}

/** Buat pinjaman langsung di database untuk menyiapkan kondisi uji. */
$addLoan = static function (string $member, int $bookId, string $status, ?string $code = null, ?string $dueDate = null) use (&$users, &$copyIds): int {
    $copyId = $code === null ? null : $copyIds[$code];
    dbexec(
        'INSERT INTO loans (member_id, book_id, copy_id, status, requested_at, decided_by, decided_at, pickup_deadline, borrowed_at, issued_by, due_date)
         VALUES (?, ?, ?, ?, NOW(), ?, ?, ?, ?, ?, ?)',
        [
            $users[$member]['id'], $bookId, $copyId, $status,
            $status === 'pending' ? null : $users['lib']['id'],
            $status === 'pending' ? null : date('Y-m-d H:i:s'),
            $status === 'approved' ? date('Y-m-d', strtotime('+2 days')) : null,
            $status === 'borrowed' ? date('Y-m-d H:i:s', strtotime('-8 days')) : null,
            $status === 'borrowed' ? $users['lib']['id'] : null,
            $dueDate,
        ]
    );
    $loanId = (int) $GLOBALS['__testdb']->lastInsertId(); // ambil sebelum query lain
    if ($copyId !== null) {
        dbexec('UPDATE book_copies SET status = ? WHERE id = ?', [$status === 'approved' ? 'on_hold' : 'borrowed', $copyId]);
    }
    return $loanId;
};
$day = static fn (int $offset): string => date('Y-m-d', strtotime("{$offset} days"));

$aliceBorrowed = $addLoan('alice', 9, 'borrowed', 'B00009-001', $day(7));
$bobBorrowed = $addLoan('bob', 9, 'borrowed', 'B00009-002', $day(7));
$alicePending = $addLoan('alice', 13, 'pending');
$bobPending = $addLoan('bob', 13, 'pending');
dbexec("INSERT INTO reservations (member_id, book_id, status, created_at) VALUES (?, 14, 'active', NOW())", [$users['bob']['id']]);
$bobReservation = (int) $root->lastInsertId();

/* ------------------------------ 3. Server --------------------------------- */
@mkdir(__DIR__ . '/output/covers', 0700, true);
array_map('unlink', glob(__DIR__ . '/output/covers/*') ?: []);
$coverDir = realpath(__DIR__ . '/output/covers');
@mkdir(__DIR__ . '/output/mail', 0700, true);
array_map('unlink', glob(__DIR__ . '/output/mail/*.eml') ?: []);
$mailDir = realpath(__DIR__ . '/output/mail');
$paySecret = bin2hex(random_bytes(32));
$secrets[] = $paySecret;
$baseEnv = [
    'APP_ENV' => 'test', 'APP_BASE_PATH' => '', 'APP_TIMEZONE' => 'Asia/Jakarta',
    'DB_HOST' => $db['host'], 'DB_PORT' => (string) $db['port'], 'DB_NAME' => $db['name'], 'DB_SOCKET' => '',
    'DB_USER' => $db['app_user'], 'DB_PASSWORD' => $db['app_password'], 'COVER_DIR' => $coverDir, 'MAIL_DIR' => $mailDir, 'APP_URL' => 'http://sipustaka.test', 'PAYMENT_SECRET' => $paySecret, 'BUY_DOMAINS' => 'www.gramedia.com', 'MAINT_DB_PASSWORD' => $db['app_password'], 'MAINT_DB_USER' => 'perpus_test_maint', 'TOKEN_MAX_PER_IP' => '1000', 'FORGOT_MAX_PER_IP' => '1000',
    'SESSION_IDLE_SECONDS' => '1800', 'SESSION_ABSOLUTE_SECONDS' => '28800', 'ADMIN_REAUTH_SECONDS' => '900',
    'LOGIN_MAX_PER_IP' => '100000', 'REGISTER_MAX_PER_IP' => '100000', 'HSTS_ENABLED' => 'false',
];
// Worker paralel dibutuhkan agar uji race condition benar-benar bersamaan.
// Windows tidak mendukungnya; di sana request diproses berurutan.
if (PHP_OS_FAMILY !== 'Windows') {
    $baseEnv['PHP_CLI_SERVER_WORKERS'] = '8';
} else {
    echo "Catatan: Windows tidak mendukung PHP_CLI_SERVER_WORKERS; uji race condition berjalan berurutan.\n";
}
$ports = ['main' => free_port(), 'short' => free_port(), 'broken' => free_port(), 'iplimit' => free_port()];
$servers = [
    'main' => start_server($ports['main'], $baseEnv, __DIR__ . '/output/server-main.log'),
    'short' => start_server($ports['short'], ['SESSION_IDLE_SECONDS' => '4', 'SESSION_ABSOLUTE_SECONDS' => '9', 'ADMIN_REAUTH_SECONDS' => '1'] + $baseEnv, __DIR__ . '/output/server-short.log'),
    'broken' => start_server($ports['broken'], ['DB_PASSWORD' => 'password-salah'] + $baseEnv, __DIR__ . '/output/server-broken.log'),
    'iplimit' => start_server($ports['iplimit'], ['LOGIN_MAX_PER_IP' => '3'] + $baseEnv, __DIR__ . '/output/server-iplimit.log'),
];
$B = "http://127.0.0.1:{$ports['main']}";
$SHORT = "http://127.0.0.1:{$ports['short']}";
$c = static fn (string $base = '') => new Client($base === '' ? $B : $base);
$as = static function (string $key, string $base = '') use ($c, &$users): Client {
    $client = $c($base);
    $resp = $client->login($users[$key]['email'], $users[$key]['password']);
    if ($resp->status !== 303) {
        throw new RuntimeException("Login {$key} gagal ({$resp->status})");
    }
    return $client;
};
$auditCount = static fn (string $action): int => (int) dbv('SELECT COUNT(*) FROM audit_logs WHERE action = ?', [$action]);
$loanStatus = static fn (int $id): string => (string) dbv('SELECT status FROM loans WHERE id = ?', [$id]);
$leakMarkers = ['SQLSTATE', 'PDOException', 'Stack trace', 'Fatal error', 'Warning:', 'Notice:', 'Uncaught', APP_DIR, '/Users/', $db['app_user'], $db['app_password'], 'Access denied'];
$noLeak = static function (Resp $resp, string $context) use ($leakMarkers): void {
    foreach ($leakMarkers as $marker) {
        check(!str_contains($resp->body, $marker), "{$context}: respons membocorkan '{$marker}'");
    }
};

echo "\nMenjalankan pengujian...\n";

/* ===================== A. Konfigurasi umum & katalog ===================== */

test('Header keamanan, CSP, dan atribut cookie session', function () use ($c) {
    $resp = $c()->get('/katalog');
    check_status($resp, 200, 'GET /katalog');
    $csp = (string) $resp->header('content-security-policy');
    check(str_contains($csp, "default-src 'none'") && str_contains($csp, "frame-ancestors 'none'") && !str_contains($csp, 'unsafe'), "CSP tidak sesuai: {$csp}");
    check($resp->header('x-frame-options') === 'DENY', 'X-Frame-Options bukan DENY');
    check($resp->header('x-content-type-options') === 'nosniff', 'nosniff tidak ada');
    check($resp->header('x-powered-by') === null, 'X-Powered-By membocorkan versi PHP');
    check(str_contains((string) $resp->header('cache-control'), 'no-store'), 'Cache-Control tanpa no-store');
    check($resp->header('set-cookie') === null, 'Pengunjung anonim dibuatkan session');
    $cookie = (string) $c()->get('/masuk')->header('set-cookie');
    check(stripos($cookie, 'httponly') !== false && stripos($cookie, 'samesite=lax') !== false, "Cookie tanpa HttpOnly/SameSite: {$cookie}");
});

test('Katalog: pencarian & filter aman dari SQL injection, sort memakai whitelist', function () use ($c) {
    $client = $c();
    check(str_contains($client->get('/katalog?q=Konkurensi')->body, 'Buku Konkurensi'), 'Pencarian judul tidak menemukan buku');
    check(str_contains($client->get('/katalog?q=Pengarang+Uji')->body, 'Buku Alur'), 'Pencarian pengarang tidak menemukan buku');
    foreach (["' OR '1'='1", '%', '_', "') UNION SELECT email, password_hash FROM users -- "] as $payload) {
        $resp = $client->get('/katalog?q=' . rawurlencode($payload));
        check_status($resp, 200, "q={$payload}");
        check(str_contains($resp->body, 'Buku tidak ditemukan'), "Payload '{$payload}' mengembalikan data");
        check(!str_contains($resp->body, '$2y$'), 'Hash password bocor');
    }
    foreach (['b.id;DROP TABLE books', '(SELECT SLEEP(5))', 'title DESC', 'populer'] as $sort) {
        $start = microtime(true);
        $resp = $client->get('/katalog?urut=' . rawurlencode($sort));
        check_status($resp, 200, "urut={$sort}");
        check(microtime(true) - $start < 3, "urut={$sort} dieksekusi sebagai SQL (lambat)");
    }
    check((int) dbv('SELECT COUNT(*) FROM books') === 16, 'Tabel books berubah');
    check_status($client->get('/katalog?q[]=x&kategori[]=1&halaman=abc&urut[]=1'), 200, 'Parameter array');
    check_status($client->get('/katalog?kategori=' . rawurlencode('1 OR 1=1')), 200, 'kategori non-angka');
});

test('Pengunjung belum login tidak bisa membuka fungsi privat', function () use ($c) {
    $client = $c();
    foreach (['/akun', '/akun/pinjaman', '/akun/pinjaman/1', '/akun/tagihan', '/petugas', '/petugas/pinjaman', '/petugas/tagihan', '/petugas/anggota', '/admin/pengguna', '/admin/audit'] as $path) {
        check_redirect($client->get($path), '/masuk', "GET {$path}");
    }
    $client->get('/masuk'); // token CSRF tamu yang valid
    $loans = (int) dbv('SELECT COUNT(*) FROM loans');
    check_status($client->post('/buku/8/pinjam'), 403, 'Ajukan pinjaman tanpa login');
    check_status($client->post('/petugas/buku', ['title' => 'Ilegal', 'author' => 'X']), 403, 'Tambah buku tanpa login');
    check_status($client->post('/admin/pengaturan', ['pickup_days' => '14']), 403, 'Ubah kebijakan tanpa login');
    check((int) dbv('SELECT COUNT(*) FROM loans') === $loans && (int) dbv('SELECT COUNT(*) FROM books') === 16, 'Data berubah tanpa login');
});

/* ============================ B. Akun & sesi ============================= */

test('Register: role/status/id dari form diabaikan (mass assignment)', function () use ($c, $password) {
    $client = $c();
    $client->get('/daftar');
    $pw = $password();
    $resp = $client->post('/daftar', [
        'name' => 'Mallory', 'email' => 'mallory@test.local', 'password' => $pw, 'password_confirm' => $pw,
        'role' => 'admin', 'status' => 'active', 'id' => '1', 'session_version' => '99', 'must_change_password' => '0',
    ]);
    check_redirect($resp, '/masuk', 'POST /daftar');
    $row = dbrow('SELECT id, role, status, session_version FROM users WHERE email = ?', ['mallory@test.local']);
    check($row !== null && $row['role'] === 'member' && $row['status'] === 'active' && (int) $row['session_version'] === 1 && (int) $row['id'] !== 1, 'Field sensitif ikut tersimpan: ' . json_encode($row));
});

test('Register: input tidak valid ditolak dan database tidak berubah', function () use ($c) {
    $client = $c();
    $client->get('/daftar');
    $before = (int) dbv('SELECT COUNT(*) FROM users');
    $cases = [
        'email invalid' => ['name' => 'A B', 'email' => 'bukan-email', 'password' => 'PasswordPanjang1', 'password_confirm' => 'PasswordPanjang1'],
        'password pendek' => ['name' => 'A B', 'email' => 'x1@test.local', 'password' => 'pendek', 'password_confirm' => 'pendek'],
        'konfirmasi beda' => ['name' => 'A B', 'email' => 'x2@test.local', 'password' => 'PasswordPanjang1', 'password_confirm' => 'PasswordPanjang2'],
        'password umum' => ['name' => 'A B', 'email' => 'x3@test.local', 'password' => 'password123', 'password_confirm' => 'password123'],
        'karakter kontrol' => ['name' => "A\x00B", 'email' => 'x4@test.local', 'password' => 'PasswordPanjang1', 'password_confirm' => 'PasswordPanjang1'],
        'nama array' => ['name' => ['x'], 'email' => 'x5@test.local', 'password' => 'PasswordPanjang1', 'password_confirm' => 'PasswordPanjang1'],
        'password umum leet' => ['name' => 'A B', 'email' => 'x6@test.local', 'password' => 'P@ssw0rd2026!', 'password_confirm' => 'P@ssw0rd2026!'],
        'hanya angka' => ['name' => 'A B', 'email' => 'x7@test.local', 'password' => '98765432101', 'password_confirm' => '98765432101'],
    ];
    foreach ($cases as $label => $fields) {
        check_status($client->post('/daftar', $fields), 422, $label);
    }
    check((int) dbv('SELECT COUNT(*) FROM users') === $before, 'Jumlah user berubah');
});

test('Login: pesan gagal sama untuk email terdaftar dan tidak terdaftar (anti enumeration)', function () use ($c, $users) {
    $known = $c();
    $known->get('/masuk');
    $a = $known->post('/masuk', ['email' => $users['alice']['email'], 'password' => 'salah-password-123']);
    $unknown = $c();
    $unknown->get('/masuk');
    $b = $unknown->post('/masuk', ['email' => 'tidak-ada@test.local', 'password' => 'salah-password-123']);
    check($a->status === $b->status, "Status berbeda: {$a->status} vs {$b->status}");
    check($a->textOf('alert-danger') === $b->textOf('alert-danger') && $a->textOf('alert-danger') === 'Email atau password salah.', 'Pesan berbeda');
});

test('Login: lockout setelah 5 gagal per email (password benar pun ditolak)', function () use ($c, $users, $auditCount) {
    $blockedBefore = $auditCount('auth.login_blocked');
    foreach ([$users['rl']['email'], 'hantu@test.local'] as $email) {
        $client = $c();
        $client->get('/masuk');
        for ($i = 1; $i <= 5; $i++) {
            check_status($client->post('/masuk', ['email' => $email, 'password' => "salah-{$i}-xxxxxx"]), 422, "{$email} percobaan {$i}");
        }
        check_status($client->post('/masuk', ['email' => $email, 'password' => 'salah-6-xxxxxx']), 429, "{$email} percobaan 6");
    }
    $client = $c();
    check_status($client->login($users['rl']['email'], $users['rl']['password']), 429, 'Password benar saat terkunci');
    check_redirect($client->get('/akun'), '/masuk', 'Akses /akun setelah login ditolak');
    check($auditCount('auth.login_blocked') >= $blockedBefore + 3, 'Pemblokiran tidak tercatat di audit log');
});

test('Session: ID dirotasi saat login dan ID buatan penyerang ditolak (anti fixation)', function () use ($c, $users) {
    $client = $c();
    $client->get('/masuk');
    $before = $client->cookie();
    $client->login($users['alice']['email'], $users['alice']['password']);
    $after = $client->cookie();
    check($before !== null && $after !== null && $before !== $after, 'Session ID tidak berubah setelah login');
    $victim = $c();
    $victim->setCookie('PERPUS_SID', 'penyerangmemilihid0123456789abcdef');
    $victim->get('/masuk');
    check($victim->cookie() !== 'penyerangmemilihid0123456789abcdef', 'Session ID buatan penyerang diterima');
});

test('Logout: session dihapus di server (cookie lama tidak bisa dipakai lagi)', function () use ($as, $c) {
    $client = $as('alice');
    $sid = (string) $client->cookie();
    check_status($client->get('/akun'), 200, 'GET /akun sebelum logout');
    check_redirect($client->post('/keluar'), '/masuk', 'POST /keluar');
    $thief = $c();
    $thief->setCookie('PERPUS_SID', $sid);
    check_redirect($thief->get('/akun'), '/masuk', 'Memakai cookie lama setelah logout');
});

test('CSRF: POST tanpa token, token palsu, atau token session lain ditolak', function () use ($as, $users, $auditCount) {
    $victim = $as('csrf');
    $other = $as('bob');
    $before = $auditCount('security.csrf_rejected');
    check_status($victim->post('/akun', ['name' => 'Diubah CSRF'], false), 403, 'Tanpa token');
    check_status($victim->post('/akun', ['name' => 'Diubah CSRF'], str_repeat('a', 64)), 403, 'Token palsu');
    check_status($victim->post('/akun', ['name' => 'Diubah CSRF'], $other->csrf), 403, 'Token milik session lain');
    check_status($victim->post('/buku/8/pinjam', [], false), 403, 'Ajukan pinjaman tanpa token');
    check_status($victim->post('/keluar', [], false), 403, 'Logout tanpa token');
    check(dbv('SELECT name FROM users WHERE id = ?', [$users['csrf']['id']]) === 'Csrf', 'Nama berubah walau CSRF ditolak');
    check((int) dbv('SELECT COUNT(*) FROM loans WHERE member_id = ?', [$users['csrf']['id']]) === 0, 'Pengajuan tercatat walau CSRF ditolak');
    check_status($victim->get('/akun'), 200, 'Masih login setelah logout CSRF ditolak');
    check($auditCount('security.csrf_rejected') === $before + 5, 'Penolakan CSRF tidak tercatat');
    check_redirect($victim->post('/akun', ['name' => 'Nama Sah']), '/akun', 'Kontrol positif dengan token benar');
});

test('Profil: hanya nama & telepon yang bisa diubah (role/email/status/id diabaikan)', function () use ($as, $users) {
    $client = $as('mass');
    check_redirect($client->post('/akun', [
        'name' => 'Nama Baru', 'phone' => '0812-3456-789', 'role' => 'admin', 'status' => 'suspended',
        'email' => 'ambil-alih@test.local', 'id' => (string) $users['alice']['id'], 'session_version' => '7', 'must_change_password' => '1',
    ]), '/akun', 'POST /akun');
    $row = dbrow('SELECT name, phone, email, role, status, session_version, must_change_password FROM users WHERE id = ?', [$users['mass']['id']]);
    check($row['name'] === 'Nama Baru' && $row['phone'] === '08123456789', 'Field yang diizinkan tidak tersimpan');
    check($row['role'] === 'member' && $row['email'] === 'mass@test.local' && $row['status'] === 'active' && (int) $row['session_version'] === 1 && (int) $row['must_change_password'] === 0, 'Field sensitif berubah: ' . json_encode($row));
    check(dbv('SELECT name FROM users WHERE id = ?', [$users['alice']['id']]) === 'Alice', 'Akun lain ikut berubah');
});

test('Ganti password: butuh password lama dan mengeluarkan sesi lain', function () use ($as, $c, $users, $password) {
    $first = $as('pwchg');
    $second = $as('pwchg');
    $new = $password();
    check_status($first->post('/akun/password', ['current_password' => 'tebakan-salah', 'password' => $new, 'password_confirm' => $new]), 422, 'Password lama salah');
    check_redirect($first->post('/akun/password', ['current_password' => $users['pwchg']['password'], 'password' => $new, 'password_confirm' => $new]), '/akun/pinjaman', 'Ganti password');
    check_status($first->get('/akun'), 200, 'Sesi yang mengganti password tetap aktif');
    check_redirect($second->get('/akun'), '/masuk', 'Sesi lain tidak dikeluarkan');
    check_status($c()->login($users['pwchg']['email'], $users['pwchg']['password']), 422, 'Password lama masih berlaku');
});

test('Open redirect: parameter next hanya menerima path internal', function () use ($c, $users) {
    foreach (['//evil.example/x', 'https://evil.example', '/\\evil.example', '/akun/../../x', 'javascript:alert(1)', '/akun?x=//evil'] as $next) {
        $resp = $c()->login($users['alice']['email'], $users['alice']['password'], $next);
        check($resp->location() === '/akun/pinjaman', "next={$next} menghasilkan {$resp->location()}");
    }
    check($c()->login($users['alice']['email'], $users['alice']['password'], '/akun')->location() === '/akun', 'next internal sah ditolak');
});

/* ===================== C. Otorisasi (RBAC & IDOR) ======================== */

test('RBAC: anggota tidak bisa memanggil aksi pustakawan/admin (termasuk menyetujui pengajuannya sendiri)', function () use ($as, $users, $alicePending, $auditCount) {
    $member = $as('alice');
    $denied = $auditCount('authz.denied');
    $snapshot = static fn () => [dbv('SELECT COUNT(*) FROM books'), dbv("SELECT COUNT(*) FROM users WHERE role <> 'member'"), dbv('SELECT status FROM users WHERE id = ?', [$users['bob']['id']]), dbv('SELECT GROUP_CONCAT(name, value) FROM settings')];
    $before = $snapshot();
    foreach (['/petugas', '/petugas/pinjaman', '/petugas/anggota/' . $users['bob']['id'], '/admin/pengguna', '/admin/audit'] as $path) {
        check_status($member->get($path), 403, "GET {$path}");
    }
    $posts = [
        "/petugas/pinjaman/{$alicePending}/setujui" => [],
        '/petugas/tagihan/1/lunas' => [],
        '/petugas/buku' => ['title' => 'Ilegal', 'author' => 'X'],
        '/admin/pengguna/' . $users['bob']['id'] . '/status' => ['status' => 'suspended'],
        '/admin/pengaturan' => ['loan_period_days' => '60', 'max_active_loans' => '20', 'max_renewals' => '5', 'max_reservations' => '10', 'pickup_days' => '14', 'fine_per_day' => '0', 'lost_book_fee' => '0'],
    ];
    foreach ($posts as $path => $fields) {
        check_status($member->post($path, $fields), 403, "POST {$path}");
    }
    check($snapshot() === $before, 'Data berubah');
    check(dbv('SELECT status FROM loans WHERE id = ?', [$alicePending]) === 'pending', 'Anggota berhasil menyetujui pengajuannya sendiri');
    check($auditCount('authz.denied') === $denied + 10, 'Tidak semua penolakan tercatat');
});

test('RBAC: pustakawan tidak bisa kelola user/kebijakan dan tidak bisa mengajukan pinjaman', function () use ($as, $users) {
    $lib = $as('lib');
    check_status($lib->get('/petugas'), 200, 'Kontrol positif /petugas');
    check_status($lib->get('/petugas/anggota/' . $users['alice']['id']), 200, 'Lihat riwayat anggota (diizinkan)');
    check_status($lib->get('/admin/pengguna'), 403, 'GET /admin/pengguna');
    check_status($lib->get('/admin/pengaturan'), 403, 'GET /admin/pengaturan');
    check_status($lib->post('/admin/pengaturan', ['pickup_days' => '14']), 403, 'POST kebijakan');
    check_status($lib->post('/admin/pengguna/' . $users['alice']['id'] . '/status', ['status' => 'suspended']), 403, 'Nonaktifkan anggota');
    check_status($lib->post('/admin/pengguna/' . $users['alice']['id'] . '/reset-password'), 403, 'Reset password anggota');
    check_status($lib->post('/buku/8/pinjam'), 403, 'Pustakawan mengajukan pinjaman');
    check(dbv('SELECT status FROM users WHERE id = ?', [$users['alice']['id']]) === 'active' && (int) dbv("SELECT value FROM settings WHERE name = 'pickup_days'") === 2, 'Data berubah');
});

test('Admin: tidak bisa menonaktifkan diri sendiri atau mengelola admin lain lewat UI', function () use ($as, $users) {
    $admin = $as('admin');
    check_status($admin->post('/admin/pengguna/' . $users['admin']['id'] . '/status', ['status' => 'suspended']), 404, 'Nonaktifkan diri');
    check_status($admin->post('/admin/pengguna/' . $users['admin2']['id'] . '/reset-password'), 404, 'Reset admin lain');
    check(dbv('SELECT status FROM users WHERE id = ?', [$users['admin']['id']]) === 'active', 'Admin ternonaktifkan');
});

test('Admin membuat pustakawan: role dipaksa librarian, password sementara wajib diganti', function () use ($as, $c, $password, &$secrets) {
    $admin = $as('admin');
    $resp = $admin->post('/admin/pengguna', ['name' => 'Pustakawan Baru', 'email' => 'newlib@test.local', 'role' => 'admin']);
    check_status($resp, 200, 'Buat pustakawan');
    $temp = $resp->textOf('secret');
    $secrets[] = $temp;
    check(strlen($temp) === 16, 'Password sementara tidak ditampilkan');
    $row = dbrow('SELECT role, must_change_password FROM users WHERE email = ?', ['newlib@test.local']);
    check($row['role'] === 'librarian' && (int) $row['must_change_password'] === 1, 'Role/flag salah: ' . json_encode($row));
    $newLib = $c();
    check_redirect($newLib->login('newlib@test.local', $temp), '/akun/password', 'Login pertama');
    check_redirect($newLib->get('/petugas'), '/akun/password', 'Fitur lain sebelum ganti password');
    $pw = $password();
    check_redirect($newLib->post('/akun/password', ['current_password' => $temp, 'password' => $pw, 'password_confirm' => $pw]), '/petugas', 'Ganti password');
    check_status($newLib->get('/petugas'), 200, 'Akses setelah ganti password');
});

test('IDOR: anggota A tidak bisa melihat/memperpanjang/membatalkan data anggota B dengan mengganti ID', function () use ($as, $aliceBorrowed, $bobBorrowed, $bobPending, $bobReservation, $auditCount) {
    $alice = $as('alice');
    $before = [dbrow('SELECT status, due_date, renew_count FROM loans WHERE id = ?', [$bobBorrowed]), $GLOBALS['__testdb']->query("SELECT status FROM loans WHERE id = {$bobPending}")->fetchColumn(), dbv('SELECT status FROM reservations WHERE id = ?', [$bobReservation])];
    $denied = $auditCount('authz.object_denied');
    check_status($alice->get("/akun/pinjaman/{$aliceBorrowed}"), 200, 'Pinjaman sendiri');
    check_status($alice->get("/akun/pinjaman/{$bobBorrowed}"), 404, 'Lihat pinjaman Bob');
    check_status($alice->post("/akun/pinjaman/{$bobBorrowed}/perpanjang"), 404, 'Perpanjang pinjaman Bob');
    check_status($alice->post("/akun/pinjaman/{$bobPending}/batal"), 404, 'Batalkan pengajuan Bob');
    check_status($alice->post("/akun/reservasi/{$bobReservation}/batal"), 404, 'Batalkan reservasi Bob');
    check_status($alice->get('/akun/pinjaman/999999'), 404, 'ID tidak ada');
    $list = $alice->get('/akun/pinjaman')->body . $alice->get('/akun/tagihan')->body;
    check(!str_contains($list, 'B00009-002') && !str_contains($list, 'Buku Sampul'), 'Halaman Alice memuat data Bob');
    $after = [dbrow('SELECT status, due_date, renew_count FROM loans WHERE id = ?', [$bobBorrowed]), $GLOBALS['__testdb']->query("SELECT status FROM loans WHERE id = {$bobPending}")->fetchColumn(), dbv('SELECT status FROM reservations WHERE id = ?', [$bobReservation])];
    check($after === $before, 'Data Bob berubah');
    check($auditCount('authz.object_denied') === $denied + 4, 'Percobaan IDOR tidak tercatat');
});

/* ========================= D. Alur peminjaman =========================== */

test('Alur lengkap: ajukan → setujui (eksemplar ditahan) → ambil → kembalikan tepat waktu', function () use ($as, $users, $day, $loanStatus) {
    $carol = $as('carol');
    $resp = $carol->post('/buku/8/pinjam', ['copy_id' => '999', 'status' => 'borrowed', 'due_date' => '2099-01-01']);
    check_redirect($resp, '/akun/pinjaman/', 'Ajukan');
    $loanId = (int) basename($resp->location());
    $row = dbrow('SELECT status, copy_id, due_date FROM loans WHERE id = ?', [$loanId]);
    check($row['status'] === 'pending' && $row['copy_id'] === null && $row['due_date'] === null, 'Field dari form ikut tersimpan: ' . json_encode($row));

    $lib = $as('lib');
    check_redirect($lib->post("/petugas/pinjaman/{$loanId}/setujui"), '/petugas/pinjaman', 'Setujui');
    $copyId = (int) dbv('SELECT copy_id FROM loans WHERE id = ?', [$loanId]);
    check($loanStatus($loanId) === 'approved' && dbv('SELECT status FROM book_copies WHERE id = ?', [$copyId]) === 'on_hold', 'Eksemplar tidak ditahan');
    check_redirect($lib->post("/petugas/pinjaman/{$loanId}/ambil"), '/petugas/pinjaman', 'Catat pengambilan');
    check($loanStatus($loanId) === 'borrowed' && dbv('SELECT due_date FROM loans WHERE id = ?', [$loanId]) === $day(7), 'Jatuh tempo bukan 7 hari');
    check(dbv('SELECT status FROM book_copies WHERE id = ?', [$copyId]) === 'borrowed', 'Status eksemplar bukan borrowed');
    check_redirect($lib->post("/petugas/pinjaman/{$loanId}/kembali"), '/petugas/pinjaman', 'Catat pengembalian');
    check($loanStatus($loanId) === 'returned' && dbv('SELECT status FROM book_copies WHERE id = ?', [$copyId]) === 'available', 'Pengembalian tidak tercatat');
    check((int) dbv('SELECT COUNT(*) FROM invoices WHERE loan_id = ?', [$loanId]) === 0, 'Denda muncul untuk pengembalian tepat waktu');
});

test('Penolakan: anggota melihat status Ditolak dan alasan yang di-escape', function () use ($as, $loanStatus) {
    $dave = $as('dave');
    $loanId = (int) basename($dave->post('/buku/8/pinjam')->location());
    $lib = $as('lib');
    check_redirect($lib->post("/petugas/pinjaman/{$loanId}/tolak", ['reason' => '']), '/petugas/pinjaman', 'Tolak tanpa alasan');
    check($loanStatus($loanId) === 'pending', 'Ditolak tanpa alasan');
    $lib->post("/petugas/pinjaman/{$loanId}/tolak", ['reason' => 'Kartu belum aktif <script>alert(1)</script>']);
    check($loanStatus($loanId) === 'rejected', 'Status bukan rejected');
    $page = $dave->get("/akun/pinjaman/{$loanId}");
    check(str_contains($page->body, 'Ditolak') && str_contains($page->body, '&lt;script&gt;alert(1)&lt;/script&gt;') && !str_contains($page->body, '<script>alert'), 'Alasan tidak tampil ter-escape');
    $lib->post("/petugas/pinjaman/{$loanId}/setujui");
    check($loanStatus($loanId) === 'rejected', 'Pengajuan yang ditolak bisa disetujui');
});

test('Logika bisnis: tidak bisa mengajukan judul yang sama dua kali, termasuk dua request bersamaan', function () use ($as, $users) {
    $one = $as('dbl');
    $two = $as('dbl');
    $statuses = array_map(static fn (Resp $r) => $r->status, parallel_posts([[$one, '/buku/8/pinjam', []], [$two, '/buku/8/pinjam', []]]));
    check($statuses === [303, 303], 'Status tak terduga: ' . json_encode($statuses));
    check((int) dbv("SELECT COUNT(*) FROM loans WHERE member_id = ? AND book_id = 8 AND status = 'pending'", [$users['dbl']['id']]) === 1, 'Pengajuan ganda tersimpan');
    $one->post('/buku/8/pinjam');
    check(str_contains(flash_text($one->get('/buku/8')), 'sudah punya pengajuan'), 'Pesan duplikat tidak muncul');
});

$librarians = [];
for ($i = 0; $i < 8; $i++) {
    $librarians[$i] = $as($i % 2 === 0 ? 'lib' : 'lib2');
}

test('Race condition: 8 pustakawan menyetujui 8 pengajuan untuk 1 eksemplar bersamaan, hanya 1 disetujui', function () use ($librarians, $addLoan, $copyIds) {
    $loanIds = [];
    for ($i = 1; $i <= 8; $i++) {
        $loanIds[] = $addLoan("m{$i}", 1, 'pending');
    }
    $requests = [];
    foreach ($librarians as $i => $client) {
        $requests[] = [$client, "/petugas/pinjaman/{$loanIds[$i]}/setujui", []];
    }
    parallel_posts($requests);
    $statuses = array_count_values(array_map(static fn ($id) => (string) dbv('SELECT status FROM loans WHERE id = ?', [$id]), $loanIds));
    check(($statuses['approved'] ?? 0) === 1 && ($statuses['pending'] ?? 0) === 7, 'Hasil: ' . json_encode($statuses));
    check(dbv('SELECT status FROM book_copies WHERE id = ?', [$copyIds['B00001-001']]) === 'on_hold', 'Status eksemplar salah');
});

test('Race condition: 4 pustakawan menyetujui pengajuan yang SAMA bersamaan, eksemplar hanya ditahan sekali', function () use ($librarians, $addLoan, $auditCount) {
    $loanId = $addLoan('same', 12, 'pending');
    $approved = $auditCount('loan.approved');
    parallel_posts(array_map(static fn ($client) => [$client, "/petugas/pinjaman/{$loanId}/setujui", []], array_slice($librarians, 0, 4)));
    check(dbv('SELECT status FROM loans WHERE id = ?', [$loanId]) === 'approved', 'Pengajuan tidak disetujui');
    check((int) dbv("SELECT COUNT(*) FROM book_copies WHERE book_id = 12 AND status = 'on_hold'") === 1, 'Lebih dari satu eksemplar ditahan');
    check($auditCount('loan.approved') === $approved + 1, 'Persetujuan tercatat lebih dari sekali');
});

test('Race condition: kuota 3 buku tetap berlaku saat anggota mengirim 6 pengajuan bersamaan', function () use ($as, $users) {
    $sessions = [];
    for ($i = 0; $i < 6; $i++) {
        $sessions[] = $as('limit');
    }
    $requests = [];
    foreach ($sessions as $i => $client) {
        $requests[] = [$client, '/buku/' . ($i + 2) . '/pinjam', []];
    }
    parallel_posts($requests);
    check((int) dbv("SELECT COUNT(*) FROM loans WHERE member_id = ? AND status IN ('pending', 'approved', 'borrowed')", [$users['limit']['id']]) === 3, 'Kuota terlewati');
    $sessions[0]->post('/buku/8/pinjam');
    check(str_contains(flash_text($sessions[0]->get('/buku/8')), 'Batas 3 buku'), 'Pengajuan ke-4 tidak ditolak dengan pesan kuota');
});

test('Database menolak dua pinjaman memegang eksemplar yang sama (lapisan terakhir)', function () use ($users, $copyIds) {
    try {
        dbexec(
            "INSERT INTO loans (member_id, book_id, copy_id, status, requested_at) VALUES (?, 1, ?, 'approved', NOW())",
            [$users['m2']['id'], $copyIds['B00001-001']]
        );
        check(false, 'INSERT ganda diterima database');
    } catch (PDOException $error) {
        check((int) ($error->errorInfo[1] ?? 0) === 1062, 'Error bukan duplicate key: ' . $error->getMessage());
    }
});

test('Replay: request pengembalian yang dikirim ulang tidak diproses dua kali', function () use ($librarians, $addLoan, $auditCount) {
    $loanId = $addLoan('carol', 13, 'borrowed', 'B00013-001', date('Y-m-d', strtotime('+3 days')));
    $returned = $auditCount('loan.returned');
    $librarians[0]->post("/petugas/pinjaman/{$loanId}/kembali");
    $librarians[0]->post("/petugas/pinjaman/{$loanId}/kembali");
    check(str_contains(flash_text($librarians[0]->get('/petugas/pinjaman')), 'sudah ditutup'), 'Replay tidak memberi pesan error');
    check($auditCount('loan.returned') === $returned + 1, 'Pengembalian tercatat lebih dari sekali');
});

test('Denda: dihitung server (3 hari × Rp1.000), nilai dari browser diabaikan, pengajuan diblokir sampai lunas', function () use ($as, $librarians, $addLoan, $users, $day) {
    $loanId = $addLoan('fine', 11, 'borrowed', 'B00011-001', $day(-3));
    $member = $as('fine');
    $member->post('/buku/8/pinjam');
    check(str_contains(flash_text($member->get('/buku/8')), 'terlambat'), 'Pengajuan saat terlambat tidak ditolak');

    $librarians[0]->post("/petugas/pinjaman/{$loanId}/kembali", ['fine' => '0', 'amount' => '0', 'late_days' => '0', 'fine_per_day' => '1']);
    $fine = dbrow('SELECT id, amount, late_days, status FROM invoices WHERE loan_id = ?', [$loanId]);
    check($fine !== null && (int) $fine['amount'] === 3000 && (int) $fine['late_days'] === 3 && $fine['status'] === 'unpaid', 'Denda salah: ' . json_encode($fine));
    check(str_contains($member->get('/akun/tagihan')->body, 'Rp3.000'), 'Denda tidak tampil di halaman anggota');

    $member->post('/buku/8/pinjam');
    check(str_contains(flash_text($member->get('/buku/8')), 'denda Rp3.000'), 'Pengajuan saat denda belum lunas tidak ditolak');
    check_redirect($librarians[0]->post('/petugas/tagihan/' . $fine['id'] . '/lunas'), '/petugas/tagihan', 'Tandai lunas');
    $librarians[0]->post('/petugas/tagihan/' . $fine['id'] . '/lunas');
    check(dbv('SELECT status FROM invoices WHERE id = ?', [(int) $fine['id']]) === 'paid', 'Lunas tidak tersimpan');
    check_redirect($member->post('/buku/8/pinjam'), '/akun/pinjaman/', 'Pengajuan setelah lunas');
});

test('Buku hilang: denda = keterlambatan + biaya hilang, eksemplar berstatus lost', function () use ($librarians, $addLoan, $day, $copyIds) {
    $loanId = $addLoan('loser', 11, 'borrowed', 'B00011-002', $day(-2));
    $librarians[1]->post("/petugas/pinjaman/{$loanId}/hilang");
    check((int) dbv('SELECT amount FROM invoices WHERE loan_id = ?', [$loanId]) === 102000, 'Denda hilang bukan Rp102.000');
    check(dbv('SELECT status FROM book_copies WHERE id = ?', [$copyIds['B00011-002']]) === 'lost', 'Eksemplar bukan lost');
});

test('Reservasi: hanya untuk buku habis, maksimal 2 aktif, tidak bisa dobel', function () use ($as, $addLoan, $day, $users) {
    $addLoan('holder', 10, 'borrowed', 'B00010-001', $day(5));
    $res1 = $as('res1');
    $res1->post('/buku/8/reservasi');
    check(str_contains(flash_text($res1->get('/buku/8')), 'Masih ada eksemplar tersedia'), 'Reservasi buku yang tersedia diterima');
    check_redirect($res1->post('/buku/10/reservasi'), '/akun/pinjaman', 'Reservasi buku habis');
    $res1->post('/buku/10/reservasi');
    check((int) dbv("SELECT COUNT(*) FROM reservations WHERE member_id = ? AND status = 'active'", [$users['res1']['id']]) === 1, 'Reservasi dobel tersimpan');
    usleep(1_100_000); // pastikan urutan antrean berdasarkan waktu
    check_redirect($as('res2')->post('/buku/10/reservasi'), '/akun/pinjaman', 'Reservasi anggota kedua');
});

test('Perpanjangan: ditolak jika ada reservasi anggota lain', function () use ($as, $users) {
    $holder = $as('holder');
    $loanId = (int) dbv("SELECT id FROM loans WHERE member_id = ? AND status = 'borrowed'", [$users['holder']['id']]);
    $due = dbv('SELECT due_date FROM loans WHERE id = ?', [$loanId]);
    $holder->post("/akun/pinjaman/{$loanId}/perpanjang");
    check(dbv('SELECT due_date FROM loans WHERE id = ?', [$loanId]) === $due, 'Perpanjangan diterima walau ada reservasi');
    check(str_contains(flash_text($holder->get("/akun/pinjaman/{$loanId}")), 'direservasi anggota lain'), 'Pesan alasan tidak muncul');
});

test('Perpanjangan: maksimal 1 kali, tidak bisa saat terlambat', function () use ($as, $aliceBorrowed, $addLoan, $day) {
    $alice = $as('alice');
    check_redirect($alice->post("/akun/pinjaman/{$aliceBorrowed}/perpanjang", ['renew_count' => '0', 'due_date' => '2099-12-31']), "/akun/pinjaman/{$aliceBorrowed}", 'Perpanjangan pertama');
    check(dbv('SELECT due_date FROM loans WHERE id = ?', [$aliceBorrowed]) === $day(14), 'Jatuh tempo tidak bertambah 7 hari');
    $alice->post("/akun/pinjaman/{$aliceBorrowed}/perpanjang");
    check((int) dbv('SELECT renew_count FROM loans WHERE id = ?', [$aliceBorrowed]) === 1, 'Perpanjangan kedua diterima');
    $late = $addLoan('alice', 11, 'borrowed', 'B00011-003', $day(-1));
    $alice->post("/akun/pinjaman/{$late}/perpanjang");
    check(dbv('SELECT due_date FROM loans WHERE id = ?', [$late]) === $day(-1), 'Pinjaman terlambat bisa diperpanjang');
});

test('Reservasi: eksemplar yang dikembalikan otomatis disiapkan untuk antrean pertama (FIFO)', function () use ($librarians, $users, $copyIds) {
    $loanId = (int) dbv("SELECT id FROM loans WHERE member_id = ? AND status = 'borrowed'", [$users['holder']['id']]);
    $librarians[2]->post("/petugas/pinjaman/{$loanId}/kembali");
    $next = dbrow("SELECT id, status, copy_id, reservation_id FROM loans WHERE member_id = ? AND book_id = 10 AND status = 'approved'", [$users['res1']['id']]);
    check($next !== null && (int) $next['copy_id'] === $copyIds['B00010-001'], 'Eksemplar tidak diberikan ke antrean pertama');
    check(dbv('SELECT status FROM book_copies WHERE id = ?', [$copyIds['B00010-001']]) === 'on_hold', 'Eksemplar tidak ditahan');
    check(dbv("SELECT status FROM reservations WHERE member_id = ? AND book_id = 10 ORDER BY id DESC LIMIT 1", [$users['res1']['id']]) === 'fulfilled', 'Reservasi tidak ditandai terpenuhi');
    check(dbv("SELECT status FROM reservations WHERE member_id = ? AND book_id = 10", [$users['res2']['id']]) === 'active', 'Antrean kedua ikut berubah');
});

test('Pembatalan oleh anggota: eksemplar yang ditahan dilepas ke antrean berikutnya', function () use ($as, $users, $copyIds) {
    $res1 = $as('res1');
    $loanId = (int) dbv("SELECT id FROM loans WHERE member_id = ? AND book_id = 10 AND status = 'approved'", [$users['res1']['id']]);
    check_redirect($res1->post("/akun/pinjaman/{$loanId}/batal"), "/akun/pinjaman/{$loanId}", 'Batalkan');
    check(dbv('SELECT status FROM loans WHERE id = ?', [$loanId]) === 'cancelled', 'Status bukan cancelled');
    check((int) dbv("SELECT copy_id FROM loans WHERE member_id = ? AND book_id = 10 AND status = 'approved'", [$users['res2']['id']]) === $copyIds['B00010-001'], 'Eksemplar tidak pindah ke antrean kedua');
});

test('Akun yang dinonaktifkan admin langsung kehilangan sesinya', function () use ($as, $c, $users) {
    $member = $as('sus');
    check_status($member->get('/akun'), 200, 'Sebelum dinonaktifkan');
    check_redirect($as('admin')->post('/admin/pengguna/' . $users['sus']['id'] . '/status', ['status' => 'suspended']), '/admin/pengguna', 'Nonaktifkan');
    check_redirect($member->get('/akun'), '/masuk', 'Sesi lama setelah dinonaktifkan');
    check_status($c()->login($users['sus']['email'], $users['sus']['password']), 403, 'Login akun nonaktif');
});

/* ============================ E. Upload cover ============================= */

$fixtures = __DIR__ . '/output/fixtures';
@mkdir($fixtures, 0700, true);
$img = imagecreatetruecolor(30, 40);
imagepng($img, "{$fixtures}/ok.png");
imagejpeg($img, "{$fixtures}/ok.jpg");
file_put_contents("{$fixtures}/polyglot.png", file_get_contents("{$fixtures}/ok.png") . '<?php echo "PWNED"; ?>');
file_put_contents("{$fixtures}/shell.php", '<?php system($_GET["c"]); ?>');
file_put_contents("{$fixtures}/svg.svg", '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"></svg>');
file_put_contents("{$fixtures}/big.png", file_get_contents("{$fixtures}/ok.png") . random_bytes(2_200_000));
imagepng(imagecreatetruecolor(3500, 10), "{$fixtures}/wide.png");

test('Upload cover: file berbahaya ditolak (shell PHP, PHP berekstensi .png, SVG, ekstensi palsu, terlalu besar/lebar)', function () use ($as, $fixtures, $coverDir, $auditCount) {
    $lib = $as('lib');
    $lib->get('/petugas/buku/14');
    $rejected = $auditCount('book.cover_rejected');
    $cases = [
        ['shell.php', 'shell.php', 'image/png', 'harus berupa gambar JPG atau PNG'],
        ['shell.php', 'shell.png', 'image/png', 'harus berupa gambar JPG atau PNG'],
        ['svg.svg', 'cover.svg', 'image/svg+xml', 'harus berupa gambar JPG atau PNG'],
        ['ok.jpg', 'cover.png', 'image/png', 'harus berupa gambar JPG atau PNG'],
        ['big.png', 'big.png', 'image/png', 'Ukuran file maksimal 2 MB'],
        ['wide.png', 'wide.png', 'image/png', 'Dimensi gambar maksimal'],
    ];
    foreach ($cases as [$file, $name, $mime, $expected]) {
        check_redirect($lib->upload('/petugas/buku/14/sampul', 'cover', "{$fixtures}/{$file}", $name, $mime), '/petugas/buku/14', $name);
        $message = flash_text($lib->get('/petugas/buku/14'));
        check(str_contains($message, $expected), "{$name}: pesan '{$message}', diharapkan '{$expected}'");
    }
    check(dbv('SELECT cover FROM books WHERE id = 14') === null, 'Kolom cover terisi file berbahaya');
    check(count(glob($coverDir . '/*') ?: []) === 0, 'Ada file tersimpan di folder cover');
    check($auditCount('book.cover_rejected') === $rejected + count($cases), 'Penolakan upload tidak tercatat');
});

test('Upload cover: gambar valid di-encode ulang, nama acak, di luar public/, disajikan sebagai gambar', function () use ($as, $c, $fixtures, $coverDir) {
    $lib = $as('lib');
    $lib->get('/petugas/buku/14');
    check_redirect($lib->upload('/petugas/buku/14/sampul', 'cover', "{$fixtures}/polyglot.png", '../../public/evil.php.png', 'image/png'), '/petugas/buku/14', 'Upload polyglot');
    $name = (string) dbv('SELECT cover FROM books WHERE id = 14');
    check(preg_match('/^[a-f0-9]{32}\.png$/', $name) === 1, "Nama file tidak acak: {$name}");
    $stored = (string) file_get_contents("{$coverDir}/{$name}");
    check(!str_contains($stored, '<?php') && !str_contains($stored, 'PWNED'), 'Payload PHP ikut tersimpan');
    check(!file_exists(APP_DIR . '/public/evil.php.png') && !file_exists(APP_DIR . '/public/' . $name), 'File tersimpan di public/');
    $resp = $c()->get('/sampul/14');
    check_status($resp, 200, 'GET /sampul/14');
    check($resp->header('content-type') === 'image/png' && $resp->header('x-content-type-options') === 'nosniff', 'Header gambar salah');
    check(str_starts_with($resp->body, "\x89PNG"), 'Isi bukan PNG');
    check_status($c()->get("/covers/{$name}"), 404, 'Akses langsung ke file cover');
    check_status($c()->get('/sampul/13'), 404, 'Buku tanpa cover');
    check_redirect($lib->upload('/petugas/buku/14/sampul', 'cover', "{$fixtures}/ok.jpg", 'cover.jpg', 'image/jpeg'), '/petugas/buku/14', 'Ganti cover');
    check(!file_exists("{$coverDir}/{$name}"), 'File cover lama tidak dihapus');
    check_status($as('alice')->upload('/petugas/buku/14/sampul', 'cover', "{$fixtures}/ok.png", 'ok.png', 'image/png'), 403, 'Anggota upload cover');
});

test('XSS: markup di data buku, nama, dan pencarian ditampilkan sebagai teks', function () use ($c, $as, $password) {
    $lib = $as('lib');
    $resp = $lib->post('/petugas/buku', ['title' => '<script>alert("xss")</script>', 'author' => '"><img src=x onerror=alert(1)>', 'description' => "<b>tebal</b>\n<iframe src=//evil.example></iframe>"]);
    check_redirect($resp, '/petugas/buku/', 'Tambah buku XSS');
    $bookId = (int) basename($resp->location());
    $client = $c();
    $client->get('/daftar');
    $pw = $password();
    $client->post('/daftar', ['name' => '<svg onload=alert(1)>', 'email' => 'xss@test.local', 'password' => $pw, 'password_confirm' => $pw]);
    $pages = [
        'detail publik' => $c()->get("/buku/{$bookId}"),
        'katalog' => $c()->get('/katalog?q=script'),
        'pencarian reflektif' => $c()->get('/katalog?q=' . rawurlencode('"><script>alert(2)</script>')),
        'detail petugas' => $lib->get("/petugas/buku/{$bookId}"),
        'form ubah' => $lib->get("/petugas/buku/{$bookId}/ubah"),
        'daftar anggota' => $lib->get('/petugas/anggota?q=xss'),
        'audit log' => $as('admin')->get('/admin/audit?aksi=book.'),
    ];
    foreach ($pages as $label => $page) {
        check_status($page, 200, $label);
        foreach (['<script>alert', '<img src=x', '<iframe', '<svg onload', '<b>tebal'] as $raw) {
            check(!str_contains($page->body, $raw), "{$label}: markup mentah '{$raw}' ikut dirender");
        }
    }
    check(str_contains($pages['detail publik']->body, '&lt;script&gt;alert'), 'Judul tidak di-escape seperti seharusnya');
});

/* ============================ G. Fitur brief v2 ============================ */

$lastMail = static function (string $to) use ($mailDir): string {
    $files = glob($mailDir . '/*.eml') ?: [];
    usort($files, static fn ($a, $b) => [filemtime($b), $b] <=> [filemtime($a), $a]);
    $best = '';
    foreach ($files as $file) {
        $mail = (string) file_get_contents($file);
        if (str_contains($mail, "\nTo: {$to}\n")) {
            $best = $mail;
            break;
        }
    }
    return $best;
};
$mailToken = static fn (string $to): string => preg_match('/token=([a-f0-9]{64})/', $lastMail($to), $m) === 1 ? $m[1] : '';

test('Verifikasi email: sebelum verifikasi hanya katalog; token di-hash, sekali pakai, tautan dari APP_URL', function () use ($c, $password, $mailToken, $lastMail, &$secrets) {
    $pw = $password();
    $client = $c();
    $client->get('/daftar');
    check_redirect($client->post('/daftar', ['name' => 'Baru', 'email' => 'baru@test.local', 'password' => $pw, 'password_confirm' => $pw]), '/masuk', 'Daftar');
    $token = $mailToken('baru@test.local');
    $secrets[] = $token;
    check($token !== '' && str_contains($lastMail('baru@test.local'), 'http://sipustaka.test/verifikasi-email'), 'Email verifikasi tidak terkirim');
    check((int) dbv('SELECT COUNT(*) FROM email_tokens WHERE token_hash = ?', [$token]) === 0 && (int) dbv('SELECT COUNT(*) FROM email_tokens WHERE token_hash = ?', [hash('sha256', $token)]) === 1, 'Token tersimpan mentah');
    $client->login('baru@test.local', $pw);
    foreach (['/akun', '/akun/pinjaman', '/akun/paket'] as $path) {
        check_redirect($client->get($path), '/verifikasi-email', $path);
    }
    $client->get('/verifikasi-email');
    check_redirect($client->post('/buku/13/pinjam'), '/verifikasi-email', 'Pinjam sebelum verifikasi');
    check_status($client->get('/katalog'), 200, 'Katalog');
    check_status($client->get('/verifikasi-email/konfirmasi?token=' . $token), 200, 'GET konfirmasi');
    check(dbv("SELECT email_verified_at FROM users WHERE email = 'baru@test.local'") === null, 'GET sudah memverifikasi (prefetch)');
    $client->post('/verifikasi-email/konfirmasi', ['token' => str_repeat('0', 64)]);
    check(dbv("SELECT email_verified_at FROM users WHERE email = 'baru@test.local'") === null, 'Token palsu diterima');
    $client->post('/verifikasi-email/konfirmasi', ['token' => $token]);
    check_status($client->get('/akun/pinjaman'), 200, 'Setelah verifikasi');
    dbexec("UPDATE users SET email_verified_at = NULL WHERE email = 'baru@test.local'");
    $client->get('/verifikasi-email');
    $client->post('/verifikasi-email/konfirmasi', ['token' => $token]);
    check(dbv("SELECT email_verified_at FROM users WHERE email = 'baru@test.local'") === null, 'Token dipakai dua kali');
});

test('Register & lupa password: respons sama untuk email terdaftar dan tidak (anti enumeration)', function () use ($c, $password) {
    $pw = $password();
    $users = (int) dbv('SELECT COUNT(*) FROM users');
    $results = [];
    foreach (['alice@test.local', 'belum-ada@test.local'] as $email) {
        $client = $c();
        $client->get('/daftar');
        $r = $client->post('/daftar', ['name' => 'A B', 'email' => $email, 'password' => $pw, 'password_confirm' => $pw]);
        $results['daftar'][] = [$r->status, $r->location(), flash_text($client->get('/masuk'))];
        $client = $c();
        $client->get('/lupa-password');
        $r = $client->post('/lupa-password', ['email' => str_replace('belum', 'tidak', $email)]);
        $results['lupa'][] = [$r->status, $r->location(), flash_text($client->get('/masuk'))];
    }
    check($results['daftar'][0] === $results['daftar'][1] && $results['lupa'][0] === $results['lupa'][1], 'Respons berbeda: ' . json_encode($results));
    check((int) dbv('SELECT COUNT(*) FROM users') === $users + 1, 'Akun duplikat terbentuk');
});

test('Reset password: sekali pakai, kedaluwarsa, sesi lama gugur, token verifikasi tidak bisa dipakai', function () use ($c, $as, $users, $password, $mailToken, &$secrets) {
    $old = $as('reset');
    $ask = static function () use ($c, $users, $mailToken, &$secrets): string {
        $client = $c();
        $client->get('/lupa-password');
        $client->post('/lupa-password', ['email' => $users['reset']['email']]);
        return $secrets[] = $mailToken($users['reset']['email']);
    };
    $use = static function (string $token, string $pw) use ($c): string {
        $client = $c();
        $client->get('/reset-password?token=' . $token);
        $client->post('/reset-password', ['token' => $token, 'password' => $pw, 'password_confirm' => $pw]);
        return flash_text($client->get('/masuk'));
    };
    $first = $ask();
    sleep(1);
    $second = $ask();
    $pw = $password();
    check(str_contains($use($first, $pw), 'tidak valid'), 'Token lama masih berlaku setelah minta baru');
    check(str_contains($use($second, $pw), 'tersimpan'), 'Reset sah gagal');
    check(str_contains($use($second, $password()), 'tidak valid'), 'Token dipakai dua kali');
    check_redirect($old->get('/akun'), '/masuk', 'Sesi lama');
    check_redirect($c()->login($users['reset']['email'], $pw), '/akun/pinjaman', 'Login password baru');
    sleep(1);
    $third = $ask();
    dbexec('UPDATE email_tokens SET expires_at = NOW() - INTERVAL 1 MINUTE WHERE token_hash = ?', [hash('sha256', $third)]);
    check(str_contains($use($third, $password()), 'tidak valid'), 'Token kedaluwarsa diterima');
    dbexec("INSERT INTO email_tokens (user_id, purpose, token_hash, created_at, expires_at) VALUES (?, 'verify', ?, NOW(), NOW() + INTERVAL 1 DAY)", [$users['reset']['id'], hash('sha256', str_repeat('ab', 32))]);
    check(str_contains($use(str_repeat('ab', 32), $password()), 'tidak valid'), 'Token verifikasi bisa mereset password');
});

$sign = static function (array $data, ?int $time = null, ?string $secret = null) use ($paySecret): array {
    $body = json_encode($data);
    $time = (string) ($time ?? time());
    return [$body, $time, hash_hmac('sha256', $time . '.' . $body, $secret ?? $paySecret)];
};
$callback = static function (array $signed) use ($B): array {
    [$body, $time, $signature] = $signed;
    $h = curl_init($B . '/pembayaran/callback');
    curl_setopt_array($h, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Timestamp: ' . $time, 'X-Signature: ' . $signature]]);
    $out = json_decode((string) curl_exec($h), true);
    return [curl_getinfo($h, CURLINFO_RESPONSE_CODE), $out['status'] ?? null];
};

test('Premium: harga dari server, callback HMAC, idempoten, tanda tangan/jumlah/waktu palsu ditolak', function () use ($as, $users, $sign, $callback) {
    $prem = $as('prem');
    $resp = $prem->post('/akun/paket/premium', ['amount' => '1', 'price' => '1', 'period_days' => '9999']);
    $id = (int) basename($resp->location());
    $prem->post('/akun/paket/premium');
    check((int) dbv('SELECT amount FROM invoices WHERE id = ?', [$id]) === 25000 && (int) dbv("SELECT COUNT(*) FROM invoices WHERE member_id = ?", [$users['prem']['id']]) === 1, 'Harga dari form dipakai atau tagihan dobel');
    $data = ['event_id' => 'evt_premium_1', 'invoice' => sprintf('INV-%06d', $id), 'amount' => 25000, 'status' => 'paid'];
    check($callback($sign($data, null, str_repeat('x', 64))) === [401, 'invalid_signature'], 'Kunci salah diterima');
    check($callback($sign($data, time() - 4000)) === [401, 'invalid_signature'], 'Timestamp lama diterima');
    $tampered = $sign($data);
    $tampered[0] = str_replace('25000', '1', $tampered[0]);
    check($callback($tampered) === [401, 'invalid_signature'], 'Body diubah diterima');
    check($callback($sign(['amount' => 1] + $data)) === [422, 'amount_mismatch'], 'Jumlah salah diterima');
    check($callback($sign(['amount' => '25000'] + $data)) === [422, 'invalid_payload'], 'Tipe jumlah salah diterima');
    check($callback($sign(['invoice' => 'INV-999999'] + $data))[0] === 404, 'Tagihan tidak ada');
    check(dbv('SELECT status FROM invoices WHERE id = ?', [$id]) === 'unpaid', 'Callback palsu melunasi tagihan');
    check($callback($sign($data)) === [200, 'paid'], 'Callback sah gagal');
    check($callback($sign($data)) === [200, 'duplicate'], 'Replay tidak idempoten');
    check($callback($sign(['event_id' => 'evt_premium_2'] + $data)) === [409, 'not_payable'], 'Bayar dobel diterima');
    check((int) dbv('SELECT COUNT(*) FROM subscriptions WHERE member_id = ?', [$users['prem']['id']]) === 1, 'Langganan dobel');
});

test('Race condition: 6 callback bersamaan untuk satu tagihan hanya mengaktifkan satu langganan', function () use ($as, $users, $sign, $B) {
    $id = (int) basename($as('prem2')->post('/akun/paket/premium')->location());
    $multi = curl_multi_init();
    $handles = [];
    for ($i = 0; $i < 6; $i++) {
        [$body, $time, $signature] = $sign(['event_id' => 'evt_race_' . intdiv($i, 2), 'invoice' => sprintf('INV-%06d', $id), 'amount' => 25000, 'status' => 'paid']);
        $handles[$i] = curl_init($B . '/pembayaran/callback');
        curl_setopt_array($handles[$i], [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['X-Timestamp: ' . $time, 'X-Signature: ' . $signature]]);
        curl_multi_add_handle($multi, $handles[$i]);
    }
    do {
        curl_multi_exec($multi, $running);
        curl_multi_select($multi, 0.2);
    } while ($running > 0);
    $paid = count(array_filter($handles, static fn ($h) => str_contains((string) curl_multi_getcontent($h), '"paid"')));
    check($paid === 1 && (int) dbv('SELECT COUNT(*) FROM subscriptions WHERE member_id = ?', [$users['prem2']['id']]) === 1, "Callback sukses: {$paid}");
});

test('Batas paket: Basic 3 buku/7 hari, Premium lebih dari 3 buku/14 hari; diskon denda dikunci saat ambil', function () use ($as, $users, $librarians, $day, $addLoan) {
    $prem = $as('prem');
    foreach ([8, 13, 15, 9] as $book) {
        $prem->post("/buku/{$book}/pinjam");
    }
    check((int) dbv("SELECT COUNT(*) FROM loans WHERE member_id = ? AND status = 'pending'", [$users['prem']['id']]) === 4, 'Kuota Premium tidak berlaku');
    $loan = (int) dbv("SELECT id FROM loans WHERE member_id = ? AND book_id = 15", [$users['prem']['id']]);
    $librarians[0]->post("/petugas/pinjaman/{$loan}/setujui");
    $librarians[0]->post("/petugas/pinjaman/{$loan}/ambil");
    $row = dbrow('SELECT due_date, fine_discount FROM loans WHERE id = ?', [$loan]);
    check($row['due_date'] === $day(14) && (int) $row['fine_discount'] === 50, 'Durasi/diskon Premium salah: ' . json_encode($row));
    dbexec('UPDATE loans SET due_date = ? WHERE id = ?', [$day(-4), $loan]);
    $librarians[0]->post("/petugas/pinjaman/{$loan}/kembali");
    check((int) dbv('SELECT amount FROM invoices WHERE loan_id = ?', [$loan]) === 2000, 'Diskon 50% tidak diterapkan');
    $basic = $addLoan('prem2', 15, 'borrowed', 'B00015-012', $day(-4)); // diambil saat Basic (diskon 0)
    $librarians[0]->post("/petugas/pinjaman/{$basic}/kembali");
    check((int) dbv('SELECT amount FROM invoices WHERE loan_id = ?', [$basic]) === 4000, 'Upgrade belakangan memotong denda lama');
});

test('Tagihan: IDOR ditolak, denda tidak bisa dibatalkan anggota, anggota tidak bisa melunasi sendiri', function () use ($as, $users) {
    $fine = (int) dbv("SELECT id FROM invoices WHERE member_id = ? AND kind = 'fine'", [$users['prem']['id']]);
    $alice = $as('alice');
    check_status($alice->get("/akun/tagihan/{$fine}"), 404, 'Lihat tagihan orang lain');
    check_status($alice->post("/akun/tagihan/{$fine}/batal"), 404, 'Batalkan tagihan orang lain');
    $prem = $as('prem');
    $prem->post("/akun/tagihan/{$fine}/batal");
    check_status($prem->post("/petugas/tagihan/{$fine}/lunas"), 403, 'Melunasi sendiri');
    check(dbv('SELECT status FROM invoices WHERE id = ?', [$fine]) === 'unpaid', 'Denda hilang');
});

test('Paket: hanya admin yang bisa mengubah harga dan batas, nilai di luar rentang ditolak', function () use ($as) {
    $values = [];
    foreach ($GLOBALS['__testdb']->query('SELECT * FROM plans')->fetchAll(PDO::FETCH_ASSOC) as $plan) {
        foreach ($plan as $field => $value) {
            $field === 'code' || $values[$plan['code'] . '_' . $field] = (string) $value;
        }
    }
    check_status($as('alice')->post('/admin/paket', ['premium_price' => '1'] + $values), 403, 'Anggota');
    check_status($as('lib')->post('/admin/paket', ['premium_price' => '1'] + $values), 403, 'Pustakawan');
    $admin = $as('admin');
    check_status($admin->post('/admin/paket', ['premium_fine_discount' => '150'] + $values), 422, 'Diskon 150%');
    check_redirect($admin->post('/admin/paket', ['premium_price' => '30000'] + $values), '/admin/paket', 'Admin');
    check((int) dbv("SELECT price FROM plans WHERE code = 'premium'") === 30000, 'Harga tidak tersimpan');
});

test('Tautan beli: hanya https + domain mitra, tujuan dari database dan dicek ulang, klik dibatasi', function () use ($as, $c) {
    $lib = $as('lib');
    $save = static fn (string $url) => $lib->post('/petugas/buku/13', ['title' => 'Buku Lain', 'author' => 'Pengarang Uji', 'buy_url' => $url]);
    foreach (['http://www.gramedia.com/x', 'https://evil.example/', 'https://www.gramedia.com.evil.example/', 'https://www.gramedia.com@evil.example/', 'https://www.gramedia.com:8443/', 'javascript:alert(1)', '//evil.example', "https://www.gramedia.com\\@evil.example"] as $url) {
        check_status($save($url), 422, $url);
    }
    check_redirect($save('https://www.gramedia.com/products/x?ref=sipustaka'), '/petugas/buku/13', 'URL sah');
    for ($i = 0; $i < 3; $i++) {
        $resp = $c()->get('/buku/13/beli?url=https://evil.example');
        check($resp->status === 302 && $resp->location() === 'https://www.gramedia.com/products/x?ref=sipustaka', 'Redirect: ' . $resp->location());
    }
    check((int) dbv('SELECT COUNT(*) FROM buy_clicks WHERE book_id = 13') === 1, 'Klik bisa digelembungkan');
    dbexec("UPDATE books SET buy_url = 'https://evil.example/' WHERE id = 13"); // data lama/di luar allowlist
    check_status($c()->get('/buku/13/beli'), 404, 'Domain di luar allowlist di database');
});

test('Laporan & CSV: hanya admin, sel berawalan simbol rumus dinetralkan, jenis di-whitelist', function () use ($as, $c, $addLoan, $day) {
    foreach (['alice', 'lib'] as $who) {
        check_status($as($who)->get('/admin/laporan/ekspor?jenis=terlambat'), 403, $who);
    }
    dbexec("UPDATE users SET name = '=HYPERLINK(\"http://evil\")' WHERE email = 'm1@test.local'");
    dbexec("UPDATE books SET title = '@SUM(1+1)' WHERE id = 15");
    $addLoan('m1', 15, 'borrowed', 'B00015-011', $day(-2));
    $admin = $as('admin');
    $csv = $admin->get('/admin/laporan/ekspor?jenis=terlambat');
    check($csv->status === 200 && str_starts_with((string) $csv->header('content-type'), 'text/csv') && str_contains((string) $csv->header('content-disposition'), 'attachment'), 'Header CSV');
    check(str_contains($csv->body, "'=HYPERLINK") && str_contains($csv->body, "'@SUM") && preg_match('/(^|,|\n)"?[=@+]/', $csv->body) !== 1, 'Rumus tidak dinetralkan: ' . $csv->body);
    foreach (['pendapatan', 'populer', 'paket', 'klik'] as $type) {
        check_status($admin->get("/admin/laporan/ekspor?jenis={$type}"), 200, $type);
    }
    check_status($admin->get('/admin/laporan/ekspor?jenis=users'), 404, 'Jenis tidak dikenal');
});

test('Cron: batal otomatis melepas eksemplar ke antrean, pengingat sekali kirim, retensi audit', function () use ($baseEnv, $addLoan, $users, $day, $copyIds, $lastMail, $mailDir) {
    $late = $addLoan('exp', 16, 'approved', 'B00016-001');
    dbexec('UPDATE loans SET pickup_deadline = ? WHERE id = ?', [$day(-1), $late]);
    dbexec("INSERT INTO reservations (member_id, book_id, status, created_at) VALUES (?, 16, 'active', NOW())", [$users['exp2']['id']]);
    $due = $addLoan('canceler', 15, 'borrowed', 'B00015-010', $day(1));
    dbexec("INSERT INTO audit_logs (action, created_at) VALUES ('lama.sekali', NOW() - INTERVAL 400 DAY)");
    $run = static function () use ($baseEnv): string {
        $process = proc_open([PHP_BINARY, APP_DIR . '/bin/cron.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, APP_DIR, $baseEnv + ['PATH' => (string) getenv('PATH')]);
        $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        proc_close($process);
        return $out;
    };
    $out = $run();
    check(str_contains($out, 'dibatalkan=1'), "Keluaran cron: {$out}");
    check(dbv('SELECT status FROM loans WHERE id = ?', [$late]) === 'cancelled', 'Pengajuan tidak dibatalkan');
    check((int) dbv("SELECT copy_id FROM loans WHERE member_id = ? AND status = 'approved'", [$users['exp2']['id']]) === $copyIds['B00016-001'], 'Eksemplar tidak ke antrean');
    $mail = $lastMail($users['canceler']['email']);
    check(str_contains($mail, 'jatuh tempo') && !str_contains($mail, 'Buku Premium') && !str_contains($mail, '@SUM'), 'Pengingat hilang atau isinya berlebihan');
    check((int) dbv("SELECT COUNT(*) FROM audit_logs WHERE action = 'lama.sekali'") === 0, 'Retensi audit tidak jalan');
    $count = count(glob($mailDir . '/*.eml') ?: []);
    $run();
    check(count(glob($mailDir . '/*.eml') ?: []) === $count, 'Pengingat terkirim ganda');
});

test('Header email tidak bisa disisipi (header injection)', function () use ($baseEnv, $mailDir) {
    $code = 'require "src/bootstrap.php"; try { send_mail("a@test.local\r\nBcc: x@evil.test", "s", ["b"]); echo "LOLOS"; } catch (InvalidArgumentException) { echo "ditolak"; } send_mail("inj@test.local", "Halo\r\nBcc: x@evil.test", ["isi"]);';
    $process = proc_open([PHP_BINARY, '-r', $code], [1 => ['pipe', 'w']], $pipes, APP_DIR, $baseEnv + ['PATH' => (string) getenv('PATH')]);
    $out = stream_get_contents($pipes[1]);
    proc_close($process);
    check($out === 'ditolak', "Penerima: {$out}");
    foreach (glob($mailDir . '/*.eml') ?: [] as $file) {
        check(preg_match('/^Bcc:/m', (string) file_get_contents($file)) !== 1, 'Header Bcc tersisip');
    }
});

/* ======================= F. Error, sesi, konfigurasi ====================== */

test('Method salah ditolak dan GET tidak pernah mengubah data', function () use ($c) {
    $client = $c();
    check_status($client->get('/keluar'), 405, 'GET /keluar');
    check_status($client->get('/petugas/pinjaman/1/setujui'), 405, 'GET setujui');
    check_status($client->get('/buku/8/pinjam'), 405, 'GET ajukan');
    check_status($client->get('/admin/pengguna/1/reset-password'), 405, 'GET reset password');
});

test('Pesan error tidak membocorkan detail internal (404, input aneh, database mati)', function () use ($c, $ports, $noLeak) {
    $client = $c();
    foreach (['/buku/99999999999' => 404, '/tidak/ada' => 404, '/petugas/buku/abc' => 404, '/katalog?halaman=999999' => 200, '/buku/0' => 404, '/sampul/0' => 404] as $path => $status) {
        $resp = $client->get($path);
        check_status($resp, $status, $path);
        $noLeak($resp, $path);
    }
    $client->get('/masuk');
    $resp = $client->post('/masuk', ['email' => ['x'], 'password' => ['y']]);
    check_status($resp, 422, 'Login dengan array');
    $noLeak($resp, 'login array');
    $broken = $c("http://127.0.0.1:{$ports['broken']}")->get('/katalog');
    check_status($broken, 500, 'Database tidak bisa diakses');
    check(str_contains($broken->body, 'Kode insiden'), 'Halaman 500 tanpa kode insiden');
    $noLeak($broken, 'database mati');
});

test('File di luar public/ tidak bisa diakses lewat URL (server bawaan PHP)', function () use ($c) {
    $client = $c();
    foreach (['/.env', '/.env.example', '/src/bootstrap.php', '/database/schema.sql', '/tests/run.php', '/storage/covers/.gitkeep', '/assets/../../.env', '/%2e%2e/.env'] as $path) {
        $resp = $client->get($path);
        check($resp->status === 404 || $resp->status === 400, "{$path} status {$resp->status}");
        check(!str_contains($resp->body, 'DB_PASSWORD') && !str_contains($resp->body, '<?php') && !str_contains($resp->body, 'CREATE TABLE'), "{$path} membocorkan isi file");
    }
});

test('Session berakhir setelah idle (server uji: idle 4 detik)', function () use ($as, $SHORT) {
    $client = $as('timeout', $SHORT);
    check_status($client->get('/akun'), 200, 'Langsung setelah login');
    sleep(5);
    check_redirect($client->get('/akun'), '/masuk', 'Setelah idle 5 detik');
});

test('Session berakhir setelah batas absolut walau aktif (server uji: 9 detik)', function () use ($as, $SHORT) {
    $client = $as('timeout', $SHORT);
    $start = time();
    $endedAt = null;
    while (time() - $start < 14) {
        sleep(2);
        if ($client->get('/akun')->status === 303) {
            $endedAt = time() - $start;
            break;
        }
    }
    check($endedAt !== null && $endedAt >= 9, 'Sesi berakhir pada detik ' . var_export($endedAt, true));
});

test('Area admin butuh konfirmasi password ulang (server uji: berlaku 1 detik)', function () use ($as, $SHORT, $users) {
    $admin = $as('admin', $SHORT);
    sleep(2);
    check_redirect($admin->get('/admin/pengaturan'), '/konfirmasi-password', 'GET admin tanpa konfirmasi');
    $admin->get('/akun');
    check_redirect($admin->post('/admin/pengaturan', ['pickup_days' => '14']), '/konfirmasi-password', 'POST admin tanpa konfirmasi');
    check((int) dbv("SELECT value FROM settings WHERE name = 'pickup_days'") === 2, 'Kebijakan berubah tanpa konfirmasi');
    $admin->get('/konfirmasi-password?next=%2Fadmin%2Fpengaturan');
    check_status($admin->post('/konfirmasi-password', ['password' => 'salah-sekali', 'next' => '/admin/pengaturan']), 422, 'Password salah');
    check_redirect($admin->post('/konfirmasi-password', ['password' => $users['admin']['password'], 'next' => '/admin/pengaturan']), '/admin/pengaturan', 'Password benar');
    check_status($admin->get('/admin/pengaturan'), 200, 'Setelah konfirmasi');
});

test('Kebijakan: admin bisa mengubah, nilai di luar batas ditolak', function () use ($as) {
    $admin = $as('admin');
    $valid = ['pickup_days' => '2', 'fine_per_day' => '1500', 'lost_book_fee' => '100000', 'audit_retention_days' => '365'];
    check_status($admin->post('/admin/pengaturan', ['fine_per_day' => '-5'] + $valid), 422, 'Denda negatif');
    check_status($admin->post('/admin/pengaturan', ['audit_retention_days' => '1'] + $valid), 422, 'Retensi audit terlalu pendek');
    check((int) dbv("SELECT value FROM settings WHERE name = 'fine_per_day'") === 1000, 'Nilai invalid tersimpan');
    check_redirect($admin->post('/admin/pengaturan', $valid), '/admin/pengaturan', 'Simpan valid');
    check((int) dbv("SELECT value FROM settings WHERE name = 'fine_per_day'") === 1500, 'Nilai valid tidak tersimpan');
    $admin->post('/admin/pengaturan', ['fine_per_day' => '1000'] + $valid);
});

test('Rate limit login per IP (server uji: 3 percobaan per 15 menit)', function () use ($c, $ports) {
    dbexec("DELETE FROM rate_limit_hits WHERE bucket LIKE 'login:ip:%'");
    $client = $c("http://127.0.0.1:{$ports['iplimit']}");
    $client->get('/masuk');
    for ($i = 1; $i <= 3; $i++) {
        check_status($client->post('/masuk', ['email' => "ip{$i}@test.local", 'password' => 'salah-xxxxxx']), 422, "Percobaan {$i}");
    }
    check_status($client->post('/masuk', ['email' => 'ip4@test.local', 'password' => 'salah-xxxxxx']), 429, 'Percobaan 4');
});

test('User database berizin minimum: audit log append-only, tanpa DELETE data transaksi, tanpa DDL', function () use ($db) {
    $app = new PDO("mysql:host={$db['host']};port={$db['port']};dbname={$db['name']}", $db['app_user'], $db['app_password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    check((int) $app->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn() > 0, 'Kontrol positif SELECT');
    foreach (["UPDATE audit_logs SET action = 'x'", 'DELETE FROM audit_logs', 'DELETE FROM users', 'DELETE FROM loans', 'DELETE FROM invoices', 'DELETE FROM payment_events', 'UPDATE subscriptions SET ends_at = NOW()', 'DELETE FROM reservations', 'DROP TABLE books', 'ALTER TABLE users ADD x INT', 'CREATE TABLE evil (id INT)'] as $sql) {
        try {
            $app->exec($sql);
            check(false, "Diizinkan: {$sql}");
        } catch (PDOException $error) {
            check(in_array((int) ($error->errorInfo[1] ?? 0), [1142, 1143, 1044], true), "{$sql}: error tak terduga " . $error->getMessage());
        }
    }
});

test('Audit log mencatat aksi penting tanpa password/token/email', function () use (&$secrets, $librarians) {
    $actions = ['auth.registered', 'auth.login_success', 'auth.login_failed', 'auth.login_blocked', 'auth.logout', 'auth.reauth_success',
        'authz.denied', 'authz.object_denied', 'security.csrf_rejected', 'book.created', 'book.cover_updated', 'book.cover_rejected',
        'loan.requested', 'loan.approved', 'loan.rejected', 'loan.picked_up', 'loan.returned', 'loan.lost', 'loan.renewed', 'loan.cancelled',
        'reservation.created', 'reservation.fulfilled', 'invoice.paid', 'user.status_changed', 'user.librarian_created',
        'account.password_changed', 'account.updated', 'settings.updated', 'auth.email_verified', 'auth.password_reset_self', 'subscription.activated', 'payment.rejected', 'plan.updated', 'report.exported', 'loan.expired', 'audit.purged'];
    foreach ($actions as $action) {
        check((int) dbv('SELECT COUNT(*) FROM audit_logs WHERE action = ?', [$action]) > 0, "Aksi {$action} tidak tercatat");
    }
    $dump = implode("\n", array_map(static fn ($row) => implode(' ', $row), $GLOBALS['__testdb']->query('SELECT action, COALESCE(details, ""), COALESCE(ip, "") FROM audit_logs')->fetchAll(PDO::FETCH_NUM)));
    foreach (array_merge($secrets, [$librarians[0]->csrf, (string) $librarians[0]->cookie()]) as $secret) {
        check(!str_contains($dump, $secret), 'Audit log memuat rahasia');
    }
    check(!str_contains($dump, '@test.local'), 'Audit log memuat email');
});

test('Semua halaman utama tiap peran tanpa inline script/style (kompatibel CSP)', function () use ($as, $c, $users, $aliceBorrowed) {
    $admin = $as('admin');
    $alice = $as('alice');
    $pages = [
        [$admin, '/katalog'], [$admin, '/katalog?urut=populer'], [$admin, '/buku/14'], [$admin, '/akun'], [$admin, '/akun/password'],
        [$admin, '/petugas'], [$admin, '/petugas/pinjaman?status=semua'], [$admin, '/petugas/pinjaman?status=menunggu'],
        [$admin, '/petugas/tagihan'], [$admin, '/petugas/tagihan?status=lunas'], [$admin, '/petugas/reservasi'],
        [$admin, '/petugas/buku'], [$admin, '/petugas/buku/14'], [$admin, '/petugas/buku/baru'], [$admin, '/petugas/buku/14/ubah'],
        [$admin, '/petugas/kategori'], [$admin, '/petugas/anggota'], [$admin, '/petugas/anggota/' . $users['alice']['id']],
        [$admin, '/admin/pengguna'], [$admin, '/admin/pengguna?peran=pustakawan'], [$admin, '/admin/pengaturan'], [$admin, '/admin/audit'], [$admin, '/admin/paket'], [$admin, '/admin/laporan'], [$alice, '/akun/paket'], [$c(), '/lupa-password'], [$c(), '/reset-password?token=x'], [$c(), '/verifikasi-email/konfirmasi?token=x'],
        [$alice, '/akun/pinjaman'], [$alice, "/akun/pinjaman/{$aliceBorrowed}"], [$alice, '/akun/tagihan'], [$alice, '/buku/8'],
        [$c(), '/masuk'], [$c(), '/daftar'], [$c(), '/buku/10'],
    ];
    foreach ($pages as [$client, $path]) {
        $resp = $client->get($path);
        check_status($resp, 200, $path);
        // Hanya cek di dalam tag HTML asli; teks yang sudah di-escape tidak mengandung "<".
        check(preg_match('/<script\b|<[^>]*\sstyle\s*=|<[^>]*\son[a-z]+\s*=/i', $resp->body) !== 1, "{$path} memuat inline script/style/event handler");
    }
});

test('Tidak ada PHP warning/notice/deprecation di log server selama pengujian', function () {
    foreach (['main', 'short', 'iplimit'] as $name) {
        $log = (string) file_get_contents(__DIR__ . "/output/server-{$name}.log");
        check(preg_match('/PHP (Warning|Notice|Deprecated|Fatal)|incident=/', $log, $m) !== 1, "Log {$name} memuat: " . ($m[0] ?? ''));
    }
    check(str_contains((string) file_get_contents(__DIR__ . '/output/server-broken.log'), 'incident='), 'Error database tidak tercatat di log server');
});

/* ------------------------------- Selesai -------------------------------- */
foreach ($servers as $process) {
    stop_server($process);
}
if (getenv('KEEP_TEST_DB') !== '1') {
    $root->exec("DROP DATABASE IF EXISTS `{$db['name']}`");
    foreach ($appHosts as $host) {
        $root->exec("DROP USER IF EXISTS '{$db['app_user']}'@'{$host}'");
        $root->exec("DROP USER IF EXISTS 'perpus_test_maint'@'{$host}'");
    }
}

$failed = array_filter($GLOBALS['__results'], static fn ($r) => !$r[1]);
printf("\n%d dari %d pengujian lulus.\n", count($GLOBALS['__results']) - count($failed), count($GLOBALS['__results']));
exit($failed === [] ? 0 : 1);
