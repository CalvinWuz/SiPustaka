<?php
declare(strict_types=1);

/* Verifikasi email dan reset password mandiri. Token dipakai lewat POST. */

function verify_notice(): void
{
    if (current_user()['email_verified_at'] !== null) {
        redirect(home_for(current_user()['role']));
    }
    render('verify_notice', ['title' => 'Verifikasi email']);
}

function verify_resend(): void
{
    $user = current_user();
    if ($user['email_verified_at'] === null && rl_attempt('verify:user:' . $user['id'], 3, 3600)) {
        send_verification($user['id'], $user['email']);
    }
    flash('info', 'Jika kuota kirim ulang masih ada, email verifikasi baru sudah dikirim (maksimal 3 per jam).');
    redirect('/verifikasi-email');
}

function verify_form(): void
{
    header('Referrer-Policy: no-referrer');
    render('verify_confirm', ['title' => 'Konfirmasi email', 'token' => query_param('token', 64)]);
}

function token_rate_ok(): bool
{
    return rl_attempt('token:ip:' . client_ip(), config_int('TOKEN_MAX_PER_IP', 30), 900);
}

function token_result(?int $userId, string $success): never
{
    flash($userId === null ? 'danger' : 'success', $userId === null ? 'Tautan tidak valid, sudah dipakai, atau kedaluwarsa.' : $success);
    $user = current_user();
    redirect($user === null ? '/masuk' : home_for($user['role']));
}

function verify_submit(): void
{
    $token = input('token');
    $userId = token_rate_ok() ? db_transaction(function () use ($token): ?int {
        $id = email_token_consume($token, 'verify');
        if ($id !== null) {
            q('UPDATE users SET email_verified_at = ? WHERE id = ? AND email_verified_at IS NULL', [now(), $id]);
            audit('auth.email_verified', 'user', $id, [], $id);
        }
        return $id;
    }) : null;
    token_result($userId, 'Email berhasil diverifikasi.');
}

function forgot_form(): void
{
    render('forgot', ['title' => 'Lupa password', 'errors' => []]);
}

function forgot_submit(): void
{
    $errors = [];
    $email = v_email($errors);
    if ($errors !== []) {
        render('forgot', ['title' => 'Lupa password', 'errors' => $errors], 422);
    }
    if (rl_attempt('forgot:ip:' . client_ip(), config_int('FORGOT_MAX_PER_IP', 20), 3600) && rl_attempt('forgot:email:' . hash('sha256', $email), 3, 3600)) {
        $user = q_one("SELECT id FROM users WHERE email = ? AND status = 'active'", [$email]);
        if ($user !== null) {
            $token = email_token_create((int) $user['id'], 'reset', 1800);
            send_mail($email, 'Reset password SiPustaka', ['Buka tautan ini untuk membuat password baru (berlaku 30 menit, sekali pakai):', absolute_url('/reset-password', ['token' => $token]), 'Abaikan jika kamu tidak memintanya.']);
            audit('auth.reset_requested', 'user', (int) $user['id']);
        }
    }
    // Respons selalu sama, terdaftar atau tidak.
    flash('info', 'Jika email terdaftar, tautan reset password sudah dikirim.');
    redirect('/masuk');
}

function reset_form(): void
{
    header('Referrer-Policy: no-referrer');
    render('reset', ['title' => 'Buat password baru', 'token' => query_param('token', 64), 'errors' => []]);
}

function reset_submit(): void
{
    header('Referrer-Policy: no-referrer');
    $token = input('token');
    $errors = [];
    $new = v_new_password($errors);
    if ($errors !== []) {
        render('reset', ['title' => 'Buat password baru', 'token' => $token, 'errors' => $errors], 422);
    }
    if (!token_rate_ok()) {
        token_result(null, '');
    }
    $hash = hash_password($new);
    $userId = db_transaction(function () use ($token, $hash): ?int {
        $id = email_token_consume($token, 'reset');
        if ($id === null) {
            return null;
        }
        // Semua sesi lama gugur; email terbukti dikuasai pemiliknya.
        $updated = q("UPDATE users SET password_hash = ?, must_change_password = 0, session_version = session_version + 1, email_verified_at = COALESCE(email_verified_at, ?) WHERE id = ? AND status = 'active'", [$hash, now(), $id]);
        if ($updated->rowCount() !== 1) {
            return null;
        }
        rl_clear('login:email:' . hash('sha256', (string) q_val('SELECT email FROM users WHERE id = ?', [$id])));
        audit('auth.password_reset_self', 'user', $id, [], $id);
        return $id;
    });
    token_result($userId, 'Password baru tersimpan. Silakan masuk.');
}
