<?php
declare(strict_types=1);

/* --------------------- Akun sendiri (semua peran login) -------------------- */

function account_show(): void
{
    $user = current_user();
    render('account', ['title' => 'Akun saya', 'profile' => $user, 'errors' => [], 'old' => $user]);
}

function account_update(): void
{
    $user = current_user();
    $errors = [];
    // Allowlist: hanya nama dan telepon. Email, role, status tidak bisa diubah di sini.
    $name = v_text($errors, 'name', 'Nama', 2, 100);
    $phone = v_phone($errors);
    if ($errors !== []) {
        render('account', [
            'title' => 'Akun saya',
            'profile' => $user,
            'errors' => $errors,
            'old' => ['name' => input('name'), 'phone' => input('phone')],
        ], 422);
    }

    $changed = array_keys(array_diff_assoc(['name' => $name, 'phone' => $phone], ['name' => $user['name'], 'phone' => $user['phone']]));
    q('UPDATE users SET name = ?, phone = ? WHERE id = ?', [$name, $phone, $user['id']]);
    audit('account.updated', 'user', $user['id'], ['fields' => $changed]);
    flash('success', 'Profil diperbarui.');
    redirect('/akun');
}

function password_form(): void
{
    render('password', ['title' => 'Ganti password', 'errors' => [], 'forced' => (int) current_user()['must_change_password'] === 1]);
}

function password_submit(): void
{
    $user = current_user();
    $bucket = 'reauth:user:' . $user['id'];
    if (!rl_attempt($bucket, REAUTH_MAX_ATTEMPTS, LOGIN_WINDOW_SECONDS)) {
        audit('auth.reauth_blocked', 'user', $user['id']);
        session_restart_fresh();
        flash('danger', 'Terlalu banyak percobaan. Silakan masuk lagi nanti.');
        redirect('/masuk');
    }

    $errors = [];
    $new = v_new_password($errors);
    $hash = (string) q_val('SELECT password_hash FROM users WHERE id = ?', [$user['id']]);
    if (!password_verify(input_raw('current_password'), $hash)) {
        $errors['current_password'] = 'Password saat ini salah.';
        audit('auth.reauth_failed', 'user', $user['id']);
    } elseif ($new !== null && password_verify($new, $hash)) {
        $errors['password'] = 'Password baru harus berbeda dari password lama.';
    }
    if ($errors !== []) {
        render('password', ['title' => 'Ganti password', 'errors' => $errors, 'forced' => (int) $user['must_change_password'] === 1], 422);
    }

    rl_clear($bucket);
    // session_version naik: semua sesi lain untuk akun ini otomatis tidak berlaku.
    q('UPDATE users SET password_hash = ?, must_change_password = 0, session_version = session_version + 1 WHERE id = ?', [hash_password($new), $user['id']]);
    $version = (int) q_val('SELECT session_version FROM users WHERE id = ?', [$user['id']]);
    login_user(['id' => $user['id'], 'session_version' => $version]);
    audit('account.password_changed', 'user', $user['id']);
    flash('success', 'Password berhasil diganti. Sesi di perangkat lain sudah dikeluarkan.');
    redirect(home_for($user['role']));
}

/* ------------------------ Riwayat milik pengguna ------------------------- */

const MEMBER_LOAN_SELECT = "SELECT l.id, l.book_id, l.status, l.requested_at, l.decided_at, l.reject_reason, l.pickup_deadline,
        l.borrowed_at, l.due_date, l.returned_at, l.renew_count, l.reservation_id,
        bc.code, b.title, b.author, f.id AS fine_id, f.amount AS fine_amount, f.status AS fine_status
    FROM loans l
    JOIN books b ON b.id = l.book_id
    LEFT JOIN book_copies bc ON bc.id = l.copy_id
    LEFT JOIN fines f ON f.loan_id = l.id";

