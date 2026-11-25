# Keamanan SiPustaka

Dokumen ini menjadi bahan bagian 4 laporan dokumentasi ("Security countermeasure per fitur") dan pegangan saat aplikasi di-review kelompok pasangan. Nomor `file:baris` di bagian 1-3 berasal dari versi sebelum brief v2 dan sebagian sudah bergeser; cek ulang sebelum freeze. Kolom **Bukti** merujuk nama test di `tests/run.php`.

Aplikasi ini **tidak** diklaim 100% aman. Risiko yang masih ada ditulis di bagian 6.

## 1. Hak akses per role

Dicek di server untuk setiap route (`src/security.php:248`), bukan dengan menyembunyikan tombol. Route tanpa aturan akses ditolak (`src/security.php:225`, deny by default). Matriks izin ada di `src/security.php:8`, daftar route di `src/routes.php`.

| Aksi | Anggota | Pustakawan | Admin | Izin di kode |
| --- | :-: | :-: | :-: | --- |
| Lihat katalog | Ya | Ya | Ya | `public` |
| Ajukan peminjaman, perpanjang, reservasi, batalkan | Ya | Tidak | Tidak | `loans.request` |
| Lihat riwayat dan denda sendiri | Ya | Ya | Ya | `history.own` |
| Lihat riwayat semua anggota | Tidak | Ya | Ya | `members.view` |
| Setujui/tolak, catat pengambilan/pengembalian, tandai lunas | Tidak | Ya | Ya | `loans.manage` |
| CRUD buku, eksemplar, kategori, cover | Tidak | Ya | Ya | `catalog.manage` |
| Kelola user (anggota & pustakawan) | Tidak | Tidak | Ya | `admin.users` |
| Lihat audit log | Tidak | Tidak | Ya | `admin.audit` |
| Atur kebijakan | Tidak | Tidak | Ya | `admin.settings` |

Tambahan: semua fitur admin butuh konfirmasi password dalam 15 menit terakhir (`src/security.php:260`). Admin tidak bisa mengubah akun dirinya sendiri atau admin lain lewat UI (`src/handlers/admin.php:61`); akun admin hanya dibuat lewat `bin/create-admin.php`.

## 2. Aturan bisnis

Nilai default ada di tabel `settings` dan bisa diubah admin dalam batas aman (`src/library.php:18`).

| Aturan | Nilai default | Ditegakkan di |
| --- | --- | --- |
| Durasi pinjam | 7 hari sejak pengambilan | `loan_pickup` |
| Kuota | 3 buku per anggota, dihitung dari pengajuan menunggu + siap diambil + dipinjam + reservasi aktif | `assert_quota` (`src/library.php:122`) |
| Satu judul sekali | Anggota tidak bisa punya dua pengajuan/pinjaman terbuka untuk judul yang sama | `has_open_loan` + UNIQUE `uq_loans_open` |
| Perpanjangan | 1 kali, hanya jika belum terlambat dan tidak ada reservasi anggota lain | `loan_renew` (`src/library.php:241`) |
| Reservasi | Hanya untuk judul yang semua eksemplarnya keluar; maks. 2 aktif; antrean FIFO | `reservation_create`, `release_copy` |
| Batas ambil | 2 hari setelah disetujui; lewat batas, pustakawan membatalkan dan eksemplar dilepas | `loan_cancel_by_staff` |
| Denda terlambat | Rp1.000 × hari terlambat × buku, dihitung server saat pengembalian | `loan_close` (`src/library.php:434`) |
| Buku hilang | Denda terlambat + Rp100.000, eksemplar berstatus `lost` | `loan_close` |
| Denda belum lunas / pinjaman terlambat | Tidak bisa mengajukan, mereservasi, atau mengambil buku | `assert_good_standing` |
| Pembayaran | Disimulasikan: pustakawan menandai "lunas" | `fine_mark_paid` |

