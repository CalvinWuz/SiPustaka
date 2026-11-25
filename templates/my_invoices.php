<?php /** @var array $invoices @var array $rules */ ?>
<h1>Tagihan saya</h1>
<p class="muted small">Denda dihitung sistem: <?= e(rupiah($rules['fine_per_day'])) ?> per hari per buku (dikurangi diskon paket), buku hilang ditambah <?= e(rupiah($rules['lost_book_fee'])) ?>.</p>
<div class="table-wrap"><table>
    <thead><tr><th>Nomor</th><th>Jenis</th><th>Rincian</th><th>Jumlah</th><th>Status</th></tr></thead>
    <tbody>
    <?php foreach ($invoices as $i): ?>
        <tr><td><a href="<?= e(url('/akun/tagihan/' . $i['id'])) ?>"><?= e(invoice_number($i['id'])) ?></a></td><td><?= $i['kind'] === 'fine' ? 'Denda' : 'Premium' ?></td><td><?= e($i['kind'] === 'fine' ? $i['title'] . ', terlambat ' . $i['late_days'] . ' hari' : $i['period_days'] . ' hari') ?></td><td><?= e(rupiah($i['amount'])) ?></td><td><span class="badge <?= $i['status'] === 'unpaid' ? 'badge-danger' : 'badge-muted' ?>"><?= e(['unpaid' => 'Belum lunas', 'paid' => 'Lunas', 'cancelled' => 'Dibatalkan'][$i['status']]) ?></span></td></tr>
    <?php endforeach; ?>
    <?php if ($invoices === []): ?><tr><td colspan="5" class="muted">Belum ada tagihan.</td></tr><?php endif; ?>
    </tbody>
</table></div>
