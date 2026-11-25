<?php
declare(strict_types=1);

/* -------------------------------------------------------------------------
 * Matriks izin. Tolak secara default: role/izin yang tidak tercantum = ditolak.
 * ---------------------------------------------------------------------- */
// Mengikuti tabel "Hak Akses per Role" di brief (bagian 6).
const PERMISSIONS = [
    'member' => ['account.self', 'history.own', 'loans.request'],
    'librarian' => ['account.self', 'history.own', 'staff.area', 'catalog.manage', 'members.view', 'loans.manage'],
    'admin' => [
        'account.self', 'history.own', 'staff.area', 'catalog.manage', 'members.view', 'loans.manage',
        'admin.users', 'admin.settings', 'admin.audit', 'admin.reports',
    ],
];

const LOGIN_MAX_PER_EMAIL = 5;          // percobaan gagal per email
const LOGIN_WINDOW_SECONDS = 900;       // 15 menit
const REAUTH_MAX_ATTEMPTS = 5;
const PASSWORD_OPTIONS = ['cost' => 12];
// Hash bcrypt dari string acak yang tidak diketahui siapa pun. Dipakai saat
// email tidak terdaftar supaya waktu respons login tetap mirip.
const DUMMY_PASSWORD_HASH = '$2y$12$b1.PVdGLJqaM9h1.O0NTzeI4dVkJRbLij/SGkOc1wZ.xt1Ieey/nG';

function can(?array $user, string $permission): bool
{
    return $user !== null && in_array($permission, PERMISSIONS[$user['role']] ?? [], true);
}

function home_for(string $role): string
{
    return $role === 'member' ? '/akun/pinjaman' : '/petugas';
}

/* -------------------------------------------------------------------------
 * Session
 * ---------------------------------------------------------------------- */
function session_boot(): void
{
    ini_set('session.use_strict_mode', '1');   // tolak session ID buatan penyerang
    ini_set('session.use_only_cookies', '1');  // tidak ada session ID di URL
    ini_set('session.use_trans_sid', '0');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.gc_maxlifetime', (string) config_int('SESSION_ABSOLUTE_SECONDS', 28800));
    session_name('PERPUS_SID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => base_path() === '' ? '/' : base_path() . '/',
        'secure' => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    // Pengunjung anonim tidak dibuatkan session; session baru dimulai saat form
    // butuh CSRF, ada pesan flash, atau login (lihat session_ensure).
    $_SESSION = [];
    if (isset($_COOKIE['PERPUS_SID'])) {
        session_ensure();
    }
    register_shutdown_function(static function (): void {
        if (session_status() === PHP_SESSION_ACTIVE && $_SESSION === []) {
            session_destroy(); // cookie acak/kosong tidak menumpuk file session
        }
    });

    $now = time();
    if (isset($_SESSION['uid'])) {
        $idle = $now - (int) ($_SESSION['last_seen'] ?? 0);
        $age = $now - (int) ($_SESSION['login_at'] ?? 0);
        if ($idle > config_int('SESSION_IDLE_SECONDS', 1800) || $age > config_int('SESSION_ABSOLUTE_SECONDS', 28800)) {
            session_restart_fresh();
            flash('info', 'Sesi kamu sudah berakhir. Silakan masuk lagi.');
        }
    }
    if (isset($_SESSION['uid'])) {
        $_SESSION['last_seen'] = $now;
    }
}

function session_ensure(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
}

/** Hapus session lama di server dan cookie-nya, lalu mulai session kosong baru. */
function session_restart_fresh(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION = [];
        session_destroy();
    }
    session_id(session_create_id());
    session_start();
}

/** @param array{id:int|string, session_version:int|string} $user */
function login_user(array $user): void
{
    session_ensure();
    session_regenerate_id(true); // cegah session fixation
    $_SESSION = [
        'uid' => (int) $user['id'],
        'sv' => (int) $user['session_version'],
        'login_at' => time(),
        'last_seen' => time(),
        'reauth_at' => time(),
        'csrf' => bin2hex(random_bytes(32)),
    ];
}

/**
 * User dimuat ulang dari database setiap request. Akun yang dinonaktifkan atau
 * password-nya diganti (session_version naik) langsung kehilangan sesinya.
 */
function current_user(): ?array
{
    static $loaded = false;
    static $user = null;
    if ($loaded) {
        return $user;
    }
    $loaded = true;

    $uid = $_SESSION['uid'] ?? null;
    if (!is_int($uid)) {
        return null;
    }
    $row = q_one(
        'SELECT id, name, email, phone, role, status, must_change_password, session_version, email_verified_at, last_login_at, created_at
         FROM users WHERE id = ?',
        [$uid]
    );
    if ($row === null || $row['status'] !== 'active' || (int) $row['session_version'] !== (int) ($_SESSION['sv'] ?? -1)) {
        session_restart_fresh();
        flash('info', 'Sesi kamu tidak berlaku lagi. Silakan masuk kembali.');
        return null;
    }
    $row['id'] = (int) $row['id'];
    return $user = $row;
}

/* -------------------------------------------------------------------------
 * CSRF (synchronizer token per session)
 * ---------------------------------------------------------------------- */
