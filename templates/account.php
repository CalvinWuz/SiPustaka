<?php /** @var array $profile @var array $errors @var array $old */ ?>
<h1>Akun saya</h1>
<div class="card">
    <dl class="detail">
        <dt>Email</dt><dd><?= e($profile['email']) ?></dd>
        <dt>Peran</dt><dd><?= e(ROLE_LABELS[$profile['role']] ?? $profile['role']) ?></dd>
        <dt>Terdaftar</dt><dd><?= e($profile['created_at']) ?></dd>
        <dt>Login terakhir</dt><dd><?= e($profile['last_login_at'] ?? '-') ?></dd>
    </dl>
</div>
<div class="card narrow">
    <h2>Ubah profil</h2>
    <form class="stack" method="post" action="<?= e(url('/akun')) ?>">
        <?= csrf_field() ?>
        <label>Nama
            <input type="text" name="name" value="<?= e($old['name'] ?? '') ?>" maxlength="100" required>
            <?= field_error($errors, 'name') ?>
        </label>
        <label>Nomor telepon <span class="hint">(opsional)</span>
            <input type="tel" name="phone" value="<?= e($old['phone'] ?? '') ?>" maxlength="20">
            <?= field_error($errors, 'phone') ?>
        </label>
        <button type="submit">Simpan</button>
    </form>
    <p class="small muted">Email tidak bisa diubah sendiri. <a href="<?= e(url('/akun/password')) ?>">Ganti password</a></p>
</div>
