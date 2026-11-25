<?php
declare(strict_types=1);

/*
 * Data dummy untuk DEVELOPMENT dan code review kelompok pasangan saja.
 * Menolak berjalan jika APP_ENV bukan "development". Password akun contoh
 * dibuat acak setiap kali seed dijalankan dan hanya dicetak ke terminal;
 * tidak ada password tetap di repository.
 *   php bin/seed-dev.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/src/bootstrap.php';

if (app_env() !== 'development') {
    fwrite(STDERR, "Seed hanya boleh dijalankan dengan APP_ENV=development.\n");
    exit(1);
}
if ((int) q_val('SELECT COUNT(*) FROM books') > 0) {
    fwrite(STDERR, "Database sudah berisi buku; seed dibatalkan agar data tidak tercampur.\n");
    exit(1);
}

$categoryIds = [];
foreach (['Fiksi', 'Sains', 'Teknologi', 'Sejarah', 'Pengembangan Diri'] as $category) {
    q('INSERT INTO categories (name) VALUES (?)', [$category]);
    $categoryIds[$category] = (int) db()->lastInsertId();
}

// Judul dan pengarang fiktif untuk latihan.
$books = [
    ['Senja di Pelabuhan Tua', 'Rina Kartika', 'Fiksi', 2019, '9786020000011', 3],
    ['Lentera Desa Sebelah', 'Bayu Pradana', 'Fiksi', 2021, '9786020000028', 2],
    ['Petualangan Kancil Digital', 'Sari Wulandari', 'Fiksi', 2023, null, 1],
    ['Dasar-Dasar Astronomi untuk Pemula', 'Dimas Hartono', 'Sains', 2018, '9786020000035', 2],
    ['Biologi Laut Nusantara', 'Ayu Lestari', 'Sains', 2020, null, 2],
    ['Pemrograman Web Aman', 'Andi Saputra', 'Teknologi', 2024, '9786020000042', 1],
    ['Basis Data Relasional', 'Maya Puspita', 'Teknologi', 2022, '9786020000059', 3],
    ['Jaringan Komputer Praktis', 'Fajar Nugroho', 'Teknologi', 2021, null, 2],
    ['Jejak Kerajaan Maritim', 'Hendra Wijaya', 'Sejarah', 2017, '9786020000066', 2],
    ['Kota-Kota Lama di Jawa', 'Lina Marlina', 'Sejarah', 2016, null, 1],
    ['Kebiasaan Kecil, Hasil Besar', 'Tono Santoso', 'Pengembangan Diri', 2022, '9786020000073', 3],
    ['Belajar Fokus di Era Notifikasi', 'Nadia Rahma', 'Pengembangan Diri', 2025, null, 2],
];
$bookIds = [];
foreach ($books as [$title, $author, $category, $year, $isbn, $copies]) {
    q(
        'INSERT INTO books (title, author, isbn, publisher, published_year, category_id, description, buy_url) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        [$title, $author, $isbn, 'Penerbit Contoh', $year, $categoryIds[$category], 'Deskripsi dummy untuk latihan aplikasi SiPustaka.', 'https://www.gramedia.com/']
    );
    $bookIds[] = $id = (int) db()->lastInsertId();
    copies_add($id, $copies, null);
}

$accounts = [
    'admin' => ['Admin Contoh', 'admin@sipustaka.test', 'admin'],
    'librarian' => ['Pustakawan Contoh', 'pustakawan@sipustaka.test', 'librarian'],
    'member1' => ['Anggota Satu', 'anggota1@sipustaka.test', 'member'],
    'member2' => ['Anggota Dua', 'anggota2@sipustaka.test', 'member'],
    'member3' => ['Anggota Tiga', 'anggota3@sipustaka.test', 'member'],
];
$ids = [];
fwrite(STDOUT, "Akun contoh (password acak, hanya untuk development):\n");
foreach ($accounts as $key => [$name, $email, $role]) {
    $password = temp_password();
    q('INSERT INTO users (name, email, password_hash, role, email_verified_at) VALUES (?, ?, ?, ?, NOW())', [$name, $email, hash_password($password), $role]);
    $ids[$key] = (int) db()->lastInsertId();
    fwrite(STDOUT, sprintf("  %-10s %-28s %s\n", $role, $email, $password));
}

// Contoh transaksi lewat fungsi aplikasi yang sama dengan UI.
$lib = $ids['librarian'];
$pending = loan_request($ids['member1'], $bookIds[0]);                 // menunggu persetujuan
$borrowed = loan_request($ids['member1'], $bookIds[3]);
loan_approve($lib, $borrowed);
loan_pickup($lib, $borrowed);                                          // sedang dipinjam
$only = loan_request($ids['member2'], $bookIds[5]);                    // buku 1 eksemplar
loan_approve($lib, $only);
loan_pickup($lib, $only);
reservation_create($ids['member3'], $bookIds[5]);                      // antrean reservasi
$late = loan_request($ids['member2'], $bookIds[6]);
loan_approve($lib, $late);
loan_pickup($lib, $late);
q('UPDATE loans SET borrowed_at = ?, due_date = ? WHERE id = ?', [date('Y-m-d H:i:s', strtotime('-10 days')), add_days(today(), -3), $late]); // terlambat 3 hari
$approved = loan_request($ids['member3'], $bookIds[10]);
loan_approve($lib, $approved);                                         // siap diambil

fwrite(STDOUT, "Contoh data: 1 pengajuan menunggu, 1 siap diambil, 3 dipinjam (1 terlambat), 1 reservasi.\n");
