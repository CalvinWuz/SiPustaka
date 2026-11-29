# Threat Model SiPustaka

Ditulis sebelum implementasi lalu diperbarui setelah brief AOL dan pengujian. Cakupannya aplikasi web PHP native + MySQL 8.4 yang berjalan di Docker Compose (Apache, PHP, MySQL) di laptop sendiri atau staging milik kelompok. Threat model ini **tidak** mencakup semua ancaman yang mungkin ada; asumsi dan hal di luar cakupan ditulis di bagian akhir. Rincian kontrol per fitur beserta lokasi kode ada di [SECURITY.md](SECURITY.md).

## 1. Aset

| Aset | Kenapa penting |
| --- | --- |
| Akun dan password | Mengambil alih akun pustakawan/admin berarti bisa mengubah katalog, transaksi, dan akun lain |
| Session | Cookie session yang dicuri sama nilainya dengan password selama sesi berlaku |
| Profil anggota | Nama, email, telepon adalah data pribadi (UU PDP) |
| Data buku, eksemplar, cover | Integritas katalog dan stok; file upload bisa menjadi jalan masuk eksekusi kode |
| Transaksi (pengajuan, pinjaman, reservasi, denda) | Menentukan siapa memegang buku dan siapa berutang |
| Audit log | Bukti siapa melakukan apa; tidak berguna kalau bisa diubah |
| Konfigurasi (`.env`, kebijakan) | Kredensial database dan aturan bisnis |

## 2. Peran dan batas kepercayaan

```
 Browser (TIDAK dipercaya: semua input, cookie, header, file bisa dipalsukan)
   │
 ┌─┴──────────── Batas 1: web server + PHP ───────────────────────┐
 │ public/index.php → CSRF → session → RBAC (deny by default)      │
 │ → validasi whitelist → transaksi + row lock → escape output     │
 └─┬──────────────────────────────────────────────────────────────┘
   │ PDO prepared statement, user DB izin minimum
 ┌─┴──────────── Batas 2: database ───────────────────────────────┐
 │ FK, CHECK, UNIQUE bersyarat, audit_logs append-only             │
 └────────────────────────────────────────────────────────────────┘
 Filesystem: storage/covers di luar public/, hanya file hasil re-encode
 CLI (bin/*.php): dipercaya, hanya untuk operator server
```

| Peran | Dipercaya untuk |
| --- | --- |
| `guest` | Melihat katalog, mendaftar, masuk |
| `member` | Mengajukan, memperpanjang, mereservasi, membatalkan miliknya sendiri; melihat riwayat & denda sendiri; mengubah nama/telepon/password |
| `librarian` | Menyetujui/menolak, mencatat pengambilan/pengembalian/hilang, menandai denda lunas, mengelola buku/eksemplar/kategori/cover, melihat riwayat semua anggota |
| `admin` | Semua izin pustakawan + kelola akun anggota & pustakawan, kebijakan, audit log |
| Operator server (CLI) | Membuat admin pertama, menjalankan schema, backup |

Role, `user_id`, status transaksi, denda, dan izin **selalu** diambil dari session + database, tidak pernah dari input form.

## 3. Skenario penyalahgunaan dan kontrol

