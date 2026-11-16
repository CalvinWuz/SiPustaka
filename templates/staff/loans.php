<?php /** @var array $loans @var string $filter @var array $rules */ ?>
<h1>Peminjaman</h1>
<?= render_partial('staff/_nav', ['active' => 'pinjaman']) ?>
<nav class="subnav" aria-label="Filter status">
    <?php foreach (LOAN_FILTERS as $key => [$label]): ?>
        <a href="<?= e(url('/petugas/pinjaman', ['status' => $key])) ?>" class="<?= $key === $filter ? 'active' : '' ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
</nav>
<?= render_partial('staff/_loan_table', ['loans' => $loans, 'returnTo' => '/petugas/pinjaman', 'showMember' => true]) ?>
<p class="muted small">Persetujuan otomatis memilih satu eksemplar tersedia dan menahannya <?= e($rules['pickup_days']) ?> hari. Denda keterlambatan <?= e(rupiah($rules['fine_per_day'])) ?>/hari/buku dihitung sistem saat pengembalian; buku hilang ditambah <?= e(rupiah($rules['lost_book_fee'])) ?>.</p>
