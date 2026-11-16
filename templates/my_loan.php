<?php /** @var array $loan @var array $rules @var int $waiting @var bool $canRequest */ ?>
<p><a href="<?= e(url('/akun/pinjaman')) ?>">← Pinjaman saya</a></p>
<div class="card">
    <div class="spread">
        <h1><?= e($loan['title']) ?></h1>
        <?= loan_badge($loan) ?>
    </div>
    <dl class="detail">
        <dt>Pengarang</dt><dd><?= e($loan['author']) ?></dd>
        <dt>Diajukan</dt><dd><?= e($loan['requested_at']) ?><?= $loan['reservation_id'] ? ' <span class="muted small">(dari reservasi)</span>' : '' ?></dd>
        <?php if ($loan['status'] === 'rejected'): ?>
            <dt>Alasan ditolak</dt><dd class="prewrap"><?= e($loan['reject_reason']) ?></dd>
        <?php endif; ?>
        <dt>Kode eksemplar</dt><dd><?= $loan['code'] ? '<code>' . e($loan['code']) . '</code>' : '-' ?></dd>
        <?php if ($loan['status'] === 'approved'): ?>
            <dt>Ambil paling lambat</dt><dd><?= e($loan['pickup_deadline']) ?></dd>
        <?php endif; ?>
        <dt>Dipinjam</dt><dd><?= e($loan['borrowed_at'] ?? '-') ?></dd>
        <dt>Jatuh tempo</dt><dd><?= e($loan['due_date'] ?? '-') ?></dd>
        <dt>Dikembalikan</dt><dd><?= e($loan['returned_at'] ?? '-') ?></dd>
        <dt>Perpanjangan</dt><dd><?= e($loan['renew_count']) ?> dari <?= e($rules['max_renewals']) ?> kali</dd>
        <dt>Denda</dt><dd><?= fine_badge($loan) ?></dd>
    </dl>
    <?php if ($canRequest): ?>
        <div class="row actions-row">
            <?php if ($loan['status'] === 'borrowed' && $loan['due_date'] >= today() && (int) $loan['renew_count'] < $rules['max_renewals']): ?>
                <?php if ($waiting > 0): ?>
                    <span class="muted small">Tidak bisa diperpanjang: ada <?= e($waiting) ?> reservasi dari anggota lain.</span>
                <?php else: ?>
                    <form method="post" action="<?= e(url('/akun/pinjaman/' . $loan['id'] . '/perpanjang')) ?>">
                        <?= csrf_field() ?>
                        <button type="submit">Perpanjang <?= e($rules['loan_period_days']) ?> hari</button>
                    </form>
                <?php endif; ?>
            <?php endif; ?>
            <?php if (in_array($loan['status'], ['pending', 'approved'], true)): ?>
                <form method="post" action="<?= e(url('/akun/pinjaman/' . $loan['id'] . '/batal')) ?>">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn-secondary">Batalkan pengajuan</button>
                </form>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>