function my_loans(): void
{
    $user = current_user();
    // Kepemilikan: selalu difilter dengan ID dari session, bukan dari URL/form.
    $loans = q_all(MEMBER_LOAN_SELECT . " WHERE l.member_id = ?
        ORDER BY FIELD(l.status, 'approved', 'borrowed', 'pending') DESC, l.requested_at DESC LIMIT 200", [$user['id']]);
    $reservations = q_all(
        "SELECT r.id, r.book_id, r.status, r.created_at, b.title,
                (SELECT COUNT(*) FROM reservations r2 WHERE r2.book_id = r.book_id AND r2.status = 'active'
                   AND (r2.created_at < r.created_at OR (r2.created_at = r.created_at AND r2.id <= r.id))) AS position
         FROM reservations r JOIN books b ON b.id = r.book_id
         WHERE r.member_id = ? ORDER BY r.status = 'active' DESC, r.created_at DESC LIMIT 50",
        [$user['id']]
    );
    render('my_loans', [
        'title' => 'Pinjaman saya',
        'loans' => $loans,
        'reservations' => $reservations,
        'standing' => member_standing($user['id']),
        'rules' => settings(),
        'canRequest' => can($user, 'loans.request'),
    ]);
}

/** Muat pinjaman HANYA jika milik pengguna yang login; selain itu 404. */
function find_own_loan(int $loanId): array
{
    $user = current_user();
    $loan = q_one(MEMBER_LOAN_SELECT . ' WHERE l.id = ? AND l.member_id = ?', [$loanId, $user['id']]);
    if ($loan === null) {
        if ((int) q_val('SELECT COUNT(*) FROM loans WHERE id = ?', [$loanId]) > 0) {
            audit('authz.object_denied', 'loan', $loanId); // percobaan IDOR tercatat
        }
        throw new HttpException('', 404);
    }
    return $loan;
}

function my_loan_show(int $id): void
{
    $loan = find_own_loan($id);
    $waiting = (int) q_val("SELECT COUNT(*) FROM reservations WHERE book_id = ? AND status = 'active' AND member_id <> ?", [(int) $loan['book_id'], current_user()['id']]);
    render('my_loan', [
        'title' => 'Detail pinjaman',
        'loan' => $loan,
        'rules' => settings(),
        'waiting' => $waiting,
        'canRequest' => can(current_user(), 'loans.request'),
    ]);
}

function my_fines(): void
{
    $user = current_user();
    $fines = q_all(
        'SELECT f.id, f.amount, f.late_days, f.lost_fee, f.status, f.created_at, f.paid_at, l.id AS loan_id, b.title
         FROM fines f JOIN loans l ON l.id = f.loan_id JOIN books b ON b.id = l.book_id
         WHERE f.member_id = ? ORDER BY f.status = \'unpaid\' DESC, f.created_at DESC',
        [$user['id']]
    );
    render('my_fines', ['title' => 'Denda saya', 'fines' => $fines, 'rules' => settings()]);
}

/* --------------------------- Transaksi anggota --------------------------- */

function loan_request_submit(int $bookId): void
{
    $user = current_user();
    if (!rl_attempt('loanreq:user:' . $user['id'], LOAN_REQUESTS_PER_HOUR, 3600)) {
        flash('danger', 'Terlalu banyak pengajuan dalam satu jam. Coba lagi nanti.');
        redirect('/buku/' . $bookId);
    }
    try {
        $loanId = loan_request($user['id'], $bookId);
        flash('success', 'Pengajuan terkirim. Tunggu persetujuan pustakawan.');
        redirect('/akun/pinjaman/' . $loanId);
    } catch (UserError $error) {
        flash('danger', $error->getMessage());
        redirect('/buku/' . $bookId);
    }
}

function reservation_submit(int $bookId): void
{
    $user = current_user();
    if (!rl_attempt('reserve:user:' . $user['id'], RESERVATIONS_PER_HOUR, 3600)) {
        flash('danger', 'Terlalu banyak reservasi dalam satu jam. Coba lagi nanti.');
        redirect('/buku/' . $bookId);
    }
    try {
        reservation_create($user['id'], $bookId);
        flash('success', 'Reservasi dicatat. Eksemplar akan disiapkan otomatis saat ada yang dikembalikan.');
        redirect('/akun/pinjaman');
    } catch (UserError $error) {
        flash('danger', $error->getMessage());
        redirect('/buku/' . $bookId);
    }
}

function my_loan_renew(int $id): void
{
    find_own_loan($id);
    try {
        $newDue = loan_renew(current_user()['id'], $id);
        flash('success', 'Pinjaman diperpanjang sampai ' . $newDue . '.');
    } catch (UserError $error) {
        flash('danger', $error->getMessage());
    }
    redirect('/akun/pinjaman/' . $id);
}

function my_loan_cancel(int $id): void
{
    find_own_loan($id);
    try {
        loan_cancel_by_member(current_user()['id'], $id);
        flash('success', 'Pengajuan dibatalkan.');
    } catch (UserError $error) {
        flash('danger', $error->getMessage());
    }
    redirect('/akun/pinjaman/' . $id);
}

function my_reservation_cancel(int $id): void
{
    $user = current_user();
    if (q_one('SELECT id FROM reservations WHERE id = ? AND member_id = ?', [$id, $user['id']]) === null) {
        if (q_one('SELECT id FROM reservations WHERE id = ?', [$id]) !== null) {
            audit('authz.object_denied', 'reservation', $id);
        }
        throw new HttpException('', 404);
    }
    try {
        reservation_cancel($user['id'], $id);
        flash('success', 'Reservasi dibatalkan.');
    } catch (UserError $error) {
        flash('danger', $error->getMessage());
    }
    redirect('/akun/pinjaman');
}
