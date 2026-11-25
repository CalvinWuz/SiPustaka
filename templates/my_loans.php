<?php /** @var array $loans @var array $reservations @var array $standing @var array $rules @var bool $canRequest */ ?>
<h1>Pinjaman saya</h1>
<?php if ($canRequest): ?>
    <div class="stats">
        <div class="stat"><span class="muted small">Kuota terpakai</span><strong><?= e($standing['open_loans'] + $standing['reservations']) ?> / <?= e($rules['max_active_loans']) ?></strong></div>
        <div class="stat"><span class="muted small">Terlambat</span><strong><?= e($standing['overdue']) ?></strong></div>
        <div class="stat"><span class="muted small">Denda belum lunas</span><strong><?= e(rupiah($standing['unpaid'])) ?></strong></div>
    </div>
    <p class="small">Paket <?= e(PLAN_LABELS[$rules['plan']]) ?> · sudah membaca <?= e($reading['total']) ?> buku<?php foreach ($reading['categories'] ?? [] as $row): ?> · <?= e($row['name']) ?> <?= e($row['total']) ?><?php endforeach; ?></p>
    <p class="muted small">Durasi pinjam <?= e($rules['loan_period_days']) ?> hari, perpanjangan <?= e($rules['max_renewals']) ?> kali (jika tidak ada reservasi anggota lain), denda <?= e(rupiah($rules['fine_per_day'])) ?> per hari per buku. Ajukan peminjaman dari <a href="<?= e(url('/katalog')) ?>">katalog</a>.</p>
<?php endif; ?>

<?php if ($loans === []): ?>
    <div class="card"><p class="muted">Belum ada riwayat peminjaman.</p></div>
<?php else: ?>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Buku</th><th>Status</th><th>Diajukan</th><th>Eksemplar</th><th>Jatuh tempo</th><th>Denda</th></tr></thead>
            <tbody>
            <?php foreach ($loans as $loan): ?>
                <tr>
                    <td><a href="<?= e(url('/akun/pinjaman/' . $loan['id'])) ?>"><?= e($loan['title']) ?></a></td>
                    <td><?= loan_badge($loan) ?></td>
                    <td><?= e(substr($loan['requested_at'], 0, 10)) ?></td>
                    <td><?= $loan['code'] ? '<code>' . e($loan['code']) . '</code>' : '-' ?></td>
                    <td><?= e($loan['status'] === 'approved' ? 'Ambil s.d. ' . $loan['pickup_deadline'] : ($loan['due_date'] ?? '-')) ?></td>
                    <td><?= fine_badge($loan) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<?php if ($canRequest): ?>
    <h2>Reservasi</h2>
    <?php if ($reservations === []): ?>
        <div class="card"><p class="muted">Tidak ada reservasi. Reservasi tersedia untuk buku yang semua eksemplarnya sedang dipinjam.</p></div>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Buku</th><th>Status</th><th>Dibuat</th><th>Antrean</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($reservations as $reservation): ?>
                    <tr>
                        <td><a href="<?= e(url('/buku/' . $reservation['book_id'])) ?>"><?= e($reservation['title']) ?></a></td>
                        <td><span class="badge <?= $reservation['status'] === 'active' ? 'badge-warning' : 'badge-muted' ?>"><?= e(RESERVATION_STATUS_LABELS[$reservation['status']]) ?></span></td>
                        <td><?= e(substr($reservation['created_at'], 0, 16)) ?></td>
                        <td><?= $reservation['status'] === 'active' ? 'ke-' . e($reservation['position']) : '-' ?></td>
                        <td class="actions">
                            <?php if ($reservation['status'] === 'active'): ?>
                                <form method="post" action="<?= e(url('/akun/reservasi/' . $reservation['id'] . '/batal')) ?>">
                                    <?= csrf_field() ?><button type="submit" class="btn-small btn-secondary">Batalkan</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
<?php endif; ?>
