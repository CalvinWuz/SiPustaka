<?php /** @var array $errors @var bool $forced */ ?>
<div class="card narrow">
    <h1>Ganti password</h1>
    <?php if ($forced): ?>
        <div class="alert alert-warning">Akunmu memakai password sementara. Buat password baru sebelum melanjutkan.</div>
    <?php endif; ?>
    <form class="stack" method="post" action="<?= e(url('/akun/password')) ?>">
        <?= csrf_field() ?>
        <label>Password saat ini
            <input type="password" name="current_password" maxlength="1024" autocomplete="current-password" required>
            <?= field_error($errors, 'current_password') ?>
        </label>
        <label>Password baru <span class="hint">minimal 10 karakter</span>
            <input type="password" name="password" minlength="10" maxlength="72" autocomplete="new-password" required>
            <?= field_error($errors, 'password') ?>
        </label>
        <label>Ulangi password baru
            <input type="password" name="password_confirm" minlength="10" maxlength="72" autocomplete="new-password" required>
            <?= field_error($errors, 'password_confirm') ?>
        </label>
        <button type="submit">Ganti password</button>
    </form>
    <p class="small muted">Setelah diganti, sesi di perangkat lain otomatis keluar.</p>
</div>
