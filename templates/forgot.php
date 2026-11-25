<?php /** @var array $errors */ ?>
<div class="card narrow">
    <h1>Lupa password</h1>
    <form class="stack" method="post" action="<?= e(url('/lupa-password')) ?>">
        <?= csrf_field() ?>
        <label>Email<input type="email" name="email" maxlength="190" autocomplete="username" required><?= field_error($errors, 'email') ?></label>
        <button type="submit">Kirim tautan reset</button>
    </form>
</div>