Status pinjaman: `pending → approved → borrowed → returned / lost`, atau `pending → rejected`, atau `pending/approved → cancelled`. Status "terlambat" (overdue) diturunkan dari `borrowed` + `due_date < hari ini`, jadi tidak butuh cron dan tidak bisa basi. Status eksemplar: `available`, `on_hold` (disiapkan untuk diambil), `borrowed`, `lost`, `withdrawn`.

## 3. Security checklist per fitur

| Fitur | Ancaman | Countermeasure yang dipasang | Lokasi kode | Bukti |
| --- | --- | --- | --- | --- |
| Register | Password lemah, akun palsu massal, mass assignment (`role=admin`) | Password 10–72 byte, tolak password umum, validasi email; rate limit 10/jam per IP; role & status ditulis literal di SQL; hanya field whitelist yang dibaca | `src/handlers/public.php:169`, `src/validation.php:132` | *Register: role/status/id dari form diabaikan*, *Register: input tidak valid ditolak* |
| Login | Brute force, credential stuffing, user enumeration | bcrypt cost 12 (`password_hash`), lockout 5 gagal/15 menit per email + 100/15 menit per IP, pesan generik, `password_verify` tetap jalan dengan hash dummy saat email tidak ada | `src/handlers/public.php:118`, `src/security.php:155` | *Login: pesan gagal sama…*, *Login: lockout setelah 5 gagal…*, *Rate limit login per IP* |
| Session & logout | Hijacking, fixation | Cookie `HttpOnly`, `SameSite=Lax`, `Secure` saat HTTPS; `use_strict_mode`; ID dirotasi saat login/re-auth/ganti password; idle 30 menit, absolut 8 jam; logout menghapus session di server; `session_version` mencabut sesi lain | `src/security.php:38-130` | *Session: ID dirotasi…*, *Logout: session dihapus di server*, *Session berakhir setelah idle/absolut* |
| Pencarian, filter, sort katalog | SQL injection | Semua query lewat `q()` dengan parameter terikat dan `ATTR_EMULATE_PREPARES=false`; stacked query dimatikan; sort & filter status memakai whitelist konstanta; wildcard `LIKE` di-escape | `src/db.php:23-50`, `src/handlers/public.php:15`, `src/handlers/staff.php:326` | *Katalog: pencarian & filter aman dari SQL injection, sort memakai whitelist* |
| Judul, pengarang, deskripsi, profil, alasan tolak | XSS | `htmlspecialchars` di setiap output (`e()`), validasi karakter kontrol, CSP `default-src 'none'` tanpa script sama sekali | `src/http.php:15`, `src/http.php:102` | *XSS: markup … ditampilkan sebagai teks*, *Penolakan: … alasan yang di-escape*, *Semua halaman … tanpa inline script/style* |
| Detail & riwayat pinjaman, denda, reservasi | IDOR | Query selalu memfilter `member_id = <id dari session>`; data milik orang lain → 404 + audit `authz.object_denied` | `src/handlers/account.php:109`, `src/library.php:220-320` | *IDOR: anggota A tidak bisa melihat/memperpanjang/membatalkan data anggota B* |
| Approval, CRUD buku, kelola user, kebijakan | Privilege escalation, broken access control | RBAC di router untuk setiap endpoint, deny by default, re-auth untuk admin, admin tidak bisa mengubah admin lewat UI | `src/security.php:211-275`, `src/handlers/admin.php:61` | *RBAC: anggota tidak bisa…*, *RBAC: pustakawan tidak bisa…*, *Admin: tidak bisa menonaktifkan diri…* |
| Semua form yang mengubah data | CSRF | Token 256-bit per session dicek terpusat untuk semua POST, `hash_equals`, cookie `SameSite=Lax`, GET tidak pernah mengubah data | `src/security.php:139`, `src/security.php:230` | *CSRF: POST tanpa token…*, *Method salah ditolak…* |
| Upload cover buku | Web shell, file palsu, polyglot, SVG XSS, decompression bomb | Satu file ≤2 MB; ekstensi **dan** MIME isi (finfo) harus JPG/PNG; `getimagesize` + batas 3000 px; gambar di-encode ulang dengan GD; nama acak 128-bit; disimpan di `storage/covers` (luar `public/`), disajikan lewat handler dengan `Content-Type` tetap + `nosniff`; CHECK di database menolak nama file selain pola acak | `src/upload.php`, `src/handlers/public.php:97`, `database/schema.sql:50` | *Upload cover: file berbahaya ditolak…*, *Upload cover: gambar valid di-encode ulang…* |
| Pengajuan, approval, pengambilan, stok | Race condition (satu eksemplar dipinjam dua orang) | Transaksi + `SELECT … FOR UPDATE` dengan urutan kunci anggota → pinjaman → eksemplar; update bersyarat (`WHERE status='available'`); UNIQUE `held_copy_id` di database sebagai lapisan terakhir; retry otomatis saat deadlock | `src/library.php:336`, `src/db.php:74`, `database/schema.sql:112` | *Race condition: 8 pustakawan…*, *…pengajuan yang SAMA…*, *Database menolak dua pinjaman…* |
| Perpanjangan & kuota | Logika bisnis: perpanjang tanpa batas, lewat kuota, perpanjang milik orang | Kuota & `renew_count` dihitung dari database di dalam transaksi yang mengunci baris anggota; cek kepemilikan; UNIQUE `uq_loans_open` menolak pengajuan ganda | `src/library.php:122`, `src/library.php:185`, `src/library.php:241` | *Race condition: kuota 3 buku…*, *Perpanjangan: maksimal 1 kali…*, *Logika bisnis: tidak bisa mengajukan judul yang sama dua kali* |
| Reservasi | Spam, membatalkan reservasi orang lain | Rate limit 10/jam, maks. 2 aktif, UNIQUE `uq_reservations_active`, cek kepemilikan saat batal | `src/library.php:270-320`, `src/handlers/account.php:207` | *Reservasi: hanya untuk buku habis…*, *IDOR…* |
| Denda | Manipulasi parameter | Jumlah dihitung dari `due_date` di database dan tarif di `settings`; field `amount`/`fine` dari browser tidak pernah dibaca | `src/library.php:434` | *Denda: dihitung server…, nilai dari browser diabaikan* |
| Ubah password & profil | Pengambilalihan akun, mass assignment | Wajib password lama (rate limited), sesi lain gugur lewat `session_version`, hanya nama & telepon yang bisa diubah | `src/handlers/account.php:12-70` | *Ganti password…*, *Profil: hanya nama & telepon…* |
| Dashboard statistik | Kebocoran data ke role yang tidak berhak | Izin `staff.area`, query terparameter | `src/handlers/staff.php:6` | *RBAC: anggota tidak bisa…* (GET `/petugas` → 403) |
| Audit log | Penyangkalan, log dimanipulasi | Hanya ditulis sistem; tidak ada route edit/hapus; user DB aplikasi hanya punya `SELECT, INSERT` pada `audit_logs`; isi di-escape saat ditampilkan; tidak mencatat password/token/email | `src/security.php:181`, `database/grants.sql` | *Audit log mencatat aksi penting…*, *User database berizin minimum…* |
| Konfigurasi umum | Kebocoran informasi, komponen rentan | Error generik + kode insiden (detail hanya di log server); `display_errors` mati; security headers; kredensial di `.env` (di-ignore Git); document root `public/` + `.htaccess` deny; user DB izin minimum; tanpa dependensi pihak ketiga | `src/http.php:102`, `src/http.php:212`, `.htaccess`, `database/grants.sql` | *Pesan error tidak membocorkan detail internal*, *File di luar public/ tidak bisa diakses*, *Header keamanan…* |

