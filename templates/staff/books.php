<?php /** @var array $books @var string $term */ ?>
<h1>Kelola buku</h1>
<?= render_partial('staff/_nav', ['active' => 'buku']) ?>
<form class="search two" method="get" action="<?= e(url('/petugas/buku')) ?>" role="search">
    <input type="search" name="q" value="<?= e($term) ?>" maxlength="100" placeholder="Cari judul, penulis, atau ISBN" aria-label="Kata kunci">
    <button type="submit">Cari</button>
</form>
<p><a class="btn btn-small" href="<?= e(url('/petugas/buku/baru')) ?>">+ Tambah buku</a></p>
<div class="table-wrap">
    <table>
        <thead><tr><th>Judul</th><th>Penulis</th><th>ISBN</th><th>Tersedia / eksemplar</th></tr></thead>
        <tbody>
        <?php foreach ($books as $book): ?>
            <tr>
                <td><a href="<?= e(url('/petugas/buku/' . $book['id'])) ?>"><?= e($book['title']) ?></a></td>
                <td><?= e($book['author']) ?></td>
                <td><?= e($book['isbn'] ?? '-') ?></td>
                <td><?= e($book['available']) ?> / <?= e($book['copies']) ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if ($books === []): ?><tr><td colspan="4" class="muted">Tidak ada buku.</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>
