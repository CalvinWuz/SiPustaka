<?php /** @var string $token @var array $errors */ ?>
<div class="card narrow">
    <h1>Buat password baru</h1>
    <form class="stack" method="post" action="<?= e(url('/reset-password')) ?>">
        <?= csrf_field() ?><input type="hidden" name="token" value="<?= e($token) ?>">
        <label>Password baru <span class="hint">minimal 10 karakter</span><input type="password" name="password" minlength="10" maxlength="72" autocomplete="new-password" required><?= field_error($errors, 'password') ?></label>
        <label>Ulangi password baru<input type="password" name="password_confirm" minlength="10" maxlength="72" autocomplete="new-password" required><?= field_error($errors, 'password_confirm') ?></label>
        <button type="submit">Simpan password</button>
    </form>
</div>
