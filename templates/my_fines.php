<?php /** @var array $fines @var array $rules */ ?>
<h1>Denda saya</h1>
<p class="muted small">Denda dihitung otomatis oleh sistem: <?= e(rupiah($rules['fine_per_day'])) ?> per hari keterlambatan per buku, ditambah <?= e(rupiah($rules['lost_book_fee'])) ?> untuk buku hilang. Pembayaran dilakukan di meja pustakawan.</p>
<?php if ($fines === []): ?>
    <div class="card"><p class="muted">Kamu tidak punya denda.</p></div>
<?php else: ?>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Buku</th><th>Terlambat</th><th>Biaya hilang</th><th>Jumlah</th><th>Status</th><th>Tanggal</th></tr></thead>
            <tbody>
            <?php foreach ($fines as $fine): ?>
                <tr>
                    <td><a href="<?= e(url('/akun/pinjaman/' . $fine['loan_id'])) ?>"><?= e($fine['title']) ?></a></td>
                    <td><?= e($fine['late_days']) ?> hari</td>
                    <td><?= e(rupiah($fine['lost_fee'])) ?></td>
                    <td><strong><?= e(rupiah($fine['amount'])) ?></strong></td>
                    <td><span class="badge <?= $fine['status'] === 'unpaid' ? 'badge-danger' : 'badge-muted' ?>"><?= $fine['status'] === 'unpaid' ? 'Belum lunas' : 'Lunas' ?></span></td>
                    <td><?= e(substr($fine['created_at'], 0, 10)) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
