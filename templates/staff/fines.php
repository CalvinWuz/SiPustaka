<?php /** @var array $fines @var string $status */ ?>
<h1>Denda</h1>
<?= render_partial('staff/_nav', ['active' => 'denda']) ?>
<nav class="subnav" aria-label="Filter denda">
    <a href="<?= e(url('/petugas/denda')) ?>" class="<?= $status === 'unpaid' ? 'active' : '' ?>">Belum lunas</a>
    <a href="<?= e(url('/petugas/denda', ['status' => 'lunas'])) ?>" class="<?= $status === 'paid' ? 'active' : '' ?>">Lunas</a>
</nav>
<div class="table-wrap">
    <table>
        <thead><tr><th>Anggota</th><th>Buku</th><th>Rincian</th><th>Jumlah</th><th>Tanggal</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($fines as $fine): ?>
            <tr>
                <td><a href="<?= e(url('/petugas/anggota/' . $fine['member_id'])) ?>"><?= e($fine['member_name']) ?></a></td>
                <td><?= e($fine['title']) ?></td>
                <td class="small"><?= e($fine['late_days']) ?> hari terlambat<?= (int) $fine['lost_fee'] > 0 ? ' + biaya hilang ' . e(rupiah($fine['lost_fee'])) : '' ?></td>
                <td><strong><?= e(rupiah($fine['amount'])) ?></strong></td>
                <td class="small"><?= e(substr($fine['status'] === 'paid' ? $fine['paid_at'] : $fine['created_at'], 0, 10)) ?></td>
                <td class="actions">
                    <?php if ($fine['status'] === 'unpaid'): ?>
                        <form method="post" action="<?= e(url('/petugas/denda/' . $fine['id'] . '/lunas')) ?>">
                            <?= csrf_field() ?><button type="submit" class="btn-small">Tandai lunas</button>
                        </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if ($fines === []): ?><tr><td colspan="6" class="muted">Tidak ada data denda.</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>
