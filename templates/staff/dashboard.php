<?php /** @var array $stats @var array $popular @var array $overdue @var array $rules */ ?>
<h1>Dashboard</h1>
<?= render_partial('staff/_nav', ['active' => 'dashboard']) ?>
<div class="stats">
    <a class="stat" href="<?= e(url('/petugas/pinjaman', ['status' => 'menunggu'])) ?>"><span class="muted small">Menunggu persetujuan</span><strong><?= e($stats['pending']) ?></strong></a>
    <a class="stat" href="<?= e(url('/petugas/pinjaman', ['status' => 'siap'])) ?>"><span class="muted small">Siap diambil</span><strong><?= e($stats['approved']) ?></strong></a>
    <a class="stat" href="<?= e(url('/petugas/pinjaman', ['status' => 'dipinjam'])) ?>"><span class="muted small">Sedang dipinjam</span><strong><?= e($stats['borrowed']) ?></strong></a>
    <a class="stat" href="<?= e(url('/petugas/pinjaman', ['status' => 'terlambat'])) ?>"><span class="muted small">Terlambat</span><strong><?= e($stats['overdue']) ?></strong></a>
    <a class="stat" href="<?= e(url('/petugas/reservasi')) ?>"><span class="muted small">Antrean reservasi</span><strong><?= e($stats['reservations']) ?></strong></a>
    <a class="stat" href="<?= e(url('/petugas/tagihan')) ?>"><span class="muted small">Denda belum lunas</span><strong><?= e(rupiah($stats['unpaid'])) ?></strong></a>
    <div class="stat"><span class="muted small">Judul buku</span><strong><?= e($stats['books']) ?></strong></div>
    <div class="stat"><span class="muted small">Eksemplar tersedia</span><strong><?= e($stats['available']) ?></strong></div>
    <div class="stat"><span class="muted small">Anggota</span><strong><?= e($stats['members']) ?></strong></div>
</div>

<div class="two-col">
    <section>
        <h2>Buku terpopuler</h2>
        <div class="table-wrap">
            <table>
                <thead><tr><th>#</th><th>Judul</th><th>Dipinjam</th></tr></thead>
                <tbody>
                <?php foreach ($popular as $i => $book): ?>
                    <tr><td><?= e($i + 1) ?></td><td><a href="<?= e(url('/petugas/buku/' . $book['id'])) ?>"><?= e($book['title']) ?></a><div class="muted small"><?= e($book['author']) ?></div></td><td><?= e($book['borrow_count']) ?>×</td></tr>
                <?php endforeach; ?>
                <?php if ($popular === []): ?><tr><td colspan="3" class="muted">Belum ada data peminjaman.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
    <section>
        <h2>Pinjaman terlambat</h2>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Anggota</th><th>Buku</th><th>Terlambat</th></tr></thead>
                <tbody>
                <?php foreach ($overdue as $loan): ?>
                    <tr>
                        <td><a href="<?= e(url('/petugas/anggota/' . $loan['member_id'])) ?>"><?= e($loan['member_name']) ?></a></td>
                        <td><?= e($loan['title']) ?> <code><?= e($loan['code']) ?></code></td>
                        <td><?= e(days_late($loan['due_date'], today())) ?> hari (<?= e(rupiah(days_late($loan['due_date'], today()) * $rules['fine_per_day'])) ?>)</td>
                    </tr>
                <?php endforeach; ?>
                <?php if ($overdue === []): ?><tr><td colspan="3" class="muted">Tidak ada pinjaman terlambat.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>
