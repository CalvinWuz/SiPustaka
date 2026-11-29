# Panduan Kode SiPustaka

Untuk dipelajari sebelum presentasi. Isinya: teknologi yang dipakai, urutan satu request, lalu penjelasan **setiap fungsi** per file. Fungsi bertanda ⭐ paling mungkin ditanya dosen.

## 1. Teknologi

| Teknologi | Dipakai untuk | Kenapa |
| --- | --- | --- |
| PHP 8.4 native | Semua logika server | Ketentuan kelas, tanpa framework |
| PDO (`pdo_mysql`) | Bicara ke MySQL | Mendukung prepared statement asli |
| GD | Membaca lalu menyimpan ulang gambar cover | Membuang kode tersembunyi di gambar |
| `fileinfo` | Mengecek jenis file dari isinya | Ekstensi dan header bisa dipalsukan |
| `mbstring` | Menghitung huruf UTF-8 | Panjang teks tidak salah hitung |
| bcrypt (`password_hash`, cost 12) | Menyimpan password | Lambat dan ber-salt, sulit di-brute-force |
| SHA-256 | Menyimpan token email | Token acak 256 bit, jadi hash cepat sudah cukup |
| HMAC-SHA256 | Tanda tangan callback pembayaran | Hanya pemegang kunci yang bisa membuatnya |
| MySQL 8.4 (InnoDB) | Database | Transaksi, row lock, foreign key, CHECK, UNIQUE |
| Apache 2.4 | Web server | Ketentuan kelas |
| HTML + CSS | Tampilan | Tanpa JavaScript, jadi CSP bisa memblokir semua script |
| Docker Compose | Menjalankan `web`, `cron`, `db` | Lingkungan sama di semua laptop |

Istilah yang harus hafal:

- **Prepared statement**: SQL dan data dikirim terpisah, jadi data tidak bisa menjadi perintah.
- **Transaksi**: beberapa query yang berhasil semua atau batal semua.
- **Row lock (`FOR UPDATE`)**: baris dikunci, transaksi lain harus menunggu.
- **Idempoten**: dijalankan dua kali hasilnya tetap sekali.
- **RBAC**: hak akses berdasarkan role.
- **IDOR**: membuka data orang lain dengan mengganti ID di URL.
- **CSRF**: situs lain menipu browser korban mengirim aksi.
- **XSS**: menyisipkan script ke halaman.
- **CSP**: header yang memberi tahu browser apa saja yang boleh dimuat.
- **Generated column**: kolom yang nilainya dihitung database dari kolom lain.

## 2. Urutan satu request

1. Apache menerima request. `public/.htaccess` mengarahkan semuanya ke `public/index.php`, kecuali file statis yang memang ada.
2. `src/bootstrap.php` memuat semua file, mematikan tampilan error, memasang penangan error, mengirim header keamanan, lalu menyiapkan session.
3. `dispatch(routes())` mencocokkan route dan mengecek CSRF, login, izin, verifikasi email, password sementara, dan konfirmasi password admin.
4. **Handler** (`src/handlers/`) membaca dan memvalidasi input.
5. **Aturan bisnis** (`src/library.php`, `src/billing.php`) berjalan di dalam transaksi database.
6. `render()` mengisi template. Data pengguna di-escape dengan `e()` saat ditampilkan.

Cara membaca: **handler** = pintu masuk dari web, **library/billing** = pembuat keputusan, **template** = tampilan.

## 3. Fungsi inti

### `src/config.php`

| Fungsi | Tugas |
| --- | --- |
| `config` | Membaca konfigurasi. Environment variable menang atas file `.env`, lalu nilai default |
| `config_int` | Sama, tapi hanya menerima angka. Nilai aneh diganti default |
| `app_env` | `production`, `development`, atau `test`. Nilai lain dianggap `production` (aman secara default) |

### `src/db.php`

