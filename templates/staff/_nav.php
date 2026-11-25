<?php /** @var string $active */ ?>
<nav class="subnav" aria-label="Menu pustakawan">
    <?php foreach ([
        'dashboard' => ['/petugas', 'Dashboard'],
        'pinjaman' => ['/petugas/pinjaman', 'Peminjaman'],
        'reservasi' => ['/petugas/reservasi', 'Reservasi'],
        'tagihan' => ['/petugas/tagihan', 'Tagihan'],
        'buku' => ['/petugas/buku', 'Buku'],
        'kategori' => ['/petugas/kategori', 'Kategori'],
        'anggota' => ['/petugas/anggota', 'Anggota'],
    ] as $key => [$path, $label]): ?>
        <a href="<?= e(url($path)) ?>" class="<?= $key === $active ? 'active' : '' ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
</nav>
