<?php /** @var array $reservations */ ?>
<h1>Antrean reservasi</h1>
<?= render_partial('staff/_nav', ['active' => 'reservasi']) ?>
<p class="muted small">Saat eksemplar dikembalikan, sistem otomatis menyiapkannya untuk antrean paling awal (status "Siap diambil" di menu Peminjaman).</p>
<div class="table-wrap">
    <table>
        <thead><tr><th>Buku</th><th>Antrean</th><th>Anggota</th><th>Sejak</th></tr></thead>
        <tbody>
        <?php foreach ($reservations as $reservation): ?>
            <tr>
                <td><a href="<?= e(url('/petugas/buku/' . $reservation['book_id'])) ?>"><?= e($reservation['title']) ?></a></td>
                <td>ke-<?= e($reservation['position']) ?></td>
                <td><a href="<?= e(url('/petugas/anggota/' . $reservation['member_id'])) ?>"><?= e($reservation['member_name']) ?></a></td>
                <td class="small"><?= e(substr($reservation['created_at'], 0, 16)) ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if ($reservations === []): ?><tr><td colspan="4" class="muted">Tidak ada reservasi aktif.</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>