| Fungsi | Tugas |
| --- | --- |
| `db` | Koneksi utama, dibuat sekali per request |
| `db_connect` | Membuat koneksi: prepared statement asli, multi-query dimatikan, mode SQL ketat |
| ⭐ `q` | Menjalankan SQL dengan parameter terikat. Query aplikasi lewat sini, jadi ini pencegah SQL injection |
| `q_one` | Mengambil satu baris, atau `null` |
| `q_all` | Mengambil semua baris |
| `q_val` | Mengambil satu nilai, misalnya `COUNT(*)` |
| ⭐ `db_transaction` | Membungkus pekerjaan dalam transaksi. Gagal = rollback. Deadlock atau lock timeout dicoba sampai 3 kali |
| `is_duplicate_key` | Mengecek apakah error berasal dari pelanggaran UNIQUE |
| `now`, `today` | Waktu dan tanggal sekarang |

### `src/http.php`

| Fungsi | Tugas |
| --- | --- |
| `HttpException` (class) | Dilempar handler untuk menghasilkan halaman error seperti 404 |
| `UserError` (class) | Pelanggaran aturan bisnis. Pesannya aman ditampilkan |
| ⭐ `e` | Escape HTML. `<script>` menjadi teks biasa. Pencegah XSS |
| `base_path` | Awalan URL jika aplikasi ada di subfolder |
| `url` | Membuat URL internal |
| `redirect` | Pindah halaman dengan status 303 lalu berhenti |
| `request_path` | Mengambil path dari request |
| `is_https` | Mengecek HTTPS. Header `X-Forwarded-Proto` tidak dipercaya |
| `client_ip` | IP pengunjung dari `REMOTE_ADDR`, bukan header yang bisa dipalsukan |
| `input` | Membaca satu nilai POST. Array ditolak |
| `input_raw` | Sama tanpa memotong spasi, untuk password |
| `query_param` | Membaca nilai URL, dibatasi panjangnya dan harus UTF-8 |
| `query_int` | Membaca angka dari URL |
| ⭐ `send_security_headers` | CSP, anti-iframe, nosniff, referrer, no-store, dan HSTS jika diaktifkan |
| `flash`, `flash_take` | Menyimpan dan mengambil pesan sekali tampil |
| `render` | Menampilkan template di dalam layout |
| `render_partial` | Mengisi satu template. Nama template selalu dari kode |
| `field_error` | Pesan error di bawah field form |
| `loan_badge` | Label status pinjaman, termasuk Terlambat |
| `fine_badge` | Label denda |
| `status_badge` | Label akun aktif/nonaktif |
| `abort` | Menampilkan halaman error umum |
| `handle_fatal` | Error tak terduga: detail masuk log, pengguna hanya melihat kode insiden |

### `src/security.php`

| Fungsi | Tugas |
| --- | --- |
| ⭐ `can` | Apakah role user punya izin tertentu (tabel `PERMISSIONS`) |
| `home_for` | Halaman awal sesuai role |
| `session_boot` | Cookie HttpOnly + SameSite=Lax (Secure jika HTTPS). Default: sesi habis setelah diam 30 menit atau total 8 jam |
| `session_ensure` | Memulai session hanya saat dibutuhkan |
| `session_restart_fresh` | Menghapus session lama dan membuat yang kosong |
| ⭐ `login_user` | Mengganti ID session saat login (mencegah session fixation) |
| ⭐ `current_user` | Memuat user dari database tiap request. Akun nonaktif atau password berubah langsung keluar |
| `csrf_token` | Membuat token acak per session |
| `csrf_field` | Menaruh token di form |
| ⭐ `csrf_valid` | Membandingkan token dengan `hash_equals` (tahan serangan waktu) |
| ⭐ `rl_attempt` | Rate limit. Catat dulu baru hitung, jadi request paralel tidak lolos |
| `rl_clear` | Menghapus hitungan, misalnya setelah login berhasil |
| `audit` | Menulis audit log. Password dan token tidak boleh dimasukkan |
| `safe_next` | Hanya menerima tujuan redirect internal (mencegah open redirect) |
| ⭐ `dispatch` | Router sekaligus gerbang semua pemeriksaan. Route tanpa aturan akses ditolak |

