<?php /** @var string $token */ ?>
<div class="card narrow">
    <h1>Konfirmasi email</h1>
    <form method="post" action="<?= e(url('/verifikasi-email/konfirmasi')) ?>"><?= csrf_field() ?><input type="hidden" name="token" value="<?= e($token) ?>"><button type="submit">Verifikasi email saya</button></form>
</div>
