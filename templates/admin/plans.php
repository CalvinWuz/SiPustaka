<?php /** @var array $plans @var array $errors */ ?>
<h1>Paket</h1>
<?= render_partial('admin/_nav', ['active' => 'paket']) ?>
<form class="stack" method="post" action="<?= e(url('/admin/paket')) ?>">
    <?= csrf_field() ?>
    <div class="two-col">
    <?php foreach (PLAN_LABELS as $code => $name): ?>
        <div class="card stack"><h2><?= e($name) ?></h2>
        <?php foreach (PLAN_FIELDS as $field => [$label, $min, $max]): ?>
            <label><?= e($label) ?><input type="number" name="<?= e("{$code}_{$field}") ?>" value="<?= e($plans[$code][$field]) ?>" min="<?= e($min) ?>" max="<?= e($max) ?>" required><?= field_error($errors, "{$code}_{$field}") ?></label>
        <?php endforeach; ?></div>
    <?php endforeach; ?>
    </div>
    <button type="submit">Simpan paket</button>
</form>
