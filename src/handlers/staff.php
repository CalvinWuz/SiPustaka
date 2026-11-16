<?php
declare(strict_types=1);

/* ------------------------- Dashboard statistik -------------------------- */

function staff_dashboard(): void
{
    $stats = q_one(
        "SELECT
            (SELECT COUNT(*) FROM books) AS books,
            (SELECT COUNT(*) FROM book_copies WHERE status = 'available') AS available,
            (SELECT COUNT(*) FROM users WHERE role = 'member') AS members,
            (SELECT COUNT(*) FROM loans WHERE status = 'pending') AS pending,
            (SELECT COUNT(*) FROM loans WHERE status = 'approved') AS approved,
            (SELECT COUNT(*) FROM loans WHERE status = 'borrowed') AS borrowed,
            (SELECT COUNT(*) FROM loans WHERE status = 'borrowed' AND due_date < ?) AS overdue,
            (SELECT COUNT(*) FROM reservations WHERE status = 'active') AS reservations,
            (SELECT COALESCE(SUM(amount), 0) FROM fines WHERE status = 'unpaid') AS unpaid",
        [today()]
    );
    $popular = q_all(
        "SELECT b.id, b.title, b.author, COUNT(l.id) AS borrow_count
         FROM books b JOIN loans l ON l.book_id = b.id AND l.status IN ('borrowed', 'returned', 'lost')
         GROUP BY b.id, b.title, b.author ORDER BY borrow_count DESC, b.title LIMIT 5"
    );
    $overdue = q_all(
        "SELECT l.id, l.due_date, u.id AS member_id, u.name AS member_name, b.title, bc.code
         FROM loans l JOIN users u ON u.id = l.member_id JOIN books b ON b.id = l.book_id JOIN book_copies bc ON bc.id = l.copy_id
         WHERE l.status = 'borrowed' AND l.due_date < ? ORDER BY l.due_date LIMIT 10",
        [today()]
    );
    render('staff/dashboard', ['title' => 'Dashboard', 'stats' => $stats, 'popular' => $popular, 'overdue' => $overdue, 'rules' => settings()]);
}

/* ------------------------------- Kategori -------------------------------- */

function category_index(array $errors = [], int $status = 200): void
{
    $categories = q_all('SELECT c.id, c.name, (SELECT COUNT(*) FROM books b WHERE b.category_id = c.id) AS book_count FROM categories c ORDER BY c.name');
    render('staff/categories', ['title' => 'Kategori', 'categories' => $categories, 'errors' => $errors, 'old' => ['name' => input('name')]], $status);
}

function category_store(): void
{
    $errors = [];
    $name = v_text($errors, 'name', 'Nama kategori', 2, 60);
    if ($errors !== []) {
        category_index($errors, 422);
    }
    try {
        q('INSERT INTO categories (name) VALUES (?)', [$name]);
    } catch (PDOException $error) {
        if (is_duplicate_key($error)) {
            category_index(['name' => 'Kategori dengan nama ini sudah ada.'], 422);
        }
        throw $error;
    }
    audit('category.created', 'category', (int) db()->lastInsertId(), ['name' => $name]);
    flash('success', 'Kategori ditambahkan.');
    redirect('/petugas/kategori');
}

function category_delete(int $id): void
{
    $category = q_one('SELECT id, name FROM categories WHERE id = ?', [$id]);
    if ($category === null) {
        throw new HttpException('', 404);
    }
    if ((int) q_val('SELECT COUNT(*) FROM books WHERE category_id = ?', [$id]) > 0) {
        flash('danger', 'Kategori masih dipakai oleh buku sehingga tidak bisa dihapus.');
        redirect('/petugas/kategori');
    }
    q('DELETE FROM categories WHERE id = ?', [$id]);
    audit('category.deleted', 'category', $id, ['name' => $category['name']]);
    flash('success', 'Kategori dihapus.');
    redirect('/petugas/kategori');
}

/* --------------------------------- Buku ---------------------------------- */

