<?php /** @var array $member @var array $loans @var array $standing @var ?array $user */ ?>
<?= render_partial('staff/_nav', ['active' => 'anggota']) ?>
<div class="card">
    <div class="spread">
        <h1><?= e($member['name']) ?></h1>
        <?= status_badge($member['status']) ?>
    </div>
    <dl class="detail">
        <dt>Email</dt><dd><?= e($member['email']) ?></dd>
        <dt>Telepon</dt><dd><?= e($member['phone'] ?? '-') ?></dd>
        <dt>Terdaftar</dt><dd><?= e($member['created_at']) ?></dd>
        <dt>Login terakhir</dt><dd><?= e($member['last_login_at'] ?? '-') ?></dd>
        <dt>Pinjaman terbuka</dt><dd><?= e($standing['open_loans']) ?> · reservasi aktif <?= e($standing['reservations']) ?></dd>
        <dt>Denda belum lunas</dt><dd><?= e(rupiah($standing['unpaid'])) ?></dd>
    </dl>
    <?php if (can($user, 'admin.users')): ?>
        <div class="row actions-row">
            <form method="post" action="<?= e(url('/admin/pengguna/' . $member['id'] . '/status')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="return_to" value="<?= e('/petugas/anggota/' . $member['id']) ?>">
                <input type="hidden" name="status" value="<?= $member['status'] === 'active' ? 'suspended' : 'active' ?>">
                <button type="submit" class="btn-small <?= $member['status'] === 'active' ? 'btn-danger' : '' ?>"><?= $member['status'] === 'active' ? 'Nonaktifkan (admin)' : 'Aktifkan (admin)' ?></button>
            </form>
            <form method="post" action="<?= e(url('/admin/pengguna/' . $member['id'] . '/reset-password')) ?>">
                <?= csrf_field() ?><button type="submit" class="btn-small btn-secondary">Reset password (admin)</button>
            </form>
        </div>
    <?php else: ?>
        <p class="muted small">Perubahan status akun dilakukan oleh admin.</p>
    <?php endif; ?>
</div>
<h2>Riwayat peminjaman</h2>
<?= render_partial('staff/_loan_table', ['loans' => $loans, 'returnTo' => '/petugas/anggota/' . $member['id'], 'showMember' => false]) ?>
