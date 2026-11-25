<?php /** @var array $book @var ?array $mine @var ?array $user */ ?>
<p><a href="<?= e(url('/katalog')) ?>">← Kembali ke katalog</a></p>
<div class="card book-detail">
    <div>
        <?php if ($book['cover']): ?>
            <img class="cover" src="<?= e(url('/sampul/' . $book['id'])) ?>" alt="Sampul <?= e($book['title']) ?>" width="300" height="400">
        <?php else: ?>
            <span class="cover cover-empty"><?= e(mb_substr($book['title'], 0, 1)) ?></span>
        <?php endif; ?>
    </div>
    <div>
        <h1><?= e($book['title']) ?></h1>
        <dl class="detail">
            <dt>Pengarang</dt><dd><?= e($book['author']) ?></dd>
            <dt>Penerbit</dt><dd><?= e($book['publisher'] ?? '-') ?></dd>
            <dt>Tahun</dt><dd><?= e($book['published_year'] ?? '-') ?></dd>
            <dt>ISBN</dt><dd><?= e($book['isbn'] ?? '-') ?></dd>
            <dt>Kategori</dt><dd><?= e($book['category'] ?? '-') ?></dd>
            <dt>Ketersediaan</dt>
            <dd>
                <?php if ((int) $book['available'] > 0): ?>
                    <span class="badge"><?= e($book['available']) ?> eksemplar tersedia</span>
                <?php else: ?>
                    <span class="badge badge-warning">Tidak ada eksemplar tersedia</span>
                <?php endif; ?>
                <?php if ((int) $book['out_copies'] > 0): ?><span class="muted small"><?= e($book['out_copies']) ?> sedang dipinjam/disiapkan</span><?php endif; ?>
                <?php if ((int) $book['queue'] > 0): ?><span class="muted small">· <?= e($book['queue']) ?> antrean reservasi</span><?php endif; ?>
            </dd>
        </dl>

        <div class="actions-row">
            <?php if ($book['buy_url']): ?><p><a class="btn btn-small btn-secondary" rel="noopener nofollow sponsored" href="<?= e(url('/buku/' . $book['id'] . '/beli')) ?>">Beli buku ini</a> <span class="muted small">Tautan toko mitra; kami bisa menerima komisi.</span></p><?php endif; ?>
            <?php if ($user === null): ?>
                <p class="muted small"><a href="<?= e(url('/masuk', ['next' => '/buku/' . $book['id']])) ?>">Masuk</a> sebagai anggota untuk mengajukan peminjaman.</p>
            <?php elseif ($mine !== null): ?>
                <?php if ($mine['loan'] !== null): ?>
                    <p>Status pengajuanmu: <?= loan_badge($mine['loan']) ?> <a href="<?= e(url('/akun/pinjaman/' . $mine['loan']['id'])) ?>">Lihat detail</a></p>
                <?php elseif ($mine['reservation'] !== null): ?>
                    <p><span class="badge badge-warning">Kamu ada di antrean reservasi</span> <a href="<?= e(url('/akun/pinjaman')) ?>">Lihat antrean</a></p>
                <?php elseif ((int) $book['available'] > 0): ?>
                    <form method="post" action="<?= e(url('/buku/' . $book['id'] . '/pinjam')) ?>">
                        <?= csrf_field() ?>
                        <button type="submit">Ajukan peminjaman</button>
                    </form>
                <?php elseif ((int) $book['out_copies'] > 0): ?>
                    <form method="post" action="<?= e(url('/buku/' . $book['id'] . '/reservasi')) ?>">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn-secondary">Reservasi (masuk antrean)</button>
                    </form>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php if ($book['description']): ?>
    <div class="card">
        <h2>Deskripsi</h2>
        <p class="prewrap"><?= e($book['description']) ?></p>
    </div>
<?php endif; ?>
