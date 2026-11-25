<div class="card narrow">
    <h1>Verifikasi email</h1>
    <p>Kami sudah mengirim tautan verifikasi ke emailmu. Sebelum terverifikasi, kamu hanya bisa melihat katalog.</p>
    <form method="post" action="<?= e(url('/verifikasi-email/kirim-ulang')) ?>"><?= csrf_field() ?><button type="submit">Kirim ulang email</button></form>
</div>
