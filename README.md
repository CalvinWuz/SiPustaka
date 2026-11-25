# SiPustaka: Sistem Peminjaman Buku Perpustakaan

Aplikasi web peminjaman buku untuk Group Project AOL **COMP6695001 Secure Programming**. Stack sesuai ketentuan kelas: **PHP, HTML, CSS, MySQL, Apache**, dikemas dengan Dockerfile dan Docker Compose. Tanpa Node, tanpa Laravel, tanpa Composer.

- **Fitur v2**: verifikasi email, reset password, paket Basic/Premium, tagihan dengan callback HMAC, pengingat dan batal otomatis (cron), laporan + CSV, tautan beli.
- **Anggota**: cari katalog, ajukan peminjaman, perpanjang, reservasi buku yang habis, lihat riwayat & denda sendiri.
- **Pustakawan**: setujui/tolak pengajuan, catat pengambilan, pengembalian, buku hilang, dan pelunasan denda; kelola buku, eksemplar, kategori, cover; lihat riwayat anggota dan dashboard statistik.
- **Admin**: semua fitur pustakawan + kelola akun anggota & pustakawan, kebijakan peminjaman, audit log.

Dokumen pendukung laporan:

| Dokumen | Isi |
| --- | --- |
| [docs/SECURITY.md](docs/SECURITY.md) | Matriks hak akses, aturan bisnis, **security checklist per fitur** (format bagian 7 brief, dengan lokasi kode dan bukti test), hasil uji, risiko tersisa, panduan red team lokal, backup |
| [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) | Web technology environment (LO 1): stack, struktur folder, alur request/response, peran server/DB/session, tabel |
| [docs/THREAT_MODEL.md](docs/THREAT_MODEL.md) | Aset, batas kepercayaan, skenario penyalahgunaan, asumsi |

## Menjalankan dengan Docker (cara utama)

Butuh Docker Desktop. Tidak perlu XAMPP.

```bash
cp .env.example .env
```

Isi `DB_PASSWORD`, `DB_ROOT_PASSWORD`, `MAINT_DB_PASSWORD`, dan `PAYMENT_SECRET` di `.env` dengan nilai berbeda, masing-masing hasil dari:

```bash
openssl rand -hex 24
```

Untuk memakai data contoh, set juga `APP_ENV=development`. Lalu:

```bash
docker compose up -d --build
```

```bash
docker compose exec web php bin/seed-dev.php
```

Buka <http://127.0.0.1:8080/>. Tanpa data contoh, buat admin dengan:

```bash
docker compose exec web php bin/create-admin.php "Nama Admin" admin@contoh.test
```

Simulasi pembayaran tagihan (berperan sebagai gateway) dan membaca email simulasi:

```bash
docker compose exec web php bin/simulate-payment.php INV-000001
```

```bash
docker compose exec web sh -c 'cat storage/mail/*.eml'
```

Menghentikan: `docker compose down`. Menghapus **semua data** dan mulai ulang: `docker compose down -v`. Mengganti password di `.env` setelah database terbentuk tidak mengubah password di MySQL; pakai `down -v` atau `ALTER USER`.

| Bagian | Isi | Pengamanan |
| --- | --- | --- |
| `web` | Apache + PHP 8.4 (`Dockerfile`) | Berjalan sebagai `www-data`, semua capability dilepas, hanya `public/` dilayani, versi server disembunyikan, hanya dibuka di 127.0.0.1 |
| `cron` | Pengingat, batal otomatis, retensi (image sama dengan `web`) | Satu-satunya pemegang password `perpus_maint`; tidak punya kunci pembayaran |
| `db` | MySQL 8.4 (`docker/mysql.Dockerfile`) | Port tidak dipublikasikan, jaringan internal, user `perpus_app` hanya mendapat izin di `grants.sql` |

Catatan: di balik Docker Desktop semua pengunjung bisa terlihat dari satu IP gateway, jadi limit login per IP berlaku bersama.

## Alternatif: XAMPP

Bagian di bawah hanya jika tidak memakai Docker.

### Kebutuhan

- XAMPP (Apache + MariaDB + PHP 8.2 atau lebih baru) atau PHP 8.2+ CLI dan MySQL/MariaDB terpisah.
- Ekstensi PHP: `pdo_mysql`, `mbstring`, `fileinfo`, `gd` (bawaan XAMPP). `curl` hanya untuk menjalankan test.

## Instalasi di XAMPP (macOS)

