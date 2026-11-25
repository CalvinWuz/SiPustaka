<?php
declare(strict_types=1);

/*
 * Email simulasi. MAIL_DRIVER=file (default) menulis .eml ke storage/mail di
 * luar public/; MAIL_DRIVER=mail memakai mail() bawaan PHP.
 */

function mail_dir(): string
{
    $dir = (string) config('MAIL_DIR', '');
    return $dir !== '' ? rtrim($dir, '/') : APP_ROOT . '/storage/mail';
}

/** Tautan email memakai APP_URL, bukan header Host (cegah host header poisoning). */
function absolute_url(string $path, array $query = []): string
{
    return rtrim((string) config('APP_URL', 'http://127.0.0.1:8080'), '/') . $path . ($query ? '?' . http_build_query($query) : '');
}

/** Buang CR/LF dan karakter kontrol agar nilai tidak bisa menyisipkan header. */
function mail_header_clean(string $value): string
{
    return trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', $value) ?? '');
}

/** @param string[] $lines isi teks biasa; jangan masukkan data pribadi yang tidak perlu */
function send_mail(string $to, string $subject, array $lines): void
{
    if (preg_match('/[\x00-\x1F\x7F]/', $to) === 1 || filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
        throw new InvalidArgumentException('Alamat email tidak valid');
    }
    $from = mail_header_clean((string) config('MAIL_FROM', 'no-reply@sipustaka.test'));
    $subject = mail_header_clean($subject);
    $body = str_replace("\r", '', implode("\n\n", $lines)) . "\n";

    if (config('MAIL_DRIVER', 'file') === 'mail') {
        if (!mail($to, mb_encode_mimeheader($subject, 'UTF-8'), $body, ['From' => $from, 'Content-Type' => 'text/plain; charset=UTF-8'])) {
            error_log('[perpustakaan] mail() gagal');
        }
        return;
    }
    $dir = mail_dir();
    if (!is_dir($dir) || !is_writable($dir)) {
        error_log('[perpustakaan] folder email tidak bisa ditulis');
        return;
    }
    $file = $dir . '/' . date('Ymd-His') . '-' . bin2hex(random_bytes(6)) . '.eml';
    file_put_contents($file, "From: {$from}\nTo: {$to}\nSubject: {$subject}\nContent-Type: text/plain; charset=UTF-8\n\n{$body}");
    chmod($file, 0600);
}

/* ----------------------------- Token email ------------------------------ */

/** Token acak 256 bit; hanya hash-nya disimpan. Token lama untuk tujuan sama gugur. */
function email_token_create(int $userId, string $purpose, int $ttlSeconds): string
{
    $token = bin2hex(random_bytes(32));
    q('UPDATE email_tokens SET used_at = ? WHERE user_id = ? AND purpose = ? AND used_at IS NULL', [now(), $userId, $purpose]);
    q(
        'INSERT INTO email_tokens (user_id, purpose, token_hash, created_at, expires_at) VALUES (?, ?, ?, ?, ?)',
        [$userId, $purpose, hash('sha256', $token), now(), date('Y-m-d H:i:s', time() + $ttlSeconds)]
    );
    return $token;
}

/** Pakai token tepat satu kali (update bersyarat). Wajib di dalam transaksi. */
function email_token_consume(#[\SensitiveParameter] string $token, string $purpose): ?int
{
    if (preg_match('/^[a-f0-9]{64}$/', $token) !== 1) {
        return null;
    }
    $hash = hash('sha256', $token);
    $updated = q('UPDATE email_tokens SET used_at = ? WHERE token_hash = ? AND purpose = ? AND used_at IS NULL AND expires_at > ?', [now(), $hash, $purpose, now()]);
    return $updated->rowCount() === 1 ? (int) q_val('SELECT user_id FROM email_tokens WHERE token_hash = ?', [$hash]) : null;
}

function send_verification(int $userId, string $email): void
{
    $token = email_token_create($userId, 'verify', 86400);
    send_mail($email, 'Verifikasi email SiPustaka', ['Buka tautan ini untuk memverifikasi email (berlaku 24 jam):', absolute_url('/verifikasi-email/konfirmasi', ['token' => $token]), 'Abaikan jika kamu tidak mendaftar.']);
}