const BOOK_FIELDS = ['title', 'author', 'isbn', 'publisher', 'published_year', 'category_id', 'description'];

/** Validasi form buku. Hanya field di BOOK_FIELDS yang dibaca (whitelist). */
function book_form_input(): array
{
    $errors = [];
    $data = [
        'title' => v_text($errors, 'title', 'Judul', 1, 200),
        'author' => v_text($errors, 'author', 'Pengarang', 1, 150),
        'isbn' => v_isbn($errors),
        'publisher' => v_text($errors, 'publisher', 'Penerbit', 1, 150, false),
        'published_year' => v_int($errors, 'published_year', 'Tahun terbit', 1000, (int) date('Y') + 1, false),
        'category_id' => v_int($errors, 'category_id', 'Kategori', 1, 999999999, false),
        'description' => v_text($errors, 'description', 'Deskripsi', 1, 2000, false, true),
    ];
    if ($data['category_id'] !== null && q_one('SELECT id FROM categories WHERE id = ?', [$data['category_id']]) === null) {
        $errors['category_id'] = 'Kategori tidak ditemukan.';
    }
    $old = [];
    foreach (BOOK_FIELDS as $field) {
        $old[$field] = input($field);
    }
    return [$data, $errors, $old];
}

function render_book_form(?array $book, array $old, array $errors, int $status = 200): never
{
    render('staff/book_form', [
        'title' => $book === null ? 'Tambah buku' : 'Ubah buku',
        'book' => $book,
        'old' => $old,
        'errors' => $errors,
        'categories' => q_all('SELECT id, name FROM categories ORDER BY name'),
    ], $status);
}

function staff_book_index(): void
{
    $term = query_param('q');
    $books = q_all(
        "SELECT b.id, b.title, b.author, b.isbn,
                (SELECT COUNT(*) FROM book_copies bc WHERE bc.book_id = b.id AND bc.status = 'available') AS available,
                (SELECT COUNT(*) FROM book_copies bc WHERE bc.book_id = b.id) AS copies
         FROM books b
         WHERE (? = '' OR b.title LIKE ? OR b.author LIKE ? OR b.isbn = ?)
         ORDER BY b.title LIMIT 200",
        [$term, like_pattern($term), like_pattern($term), $term]
    );
    render('staff/books', ['title' => 'Kelola buku', 'books' => $books, 'term' => $term]);
}

function staff_book_create(): void
{
    render_book_form(null, [], []);
}

function staff_book_store(): void
{
    [$data, $errors, $old] = book_form_input();
    if ($errors !== []) {
        render_book_form(null, $old, $errors, 422);
    }
    try {
        q(
            'INSERT INTO books (title, author, isbn, publisher, published_year, category_id, description) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$data['title'], $data['author'], $data['isbn'], $data['publisher'], $data['published_year'], $data['category_id'], $data['description']]
        );
    } catch (PDOException $error) {
        if (is_duplicate_key($error)) {
            render_book_form(null, $old, ['isbn' => 'Buku dengan ISBN ini sudah ada.'], 422);
        }
        throw $error;
    }
    $bookId = (int) db()->lastInsertId();
    audit('book.created', 'book', $bookId, ['title' => $data['title']]);
    flash('success', 'Buku ditambahkan. Tambahkan eksemplar agar bisa dipinjam.');
    redirect('/petugas/buku/' . $bookId);
}

function find_book(int $id): array
{
    $book = q_one('SELECT * FROM books WHERE id = ?', [$id]);
    if ($book === null) {
        throw new HttpException('', 404);
    }
    return $book;
}

