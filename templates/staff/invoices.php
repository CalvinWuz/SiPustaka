<?php /** @var array $invoices @var string $status */ ?>
<h1>Tagihan</h1>
<?= render_partial('staff/_nav', ['active' => 'tagihan']) ?>
<nav class="subnav" aria-label="Filter tagihan">
    <a href="<?= e(url('/petugas/tagihan')) ?>" class="<?= $status === 'unpaid' ? 'active' : '' ?>">Belum lunas</a>
    <a href="<?= e(url('/petugas/tagihan', ['status' => 'lunas'])) ?>" class="<?= $status === 'paid' ? 'active' : '' ?>">Lunas</a>
</nav>
<div class="table-wrap"><table>
    <thead><tr><th>Nomor</th><th>Anggota</th><th>Rincian</th><th>Jumlah</th><th>Tanggal</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($invoices as $i): ?>
        <tr><td><?= e(invoice_number($i['id'])) ?></td><td><a href="<?= e(url('/petugas/anggota/' . $i['member_id'])) ?>"><?= e($i['member_name']) ?></a></td><td class="small"><?= e($i['kind'] === 'fine' ? 'Denda: ' . $i['title'] . ', ' . $i['late_days'] . ' hari' : 'Premium ' . $i['period_days'] . ' hari') ?></td><td><?= e(rupiah($i['amount'])) ?></td><td class="small"><?= e(substr($i['paid_at'] ?? $i['created_at'], 0, 10)) ?><?= $i['paid_via'] ? ' (' . e($i['paid_via'] === 'cash' ? 'tunai' : 'callback') . ')' : '' ?></td>
        <td class="actions"><?php if ($i['status'] === 'unpaid'): ?><form method="post" action="<?= e(url('/petugas/tagihan/' . $i['id'] . '/lunas')) ?>"><?= csrf_field() ?><button type="submit" class="btn-small">Terima tunai</button></form><?php endif; ?></td></tr>
    <?php endforeach; ?>
    <?php if ($invoices === []): ?><tr><td colspan="6" class="muted">Tidak ada tagihan.</td></tr><?php endif; ?>
    </tbody>
</table></div>
