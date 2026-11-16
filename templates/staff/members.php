<?php /** @var array $members @var string $term */ ?>
<h1>Anggota</h1>
<?= render_partial('staff/_nav', ['active' => 'anggota']) ?>
<form class="search two" method="get" action="<?= e(url('/petugas/anggota')) ?>" role="search">
    <input type="search" name="q" value="<?= e($term) ?>" maxlength="100" placeholder="Cari nama atau email" aria-label="Kata kunci">
    <button type="submit">Cari</button>
</form>
<div class="table-wrap">
    <table>
        <thead><tr><th>Nama</th><th>Email</th><th>Status</th><th>Pinjaman terbuka</th><th>Denda belum lunas</th></tr></thead>
        <tbody>
        <?php foreach ($members as $member): ?>
            <tr>
                <td><a href="<?= e(url('/petugas/anggota/' . $member['id'])) ?>"><?= e($member['name']) ?></a></td>
                <td><?= e($member['email']) ?></td>
                <td><?= status_badge($member['status']) ?></td>
                <td><?= e($member['open_loans']) ?></td>
                <td><?= (int) $member['unpaid'] > 0 ? '<span class="badge badge-danger">' . e(rupiah($member['unpaid'])) . '</span>' : '-' ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if ($members === []): ?><tr><td colspan="5" class="muted">Tidak ada anggota.</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>