### `src/validation.php`

Fungsi `v_*` membaca **satu** field (`v_new_password` membaca field konfirmasinya juga). Jika salah, pesan masuk `$errors`. Field lain seperti `role=admin` tidak pernah dibaca, jadi mass assignment tercegah.

| Fungsi | Tugas |
| --- | --- |
| `v_text` | Panjang teks, UTF-8, tanpa karakter kontrol |
| `v_int` | Bilangan bulat dalam rentang |
| `v_enum` | Harus salah satu pilihan |
| `v_email` | Format email, dijadikan huruf kecil |
| `v_phone` | 8–15 digit, boleh diawali `+` |
| `v_isbn` | ISBN-10/13, boleh kosong |
| `isbn_is_valid` | Menghitung checksum ISBN |
| `is_common_password` | Menolak password umum, termasuk variasi seperti `P@ssw0rd123!` |
| `v_new_password` | 10–72 byte, tidak umum, sama dengan konfirmasi (72 = batas bcrypt) |
| `hash_password` | Membuat hash bcrypt |
| `temp_password` | Password sementara 16 karakter acak |

### `src/upload.php`

| Fungsi | Tugas |
| --- | --- |
| `cover_dir` | Folder cover, di luar `public/` |
| ⭐ `cover_store_upload` | Cek ukuran 2 MB, ekstensi, isi file, dimensi, lalu simpan ulang dengan GD memakai nama acak |
| `cover_remove_file` | Menghapus cover lama setelah nama dicek polanya |

### `src/mailer.php`

| Fungsi | Tugas |
| --- | --- |
| `mail_dir` | Folder email simulasi |
| `absolute_url` | Tautan email memakai `APP_URL`, bukan header Host yang bisa dipalsukan |
| `mail_header_clean` | Membuang baris baru (mencegah header injection) |
| `send_mail` | Menulis email ke file, atau lewat `mail()` |
| ⭐ `email_token_create` | Token acak 256 bit. Database hanya menyimpan hash-nya; token lama gugur |
| ⭐ `email_token_consume` | Memakai token sekali saja, harus belum kedaluwarsa dan sesuai tujuan |
| `send_verification` | Mengirim tautan verifikasi 24 jam |

### `src/routes.php`

| Fungsi | Tugas |
| --- | --- |
| `routes` | Daftar `[method, path, handler, izin]`. Ini peta seluruh aplikasi |

## 4. Aturan peminjaman: `src/library.php`

Status: `pending` → `approved` → `borrowed` → `returned` atau `lost`. Bisa juga `rejected` atau `cancelled`. Urutan kunci utama: **anggota → pinjaman → eksemplar**, supaya mengurangi deadlock.

