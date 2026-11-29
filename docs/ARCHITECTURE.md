# Web Technology Environment SiPustaka

Bahan untuk bagian 2 laporan dokumentasi (LO 1: Describe Web Technology Environment).

## 1. Stack dan alasan memilih

| Lapisan | Teknologi | Alasan |
| --- | --- | --- |
| Web server | Apache 2.4 dengan `mod_rewrite`, di container `web` | Sesuai ketentuan stack kelas |
| Bahasa | PHP 8.4 native (diuji juga di 8.5), tanpa Node, Laravel, atau Composer | Sesuai ketentuan kelas; setiap kontrol keamanan ditulis eksplisit sehingga mudah di-review white-box |
| Database | MySQL 8.4 di container `db` | Transaksi InnoDB, row locking, foreign key, CHECK, generated column |
| Kemasan | Dockerfile + Docker Compose | Lingkungan sama untuk semua anggota dan kelompok pasangan |
| Akses DB | PDO + `pdo_mysql`, prepared statement asli (`ATTR_EMULATE_PREPARES=false`) | Parameter dikirim terpisah dari SQL sehingga input tidak bisa mengubah struktur query |
| Session | Session bawaan PHP (file di server), cookie `PERPUS_SID` | Mekanisme standar yang terpelihara; ID 128 bit dari CSPRNG; tidak membuat token sendiri |
| Password | `password_hash` bcrypt cost 12 | API standar PHP, salt otomatis, bisa di-upgrade lewat `password_needs_rehash` |
| Gambar | Ekstensi GD + fileinfo | Validasi isi file dan re-encode cover |
| Frontend | HTML server-side + CSS, **tanpa JavaScript** | Memungkinkan CSP paling ketat (`default-src 'none'`, tanpa script). Responsif dan mendukung mode gelap |

## 2. Struktur folder

```
secure-programming-aol/
├── public/              ← satu-satunya folder yang boleh dilayani web server
│   ├── index.php        ← front controller: semua request masuk ke sini
│   ├── .htaccess        ← rewrite ke index.php, tolak file tersembunyi
│   └── assets/app.css
├── src/                 ← logika aplikasi (tidak bisa diakses dari URL)
│   ├── bootstrap.php    ← konfigurasi error, header, session
│   ├── config.php       ← baca .env / environment variable
│   ├── http.php         ← escape output, redirect, render, error handler
│   ├── db.php           ← koneksi PDO, q(), transaksi + retry deadlock
│   ├── security.php     ← session, CSRF, RBAC, rate limit, audit, router
│   ├── validation.php   ← validasi input & password
│   ├── library.php      ← aturan bisnis peminjaman (transaksi + row lock)
│   ├── upload.php       ← validasi & re-encode cover
│   ├── routes.php       ← daftar route + izin
│   └── handlers/        ← controller per area (publik, akun, pustakawan, admin)
├── templates/           ← tampilan PHP, semua output lewat e()
├── storage/covers/      ← file cover hasil upload (di luar public/)
├── database/            ← schema.sql, grants.sql
├── bin/                 ← skrip CLI: create-admin, seed-dev
├── tests/               ← test integrasi keamanan
└── docs/                ← dokumen ini, threat model, checklist keamanan
```

Di container `web`, `DocumentRoot` Apache adalah `public/` (`docker/apache.conf`), dan image hanya berisi `public/`, `src/`, `templates/`, `bin/` (tanpa `.env`, `tests/`, `docs/`). File `.htaccess` di root dan folder lain (`Require all denied`) tetap ada sebagai lapisan cadangan.

## 3. Alur request dan response

```
Browser ──HTTP──▶ Apache ──▶ .htaccess (rewrite) ──▶ public/index.php
                                                       │
  src/bootstrap.php: matikan display_errors, pasang error handler,
                     kirim security headers, mulai session + cek timeout
                                                       │
  dispatch() di src/security.php:
    1. cocokkan method + path dengan routes.php  (tidak cocok → 404/405)
    2. POST? cek token CSRF                        (gagal → 403 + audit)
    3. muat user dari DB berdasarkan session       (status/versi → sesi gugur)
    4. cek izin route (deny by default)            (gagal → 403 + audit)
    5. password sementara? admin? → paksa ganti password / re-auth
    6. panggil handler
                                                       │
  handler: validasi input (whitelist field) → fungsi di library.php
           (transaksi + FOR UPDATE + update bersyarat) → audit log
                                                       │
  render(): template + layout, semua data lewat e() → HTML
  atau redirect 303 (pola Post/Redirect/Get) + pesan flash di session
                                                       │
Browser ◀── response + header (CSP, nosniff, X-Frame-Options, no-store) ──┘
```

