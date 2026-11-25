<?php
declare(strict_types=1);

/* ---------------------------- Katalog publik ---------------------------- */

function like_pattern(string $term): string
{
    return '%' . addcslashes($term, '%_\\') . '%';
}

/**
 * Whitelist urutan katalog. Nilai dari URL hanya dipakai sebagai KUNCI array;
 * potongan SQL ORDER BY selalu berasal dari konstanta ini.
 */
const CATALOG_SORTS = [
    'judul' => ['Judul (A-Z)', 'b.title ASC, b.id ASC'],
    'pengarang' => ['Pengarang (A-Z)', 'b.author ASC, b.title ASC'],
    'tahun' => ['Tahun terbit terbaru', 'b.published_year DESC, b.title ASC'],
    'terbaru' => ['Baru ditambahkan', 'b.id DESC'],
    'populer' => ['Paling sering dipinjam', 'borrow_count DESC, b.title ASC'],
];

function catalog_index(): void
{
    $term = query_param('q');
    $categoryId = query_int('kategori');
    $sort = query_param('urut', 20);
    if (!array_key_exists($sort, CATALOG_SORTS)) {
        $sort = 'judul';
    }
    $orderBy = CATALOG_SORTS[$sort][1];
    $perPage = 12;
    $isbn = strtoupper(preg_replace('/[\s-]+/', '', $term) ?? '');
    // $where dan $orderBy adalah potongan SQL KONSTAN. Nilai dari pengguna
    // hanya masuk lewat placeholder ? di $params (prepared statement).
    $where = "(? = '' OR b.title LIKE ? OR b.author LIKE ? OR b.isbn = ?) AND (? = 0 OR b.category_id = ?)";
    $params = [$term, like_pattern($term), like_pattern($term), $isbn, $categoryId, $categoryId];

    $total = (int) q_val("SELECT COUNT(*) FROM books b WHERE {$where}", $params);
    $pages = max(1, (int) ceil($total / $perPage));
    $page = min(max(1, query_int('halaman')), $pages);

    $books = q_all(
        "SELECT b.id, b.title, b.author, b.published_year, b.cover, c.name AS category,
                (SELECT COUNT(*) FROM book_copies bc WHERE bc.book_id = b.id AND bc.status = 'available') AS available,
                (SELECT COUNT(*) FROM book_copies bc WHERE bc.book_id = b.id AND bc.status IN ('available', 'on_hold', 'borrowed')) AS total_copies,
                (SELECT COUNT(*) FROM loans l WHERE l.book_id = b.id AND l.status IN ('borrowed', 'returned', 'lost')) AS borrow_count
         FROM books b LEFT JOIN categories c ON c.id = b.category_id
         WHERE {$where}
         ORDER BY {$orderBy}
         LIMIT ? OFFSET ?",
        [...$params, $perPage, ($page - 1) * $perPage]
    );

    render('catalog', [
        'title' => 'Katalog',
        'books' => $books,
        'categories' => q_all('SELECT id, name FROM categories ORDER BY name'),
        'term' => $term,
        'categoryId' => $categoryId,
        'sort' => $sort,
        'page' => $page,
        'pages' => $pages,
        'total' => $total,
    ]);
}

function book_show(int $id): void
{
    $book = q_one(
        "SELECT b.*, c.name AS category,
                (SELECT COUNT(*) FROM book_copies bc WHERE bc.book_id = b.id AND bc.status = 'available') AS available,
                (SELECT COUNT(*) FROM book_copies bc WHERE bc.book_id = b.id AND bc.status IN ('on_hold', 'borrowed')) AS out_copies,
                (SELECT COUNT(*) FROM reservations r WHERE r.book_id = b.id AND r.status = 'active') AS queue
         FROM books b LEFT JOIN categories c ON c.id = b.category_id WHERE b.id = ?",
        [$id]
    );
    if ($book === null) {
        throw new HttpException('', 404);
    }
    $user = current_user();
    $mine = null;
    if (can($user, 'loans.request')) {
        $mine = [
            'loan' => q_one("SELECT id, status, due_date FROM loans WHERE member_id = ? AND book_id = ? AND status IN ('pending', 'approved', 'borrowed')", [$user['id'], $id]),
            'reservation' => q_one("SELECT id FROM reservations WHERE member_id = ? AND book_id = ? AND status = 'active'", [$user['id'], $id]),
        ];
    }
    render('book', ['title' => $book['title'], 'book' => $book, 'mine' => $mine]);
}