Contoh di bawah memakai path XAMPP macOS. Di Windows, ganti `/Applications/XAMPP/xamppfiles/bin/` dengan `C:\xampp\mysql\bin\` dan `C:\xampp\php\`.

### 1. Salin proyek ke htdocs

```bash
rsync -a --exclude .git --exclude tests/output ~/secure-programming-aol/ /Applications/XAMPP/htdocs/perpustakaan/
```

`.htaccess` di root proyek mengarahkan semua request ke `public/`, sehingga `src/`, `database/`, `.env`, dan folder lain tidak bisa dibuka dari browser.

### 2. Buat database dan user berizin minimum

Nyalakan MySQL di XAMPP Manager, lalu jalankan dari folder proyek. Ganti `PASSWORD_ACAK` dengan password panjang buatanmu sendiri (jangan pakai root untuk aplikasi):

```bash
/Applications/XAMPP/xamppfiles/bin/mysql -u root -p -e "CREATE DATABASE perpustakaan CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
```

```bash
/Applications/XAMPP/xamppfiles/bin/mysql -u root -p perpustakaan < database/schema.sql
```

```bash
/Applications/XAMPP/xamppfiles/bin/mysql -u root -p -e "CREATE USER 'perpus_app'@'localhost' IDENTIFIED BY 'PASSWORD_ACAK'"
```

```bash
/Applications/XAMPP/xamppfiles/bin/mysql -u root -p < database/grants.sql
```

Lewat phpMyAdmin juga bisa: buat database `perpustakaan`, import `database/schema.sql`, lalu jalankan isi `database/grants.sql` di tab SQL setelah membuat user. Jika root XAMPP masih tanpa password, tekan Enter saat diminta.

### 3. Konfigurasi `.env`

```bash
cp .env.example .env
```

Isi `DB_PASSWORD` dengan password user `perpus_app`, set `APP_BASE_PATH=/perpustakaan`, dan `APP_ENV=development` jika ingin memakai data contoh. File `.env` tidak boleh masuk Git.

### 4. Izin folder cover

Apache XAMPP di macOS berjalan sebagai user `daemon`, jadi folder cover perlu bisa ditulis olehnya:

```bash
sudo chown daemon /Applications/XAMPP/htdocs/perpustakaan/storage/covers
```

### 5. Isi data contoh (development) atau buat admin

Data contoh membuat 12 buku, akun contoh untuk tiap role, dan beberapa transaksi (pengajuan menunggu, siap diambil, dipinjam, terlambat, reservasi). Password akun dibuat acak dan **hanya dicetak sekali di terminal**; tidak ada password tetap di repository.

```bash
cd /Applications/XAMPP/htdocs/perpustakaan && /Applications/XAMPP/xamppfiles/bin/php bin/seed-dev.php
```

Untuk instalasi tanpa data contoh, buat admin pertama secara interaktif (password tidak ditampilkan saat diketik):

```bash
cd /Applications/XAMPP/htdocs/perpustakaan && /Applications/XAMPP/xamppfiles/bin/php bin/create-admin.php "Nama Admin" admin@contoh.test
```

Buka <http://localhost/perpustakaan/>.

### Akun contoh untuk kelompok pasangan

Setelah `bin/seed-dev.php`, akun berikut tersedia dengan password acak dari output terminal. Bagikan ke kelompok pasangan lewat kanal privat, bukan di repository.

| Role | Email |
| --- | --- |
| Admin | `admin@sipustaka.test` |
| Pustakawan | `pustakawan@sipustaka.test` |
| Anggota | `anggota1@sipustaka.test`, `anggota2@sipustaka.test`, `anggota3@sipustaka.test` |

Untuk menghapus data contoh: drop database, buat ulang dari `schema.sql`, lalu buat admin lewat `bin/create-admin.php`.

## Menjalankan tanpa XAMPP (server bawaan PHP)

Isi `.env` dengan `APP_BASE_PATH=` (kosong) lalu:

```bash
php -S 127.0.0.1:8000 -t public public/index.php
```

## Menjalankan test

Test **menghapus dan membuat ulang** database `perpustakaan_test` (nama wajib berakhiran `_test`) serta user `perpus_test_app`, menjalankan aplikasi di server bawaan PHP, lalu menguji 61 skenario lewat HTTP: RBAC, IDOR, CSRF, XSS, SQL injection, session, lockout, mass assignment, race condition, aturan bisnis, upload, error handling, dan izin database. Butuh akun root MariaDB lokal.

```bash
TEST_DB_HOST=127.0.0.1 TEST_DB_PORT=3306 TEST_DB_ROOT_USER=root php tests/run.php
```

Jika root punya password, tambahkan `TEST_DB_ROOT_PASSWORD=...` (atau ketik di variabel lingkungan sesi terminal agar tidak tersimpan di history). Hasil terakhir: 61/61 lulus di PHP 8.4 (image Docker) dan 8.5.6 dengan MySQL 8.4.13; versi sebelum v2 (49 test) juga lulus di PHP 8.2.4 dengan MariaDB 10.4.28. Jika MySQL uji berjalan di container, tambahkan `TEST_DB_APP_HOST=%`. Log server uji ada di `tests/output/` (di-ignore Git). Di Windows, uji race condition berjalan berurutan karena PHP tidak mendukung worker paralel di sana.

Pemeriksaan statis yang dipakai:

```bash
find . -name '*.php' -not -path './tests/output/*' -exec php -l {} \; | grep -v 'No syntax errors'
```

```bash
grep -rnE '\b(eval|exec|shell_exec|system|passthru|popen|proc_open|unserialize)\s*\(' src public templates bin
```

Pencarian kedua hanya menemukan `system('stty ...')` konstan di `bin/create-admin.php` (CLI) untuk menyembunyikan ketikan password.

## Struktur

Lihat [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md). Ringkasnya: `public/` satu-satunya folder web, logika di `src/`, tampilan di `templates/`, schema di `database/`, skrip CLI di `bin/`, test di `tests/`.

## Catatan penggunaan AI

Sebagian kode dan dokumen ini dibuat dengan bantuan AI (Claude Code). Catat pemakaiannya di AI Use Declaration Form sesuai bagian 11 brief, dan pastikan setiap anggota memahami serta bisa menjelaskan kode sebelum code review.