function csrf_token(): string
{
    session_ensure();
    if (!isset($_SESSION['csrf']) || !is_string($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_valid(): bool
{
    $sent = $_POST['_csrf'] ?? '';
    $expected = $_SESSION['csrf'] ?? '';
    return is_string($sent) && is_string($expected) && $expected !== '' && hash_equals($expected, $sent);
}

/* -------------------------------------------------------------------------
 * Rate limit berbasis database (konsisten antar-proses PHP)
 * ---------------------------------------------------------------------- */

/**
 * Mencatat satu percobaan lalu menghitung. Jika melebihi batas, catatan barusan
 * dihapus dan fungsi mengembalikan false. Insert-dulu-baru-hitung membuat
 * request paralel tidak bisa melewati batas secara bersamaan.
 */
function rl_attempt(string $bucket, int $max, int $windowSeconds): bool
{
    q('INSERT INTO rate_limit_hits (bucket, hit_at) VALUES (?, ?)', [$bucket, now()]);
    $hitId = (int) db()->lastInsertId();
    $count = (int) q_val(
        'SELECT COUNT(*) FROM rate_limit_hits WHERE bucket = ? AND hit_at > ?',
        [$bucket, date('Y-m-d H:i:s', time() - $windowSeconds)]
    );
    if ($count > $max) {
        q('DELETE FROM rate_limit_hits WHERE id = ?', [$hitId]);
        return false;
    }
    if (random_int(1, 100) === 1) {
        q('DELETE FROM rate_limit_hits WHERE hit_at < ?', [date('Y-m-d H:i:s', time() - 86400)]);
    }
    return true;
}

function rl_clear(string $bucket): void
{
    q('DELETE FROM rate_limit_hits WHERE bucket = ?', [$bucket]);
}

/* -------------------------------------------------------------------------
 * Audit log. Jangan pernah memasukkan password, token, cookie, atau session ID.
 * ---------------------------------------------------------------------- */
function audit(string $action, ?string $targetType = null, ?int $targetId = null, array $details = [], ?int $actorId = null): void
{
    if ($actorId === null && isset($_SESSION['uid']) && is_int($_SESSION['uid'])) {
        $actorId = $_SESSION['uid'];
    }
    q(
        'INSERT INTO audit_logs (actor_id, action, target_type, target_id, ip, details, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
        [
            $actorId,
            $action,
            $targetType,
            $targetId,
            client_ip(),
            $details === [] ? null : json_encode($details, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            now(),
        ]
    );
}

/* -------------------------------------------------------------------------
 * Open redirect: hanya path internal sederhana yang boleh dipakai sebagai tujuan.
 * ---------------------------------------------------------------------- */
function safe_next(string $next, string $fallback): string
{
    return preg_match('#^/[A-Za-z0-9_-]+(/[A-Za-z0-9_-]+)*$#', $next) === 1 ? $next : $fallback;
}

/* -------------------------------------------------------------------------
 * Router: method → CSRF → autentikasi → otorisasi → handler
 * ---------------------------------------------------------------------- */
function dispatch(array $routes): never
{
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $path = request_path();
    $pathMatched = false;

    foreach ($routes as [$routeMethod, $pattern, $handler, $access]) {
        if (preg_match('#^' . $pattern . '$#', $path, $matches) !== 1) {
            continue;
        }
        $pathMatched = true;
        if ($routeMethod !== $method) {
            continue;
        }
        if (!is_string($access) || $access === '') {
            throw new LogicException("Route {$pattern} tidak punya aturan akses"); // deny by default
        }

        // 1. CSRF untuk semua request yang mengubah data. Webhook tidak memakai
        //    cookie; keasliannya dicek dengan HMAC di handler.
        if ($method !== 'GET' && $access !== 'webhook' && !csrf_valid()) {
            audit('security.csrf_rejected', null, null, ['path' => $path]);
            abort(403);
        }

        // 2. Autentikasi & otorisasi.
        $user = current_user();
        if ($access === 'guest') {
            if ($user !== null) {
                redirect(home_for($user['role']));
            }
        } elseif ($access !== 'public' && $access !== 'webhook') {
            if ($user === null) {
                if ($method === 'GET') {
                    redirect('/masuk?next=' . rawurlencode($path));
                }
                abort(403);
            }
            if (!can($user, $access)) {
                audit('authz.denied', null, null, ['path' => $path, 'method' => $method, 'need' => $access]);
                abort(403);
            }
            // Anggota yang emailnya belum terverifikasi hanya bisa melihat katalog.
            if ($user['role'] === 'member' && $user['email_verified_at'] === null && !in_array($handler, ['verify_notice', 'verify_resend', 'logout_submit'], true)) {
                redirect('/verifikasi-email');
            }
            // Password sementara wajib diganti sebelum memakai fitur lain.
            if ((int) $user['must_change_password'] === 1 && !in_array($handler, ['password_form', 'password_submit', 'logout_submit'], true)) {
                flash('warning', 'Ganti password sementara kamu terlebih dahulu.');
                redirect('/akun/password');
            }
            // Fitur admin butuh konfirmasi password dalam 15 menit terakhir.
            if (str_starts_with($access, 'admin.')) {
                $reauthAge = time() - (int) ($_SESSION['reauth_at'] ?? 0);
                if ($reauthAge > config_int('ADMIN_REAUTH_SECONDS', 900)) {
                    if ($method !== 'GET') {
                        // Isi form tidak disimpan atau dikirim ulang otomatis; pengguna
                        // dikembalikan ke halaman asalnya dan diberi tahu.
                        flash('warning', 'Aksi belum dijalankan. Konfirmasi password, lalu ulangi aksinya.');
                    }
                    redirect('/konfirmasi-password?next=' . rawurlencode($method === 'GET' ? $path : implode('/', array_slice(explode('/', $path), 0, 3))));
                }
            }
        }

        $params = array_map('intval', array_slice($matches, 1));
        try {
            $handler(...$params);
        } catch (HttpException $error) {
            abort($error->getCode());
        }
        exit;
    }

    abort($pathMatched ? 405 : 404);
}
