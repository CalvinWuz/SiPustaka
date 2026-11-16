<?php /** @var string $heading @var string $text */ ?>
<div class="card narrow">
    <h1><?= e($heading) ?></h1>
    <p><?= e($text) ?></p>
    <p><a href="<?= e(url('/')) ?>">Kembali ke katalog</a></p>
</div>
