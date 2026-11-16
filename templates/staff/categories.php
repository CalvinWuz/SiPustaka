<?php /** @var array $categories @var array $errors @var array $old */ ?>
<h1>Kategori</h1>
<?= render_partial('staff/_nav', ['active' => 'kategori']) ?>
<div class="card narrow">
    <form class="stack" method="post" action="<?= e(url('/petugas/kategori')) ?>">
        <?= csrf_field() ?>
        <label>Nama kategori baru
            <input type="text" name="name" value="<?= e($old['name'] ?? '') ?>" maxlength="60" required>
            <?= field_error($errors, 'name') ?>
        </label>
        <button type="submit">Tambah kategori</button>
    </form>
</div>
<div class="table-wrap">
    <table>
        <thead><tr><th>Nama</th><th>Jumlah buku</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($categories as $category): ?>
            <tr>
                <td><?= e($category['name']) ?></td>
                <td><?= e($category['book_count']) ?></td>
                <td class="actions">
                    <?php if ((int) $category['book_count'] === 0): ?>
                        <form method="post" action="<?= e(url('/petugas/kategori/' . $category['id'] . '/hapus')) ?>">
                            <?= csrf_field() ?>
                            <button type="submit" class="btn-small btn-secondary">Hapus</button>
                        </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
