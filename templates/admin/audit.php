<?php /** @var array $logs @var string $action @var int $page @var int $pages @var int $total */ ?>
<h1>Audit log</h1>
<?= render_partial('admin/_nav', ['active' => 'audit']) ?>
<form class="search two" method="get" action="<?= e(url('/admin/audit')) ?>" role="search">
    <input type="search" name="aksi" value="<?= e($action) ?>" maxlength="50" placeholder="Awalan aksi, mis. auth. atau loan." aria-label="Filter aksi">
    <button type="submit">Filter</button>
</form>
<p class="muted small"><?= e($total) ?> catatan. Audit log bersifat append-only bagi aplikasi.</p>
<div class="table-wrap">
    <table>
        <thead><tr><th>Waktu</th><th>Aktor</th><th>Aksi</th><th>Objek</th><th>IP</th><th>Detail</th></tr></thead>
        <tbody>
        <?php foreach ($logs as $log): ?>
            <tr>
                <td><?= e($log['created_at']) ?></td>
                <td><?= $log['actor_name'] === null ? '<span class="muted">-</span>' : e($log['actor_name']) . ' <span class="muted small">(' . e(ROLE_LABELS[$log['actor_role']] ?? '') . ')</span>' ?></td>
                <td><code><?= e($log['action']) ?></code></td>
                <td><?= $log['target_type'] ? e($log['target_type'] . ($log['target_id'] ? ' #' . $log['target_id'] : '')) : '-' ?></td>
                <td><?= e($log['ip']) ?></td>
                <td class="small"><?= e($log['details'] ?? '') ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php if ($pages > 1): ?>
    <nav class="pagination" aria-label="Halaman">
        <?php for ($i = max(1, $page - 5); $i <= min($pages, $page + 5); $i++): ?>
            <?php if ($i === $page): ?><span aria-current="page"><?= e($i) ?></span>
            <?php else: ?><a href="<?= e(url('/admin/audit', ['aksi' => $action, 'halaman' => $i])) ?>"><?= e($i) ?></a><?php endif; ?>
        <?php endfor; ?>
    </nav>
<?php endif; ?>
