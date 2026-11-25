<?php /** @var ?array $book @var array $old @var array $errors @var array $categories */
$action = $book === null ? url('/petugas/buku') : url('/petugas/buku/' . $book['id']);
?>
<p><a href="<?= e(url($book === null ? '/petugas/buku' : '/petugas/buku/' . $book['id'])) ?>">← Kembali</a></p>
<div class="card">
    <h1><?= $book === null ? 'Tambah buku' : 'Ubah buku' ?></h1>
    <form class="stack" method="post" action="<?= e($action) ?>">
        <?= csrf_field() ?>
        <label>Judul
            <input type="text" name="title" value="<?= e($old['title'] ?? '') ?>" maxlength="200" required>
            <?= field_error($errors, 'title') ?>
        </label>
        <label>Penulis
            <input type="text" name="author" value="<?= e($old['author'] ?? '') ?>" maxlength="150" required>
            <?= field_error($errors, 'author') ?>
        </label>
        <label>ISBN <span class="hint">(opsional, ISBN-10 atau ISBN-13)</span>
            <input type="text" name="isbn" value="<?= e($old['isbn'] ?? '') ?>" maxlength="17" inputmode="numeric">
            <?= field_error($errors, 'isbn') ?>
        </label>
        <label>Penerbit <span class="hint">(opsional)</span>
            <input type="text" name="publisher" value="<?= e($old['publisher'] ?? '') ?>" maxlength="150">
            <?= field_error($errors, 'publisher') ?>
        </label>
        <label>Tahun terbit <span class="hint">(opsional)</span>
            <input type="number" name="published_year" value="<?= e($old['published_year'] ?? '') ?>" min="1000" max="<?= e((int) date('Y') + 1) ?>">
            <?= field_error($errors, 'published_year') ?>
        </label>
        <label>Kategori
            <select name="category_id">
                <option value="">Tanpa kategori</option>
                <?php foreach ($categories as $category): ?>
                    <option value="<?= e($category['id']) ?>" <?= (string) $category['id'] === (string) ($old['category_id'] ?? '') ? 'selected' : '' ?>><?= e($category['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <?= field_error($errors, 'category_id') ?>
        </label>
        <label>Tautan beli <span class="hint">(opsional, https ke toko mitra)</span>
            <input type="url" name="buy_url" value="<?= e($old['buy_url'] ?? '') ?>" maxlength="500">
            <?= field_error($errors, 'buy_url') ?>
        </label>
        <label>Deskripsi <span class="hint">(opsional, teks biasa; HTML tidak dirender)</span>
            <textarea name="description" maxlength="2000"><?= e($old['description'] ?? '') ?></textarea>
            <?= field_error($errors, 'description') ?>
        </label>
        <button type="submit">Simpan</button>
    </form>
</div>
