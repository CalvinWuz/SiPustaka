<?php /** @var array $users @var string $filter @var string $term @var array $errors @var array $old @var array $user */ ?>
<h1>Kelola pengguna</h1>
<?= render_partial('admin/_nav', ['active' => 'pengguna']) ?>
<form class="search three" method="get" action="<?= e(url('/admin/pengguna')) ?>" role="search">
    <input type="search" name="q" value="<?= e($term) ?>" maxlength="100" placeholder="Cari nama atau email" aria-label="Kata kunci">
    <select name="peran" aria-label="Peran">
        <?php foreach (['semua' => 'Semua peran', 'anggota' => 'Anggota', 'pustakawan' => 'Pustakawan', 'admin' => 'Admin'] as $key => $label): ?>
            <option value="<?= e($key) ?>" <?= $key === $filter ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
    </select>
    <button type="submit">Filter</button>
</form>
<div class="table-wrap">
    <table>
        <thead><tr><th>Nama</th><th>Email</th><th>Peran</th><th>Status</th><th>Login terakhir</th><th>Aksi</th></tr></thead>
        <tbody>
        <?php foreach ($users as $account): ?>
            <tr>
                <td><?= e($account['name']) ?><?= (int) $account['must_change_password'] === 1 ? ' <span class="badge badge-warning">password sementara</span>' : '' ?><?= (int) $account['unpaid'] > 0 ? ' <span class="badge badge-danger">denda ' . e(rupiah($account['unpaid'])) . '</span>' : '' ?></td>
                <td><?= e($account['email']) ?></td>
                <td><?= e(ROLE_LABELS[$account['role']]) ?></td>
                <td><?= status_badge($account['status']) ?></td>
                <td class="small"><?= e($account['last_login_at'] ?? '-') ?></td>
                <td class="actions">
                    <?php if (in_array($account['role'], MANAGEABLE_ROLES, true)): ?>
                        <form method="post" action="<?= e(url('/admin/pengguna/' . $account['id'] . '/status')) ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="status" value="<?= $account['status'] === 'active' ? 'suspended' : 'active' ?>">
                            <button type="submit" class="btn-small <?= $account['status'] === 'active' ? 'btn-danger' : '' ?>"><?= $account['status'] === 'active' ? 'Nonaktifkan' : 'Aktifkan' ?></button>
                        </form>
                        <form method="post" action="<?= e(url('/admin/pengguna/' . $account['id'] . '/reset-password')) ?>">
                            <?= csrf_field() ?><button type="submit" class="btn-small btn-secondary">Reset password</button>
                        </form>
                    <?php else: ?>
                        <span class="muted small">Akun admin dikelola lewat CLI</span>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if ($users === []): ?><tr><td colspan="6" class="muted">Tidak ada pengguna.</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>

<div class="card narrow">
    <h2>Tambah pustakawan</h2>
    <p class="muted small">Akun dibuat dengan password sementara acak yang ditampilkan sekali. Pustakawan wajib menggantinya saat login pertama.</p>
    <form class="stack" method="post" action="<?= e(url('/admin/pengguna')) ?>">
        <?= csrf_field() ?>
        <label>Nama
            <input type="text" name="name" value="<?= e($old['name'] ?? '') ?>" maxlength="100" required>
            <?= field_error($errors, 'name') ?>
        </label>
        <label>Email
            <input type="email" name="email" value="<?= e($old['email'] ?? '') ?>" maxlength="190" required>
            <?= field_error($errors, 'email') ?>
        </label>
        <button type="submit">Buat akun pustakawan</button>
    </form>
</div>
