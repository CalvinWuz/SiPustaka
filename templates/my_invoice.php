<?php /** @var array $invoice */ $i = $invoice; ?>
<p><a href="<?= e(url('/akun/tagihan')) ?>">&larr; Kembali ke tagihan</a></p>
<div class="card">
    <div class="spread"><h1><?= e(invoice_number($i['id'])) ?></h1><span class="badge <?= $i['status'] === 'unpaid' ? 'badge-danger' : 'badge-muted' ?>"><?= e(['unpaid' => 'Belum lunas', 'paid' => 'Lunas', 'cancelled' => 'Dibatalkan'][$i['status']]) ?></span></div>
    <dl class="detail">
        <dt>Jenis</dt><dd><?= $i['kind'] === 'fine' ? 'Denda' : 'Langganan Premium' ?></dd>
        <dt>Rincian</dt><dd><?= e($i['kind'] === 'fine' ? $i['title'] . ', terlambat ' . $i['late_days'] . ' hari' : $i['period_days'] . ' hari') ?></dd>
        <dt>Jumlah</dt><dd><strong><?= e(rupiah($i['amount'])) ?></strong></dd>
        <dt>Dibayar</dt><dd><?= e($i['paid_at'] ?? '-') ?></dd>
    </dl>
    <?php if ($i['status'] === 'unpaid'): ?>
        <p class="muted">Pembayaran disimulasikan: bayar lewat gateway simulasi dengan nomor di atas, atau tunai di meja pustakawan. Status berubah setelah callback diterima.</p>
        <?php if ($i['kind'] === 'subscription'): ?><form method="post" action="<?= e(url('/akun/tagihan/' . $i['id'] . '/batal')) ?>"><?= csrf_field() ?><button type="submit" class="btn-secondary">Batalkan tagihan</button></form><?php endif; ?>
    <?php endif; ?>
</div>