| Fungsi | Tugas |
| --- | --- |
| `settings` | Kebijakan dari database, dipaksa tetap dalam rentang aman |
| `rules_for` | Kebijakan umum + batas paket anggota |
| `add_days` | Menambah hari ke tanggal |
| `days_late` | Menghitung hari terlambat (0 jika belum) |
| `rupiah` | Format Rupiah |
| `lock_member` | Mengunci baris anggota. Harus role anggota, aktif, dan email terverifikasi |
| `member_standing` | Menghitung pinjaman terbuka, keterlambatan, denda, dan reservasi |
| `assert_good_standing` | Menolak jika ada keterlambatan atau denda belum lunas |
| `assert_quota` | Menolak jika pengajuan + pinjaman + reservasi mencapai batas paket |
| `has_open_loan` | Apakah anggota sudah memegang/mengajukan judul ini |
| `available_copies` | Jumlah eksemplar tersedia |
| ⭐ `release_copy` | Eksemplar bebas diberikan ke antrean reservasi tertua yang valid, atau menjadi tersedia |
| ⭐ `loan_request` | Anggota mengajukan. Semua syarat dicek di dalam transaksi |
| `loan_cancel_by_member` | Anggota membatalkan pengajuan sendiri sebelum diambil |
| `loan_renew` | Perpanjang: tidak terlambat, jatah masih ada, tidak ada antrean orang lain |
| `reservation_create` | Reservasi, hanya saat tidak ada eksemplar tersedia |
| `reservation_cancel` | Membatalkan reservasi sendiri |
| `lock_loan_for_staff` | Mengunci anggota lalu pinjaman |
| ⭐ `loan_approve` | Memilih dan mengunci satu eksemplar. Dua persetujuan bersamaan tidak bisa memakai eksemplar yang sama |
| `loan_reject` | Menolak dengan alasan |
| ⭐ `loan_pickup` | Buku diambil. Jatuh tempo dan **diskon denda dikunci di sini** sesuai paket saat itu |
| `loan_cancel_by_staff` | Membatalkan yang tidak diambil |
| ⭐ `loan_close` | Pengembalian/hilang. Denda = hari × tarif × (100 − diskon)% + biaya hilang |
| `loans_expire_unclaimed` | Cron: membatalkan yang lewat batas ambil. Dicek ulang setelah dikunci |
| `copies_add` | Menambah eksemplar dengan kode otomatis. Antrean dilayani dulu |
| `copy_update` | Mengubah status/kondisi manual. Yang disiapkan atau dipinjam tidak bisa diubah manual |

## 5. Paket dan pembayaran: `src/billing.php`

| Fungsi | Tugas |
| --- | --- |
| `plans` | Membaca semua paket dari database |
| `plan_code` | Paket anggota sekarang (`premium` jika langganan masih berlaku) |
| `plan_for` | Batas paket anggota |
| `invoice_number` | Format `INV-000001` |
| `subscription_invoice` | Membuat tagihan Premium. Harga dari database; tagihan terbuka dipakai ulang |
| `lock_invoice` | Mengunci anggota lalu tagihan |
| ⭐ `invoice_settle` | Satu-satunya jalan menjadi lunas. Untuk langganan, masa aktif disambung |
| ⭐ `payment_process` | Cek HMAC → umur maks. 5 menit → bentuk data → `event_id` belum dipakai → jumlah cocok → belum lunas |
| `buy_domains` | Daftar toko yang diizinkan |
| `buy_url_is_safe` | Hanya HTTPS dan host yang persis ada di daftar |
| `v_buy_url` | Validasi tautan beli di form buku |
| `reading_stats` | Jumlah buku dibaca; kategori favorit khusus Premium |
| `report` | Data laporan. Jenisnya whitelist |
| ⭐ `csv_cell` | Menambah apostrof pada sel berawalan rumus (mencegah CSV injection) |
| `remind_once` | Mengirim pengingat sekali per kunci |
| `send_reminders` | Cron: pengingat ambil, jatuh tempo, dan terlambat |

## 6. Handler

Pola umum handler yang mengubah data: **baca input → validasi → panggil aturan bisnis → pesan → redirect**.

### `src/handlers/public.php`

| Fungsi | Tugas |
| --- | --- |
| `like_pattern` | Menyiapkan pencarian; `%` dan `_` dari pengguna dianggap huruf biasa |
| `catalog_index` | Katalog, filter, urutan (whitelist), halaman |
| `book_show` | Detail buku |
| `cover_show` | Mengirim cover dari folder privat dengan jenis file tetap |
| `login_form` | Form login |
| ⭐ `login_submit` | Batas 5 percobaan/15 menit per email + batas per IP. Pesan email/password salah sama, dan hash palsu dipakai agar waktu responsnya mirip |
| `register_form` | Form daftar |
| ⭐ `register_submit` | Role selalu `member`. Respons sama untuk email baru maupun lama (mencegah enumeration) |
| `logout_submit` | Menghapus session di server |
| `reauth_form` | Form konfirmasi password |
| `reauth_submit` | Memeriksa password; maksimal 5 percobaan per 15 menit |