### Fitur brief v2

| Fitur | Ancaman | Countermeasure | Lokasi kode | Bukti (test) |
| --- | --- | --- | --- | --- |
| Verifikasi email | Token ditebak/dipakai ulang, enumeration | Token 256 bit, hanya hash disimpan, sekali pakai, 24 jam, dikonsumsi lewat POST, tautan dari `APP_URL`; sebelum verifikasi hanya katalog | `src/mailer.php`, `src/handlers/email.php`, `src/security.php` | *Verifikasi email…*, *Register & lupa password…* |
| Reset password | Ambil alih akun, host header poisoning | 30 menit, token lama gugur, terikat tujuan, sesi lama gugur, respons generik, rate limit per email dan IP, access log tanpa query string | `src/handlers/email.php`, `docker/apache.conf` | *Reset password…* |
| Paket | Manipulasi harga/batas | Harga dan batas dari tabel `plans`, hanya admin + re-auth, rentang dibatasi, diskon denda dikunci saat buku diambil | `src/billing.php`, `src/library.php` | *Batas paket…*, *Paket: hanya admin…* |
| Invoice & callback | Callback palsu, replay, bayar dobel | HMAC-SHA256 atas timestamp + body, jendela 5 menit, `event_id` unik, jumlah dicocokkan, transisi hanya unpaid → paid dengan row lock; anggota tidak punya jalan melunasi sendiri | `src/billing.php` | *Premium…*, *Race condition: 6 callback…*, *Tagihan: IDOR…* |
| Pengingat | Header injection, kebocoran data | Alamat divalidasi, CR/LF dibuang, isi tanpa nama/judul/nominal, kunci dedupe | `src/mailer.php`, `src/billing.php` | *Header email…*, *Cron…* |
| Laporan & CSV | Formula injection, ekspor tanpa izin | Sel berawalan simbol rumus dinetralkan, izin `admin.reports` + re-auth, jenis laporan whitelist | `src/billing.php`, `src/handlers/billing.php` | *Laporan & CSV…* |
| Tautan beli | Open redirect, klik palsu | https + host persis di allowlist, dicek saat simpan dan saat redirect, redirect berbasis ID, 1 klik/buku/IP/jam | `src/billing.php`, `src/handlers/billing.php` | *Tautan beli…* |
| Cron & retensi | Log dihapus, race batal otomatis | Status dicek ulang setelah lock; retensi memakai user DB `perpus_maint` yang hanya ada di container `cron` | `bin/cron.php`, `database/grants-maint.sql` | *Cron…* |

