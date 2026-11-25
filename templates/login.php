<?php /** @var string $email @var string $next @var ?string $error */ ?>
<div class="card narrow">
    <h1>Masuk</h1>
    <?php if ($error): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>
    <form class="stack" method="post" action="<?= e(url('/masuk')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="next" value="<?= e($next) ?>">
        <label>Email
            <input type="email" name="email" value="<?= e($email) ?>" maxlength="190" autocomplete="username" required autofocus>
        </label>
        <label>Password
            <input type="password" name="password" maxlength="1024" autocomplete="current-password" required>
        </label>
        <button type="submit">Masuk</button>
    </form>
    <p class="small muted">Belum punya akun? <a href="<?= e(url('/daftar')) ?>">Daftar sebagai anggota</a>. <a href="<?= e(url('/lupa-password')) ?>">Lupa password?</a></p>
</div>