function staff_book_show(int $id): void
{
    $book = find_book($id);
    $copies = q_all(
        "SELECT bc.id, bc.code, bc.status, bc.book_condition, l.id AS loan_id, l.status AS loan_status, l.due_date,
                u.id AS member_id, u.name AS member_name
         FROM book_copies bc
         LEFT JOIN loans l ON l.copy_id = bc.id AND l.status IN ('approved', 'borrowed')
         LEFT JOIN users u ON u.id = l.member_id
         WHERE bc.book_id = ? ORDER BY bc.code",
        [$id]
    );
    $category = $book['category_id'] === null ? null : q_val('SELECT name FROM categories WHERE id = ?', [$book['category_id']]);
    $queue = (int) q_val("SELECT COUNT(*) FROM reservations WHERE book_id = ? AND status = 'active'", [$id]);
    render('staff/book_show', ['title' => $book['title'], 'book' => $book, 'category' => $category, 'copies' => $copies, 'queue' => $queue]);
}

function staff_book_edit(int $id): void
{
    $book = find_book($id);
    render_book_form($book, $book, []);
}

function staff_book_update(int $id): void
{
    $book = find_book($id);
    [$data, $errors, $old] = book_form_input();
    if ($errors !== []) {
        render_book_form($book, $old, $errors, 422);
    }

    $changes = [];
    foreach ($data as $field => $value) {
        if ((string) $book[$field] !== (string) $value) {
            $changes[$field] = [mb_substr((string) $book[$field], 0, 80), mb_substr((string) $value, 0, 80)];
        }
    }
    try {
        q(
            'UPDATE books SET title = ?, author = ?, isbn = ?, publisher = ?, published_year = ?, category_id = ?, description = ? WHERE id = ?',
            [$data['title'], $data['author'], $data['isbn'], $data['publisher'], $data['published_year'], $data['category_id'], $data['description'], $id]
        );
    } catch (PDOException $error) {
        if (is_duplicate_key($error)) {
            render_book_form($book, $old, ['isbn' => 'Buku lain sudah memakai ISBN ini.'], 422);
        }
        throw $error;
    }
    audit('book.updated', 'book', $id, ['changes' => $changes]);
    flash('success', 'Data buku diperbarui.');
    redirect('/petugas/buku/' . $id);
}

function cover_upload(int $id): void
{
    $book = find_book($id);
    try {
        $name = cover_store_upload($_FILES['cover'] ?? null);
    } catch (UserError $error) {
        audit('book.cover_rejected', 'book', $id, ['reason' => $error->getMessage()]);
        flash('danger', $error->getMessage());
        redirect('/petugas/buku/' . $id);
    }
    q('UPDATE books SET cover = ? WHERE id = ?', [$name, $id]);
    cover_remove_file($book['cover']);
    audit('book.cover_updated', 'book', $id);
    flash('success', 'Cover diperbarui.');
    redirect('/petugas/buku/' . $id);
}

function cover_delete(int $id): void
{
    $book = find_book($id);
    q('UPDATE books SET cover = NULL WHERE id = ?', [$id]);
    cover_remove_file($book['cover']);
    audit('book.cover_removed', 'book', $id);
    flash('success', 'Cover dihapus.');
    redirect('/petugas/buku/' . $id);
}

function copy_store(int $bookId): void
{
    find_book($bookId);
    $errors = [];
    $count = v_int($errors, 'count', 'Jumlah eksemplar', 1, 20);
    if ($errors !== []) {
        flash('danger', $errors['count']);
        redirect('/petugas/buku/' . $bookId);
    }
    try {
        $codes = copies_add($bookId, $count, current_user()['id']);
        flash('success', 'Eksemplar ditambahkan: ' . implode(', ', $codes) . '.');
    } catch (UserError $error) {
        flash('danger', $error->getMessage());
    }
    redirect('/petugas/buku/' . $bookId);
}

function copy_update_submit(int $copyId): void
{
    $bookId = (int) q_val('SELECT book_id FROM book_copies WHERE id = ?', [$copyId]);
    if ($bookId === 0) {
        throw new HttpException('', 404);
    }
    $errors = [];
    $status = v_enum($errors, 'status', 'Status', ['available', 'withdrawn', 'lost']);
    $condition = v_enum($errors, 'condition', 'Kondisi', array_keys(COPY_CONDITION_LABELS));
    if ($errors !== []) {
        flash('danger', 'Status atau kondisi eksemplar tidak valid.');
        redirect('/petugas/buku/' . $bookId);
    }
    try {
        copy_update($copyId, $status, $condition, current_user()['id']);
        flash('success', 'Data eksemplar diperbarui.');
    } catch (UserError $error) {
        flash('danger', $error->getMessage());
    }
    redirect('/petugas/buku/' . $bookId);
}

