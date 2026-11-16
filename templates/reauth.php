<?php /** @var string $next @var ?string $error */ ?>
<div class="card narrow">
    <h1>Konfirmasi password</h1>
    <p class="muted">Area admin membutuhkan konfirmasi password setiap 15 menit.</p>
    <?php if ($error): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>
    <form class="stack" method="post" action="<?= e(url('/konfirmasi-password')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="next" value="<?= e($next) ?>">
        <label>Password
            <input type="password" name="password" maxlength="1024" autocomplete="current-password" required autofocus>
        </label>
        <button type="submit">Konfirmasi</button>
    </form>
</div>