| # | Penyalahgunaan | Dampak | Kontrol | Bukti (nama test) |
| --- | --- | --- | --- | --- |
| T1 | Pengunjung membuka `/akun`, `/petugas/*`, `/admin/*` atau POST langsung | Akses tanpa izin | Izin per route, deny by default | *Pengunjung belum login…* |
| T2 | Anggota A mengganti ID untuk melihat/memperpanjang/membatalkan pinjaman atau reservasi B | Kebocoran & perubahan data | Filter `member_id` dari session; 404 + audit | *IDOR…* |
| T3 | Anggota memanggil aksi pustakawan/admin (mis. menyetujui pengajuannya sendiri, menandai dendanya lunas) | Eskalasi hak | RBAC di router | *RBAC: anggota…*, *RBAC: pustakawan…* |
| T4 | Mengirim `role=admin`, `status`, `copy_id`, `due_date` lewat form | Mass assignment | Field whitelist; nilai sensitif ditulis server | *Register…*, *Profil…*, *Alur lengkap…* |
| T5 | SQL injection lewat pencarian, filter, sort | Kebocoran/rusaknya DB | Prepared statement, whitelist sort/filter | *Katalog…* |
| T6 | Stored/reflected XSS lewat judul, nama, alasan tolak, pencarian | Pencurian sesi | `e()` di semua output, CSP tanpa script, `HttpOnly` | *XSS…*, *Penolakan…* |
| T7 | CSRF dari situs lain | Aksi tanpa niat | Token per session, `SameSite=Lax`, GET tidak mengubah data | *CSRF…*, *Method salah…* |
| T8 | Brute force / credential stuffing / enumeration | Ambil alih akun | Lockout 5/15 menit per email, limit per IP, pesan generik, waktu respons disamakan | *Login…*, *Rate limit login per IP* |
| T9 | Session fixation / pencurian session / sesi tidak berakhir | Ambil alih akun | Strict mode, rotasi ID, timeout idle & absolut, logout di server, `session_version` | *Session…*, *Logout…*, *Ganti password…* |
| T10 | Dua pustakawan menyetujui pengajuan berbeda untuk eksemplar terakhir, atau pengajuan yang sama, bersamaan | Satu eksemplar dipinjam dua orang | Transaksi + `FOR UPDATE`, update bersyarat, UNIQUE `held_copy_id` | *Race condition…* (3 test), *Database menolak…* |
| T11 | Anggota mengirim banyak pengajuan paralel untuk melewati kuota, atau mengirim ulang form | Penyalahgunaan logika bisnis | Kunci baris anggota, kuota dihitung dari DB, UNIQUE `uq_loans_open` | *Race condition: kuota…*, *Logika bisnis…* |
| T12 | Perpanjang tanpa batas / saat terlambat / saat ada antrean | Logika bisnis | `renew_count` dari DB, cek reservasi anggota lain | *Perpanjangan…* (2 test) |
| T13 | Mengirim nilai denda dari browser / replay pengembalian | Denda dimanipulasi | Denda dihitung server dari `due_date` & settings; update bersyarat status | *Denda…*, *Replay…*, *Buku hilang…* |
| T14 | Spam reservasi / membatalkan reservasi orang lain | Antrean dirusak | Rate limit, maks. 2 aktif, UNIQUE, cek kepemilikan | *Reservasi…*, *IDOR…* |
| T15 | Upload web shell, polyglot, SVG, file raksasa | Eksekusi kode, XSS, DoS | Ekstensi + MIME isi, batas ukuran/dimensi, re-encode GD, nama acak, simpan di luar `public/`, Content-Type tetap | *Upload cover…* (2 test) |
| T16 | Open redirect lewat `next`/`return_to` | Phishing | Hanya path internal berpola ketat | *Open redirect…* |
| T17 | Error menampilkan query, path, kredensial | Recon | Error generik + kode insiden, detail di log | *Pesan error…* |
| T18 | File sensitif (`.env`, `src/`, `storage/`) dibuka lewat URL | Bocor kredensial | Document root Apache hanya `public/`, `.env` tidak ikut image, `.htaccess` deny sebagai cadangan | *File di luar public/…* + uji container Docker |
| T19 | Akun pustakawan dicuri lalu dipakai mengubah akun/kebijakan | Eskalasi | Fitur admin hanya untuk admin + re-auth 15 menit; admin tidak bisa mengubah admin lain lewat UI | *Area admin butuh konfirmasi…*, *Admin: tidak bisa…* |
| T20 | Aplikasi disusupi lalu audit log/transaksi dihapus | Hilang auditability | User DB tanpa DELETE/UPDATE pada `audit_logs` dan tanpa DELETE data transaksi | *User database berizin minimum…* |
| T21 | Akun dinonaktifkan tetapi sesinya masih hidup | Akses setelah dicabut | User dimuat ulang tiap request | *Akun yang dinonaktifkan admin…* |

### Tambahan brief v2

| # | Aset dan penyalahgunaan | Dampak | Kontrol |
| --- | --- | --- | --- |
| T22 | Token email ditebak, dipakai ulang, atau dipakai untuk tujuan lain | Ambil alih akun | Token di-hash, sekali pakai, kedaluwarsa, terikat tujuan |
| T23 | Premium gratis lewat harga palsu atau callback palsu | Pendapatan hilang | Harga server, HMAC, cocok jumlah |
| T24 | Replay atau callback bersamaan | Langganan dobel | `event_id` unik, row lock, transisi terkontrol |
| T25 | Upgrade sesaat sebelum mengembalikan untuk memotong denda | Pendapatan denda berkurang | Diskon dikunci saat ambil |
| T26 | Tautan beli diarahkan ke situs phishing, klik digelembungkan | Reputasi, hubungan mitra | Allowlist host, cek ulang, limit klik |
| T27 | Rumus berbahaya di CSV | Komputer admin | Netralisasi sel |
| T28 | Header injection di email | Spam | Validasi alamat, buang CR/LF |
| T29 | Memenuhi penyimpanan session/tabel | Layanan terganggu | Session malas, cron pembersih |

## 4. Dampak yang ingin dicegah

Akses tanpa izin, perubahan data tanpa izin, kebocoran data pribadi, peminjaman ganda / stok salah, denda yang dimanipulasi, eksekusi kode lewat upload, dan hilangnya auditability.

## 5. Asumsi

- Host Docker, OS, dan akun root MySQL dikelola pemilik proyek dan tidak disusupi.
- Deployment non-lokal memakai HTTPS. Tanpa HTTPS, cookie dan password bisa disadap.
- Hanya satu instance aplikasi; rate limit disimpan di database sehingga konsisten antar-proses PHP.
- `REMOTE_ADDR` dipakai apa adanya; `X-Forwarded-For` sengaja tidak dipercaya.

## 6. Di luar cakupan

DoS volumetrik, keamanan OS/Docker/Apache/PHP/MySQL itu sendiri (selain versi yang dilaporkan di SECURITY.md), phishing dan rekayasa sosial, MFA admin (v2+), pengiriman email nyata, malware di perangkat pengguna, dan pembayaran denda sungguhan (disimulasikan).