/* ---------------------- Anggota (hanya lihat riwayat) --------------------- */

function member_index(): void
{
    $term = query_param('q');
    $members = q_all(
        "SELECT u.id, u.name, u.email, u.status, u.created_at,
                (SELECT COUNT(*) FROM loans l WHERE l.member_id = u.id AND l.status IN ('pending', 'approved', 'borrowed')) AS open_loans,
                (SELECT COALESCE(SUM(f.amount), 0) FROM fines f WHERE f.member_id = u.id AND f.status = 'unpaid') AS unpaid
         FROM users u
         WHERE u.role = 'member' AND (? = '' OR u.name LIKE ? OR u.email LIKE ?)
         ORDER BY u.name LIMIT 200",
        [$term, like_pattern($term), like_pattern($term)]
    );
    render('staff/members', ['title' => 'Anggota', 'members' => $members, 'term' => $term]);
}

function member_show(int $id): void
{
    $member = q_one("SELECT id, name, email, phone, status, created_at, last_login_at FROM users WHERE id = ? AND role = 'member'", [$id]);
    if ($member === null) {
        throw new HttpException('', 404);
    }
    render('staff/member_show', [
        'title' => $member['name'],
        'member' => $member,
        'loans' => staff_loans_query("l.member_id = ?", [$id], 100),
        'standing' => member_standing($id),
    ]);
}

/* ------------------------------- Pinjaman -------------------------------- */

/**
 * Filter daftar pinjaman. Kondisi SQL diambil dari konstanta ini; parameter
 * URL hanya dipakai sebagai kunci (whitelist), tidak pernah masuk ke SQL.
 */
const LOAN_FILTERS = [
    'menunggu' => ['Menunggu persetujuan', "l.status = 'pending'"],
    'siap' => ['Siap diambil', "l.status = 'approved'"],
    'dipinjam' => ['Dipinjam', "l.status = 'borrowed'"],
    'terlambat' => ['Terlambat', "l.status = 'borrowed' AND l.due_date < ?"],
    'selesai' => ['Selesai', "l.status IN ('returned', 'lost', 'rejected', 'cancelled')"],
    'semua' => ['Semua', '1 = 1'],
];

function staff_loans_query(string $condition, array $params, int $limit): array
{
    return q_all(
        "SELECT l.id, l.status, l.requested_at, l.pickup_deadline, l.borrowed_at, l.due_date, l.returned_at, l.reject_reason,
                l.reservation_id, u.id AS member_id, u.name AS member_name, b.id AS book_id, b.title, bc.code,
                f.id AS fine_id, f.amount AS fine_amount, f.status AS fine_status,
                (SELECT COUNT(*) FROM book_copies c WHERE c.book_id = l.book_id AND c.status = 'available') AS available
         FROM loans l
         JOIN users u ON u.id = l.member_id
         JOIN books b ON b.id = l.book_id
         LEFT JOIN book_copies bc ON bc.id = l.copy_id
         LEFT JOIN fines f ON f.loan_id = l.id
         WHERE {$condition} -- konstanta LOAN_FILTERS atau literal di kode, bukan input
         ORDER BY FIELD(l.status, 'borrowed', 'approved', 'pending') DESC, l.due_date, l.requested_at, l.id DESC
         LIMIT ?",
        [...$params, $limit]
    );
}

function loan_index(): void
{
    $filter = query_param('status', 20);
    if (!array_key_exists($filter, LOAN_FILTERS)) {
        $filter = 'menunggu';
    }
    $loans = staff_loans_query(LOAN_FILTERS[$filter][1], $filter === 'terlambat' ? [today()] : [], 300);
    render('staff/loans', ['title' => 'Peminjaman', 'loans' => $loans, 'filter' => $filter, 'rules' => settings()]);
}