Perbaikan dari analisa kode (brief v2 bagian 8): pengunjung anonim tidak lagi dibuatkan session; password umum dicocokkan ke ±150 kata dasar setelah angka/simbol/leetspeak dibuang; `rate_limit_hits` dan audit log dibersihkan cron; POST admin yang tertahan konfirmasi password kembali ke halaman asal dengan pemberitahuan.

Belum dibuat (v2+): 2FA, ulasan dan rating, wishlist dan usulan pengadaan.

## 4. Bukti pengujian

Suite: `tests/run.php`, 61 test integrasi lewat HTTP dengan server bawaan PHP terhadap database uji yang dibuat ulang setiap kali, memakai user database berizin minimum yang sama dengan produksi.

| Lingkungan | Hasil |
| --- | --- |
| PHP 8.4 (image Docker) + MySQL 8.4.13 | 61/61 lulus (versi brief v2) |
| PHP 8.5.6 + MySQL 8.4.13 | 61/61 lulus (versi brief v2) |
| Docker Compose: Apache + PHP 8.4 + MySQL 8.4 | Seed, login, upload cover, dan restart berjalan; `.env` 403, `src/` dan `storage/` 404; izin per tabel terpasang |
| PHP 8.2.4 (XAMPP) + MariaDB 10.4.28 | 49/49 lulus (versi sebelum v2) |
| PHP 8.5.6 (Homebrew) + MariaDB 10.4.28 | 49/49 lulus (versi sebelum v2) |
| Apache 2.4.56 + PHP 8.2.4 (mod_php) dari XAMPP, proyek disalin ke `htdocs/perpustakaan` | `.env`, `src/`, `database/`, `bin/`, `tests/`, `docs/`, `storage/`, `.htaccess` → 403/404; login, approval, logout dengan base path berjalan; upload cover polyglot di-encode ulang dan `shell.php` ditolak (dicek manual dengan curl) |