### `src/handlers/email.php`

| Fungsi | Tugas |
| --- | --- |
| `verify_notice` | Halaman "verifikasi dulu" |
| `verify_resend` | Kirim ulang, maksimal 3 per jam |
| `verify_form` | Halaman dari tautan email. Token baru dipakai saat tombol ditekan (POST) |
| `token_rate_ok` | Batas percobaan token per IP |
| `token_result` | Pesan hasil dan redirect |
| `verify_submit` | Memakai token dan menandai email terverifikasi |
| `forgot_form` | Form lupa password |
| `forgot_submit` | Mengirim tautan 30 menit. Respons sama, terdaftar atau tidak |
| `reset_form` | Form password baru |
| ⭐ `reset_submit` | Memakai token, mengganti password, dan mengeluarkan semua sesi lama |

### `src/handlers/account.php`

| Fungsi | Tugas |
| --- | --- |
| `account_show` | Profil |
| `account_update` | Hanya nama dan telepon yang bisa diubah |
| `password_form` | Form ganti password |
| `password_submit` | Wajib password lama; sesi di perangkat lain gugur |
| `my_loans` | Pinjaman dan reservasi milik sendiri |
| ⭐ `find_own_loan` | Memuat pinjaman hanya jika milik sendiri; jika bukan, 404 + audit |
| `my_loan_show` | Detail pinjaman |
| `loan_request_submit` | Tombol Ajukan peminjaman, maksimal 20 per jam |
| `reservation_submit` | Tombol Reservasi, maksimal 10 per jam |
| `my_loan_renew` | Tombol Perpanjang |
| `my_loan_cancel` | Tombol Batalkan pengajuan |
| `my_reservation_cancel` | Tombol Batalkan reservasi, dicek pemiliknya |

### `src/handlers/billing.php`

| Fungsi | Tugas |
| --- | --- |
| `my_plan` | Halaman Paket |
| `my_plan_upgrade` | Membuat tagihan Premium. Paket **belum** aktif |
| `my_invoices` | Daftar tagihan sendiri |
| ⭐ `find_own_invoice` | Memuat tagihan hanya jika milik sendiri; jika bukan, 404 + audit |
| `my_invoice_show` | Detail tagihan |
| `my_invoice_cancel` | Membatalkan tagihan langganan; denda tidak bisa dibatalkan |
| `invoice_index` | Daftar tagihan untuk petugas |
| `invoice_cash_submit` | Menerima tunai |
| `payment_callback` | Menerima callback, maksimal 4096 byte, lalu memanggil `payment_process` |
| `buy_redirect` | Mengarahkan ke toko. Tujuan dari database dan dicek ulang |
| `admin_plans` | Form paket |
| `admin_plans_update` | Menyimpan paket dengan rentang aman + audit |
| `admin_reports` | Halaman laporan |
| `admin_report_csv` | Unduh CSV |

### `src/handlers/staff.php`

| Fungsi | Tugas |
| --- | --- |
| `staff_dashboard` | Statistik |
| `category_index`, `category_store`, `category_delete` | Lihat, tambah, hapus kategori. Yang masih dipakai buku tidak bisa dihapus |
| `book_form_input` | Membaca dan memvalidasi form buku (whitelist field) |
| `render_book_form` | Menampilkan form buku |
| `staff_book_index` | Daftar buku petugas |
| `staff_book_create`, `staff_book_store` | Form dan simpan buku baru |
| `find_book` | Memuat buku atau 404 |
| `staff_book_show` | Detail buku dan eksemplar |
| `staff_book_edit`, `staff_book_update` | Form dan simpan perubahan; perubahan masuk audit |
| `cover_upload`, `cover_delete` | Ganti dan hapus cover |
| `copy_store` | Menambah 1–20 eksemplar |
| `copy_update_submit` | Mengubah status/kondisi eksemplar |
| `member_index`, `member_show` | Daftar dan riwayat anggota (hanya lihat) |
| `staff_loans_query` | Query daftar pinjaman. Kondisi SQL dari konstanta, bukan input |
| `loan_index` | Daftar pinjaman dengan filter whitelist |
| `loan_back` | Kembali ke halaman asal yang tervalidasi |
| `staff_action` | Menjalankan aksi dan menampilkan pesan sukses/gagal |
| `loan_approve_submit` | Tombol Setujui |
| `loan_reject_submit` | Tombol Tolak, alasan wajib |
| `loan_pickup_submit` | Tombol Catat pengambilan |
| `loan_cancel_submit` | Tombol Batalkan |
| `loan_return_submit` | Tombol Catat pengembalian |
| `loan_lost_submit` | Tombol Hilang |
| `reservation_index` | Antrean reservasi |

