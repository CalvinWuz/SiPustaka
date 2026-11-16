<?php /** @var array $values @var array $errors */ ?>
<h1>Kebijakan peminjaman</h1>
<?= render_partial('admin/_nav', ['active' => 'pengaturan']) ?>
<div class="card narrow">
    <form class="stack" method="post" action="<?= e(url('/admin/pengaturan')) ?>">
        <?= csrf_field() ?>
        <?php foreach (SETTINGS_SCHEMA as $name => [$label, $min, $max]): ?>
            <label><?= e($label) ?> <span class="hint"><?= e($min) ?> sampai <?= e($max) ?></span>
                <input type="number" name="<?= e($name) ?>" value="<?= e($values[$name] ?? '') ?>" min="<?= e($min) ?>" max="<?= e($max) ?>" required>
                <?= field_error($errors, $name) ?>
            </label>
        <?php endforeach; ?>
        <button type="submit">Simpan pengaturan</button>
    </form>
</div>
