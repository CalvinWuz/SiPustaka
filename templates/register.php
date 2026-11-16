<?php /** @var array $errors @var array $old */ ?>
<div class="card narrow">
    <h1>Daftar anggota</h1>
    <?php if (isset($errors['form'])): ?><div class="alert alert-danger" role="alert"><?= e($errors['form']) ?></div><?php endif; ?>
    <form class="stack" method="post" action="<?= e(url('/daftar')) ?>">
        <?= csrf_field() ?>
        <label>Nama lengkap
            <input type="text" name="name" value="<?= e($old['name'] ?? '') ?>" maxlength="100" autocomplete="name" required>
            <?= field_error($errors, 'name') ?>
        </label>
        <label>Email
            <input type="email" name="email" value="<?= e($old['email'] ?? '') ?>" maxlength="190" autocomplete="email" required>
            <?= field_error($errors, 'email') ?>
        </label>
        <label>Nomor telepon <span class="hint">(opsional)</span>
            <input type="tel" name="phone" value="<?= e($old['phone'] ?? '') ?>" maxlength="20" autocomplete="tel">
            <?= field_error($errors, 'phone') ?>
        </label>
        <label>Password <span class="hint">minimal 10 karakter</span>
            <input type="password" name="password" minlength="10" maxlength="72" autocomplete="new-password" required>
            <?= field_error($errors, 'password') ?>
        </label>
        <label>Ulangi password
            <input type="password" name="password_confirm" minlength="10" maxlength="72" autocomplete="new-password" required>
            <?= field_error($errors, 'password_confirm') ?>
        </label>
        <button type="submit">Daftar</button>
    </form>
    <p class="small muted">Sudah punya akun? <a href="<?= e(url('/masuk')) ?>">Masuk</a>.</p>
</div>
