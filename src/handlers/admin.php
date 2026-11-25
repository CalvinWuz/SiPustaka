<?php
declare(strict_types=1);

/*
 * Semua route di file ini butuh izin admin.* DAN konfirmasi password dalam
 * 15 menit terakhir (dicek di dispatch()). Lewat UI, admin hanya bisa
 * mengelola akun anggota dan pustakawan; akun admin hanya lewat CLI.
 */

const USER_ROLE_FILTERS = ['semua' => null, 'anggota' => 'member', 'pustakawan' => 'librarian', 'admin' => 'admin'];
const MANAGEABLE_ROLES = ['member', 'librarian'];

function admin_users_index(array $errors = [], array $old = [], int $status = 200): void
{
    $term = query_param('q');
    $filter = query_param('peran', 20);
    if (!array_key_exists($filter, USER_ROLE_FILTERS)) {
        $filter = 'semua';
    }
    $role = USER_ROLE_FILTERS[$filter] ?? '';
    $users = q_all(
        "SELECT u.id, u.name, u.email, u.role, u.status, u.must_change_password, u.last_login_at, u.created_at,
                (SELECT COALESCE(SUM(f.amount), 0) FROM invoices f WHERE f.member_id = u.id AND f.kind = 'fine' AND f.status = 'unpaid') AS unpaid
         FROM users u
         WHERE (? = '' OR u.role = ?) AND (? = '' OR u.name LIKE ? OR u.email LIKE ?)
         ORDER BY FIELD(u.role, 'admin', 'librarian', 'member'), u.name LIMIT 300",
        [$role, $role, $term, like_pattern($term), like_pattern($term)]
    );
    render('admin/users', ['title' => 'Kelola pengguna', 'users' => $users, 'filter' => $filter, 'term' => $term, 'errors' => $errors, 'old' => $old], $status);
}

function admin_librarian_store(): void
{
    $errors = [];
    $name = v_text($errors, 'name', 'Nama', 2, 100);
    $email = v_email($errors);
    $old = ['name' => input('name'), 'email' => input('email')];
    if ($errors !== []) {
        admin_users_index($errors, $old, 422);
    }

    $password = temp_password();
    try {
        // Role selalu librarian. Admin baru hanya bisa dibuat lewat bin/create-admin.php.
        q(
            "INSERT INTO users (name, email, password_hash, role, status, must_change_password, email_verified_at) VALUES (?, ?, ?, 'librarian', 'active', 1, NOW())",
            [$name, $email, hash_password($password)]
        );
    } catch (PDOException $error) {
        if (is_duplicate_key($error)) {
            admin_users_index(['email' => 'Email ini sudah dipakai akun lain.'], $old, 422);
        }
        throw $error;
    }
    $id = (int) db()->lastInsertId();
    audit('user.librarian_created', 'user', $id, ['role' => 'librarian']);
    render('admin/temp_password', ['title' => 'Akun pustakawan dibuat', 'account' => ['name' => $name, 'email' => $email], 'password' => $password, 'created' => true]);
}

/** Target admin: hanya anggota/pustakawan, bukan diri sendiri, bukan admin lain. */
function find_managed_account(int $id): array
{
    $account = q_one('SELECT id, name, email, role, status FROM users WHERE id = ?', [$id]);
    if ($account === null || (int) $account['id'] === current_user()['id'] || !in_array($account['role'], MANAGEABLE_ROLES, true)) {
        audit('authz.object_denied', 'user', $id, ['action' => 'admin_manage']);
        throw new HttpException('', 404);
    }
    return $account;
}

function admin_user_status(int $id): void
{
    $account = find_managed_account($id);
    $errors = [];
    $status = v_enum($errors, 'status', 'Status', ['active', 'suspended']);
    if ($status === null) {
        throw new HttpException('', 400);
    }
    if ($account['status'] !== $status) {
        // session_version naik: sesi akun yang dinonaktifkan langsung berakhir.
        q('UPDATE users SET status = ?, session_version = session_version + 1 WHERE id = ?', [$status, $id]);
        audit('user.status_changed', 'user', $id, ['role' => $account['role'], 'from' => $account['status'], 'to' => $status]);
    }
    flash('success', 'Status akun ' . $account['name'] . ' diperbarui.');
    redirect(safe_next(input('return_to'), '/admin/pengguna'));
}

function admin_user_reset(int $id): void
{
    $account = find_managed_account($id);
    $password = temp_password();
    q(
        'UPDATE users SET password_hash = ?, must_change_password = 1, session_version = session_version + 1 WHERE id = ?',
        [hash_password($password), $id]
    );
    audit('user.password_reset', 'user', $id, ['role' => $account['role']]);
    render('admin/temp_password', ['title' => 'Password di-reset', 'account' => $account, 'password' => $password, 'created' => false]);
}

function admin_settings(array $errors = [], ?array $values = null, int $status = 200): void
{
    render('admin/settings', ['title' => 'Kebijakan peminjaman', 'values' => $values ?? settings(), 'errors' => $errors], $status);
}

function admin_settings_update(): void
{
    $errors = [];
    $new = [];
    foreach (SETTINGS_SCHEMA as $name => [$label, $min, $max]) {
        $new[$name] = v_int($errors, $name, $label, $min, $max);
    }
    if ($errors !== []) {
        $old = [];
        foreach (SETTINGS_SCHEMA as $name => $_) {
            $old[$name] = input($name);
        }
        admin_settings($errors, $old, 422);
    }

    $current = settings();
    $changes = [];
    db_transaction(function () use ($new, $current, &$changes): void {
        foreach ($new as $name => $value) {
            if ($current[$name] !== $value) {
                q('UPDATE settings SET value = ?, updated_by = ? WHERE name = ?', [$value, current_user()['id'], $name]);
                $changes[$name] = [$current[$name], $value];
            }
        }
        if ($changes !== []) {
            audit('settings.updated', 'settings', null, $changes);
        }
    });
    flash('success', $changes === [] ? 'Tidak ada perubahan.' : 'Kebijakan disimpan.');
    redirect('/admin/pengaturan');
}

/** Audit log hanya bisa dibaca. Tidak ada route edit/hapus. */
function admin_audit(): void
{
    $action = query_param('aksi', 50);
    if (preg_match('/^[a-z_.]*$/', $action) !== 1) {
        $action = '';
    }
    $perPage = 50;
    $prefix = addcslashes($action, '%_\\') . '%';
    $total = (int) q_val("SELECT COUNT(*) FROM audit_logs WHERE (? = '' OR action LIKE ?)", [$action, $prefix]);
    $pages = max(1, (int) ceil($total / $perPage));
    $page = min(max(1, query_int('halaman')), $pages);
    $logs = q_all(
        "SELECT a.id, a.action, a.target_type, a.target_id, a.ip, a.details, a.created_at, u.name AS actor_name, u.role AS actor_role
         FROM audit_logs a LEFT JOIN users u ON u.id = a.actor_id
         WHERE (? = '' OR a.action LIKE ?)
         ORDER BY a.id DESC LIMIT ? OFFSET ?",
        [$action, $prefix, $perPage, ($page - 1) * $perPage]
    );
    render('admin/audit', ['title' => 'Audit log', 'logs' => $logs, 'action' => $action, 'page' => $page, 'pages' => $pages, 'total' => $total]);
}