Contoh konkret, anggota mengajukan peminjaman:

1. Browser mengirim `POST /buku/8/pinjam` dengan cookie `PERPUS_SID` dan field `_csrf`.
2. Router mencocokkan route `['POST', '/buku/(\d+)/pinjam', 'loan_request_submit', 'loans.request']`, memvalidasi token CSRF, memuat user dari tabel `users`, lalu memastikan role-nya punya izin `loans.request`.
3. Handler memeriksa rate limit lalu memanggil `loan_request($idDariSession, 8)`. ID anggota tidak pernah diambil dari form.
4. Di dalam transaksi: baris anggota dikunci, kondisi anggota (denda, keterlambatan, kuota) dihitung dari database, lalu baris `loans` berstatus `pending` dibuat. UNIQUE `uq_loans_open` menolak pengajuan ganda yang lolos bersamaan.
5. Audit `loan.requested` ditulis dalam transaksi yang sama, lalu server membalas `303 See Other` ke halaman detail pinjaman.

## 4. Peran server, database, dan session

- **Web server (Apache)** hanya menerima koneksi, menerapkan `.htaccess`, dan menyerahkan request ke PHP. Folder di luar `public/` tidak pernah dilayani.
- **PHP** menjalankan semua keputusan keamanan: validasi, otorisasi, aturan bisnis, perhitungan denda, dan escaping output. Browser tidak dipercaya untuk apa pun.
- **Database** menyimpan state dan menjadi lapisan pertahanan terakhir: foreign key, CHECK constraint (mis. nama file cover harus pola acak), UNIQUE bersyarat (satu eksemplar hanya dipegang satu pinjaman, satu pengajuan terbuka per judul per anggota), dan hak akses user aplikasi yang minimum (`database/grants.sql`).
- **Session** menyimpan hanya `uid`, `session_version`, waktu login/aktivitas/re-auth, dan token CSRF. Role dan status selalu dibaca ulang dari database setiap request, sehingga perubahan role atau penonaktifan akun langsung berlaku.

## 5. Tabel database

| Tabel | Isi | Catatan keamanan |
| --- | --- | --- |
| `users` | Akun, `password_hash`, role, status, `session_version` | Email UNIQUE; tidak ada DELETE untuk user aplikasi |
| `categories` | Kategori buku | Tidak bisa dihapus jika masih dipakai (FK RESTRICT) |
| `books` | Metadata buku + nama file cover | CHECK pola nama cover, ISBN UNIQUE |
| `book_copies` | Eksemplar fisik, kode, kondisi, status | Status hanya berubah lewat alur pinjam |
| `loans` | Pengajuan sampai pengembalian | UNIQUE `held_copy_id` & `open_key`, CHECK konsistensi status |
| `reservations` | Antrean reservasi | UNIQUE `active_key` (satu reservasi aktif per judul per anggota) |
| `plans` | Harga dan batas Basic/Premium | Hanya admin |
| `invoices` | Tagihan denda dan langganan | Jumlah dihitung server; satu tagihan langganan terbuka per anggota |
| `subscriptions`, `payment_events` | Masa Premium, event callback | Aplikasi hanya bisa menambah; `event_id` unik |
| `email_tokens` | Token verifikasi/reset | Hanya hash |
| `reminders`, `buy_clicks` | Penanda pengingat, klik tautan beli | Tanpa data pribadi |
| `settings` | Kebijakan (durasi, kuota, tarif) | Hanya admin; nilai dibatasi rentang aman |
| `audit_logs` | Jejak aksi penting | Append-only bagi aplikasi |
| `rate_limit_hits` | Jejak percobaan untuk rate limit/lockout | Email disimpan sebagai hash SHA-256 |
