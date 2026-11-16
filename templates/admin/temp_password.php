<?php /** @var array $account @var string $password @var bool $created */ ?>
<div class="card narrow">
    <h1><?= $created ? 'Akun pustakawan dibuat' : 'Password di-reset' ?></h1>
    <p>Password sementara untuk <strong><?= e($account['name']) ?></strong> (<?= e($account['email']) ?>):</p>
    <p class="secret"><?= e($password) ?></p>
    <div class="alert alert-warning">Password ini hanya ditampilkan sekali dan tidak disimpan dalam bentuk asli. Berikan langsung kepada pemilik akun; ia wajib menggantinya saat login.</div>
    <p><a href="<?= e(url('/admin/pengguna')) ?>">Kembali ke daftar pengguna</a></p>
</div>
