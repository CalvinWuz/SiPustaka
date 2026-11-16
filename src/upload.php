<?php
declare(strict_types=1);

/*
 * Upload cover buku. Lapisan pertahanan (semua di server):
 *  1. Hanya satu file, error upload dicek, batas 2 MB.
 *  2. Ekstensi allowlist (jpg/jpeg/png) DAN MIME hasil deteksi isi file (finfo)
 *     harus cocok; header Content-Type dari browser diabaikan.
 *  3. getimagesize() harus berhasil, tipe cocok, dimensi dibatasi (anti
 *     decompression bomb).
 *  4. Gambar di-decode lalu di-encode ulang dengan GD: metadata dan payload
 *     tersisip (mis. kode PHP di komentar/akhir file) terbuang.
 *  5. Nama file acak 128-bit, disimpan di storage/covers (di luar public/),
 *     disajikan lewat cover_show() dengan Content-Type tetap + nosniff.
 */

const COVER_MAX_BYTES = 2 * 1024 * 1024;
const COVER_MAX_SIDE = 3000;
const COVER_TYPES = [
    'image/jpeg' => ['ext' => ['jpg', 'jpeg'], 'type' => IMAGETYPE_JPEG, 'save' => 'jpg'],
    'image/png' => ['ext' => ['png'], 'type' => IMAGETYPE_PNG, 'save' => 'png'],
];

function cover_dir(): string
{
    $dir = (string) config('COVER_DIR', '');
    return $dir !== '' ? rtrim($dir, '/') : APP_ROOT . '/storage/covers';
}

/** Validasi + re-encode file upload. Mengembalikan nama file baru. */
function cover_store_upload(array|null $file): string
{
    if (!is_array($file) || !is_string($file['tmp_name'] ?? null) || !is_int($file['error'] ?? null)) {
        throw new UserError('Pilih satu file gambar.'); // termasuk upload banyak file sekaligus (array)
    }
    if ($file['error'] === UPLOAD_ERR_NO_FILE) {
        throw new UserError('Pilih file gambar terlebih dahulu.');
    }
    if (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
        throw new UserError('Ukuran file maksimal 2 MB.');
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        throw new UserError('Upload gagal. Coba lagi.');
    }
    $tmp = $file['tmp_name'];
    if ((int) $file['size'] > COVER_MAX_BYTES || filesize($tmp) > COVER_MAX_BYTES) {
        throw new UserError('Ukuran file maksimal 2 MB.');
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    $extension = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    $spec = COVER_TYPES[$mime] ?? null;
    if ($spec === null || !in_array($extension, $spec['ext'], true)) {
        throw new UserError('Cover harus berupa gambar JPG atau PNG.');
    }

    try {
        $info = getimagesize($tmp);
    } catch (Throwable) {
        $info = false;
    }
    if ($info === false || $info[2] !== $spec['type']) {
        throw new UserError('File bukan gambar yang valid.');
    }
    [$width, $height] = $info;
    if ($width < 1 || $height < 1 || $width > COVER_MAX_SIDE || $height > COVER_MAX_SIDE) {
        throw new UserError('Dimensi gambar maksimal ' . COVER_MAX_SIDE . ' × ' . COVER_MAX_SIDE . ' piksel.');
    }

    try {
        $image = $spec['save'] === 'png' ? imagecreatefrompng($tmp) : imagecreatefromjpeg($tmp);
    } catch (Throwable) {
        $image = false;
    }
    if ($image === false) {
        throw new UserError('Gambar rusak atau tidak bisa dibaca.');
    }

    $dir = cover_dir();
    if (!is_dir($dir) || !is_writable($dir)) {
        throw new RuntimeException('Folder cover tidak bisa ditulis: periksa izin storage/covers');
    }
    $name = bin2hex(random_bytes(16)) . '.' . $spec['save'];
    $target = $dir . '/' . $name;
    if ($spec['save'] === 'png') {
        imagesavealpha($image, true);
        $saved = imagepng($image, $target, 6);
    } else {
        $saved = imagejpeg($image, $target, 85);
    }
    if (!$saved) {
        throw new RuntimeException('Gagal menyimpan cover');
    }
    chmod($target, 0644);
    return $name;
}

/** Hapus file cover lama. Nama divalidasi ulang agar tidak bisa keluar folder. */
function cover_remove_file(?string $name): void
{
    if ($name !== null && preg_match('/^[a-f0-9]{32}\.(jpg|png)$/', $name) === 1 && is_file(cover_dir() . '/' . $name)) {
        unlink(cover_dir() . '/' . $name);
    }
}
