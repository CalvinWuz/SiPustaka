<?php
declare(strict_types=1);

/** Error HTTP yang dilempar handler; kode exception = status HTTP. */
class HttpException extends RuntimeException
{
}

/** Pelanggaran aturan bisnis/validasi; pesannya aman ditampilkan ke pengguna. */
class UserError extends RuntimeException
{
}

/** Escape untuk konteks HTML (teks dan atribut yang memakai tanda kutip). */
function e(string|int|float|null $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
}

function base_path(): string
{
    $base = rtrim((string) config('APP_BASE_PATH', ''), '/');
    // Hanya izinkan segmen path sederhana, mis. "/perpustakaan".
    return preg_match('#^(/[A-Za-z0-9._-]+)*$#', $base) === 1 ? $base : '';
}

function url(string $path, array $query = []): string
{
    $query = array_filter($query, static fn ($v) => $v !== '' && $v !== null && $v !== 0);
    return base_path() . $path . ($query ? '?' . http_build_query($query) : '');
}

function redirect(string $path, int $status = 303): never
{
    header('Location: ' . url($path), true, $status);
    exit;
}

function request_path(): string
{
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    $path = is_string($path) ? $path : '/';
    $base = base_path();
    if ($base !== '' && ($path === $base || str_starts_with($path, $base . '/'))) {
        $path = substr($path, strlen($base));
    }
    if ($path === '' || $path === '/index.php') {
        return '/';
    }
    return $path === '/' ? '/' : rtrim($path, '/');
}

function is_https(): bool
{
    // Header X-Forwarded-Proto sengaja tidak dipercaya (lihat threat model).
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (string) ($_SERVER['SERVER_PORT'] ?? '') === '443';
}

function client_ip(): string
{
    if (PHP_SAPI === 'cli') {
        return 'cli';
    }
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    return filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : '0.0.0.0';
}

/** Nilai POST bertipe string (array/objek ditolak menjadi string kosong). */
function input(string $key): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

/** Nilai POST mentah tanpa trim, untuk password. */
function input_raw(string $key): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? $value : '';
}

function query_param(string $key, int $maxLength = 100): string
{
    $value = $_GET[$key] ?? '';
    if (!is_string($value)) {
        return '';
    }
    $value = trim($value);
    if (!mb_check_encoding($value, 'UTF-8')) {
        return '';
    }
    return mb_substr($value, 0, $maxLength);
}

function query_int(string $key): int
{
    $value = $_GET[$key] ?? '';
    return (is_string($value) && preg_match('/^\d{1,9}$/', $value) === 1) ? (int) $value : 0;
}

function send_security_headers(): void
{
    header_remove('X-Powered-By');
    header("Content-Security-Policy: default-src 'none'; style-src 'self'; img-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
    header('Cross-Origin-Opener-Policy: same-origin');
    header('Cache-Control: no-store');
    if (is_https() && config('HSTS_ENABLED') === 'true') {
        header('Strict-Transport-Security: max-age=31536000');
    }
}

function flash(string $type, string $message): void
{
    session_ensure();
    $_SESSION['flash'][] = [$type, $message];
}

function flash_take(): array
{
    $messages = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return is_array($messages) ? $messages : [];
}

/** Render template di dalam layout lalu hentikan request. */
function render(string $template, array $data = [], int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: text/html; charset=UTF-8');
    $data['user'] = current_user();
    $data['flash'] = flash_take();
    $data['title'] ??= 'SiPustaka';
    $data['content'] = render_partial($template, $data);
    echo render_partial('layout', $data);
    exit;
}

/** Nama template selalu konstanta dari kode, tidak pernah dari input. */
function render_partial(string $template, array $data = []): string
{
    $__file = APP_ROOT . '/templates/' . $template . '.php';
    extract($data, EXTR_SKIP);
    ob_start();
    require $__file;
    return (string) ob_get_clean();
}

/* ------------------------- Helper tampilan ------------------------- */

const ROLE_LABELS = ['member' => 'Anggota', 'librarian' => 'Petugas', 'admin' => 'Admin'];

function field_error(array $errors, string $field): string
{
    return isset($errors[$field]) ? '<span class="field-error">' . e($errors[$field]) . '</span>' : '';
}

/** Status "terlambat" diturunkan dari borrowed + due_date < hari ini. */
function loan_badge(array $loan): string
{
    $status = (string) $loan['status'];
    if ($status === 'borrowed' && $loan['due_date'] < today()) {
        return '<span class="badge badge-danger">Terlambat</span>';
    }
    $class = match ($status) {
        'pending' => 'badge-warning',
        'approved', 'borrowed' => '',
        'rejected', 'lost' => 'badge-danger',
        default => 'badge-muted',
    };
    return '<span class="badge ' . $class . '">' . e(LOAN_STATUS_LABELS[$status] ?? $status) . '</span>';
}

/** $row butuh kolom fine_amount dan fine_status (hasil LEFT JOIN fines). */
function fine_badge(array $row): string
{
    if ((int) ($row['fine_amount'] ?? 0) === 0) {
        return '<span class="muted">-</span>';
    }
    return $row['fine_status'] === 'unpaid'
        ? '<span class="badge badge-danger">' . e(rupiah($row['fine_amount'])) . ' belum lunas</span>'
        : '<span class="badge badge-muted">' . e(rupiah($row['fine_amount'])) . ' lunas</span>';
}

function status_badge(string $status): string
{
    return $status === 'active'
        ? '<span class="badge">Aktif</span>'
        : '<span class="badge badge-danger">Nonaktif</span>';
}

function abort(int $status): never
{
    $messages = [
        400 => ['Permintaan tidak valid', 'Data yang dikirim tidak bisa diproses.'],
        403 => ['Akses ditolak', 'Kamu tidak memiliki izin untuk membuka halaman atau melakukan aksi ini.'],
        404 => ['Tidak ditemukan', 'Halaman atau data yang kamu cari tidak ada.'],
        405 => ['Metode tidak diizinkan', 'Aksi ini tidak bisa dilakukan dengan cara tersebut.'],
        429 => ['Terlalu banyak permintaan', 'Coba lagi beberapa saat lagi.'],
    ];
    [$heading, $text] = $messages[$status] ?? $messages[400];
    render('error', ['title' => $heading, 'heading' => $heading, 'text' => $text], $status);
}

/**
 * Penanganan exception terakhir: detail hanya ke log server, pengguna
 * hanya melihat pesan generik + incident ID untuk dilaporkan.
 */
function handle_fatal(Throwable $error): void
{
    $incident = bin2hex(random_bytes(6));
    error_log(sprintf(
        '[perpustakaan] incident=%s %s(%s): %s @ %s:%d',
        $incident,
        get_class($error),
        (string) $error->getCode(),
        mb_substr($error->getMessage(), 0, 500),
        $error->getFile(),
        $error->getLine()
    ));

    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "Terjadi error (incident {$incident}). Detail ada di log PHP.\n");
        exit(1);
    }

    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=UTF-8');
    }
    $css = e(url('/assets/app.css'));
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>Terjadi kesalahan · SiPustaka</title><link rel="stylesheet" href="' . $css . '"></head>'
        . '<body><main class="wrap narrow"><div class="card"><h1>Terjadi kesalahan</h1>'
        . '<p>Permintaan tidak dapat diproses. Coba lagi nanti.</p>'
        . '<p class="muted">Kode insiden: <code>' . e($incident) . '</code></p>'
        . '<p><a href="' . e(url('/')) . '">Kembali ke katalog</a></p></div></main></body></html>';
}