/** Kembali ke halaman asal yang sudah divalidasi (bukan open redirect). */
function loan_back(): never
{
    redirect(safe_next(input('return_to'), '/petugas/pinjaman'));
}

/** Jalankan aksi petugas; pesan UserError ditampilkan sebagai flash. */
function staff_action(callable $action): never
{
    try {
        flash('success', $action());
    } catch (UserError $error) {
        flash('danger', $error->getMessage());
    }
    loan_back();
}

function loan_approve_submit(int $id): void
{
    staff_action(fn () => 'Pengajuan disetujui. Eksemplar ' . loan_approve(current_user()['id'], $id) . ' disiapkan untuk diambil.');
}

function loan_reject_submit(int $id): void
{
    $errors = [];
    $reason = v_text($errors, 'reason', 'Alasan penolakan', 3, 200);
    if ($errors !== []) {
        flash('danger', $errors['reason']);
        loan_back();
    }
    staff_action(function () use ($id, $reason): string {
        loan_reject(current_user()['id'], $id, $reason);
        return 'Pengajuan ditolak. Anggota dapat melihat alasannya di riwayat pinjaman.';
    });
}

function loan_pickup_submit(int $id): void
{
    staff_action(fn () => 'Pengambilan dicatat. Jatuh tempo ' . loan_pickup(current_user()['id'], $id) . '.');
}

function loan_cancel_submit(int $id): void
{
    staff_action(function () use ($id): string {
        loan_cancel_by_staff(current_user()['id'], $id);
        return 'Pengajuan dibatalkan dan eksemplar dilepas.';
    });
}

function loan_return_submit(int $id): void
{
    staff_action(function () use ($id): string {
        $fine = loan_close(current_user()['id'], $id, false);
        return 'Pengembalian dicatat.' . ($fine > 0 ? ' Denda keterlambatan: ' . rupiah($fine) . '.' : '');
    });
}

function loan_lost_submit(int $id): void
{
    staff_action(fn () => 'Pinjaman ditandai hilang. Total denda: ' . rupiah(loan_close(current_user()['id'], $id, true)) . '.');
}

/* --------------------------- Denda & reservasi --------------------------- */

function fine_index(): void
{
    $status = query_param('status', 10) === 'lunas' ? 'paid' : 'unpaid';
    $fines = q_all(
        'SELECT f.id, f.amount, f.late_days, f.lost_fee, f.status, f.created_at, f.paid_at,
                u.id AS member_id, u.name AS member_name, b.title, l.id AS loan_id
         FROM fines f JOIN users u ON u.id = f.member_id JOIN loans l ON l.id = f.loan_id JOIN books b ON b.id = l.book_id
         WHERE f.status = ? ORDER BY f.created_at DESC LIMIT 300',
        [$status]
    );
    render('staff/fines', ['title' => 'Denda', 'fines' => $fines, 'status' => $status]);
}

function fine_paid_submit(int $id): void
{
    try {
        fine_mark_paid(current_user()['id'], $id);
        flash('success', 'Denda ditandai lunas.');
    } catch (UserError $error) {
        flash('danger', $error->getMessage());
    }
    redirect(safe_next(input('return_to'), '/petugas/denda'));
}

function reservation_index(): void
{
    $reservations = q_all(
        "SELECT r.id, r.created_at, u.id AS member_id, u.name AS member_name, b.id AS book_id, b.title,
                (SELECT COUNT(*) FROM reservations r2 WHERE r2.book_id = r.book_id AND r2.status = 'active'
                   AND (r2.created_at < r.created_at OR (r2.created_at = r.created_at AND r2.id <= r.id))) AS position
         FROM reservations r JOIN users u ON u.id = r.member_id JOIN books b ON b.id = r.book_id
         WHERE r.status = 'active' ORDER BY b.title, r.created_at, r.id LIMIT 300"
    );
    render('staff/reservations', ['title' => 'Antrean reservasi', 'reservations' => $reservations]);
}
