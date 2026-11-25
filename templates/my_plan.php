<?php /** @var array $plans @var string $current @var mixed $until */ ?>
<h1>Paket</h1>
<p>Paketmu sekarang: <span class="badge"><?= e(PLAN_LABELS[$current]) ?></span><?= $until ? ' <span class="muted small">aktif sampai ' . e($until) . '</span>' : '' ?></p>
<div class="table-wrap"><table>
    <thead><tr><th>Benefit</th><?php foreach (PLAN_LABELS as $label): ?><th><?= e($label) ?></th><?php endforeach; ?></tr></thead>
    <tbody>
    <?php foreach (PLAN_FIELDS as $field => [$label]): ?>
        <tr><td><?= e(str_replace(' (Rp)', '', $label)) ?></td><?php foreach (array_keys(PLAN_LABELS) as $code): ?><td><?= e(match (true) { $field === 'price' => rupiah($plans[$code][$field]), $field === 'period_days' && $code === 'basic' => 'Selamanya', default => $plans[$code][$field] }) ?></td><?php endforeach; ?></tr>
    <?php endforeach; ?>
    </tbody>
</table></div>
<p class="muted small">Antrean reservasi tetap FIFO untuk semua paket. Diskon denda mengikuti paket saat buku diambil.</p>
<form method="post" action="<?= e(url('/akun/paket/premium')) ?>"><?= csrf_field() ?><button type="submit"><?= $current === 'premium' ? 'Perpanjang Premium' : 'Upgrade ke Premium' ?></button></form>