### `src/handlers/admin.php`

| Fungsi | Tugas |
| --- | --- |
| `admin_users_index` | Daftar pengguna dengan filter |
| `admin_librarian_store` | Membuat pustakawan; role dipaksa `librarian`, password sementara tampil sekali |
| ⭐ `find_managed_account` | Target hanya anggota/pustakawan. Bukan diri sendiri dan bukan admin lain |
| `admin_user_status` | Aktif/nonaktif; sesinya langsung berakhir |
| `admin_user_reset` | Reset ke password sementara |
| `admin_settings`, `admin_settings_update` | Form dan simpan kebijakan |
| `admin_audit` | Membaca audit log. Tidak ada route ubah/hapus |

## 7. Skrip `bin/` (hanya terminal)

| File | Tugas |
| --- | --- |
| `create-admin.php` | Membuat admin. Fungsi `prompt_secret` meminta password tanpa menampilkannya |
| `seed-dev.php` | Data contoh, hanya jika `APP_ENV=development` dan belum ada buku |
| `cron.php` | Batal otomatis, pengingat, pembersihan, retensi audit. Di Docker dijalankan tiap 10 menit |
| `simulate-payment.php` | Berperan sebagai gateway pembayaran |

## 8. Database: 16 tabel

| Tabel | Isi |
| --- | --- |
| `users` | Akun, role, hash password, `session_version` |
| `categories`, `books`, `book_copies` | Katalog dan eksemplar fisik |
| `loans`, `reservations` | Pinjaman dan antrean |
| `plans`, `subscriptions` | Paket dan masa langganan |
| `invoices`, `payment_events` | Tagihan dan callback diterima |
| `email_tokens`, `reminders` | Token email dan pengingat terkirim |
| `buy_clicks` | Klik tautan beli |
| `settings` | Kebijakan |
| `audit_logs` | Jejak aksi |
| `rate_limit_hits` | Hitungan rate limit |

Pengaman terakhir di database, tetap bekerja walau kode PHP salah:

- `uq_loans_held_copy`: satu eksemplar hanya dipegang satu pinjaman.
- `uq_loans_open`: satu pengajuan terbuka per judul per anggota.
- `uq_reservations_active`: satu reservasi aktif per judul per anggota.
- `uq_invoices_loan`: satu tagihan denda per pinjaman.
- `uq_invoices_open_sub`: satu tagihan langganan terbuka per anggota.
- `event_id` pada `payment_events`: satu callback diproses sekali.
- User `perpus_app` tidak bisa mengubah atau menghapus audit log dan tidak bisa mengubah struktur tabel. User `perpus_maint` (password-nya hanya ada di kontainer cron) hanya bisa membaca dan menghapus audit log.

## 9. Urutan belajar

1. `public/index.php` → `routes()` → `dispatch()`.
2. `q()` dan `e()`.
3. Telusuri satu fitur penuh: tombol Setujui → `loan_approve_submit` → `staff_action` → `loan_approve`.
4. `payment_callback` → `payment_process` → `invoice_settle`.
5. Sisanya yang bertanda ⭐.
