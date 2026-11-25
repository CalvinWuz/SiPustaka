<?php /** @var string $active */ ?>
<nav class="subnav" aria-label="Menu admin">
    <?php foreach (['pengguna' => ['/admin/pengguna', 'Kelola pengguna'], 'pengaturan' => ['/admin/pengaturan', 'Kebijakan'], 'paket' => ['/admin/paket', 'Paket'], 'laporan' => ['/admin/laporan', 'Laporan'], 'audit' => ['/admin/audit', 'Audit log']] as $key => [$path, $label]): ?>
        <a href="<?= e(url($path)) ?>" class="<?= $key === $active ? 'active' : '' ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
</nav>