/**
 * Menyajikan cover dari storage/ (di luar document root). Nama file diambil
 * dari database dan divalidasi ulang dengan pola nama acak, jadi tidak ada
 * path dari input pengguna yang menyentuh filesystem.
 */
function cover_show(int $id): void
{
    $cover = (string) q_val('SELECT cover FROM books WHERE id = ?', [$id]);
    if (preg_match('/^[a-f0-9]{32}\.(jpg|png)$/', $cover, $m) !== 1 || !is_file(cover_dir() . '/' . $cover)) {
        throw new HttpException('', 404);
    }
    header('Content-Type: ' . ($m[1] === 'png' ? 'image/png' : 'image/jpeg'));
    header('Content-Length: ' . (string) filesize(cover_dir() . '/' . $cover));
    header('Cache-Control: private, max-age=3600');
    header('Content-Disposition: inline; filename="sampul.' . $m[1] . '"');
    readfile(cover_dir() . '/' . $cover);
    exit;
}

/* ------------------------------ Autentikasi ----------------------------- */

function login_form(): void
{
    render('login', ['title' => 'Masuk', 'email' => '', 'next' => safe_next(query_param('next', 200), ''), 'error' => null]);
}

function login_submit(): void
{
    $email = mb_strtolower(input('email'));
    $password = input_raw('password');
    $next = safe_next(input('next'), '');
    $view = ['title' => 'Masuk', 'email' => $email, 'next' => $next];
    $generic = 'Email atau password salah.';

    if ($email === '' || $password === '' || strlen($email) > 190 || strlen($password) > 1024) {
        render('login', $view + ['error' => $generic], 422);
    }

    // Batasi per IP dan per email (email di-hash supaya tidak tersimpan apa adanya).
    $emailBucket = 'login:email:' . hash('sha256', $email);
    if (!rl_attempt('login:ip:' . client_ip(), config_int('LOGIN_MAX_PER_IP', 100), LOGIN_WINDOW_SECONDS)
        || !rl_attempt($emailBucket, LOGIN_MAX_PER_EMAIL, LOGIN_WINDOW_SECONDS)) {
        audit('auth.login_blocked', null, null, ['reason' => 'rate_limit']);
        render('login', $view + ['error' => 'Terlalu banyak percobaan masuk. Coba lagi dalam 15 menit.'], 429);
    }

    $user = q_one('SELECT id, password_hash, role, status, session_version, must_change_password FROM users WHERE email = ?', [$email]);
    // password_verify tetap dijalankan walau email tidak ada (waktu respons serupa).
    $valid = password_verify($password, $user['password_hash'] ?? DUMMY_PASSWORD_HASH);
    if ($user === null || !$valid) {
        audit('auth.login_failed', 'user', $user === null ? null : (int) $user['id'], ['reason' => 'bad_credentials']);
        render('login', $view + ['error' => $generic], 422);
    }
    if ($user['status'] !== 'active') {
        audit('auth.login_failed', 'user', (int) $user['id'], ['reason' => 'suspended']);
        render('login', $view + ['error' => 'Akun ini sedang dinonaktifkan. Hubungi petugas perpustakaan.'], 403);
    }

    rl_clear($emailBucket);
    if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT, PASSWORD_OPTIONS)) {
        q('UPDATE users SET password_hash = ? WHERE id = ?', [hash_password($password), (int) $user['id']]);
    }
    q('UPDATE users SET last_login_at = ? WHERE id = ?', [now(), (int) $user['id']]);
    login_user($user);
    audit('auth.login_success', 'user', (int) $user['id']);

    if ((int) $user['must_change_password'] === 1) {
        redirect('/akun/password');
    }
    redirect($next !== '' ? $next : home_for($user['role']));
}

