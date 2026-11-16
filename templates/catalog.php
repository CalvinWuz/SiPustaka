<?php /** @var array $books @var array $categories @var string $term @var int $categoryId @var string $sort @var int $page @var int $pages @var int $total */ ?>
<div class="spread">
    <h1>Katalog buku</h1>
    <span class="muted small"><?= e($total) ?> judul</span>
</div>
<form class="search three" method="get" action="<?= e(url('/katalog')) ?>" role="search">
    <input type="search" name="q" value="<?= e($term) ?>" maxlength="100" placeholder="Cari judul, pengarang, atau ISBN" aria-label="Kata kunci">
    <select name="kategori" aria-label="Kategori">
        <option value="">Semua kategori</option>
        <?php foreach ($categories as $category): ?>
            <option value="<?= e($category['id']) ?>" <?= (int) $category['id'] === $categoryId ? 'selected' : '' ?>><?= e($category['name']) ?></option>
        <?php endforeach; ?>
    </select>
    <select name="urut" aria-label="Urutkan">
        <?php foreach (CATALOG_SORTS as $key => [$label]): ?>
            <option value="<?= e($key) ?>" <?= $key === $sort ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
    </select>
    <button type="submit">Cari</button>
</form>

<?php if ($books === []): ?>
    <div class="card"><p class="muted">Buku tidak ditemukan. Coba kata kunci lain.</p></div>
<?php else: ?>
    <div class="grid">
        <?php foreach ($books as $book): ?>
            <article class="card book-card">
                <a class="cover-link" href="<?= e(url('/buku/' . $book['id'])) ?>" tabindex="-1" aria-hidden="true">
                    <?php if ($book['cover']): ?>
                        <img class="cover" src="<?= e(url('/sampul/' . $book['id'])) ?>" alt="" loading="lazy" width="300" height="400">
                    <?php else: ?>
                        <span class="cover cover-empty"><?= e(mb_substr($book['title'], 0, 1)) ?></span>
                    <?php endif; ?>
                </a>
                <h3><a href="<?= e(url('/buku/' . $book['id'])) ?>"><?= e($book['title']) ?></a></h3>
                <div class="muted small"><?= e($book['author']) ?><?= $book['published_year'] ? ' · ' . e($book['published_year']) : '' ?></div>
                <?php if ($book['category']): ?><div class="small"><?= e($book['category']) ?></div><?php endif; ?>
                <div>
                    <?php if ((int) $book['available'] > 0): ?>
                        <span class="badge"><?= e($book['available']) ?> dari <?= e($book['total_copies']) ?> tersedia</span>
                    <?php elseif ((int) $book['total_copies'] > 0): ?>
                        <span class="badge badge-warning">Sedang dipinjam semua</span>
                    <?php else: ?>
                        <span class="badge badge-muted">Belum ada eksemplar</span>
                    <?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
    <?php if ($pages > 1): ?>
        <nav class="pagination" aria-label="Halaman">
            <?php for ($i = 1; $i <= $pages; $i++): ?>
                <?php if ($i === $page): ?>
                    <span aria-current="page"><?= e($i) ?></span>
                <?php else: ?>
                    <a href="<?= e(url('/katalog', ['q' => $term, 'kategori' => $categoryId, 'urut' => $sort === 'judul' ? '' : $sort, 'halaman' => $i])) ?>"><?= e($i) ?></a>
                <?php endif; ?>
            <?php endfor; ?>
        </nav>
    <?php endif; ?>
<?php endif; ?>
