<?php /** @var array $loans @var string $returnTo @var bool $showMember */ ?>
<div class="table-wrap">
    <table>
        <thead><tr><?php if ($showMember): ?><th>Anggota</th><?php endif; ?><th>Buku</th><th>Status</th><th>Eksemplar</th><th>Tanggal</th><th>Denda</th><th>Aksi</th></tr></thead>
        <tbody>
        <?php foreach ($loans as $loan): ?>
            <tr>
                <?php if ($showMember): ?><td><a href="<?= e(url('/petugas/anggota/' . $loan['member_id'])) ?>"><?= e($loan['member_name']) ?></a></td><?php endif; ?>
                <td><?= e($loan['title']) ?><?= $loan['reservation_id'] ? ' <span class="muted small">(reservasi)</span>' : '' ?></td>
                <td><?= loan_badge($loan) ?><?php if ($loan['status'] === 'rejected'): ?><div class="muted small"><?= e($loan['reject_reason']) ?></div><?php endif; ?></td>
                <td><?= $loan['code'] ? '<code>' . e($loan['code']) . '</code>' : '<span class="muted small">' . e($loan['available']) . ' tersedia</span>' ?></td>
                <td class="small">
                    <?php if ($loan['status'] === 'pending'): ?>Diajukan <?= e(substr($loan['requested_at'], 0, 16)) ?>
                    <?php elseif ($loan['status'] === 'approved'): ?>Ambil s.d. <?= e($loan['pickup_deadline']) ?><?= $loan['pickup_deadline'] < today() ? ' <span class="badge badge-danger">lewat</span>' : '' ?>
                    <?php elseif ($loan['due_date']): ?>Jatuh tempo <?= e($loan['due_date']) ?>
                    <?php else: ?>-<?php endif; ?>
                </td>
                <td><?= fine_badge($loan) ?></td>
                <td class="actions">
                    <?php if ($loan['status'] === 'pending'): ?>
                        <form method="post" action="<?= e(url('/petugas/pinjaman/' . $loan['id'] . '/setujui')) ?>">
                            <?= csrf_field() ?><input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
                            <button type="submit" class="btn-small">Setujui</button>
                        </form>
                        <form class="reject-form" method="post" action="<?= e(url('/petugas/pinjaman/' . $loan['id'] . '/tolak')) ?>">
                            <?= csrf_field() ?><input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
                            <input type="text" name="reason" minlength="3" maxlength="200" placeholder="Alasan penolakan" aria-label="Alasan penolakan" required>
                            <button type="submit" class="btn-small btn-secondary">Tolak</button>
                        </form>
                    <?php elseif ($loan['status'] === 'approved'): ?>
                        <form method="post" action="<?= e(url('/petugas/pinjaman/' . $loan['id'] . '/ambil')) ?>">
                            <?= csrf_field() ?><input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
                            <button type="submit" class="btn-small">Catat pengambilan</button>
                        </form>
                        <form method="post" action="<?= e(url('/petugas/pinjaman/' . $loan['id'] . '/batal')) ?>">
                            <?= csrf_field() ?><input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
                            <button type="submit" class="btn-small btn-secondary">Batalkan</button>
                        </form>
                    <?php elseif ($loan['status'] === 'borrowed'): ?>
                        <form method="post" action="<?= e(url('/petugas/pinjaman/' . $loan['id'] . '/kembali')) ?>">
                            <?= csrf_field() ?><input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
                            <button type="submit" class="btn-small">Catat pengembalian</button>
                        </form>
                        <form method="post" action="<?= e(url('/petugas/pinjaman/' . $loan['id'] . '/hilang')) ?>">
                            <?= csrf_field() ?><input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
                            <button type="submit" class="btn-small btn-secondary">Hilang</button>
                        </form>
                    <?php elseif ($loan['fine_id'] && $loan['fine_status'] === 'unpaid'): ?>
                        <form method="post" action="<?= e(url('/petugas/tagihan/' . $loan['fine_id'] . '/lunas')) ?>">
                            <?= csrf_field() ?><input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
                            <button type="submit" class="btn-small btn-secondary">Tandai lunas</button>
                        </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if ($loans === []): ?><tr><td colspan="<?= $showMember ? 7 : 6 ?>" class="muted">Tidak ada data.</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>