function register_form(): void
{
    render('register', ['title' => 'Daftar anggota', 'errors' => [], 'old' => []]);
}

function register_submit(): void
{
    $errors = [];
    $name = v_text($errors, 'name', 'Nama', 2, 100);
    $email = v_email($errors);
    $phone = v_phone($errors);
    $password = v_new_password($errors);
    $old = ['name' => input('name'), 'email' => input('email'), 'phone' => input('phone')];

    if ($errors !== []) {
        render('register', ['title' => 'Daftar anggota', 'errors' => $errors, 'old' => $old], 422);
    }
    if (!rl_attempt('register:ip:' . client_ip(), config_int('REGISTER_MAX_PER_IP', 10), 3600)) {
        render('register', ['title' => 'Daftar anggota', 'errors' => ['form' => 'Terlalu banyak pendaftaran dari jaringan ini. Coba lagi nanti.'], 'old' => $old], 429);
    }

    // Hash dihitung sebelum tahu email sudah ada atau belum, dan respons kedua
    // kasus identik, jadi form daftar tidak membocorkan email terdaftar.
    $hash = hash_password($password);
    try {
        // Role dan status ditentukan server, bukan dari form.
        q(
            "INSERT INTO users (name, email, phone, password_hash, role, status) VALUES (?, ?, ?, ?, 'member', 'active')",
            [$name, $email, $phone, $hash]
        );
        $userId = (int) db()->lastInsertId();
        audit('auth.registered', 'user', $userId, [], $userId);
        send_verification($userId, $email);
    } catch (PDOException $error) {
        if (!is_duplicate_key($error)) {
            throw $error;
        }
        send_mail($email, 'Pendaftaran SiPustaka', ['Ada yang mencoba mendaftar dengan email ini, padahal akunnya sudah ada.', 'Jika itu kamu, silakan masuk atau gunakan fitur lupa password.']);
    }
    flash('success', 'Pendaftaran diterima. Cek email untuk langkah berikutnya, lalu masuk.');
    redirect('/masuk');
}

function logout_submit(): void
{
    audit('auth.logout');
    session_restart_fresh();
    flash('info', 'Kamu sudah keluar.');
    redirect('/masuk');
}

function reauth_form(): void
{
    render('reauth', ['title' => 'Konfirmasi password', 'next' => safe_next(query_param('next', 200), '/admin/pengguna'), 'error' => null]);
}

function reauth_submit(): void
{
    $user = current_user();
    $next = safe_next(input('next'), '/admin/pengguna');
    $bucket = 'reauth:user:' . $user['id'];

    if (!rl_attempt($bucket, REAUTH_MAX_ATTEMPTS, LOGIN_WINDOW_SECONDS)) {
        audit('auth.reauth_blocked', 'user', $user['id']);
        session_restart_fresh();
        flash('danger', 'Terlalu banyak percobaan konfirmasi password. Silakan masuk lagi nanti.');
        redirect('/masuk');
    }
    $hash = (string) q_val('SELECT password_hash FROM users WHERE id = ?', [$user['id']]);
    if (!password_verify(input_raw('password'), $hash)) {
        audit('auth.reauth_failed', 'user', $user['id']);
        render('reauth', ['title' => 'Konfirmasi password', 'next' => $next, 'error' => 'Password salah.'], 422);
    }
    rl_clear($bucket);
    session_regenerate_id(true);
    $_SESSION['reauth_at'] = time();
    audit('auth.reauth_success', 'user', $user['id']);
    redirect($next);
}
