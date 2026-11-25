<?php /** @var array $reports */ ?>
<h1>Laporan</h1>
<?= render_partial('admin/_nav', ['active' => 'laporan']) ?>
<?php foreach ($reports as $type => [$heading, $columns, $rows]): ?>
    <div class="spread"><h2><?= e($heading) ?></h2><a class="btn btn-small btn-secondary" href="<?= e(url('/admin/laporan/ekspor', ['jenis' => $type])) ?>">Unduh CSV</a></div>
    <div class="table-wrap"><table>
        <thead><tr><?php foreach ($columns as $column): ?><th><?= e($column) ?></th><?php endforeach; ?></tr></thead>
        <tbody>
        <?php foreach (array_slice($rows, 0, 15) as $row): ?><tr><?php foreach ($row as $cell): ?><td><?= e($cell) ?></td><?php endforeach; ?></tr><?php endforeach; ?>
        <?php if ($rows === []): ?><tr><td colspan="<?= count($columns) ?>" class="muted">Belum ada data.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
<?php endforeach; ?>
