<?php
/** @var ?array $user @var array $flash @var string $title @var string $content */
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> · SiPustaka</title>
    <link rel="stylesheet" href="<?= e(url('/assets/app.css') . '?v=' . filemtime(dirname(__DIR__) . '/public/assets/app.css')) ?>">
</head>
<body>
<header class="topbar">
    <div class="wrap topbar-inner">
        <a class="brand" href="<?= e(url('/')) ?>">SiPustaka</a>
        <nav class="nav" aria-label="Navigasi utama">
            <a href="<?= e(url('/katalog')) ?>">Katalog</a>
            <?php if ($user === null): ?>
                <a href="<?= e(url('/masuk')) ?>">Masuk</a>
                <a class="btn btn-small" href="<?= e(url('/daftar')) ?>">Daftar</a>
            <?php else: ?>
                <?php if (can($user, 'loans.request')): ?><a href="<?= e(url('/akun/pinjaman')) ?>">Pinjaman saya</a><a href="<?= e(url('/akun/tagihan')) ?>">Tagihan</a><a href="<?= e(url('/akun/paket')) ?>">Paket</a><?php endif; ?>
                <?php if (can($user, 'staff.area')): ?><a href="<?= e(url('/petugas')) ?>">Petugas</a><?php endif; ?>
                <?php if (can($user, 'admin.users')): ?><a href="<?= e(url('/admin/pengguna')) ?>">Admin</a><?php endif; ?>
                <a href="<?= e(url('/akun')) ?>"><?= e($user['name']) ?></a>
                <form class="inline" method="post" action="<?= e(url('/keluar')) ?>">
                    <?= csrf_field() ?>
                    <button type="submit" class="link">Keluar</button>
                </form>
            <?php endif; ?>
        </nav>
    </div>
</header>
<main class="wrap">
    <?php foreach ($flash as [$type, $message]): ?>
        <div class="alert alert-<?= e(in_array($type, ['success', 'danger', 'warning', 'info'], true) ? $type : 'info') ?>" role="status"><?= e($message) ?></div>
    <?php endforeach; ?>
    <?= $content /* sudah di-escape di masing-masing template */ ?>
</main>
<footer class="wrap footer">SiPustaka · tugas AOL COMP6695001 Secure Programming. Semua data adalah data dummy.</footer>
</body>
</html>