**Mutation testing.** Untuk membuktikan test benar-benar mendeteksi celah, tiap kontrol dirusak satu per satu di salinan proyek lalu suite dijalankan ulang. Kontrol dianggap teruji jika minimal satu test gagal. Hasil terakhir ada di bagian 7.

Batas pengujian: race condition diuji dengan 4–8 request paralel (`PHP_CLI_SERVER_WORKERS=8`). Mutasi yang menghapus kunci baris anggota membuat 5 dari 6 pengajuan paralel lolos (melewati kuota 3), jadi uji ini benar-benar memicu balapan. Namun pengujian tidak bisa menjamin semua kemungkinan interleaving.

## 5. Temuan selama pengembangan

| Temuan | Status |
| --- | --- |
| Script init MySQL gagal tetapi container tetap tampak sehat setelah restart | Diperbaiki: healthcheck login sebagai `perpus_app`, script dan izin file ditanam di image |
| Worker server PHP tertinggal setelah test selesai (proses induk tidak menghentikan worker) | Diperbaiki: `stop_server()` menghentikan worker via `pgrep -P` |
| Helper test mengambil `lastInsertId()` setelah `UPDATE` sehingga ID = 0 | Diperbaiki di `tests/run.php` |
| Placeholder cover bergaris bawah (kosmetik) | Diperbaiki di CSS |
| GD di PHP XAMPP tidak mendukung WebP | Cover dibatasi ke JPG/PNG |

## 6. Risiko yang masih ada

- **Komponen XAMPP usang** (hanya jika tidak memakai Docker): PHP 8.2.4 (rilis 2023; cabang 8.2 hanya dapat security fix sampai 31 Des 2026), Apache 2.4.56, dan MariaDB 10.4.28 (sudah EOL). Cukup untuk lab lokal, tapi deployment nyata sebaiknya memakai PHP 8.4/8.5, Apache terbaru, dan MariaDB 10.11/11.4 LTS.
- **Tanpa HTTPS di localhost**: cookie `Secure` dan HSTS hanya aktif saat HTTPS. Deployment nyata wajib memakai HTTPS lalu `HSTS_ENABLED=true`.
- **Lockout per email bisa disalahgunakan** untuk mengunci akun orang lain selama 15 menit (trade-off anti brute force). Pengguna di belakang NAT kampus berbagi limit per IP; naikkan `LOGIN_MAX_PER_IP` bila perlu.
- **Email masih simulasi**: pesan (berisi token) ditulis ke `storage/mail` di luar `public/` dengan izin 0600. Deployment nyata memakai SMTP.
- **Waktu respons lupa password** sedikit berbeda untuk email terdaftar karena ada penulisan token.
- **`GET /buku/{id}/beli` menambah hitungan klik**, satu-satunya GET yang menulis data (statistik tanpa data pribadi).
- **Belum ada MFA** untuk admin (v2+).
- **`REMOTE_ADDR` dipercaya apa adanya**. Di belakang reverse proxy, rate limit per IP perlu konfigurasi ulang.
- **Header `Server`** dari Apache XAMPP membocorkan versi (di image Docker sudah disembunyikan). Atur `ServerTokens Prod`, `ServerSignature Off`, dan `expose_php = Off` di konfigurasi server.
- **Data dummy** dari `bin/seed-dev.php` hanya untuk development; jangan jalankan seed di server yang bisa diakses orang lain.

## 7. Hasil mutation testing

Run terakhir: PHP 8.5.6 + MariaDB 10.4.28, 16 Nov 2026. **14/14 mutan tertangkap**: setiap kontrol yang dirusak membuat minimal satu test gagal.

