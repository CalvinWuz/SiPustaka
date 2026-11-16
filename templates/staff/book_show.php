<?php /** @var array $book @var ?string $category @var array $copies @var int $queue */ ?>
<?= render_partial('staff/_nav', ['active' => 'buku']) ?>
<div class="card book-detail">
    <div>
        <?php if ($book['cover']): ?>
            <img class="cover" src="<?= e(url('/sampul/' . $book['id'])) ?>" alt="Sampul" width="300" height="400">
        <?php else: ?>
            <span class="cover cover-empty"><?= e(mb_substr($book['title'], 0, 1)) ?></span>
        <?php endif; ?>
        <form class="stack upload-form" method="post" enctype="multipart/form-data" action="<?= e(url('/petugas/buku/' . $book['id'] . '/sampul')) ?>">
            <?= csrf_field() ?>
            <label>Ganti cover <span class="hint">JPG/PNG, maks. 2 MB, maks. 3000 px</span>
                <input type="file" name="cover" accept="image/jpeg,image/png" required>
            </label>
            <button type="submit" class="btn-small">Upload cover</button>
        </form>
        <?php if ($book['cover']): ?>
            <form method="post" action="<?= e(url('/petugas/buku/' . $book['id'] . '/sampul/hapus')) ?>">
                <?= csrf_field() ?><button type="submit" class="btn-small btn-secondary">Hapus cover</button>
            </form>
        <?php endif; ?>
    </div>
    <div>
        <div class="spread">
            <h1><?= e($book['title']) ?></h1>
            <a class="btn btn-small btn-secondary" href="<?= e(url('/petugas/buku/' . $book['id'] . '/ubah')) ?>">Ubah data</a>
        </div>
        <dl class="detail">
            <dt>Pengarang</dt><dd><?= e($book['author']) ?></dd>
            <dt>ISBN</dt><dd><?= e($book['isbn'] ?? '-') ?></dd>
            <dt>Penerbit</dt><dd><?= e($book['publisher'] ?? '-') ?></dd>
            <dt>Tahun</dt><dd><?= e($book['published_year'] ?? '-') ?></dd>
            <dt>Kategori</dt><dd><?= e($category ?? '-') ?></dd>
            <dt>Antrean reservasi</dt><dd><?= e($queue) ?></dd>
            <dt>Halaman publik</dt><dd><a href="<?= e(url('/buku/' . $book['id'])) ?>">Lihat di katalog</a></dd>
        </dl>
        <?php if ($book['description']): ?><p class="prewrap"><?= e($book['description']) ?></p><?php endif; ?>
    </div>
</div>

<div class="spread">
    <h2>Eksemplar</h2>
    <form class="row" method="post" action="<?= e(url('/petugas/buku/' . $book['id'] . '/eksemplar')) ?>">
        <?= csrf_field() ?>
        <input class="narrow-input" type="number" name="count" value="1" min="1" max="20" aria-label="Jumlah eksemplar">
        <button type="submit" class="btn-small">+ Tambah eksemplar</button>
    </form>
</div>
<div class="table-wrap">
    <table>
        <thead><tr><th>Kode</th><th>Status</th><th>Kondisi</th><th>Peminjam</th><th>Ubah</th></tr></thead>
        <tbody>
        <?php foreach ($copies as $copy): ?>
            <tr>
                <td><code><?= e($copy['code']) ?></code></td>
                <td><span class="badge <?= $copy['status'] === 'available' ? '' : (in_array($copy['status'], ['on_hold', 'borrowed'], true) ? 'badge-warning' : 'badge-muted') ?>"><?= e(COPY_STATUS_LABELS[$copy['status']]) ?></span></td>
                <td><?= e(COPY_CONDITION_LABELS[$copy['book_condition']]) ?></td>
                <td>
                    <?php if ($copy['loan_id']): ?>
                        <a href="<?= e(url('/petugas/anggota/' . $copy['member_id'])) ?>"><?= e($copy['member_name']) ?></a>
                        <span class="muted small"><?= $copy['loan_status'] === 'borrowed' ? 's.d. ' . e($copy['due_date']) : 'menunggu diambil' ?></span>
                    <?php else: ?>-<?php endif; ?>
                </td>
                <td class="actions">
                    <?php if (in_array($copy['status'], ['on_hold', 'borrowed'], true)): ?>
                        <span class="muted small">Lewat menu Peminjaman</span>
                    <?php else: ?>
                        <form class="row" method="post" action="<?= e(url('/petugas/eksemplar/' . $copy['id'])) ?>">
                            <?= csrf_field() ?>
                            <select name="status" aria-label="Status">
                                <?php foreach (['available', 'withdrawn', 'lost'] as $status): ?>
                                    <option value="<?= e($status) ?>" <?= $status === $copy['status'] ? 'selected' : '' ?>><?= e(COPY_STATUS_LABELS[$status]) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <select name="condition" aria-label="Kondisi">
                                <?php foreach (COPY_CONDITION_LABELS as $value => $label): ?>
                                    <option value="<?= e($value) ?>" <?= $value === $copy['book_condition'] ? 'selected' : '' ?>><?= e($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit" class="btn-small btn-secondary">Simpan</button>
                        </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if ($copies === []): ?><tr><td colspan="5" class="muted">Belum ada eksemplar.</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>