| Kontrol yang dirusak | Mutasi | Test yang gagal |
| --- | --- | --- |
| CSRF | Cek token dimatikan | *CSRF…* (POST tanpa token jadi 303) |
| RBAC | `can()` di router dimatikan | *RBAC: anggota…*, *RBAC: pustakawan…*, *Upload cover…* (anggota bisa upload) |
| Kepemilikan (IDOR) | Filter `member_id` dihapus dari `find_own_loan` | *IDOR…* (pinjaman Bob terbuka untuk Alice) |
| Output encoding | `e()` mengembalikan teks mentah | *XSS…*, *Penolakan…*, *…tanpa inline script/style* |
| Rotasi session ID | `session_regenerate_id` saat login dihapus | *Session: ID dirotasi…* |
| `session_version` | Pengecekan versi sesi dihapus | *Ganti password…* (sesi lain tetap hidup) |
| Re-auth admin | Batas 15 menit dimatikan | *Area admin butuh konfirmasi…* |
| Mass assignment | Role register diambil dari form | *Register: role/status/id…* (akun admin terbentuk) |
| Lockout login | Limit per email dihapus | *Login: lockout…* |
| Kunci baris anggota | `lock_member` di pengajuan dihapus | *Race condition: kuota…* (kuota terlewati) |
| Cek status saat approval | Cek `status = 'pending'` dihapus | *…pengajuan yang SAMA…* (dua eksemplar ditahan) |
| Denda server-side | Jumlah denda diambil dari `$_POST['amount']` | *Denda: dihitung server…* |
| Aturan perpanjangan | Cek reservasi anggota lain dihapus | *Perpanjangan: ditolak jika ada reservasi…* |
| Re-encode upload | File disalin apa adanya | *Upload cover: gambar valid di-encode ulang…* (payload PHP ikut tersimpan) |

Skrip untuk versi v2: `php tests/mutation.php` (19 dari 19 mutan tertangkap, 25 Nov 2026). Tabel di atas berasal dari versi sebelum v2.

## 8. Panduan latihan red team antar-teman (lokal)

1. Jalankan aplikasi **hanya** di laptop sendiri atau jaringan lokal yang kalian kuasai (`127.0.0.1` atau LAN pribadi). Jangan deploy ke internet untuk latihan.
2. Pakai database baru dan data dummy dari `bin/seed-dev.php`. Jangan pakai password asli kalian.
3. Bagikan source code (white-box) dan akun contoh tiap role ke penguji.
4. Penguji boleh mencoba semua baris di bagian 3 (misalnya mengganti ID di URL, mengirim POST tanpa token, mengunggah file berbahaya, request paralel). Scan otomatis (mis. Burp/ZAP) hanya diarahkan ke host lokal tersebut.
5. Catat temuan dengan format laporan code review: lokasi, jenis, bukti (snippet/screenshot), dampak, rekomendasi yang tidak bisa di-bypass.
6. Setelah selesai, hapus database latihan dan user `perpus_app`, lalu hapus folder salinan di `htdocs`.

## 9. Backup dan pemulihan

```bash
# Backup (minta password root secara interaktif; jangan tulis password di perintah)
/Applications/XAMPP/xamppfiles/bin/mysqldump -u root -p --single-transaction --routines perpustakaan > backup-perpustakaan-$(date +%F).sql
# Simpan di luar folder proyek; file backup berisi hash password dan data pribadi.

# Pemulihan ke database kosong
/Applications/XAMPP/xamppfiles/bin/mysql -u root -p -e "CREATE DATABASE perpustakaan_restore CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
/Applications/XAMPP/xamppfiles/bin/mysql -u root -p perpustakaan_restore < backup-perpustakaan-YYYY-MM-DD.sql
```

`.gitignore` sudah menolak `backup/`, `backups/`, `*.sql.gz`, dan `*.dump`. Folder `storage/covers` ikut dibackup terpisah bila cover dipakai.
