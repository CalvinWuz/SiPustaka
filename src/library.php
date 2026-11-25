<?php
declare(strict_types=1);

/*
 * Aturan bisnis SiPustaka (lihat docs/SECURITY.md bagian "Aturan bisnis").
 *
 * Alur: anggota mengajukan (pending) → pustakawan menyetujui dan sistem
 * menyiapkan satu eksemplar (approved, eksemplar on_hold) → anggota mengambil
 * (borrowed) → pustakawan mencatat pengembalian (returned) atau hilang (lost).
 * Pengajuan bisa ditolak (rejected) atau dibatalkan (cancelled).
 *
 * Semua perubahan status berjalan di dalam transaksi dengan row lock dan
 * update bersyarat. Urutan kunci: anggota → pinjaman → eksemplar.
 * Nilai denda, kuota, dan jumlah perpanjangan SELALU dihitung dari database
 * dan settings, tidak pernah dari input browser.
 */

const SETTINGS_SCHEMA = [
    'pickup_days' => ['Batas waktu pengambilan setelah disetujui (hari)', 1, 14],
    'fine_per_day' => ['Denda per hari per buku (Rp)', 0, 100000],
    'lost_book_fee' => ['Biaya buku hilang (Rp)', 0, 10000000],
    'audit_retention_days' => ['Retensi audit log (hari)', 90, 3650],
];

const COPY_STATUS_LABELS = [
    'available' => 'Tersedia',
    'on_hold' => 'Disiapkan',
    'borrowed' => 'Dipinjam',
    'lost' => 'Hilang',
    'withdrawn' => 'Ditarik',
];

const COPY_CONDITION_LABELS = ['good' => 'Baik', 'damaged' => 'Rusak'];

const LOAN_STATUS_LABELS = [
    'pending' => 'Menunggu persetujuan',
    'approved' => 'Siap diambil',
    'rejected' => 'Ditolak',
    'cancelled' => 'Dibatalkan',
    'borrowed' => 'Dipinjam',
    'returned' => 'Dikembalikan',
    'lost' => 'Hilang',
];

const RESERVATION_STATUS_LABELS = ['active' => 'Dalam antrean', 'fulfilled' => 'Terpenuhi', 'cancelled' => 'Dibatalkan'];

const LOAN_REQUESTS_PER_HOUR = 20;
const RESERVATIONS_PER_HOUR = 10;

function settings(): array
{
    $values = [];
    foreach (q_all('SELECT name, value FROM settings') as $row) {
        $values[$row['name']] = (int) $row['value'];
    }
    foreach (SETTINGS_SCHEMA as $name => [$label, $min, $max]) {
        $values[$name] = max($min, min($max, $values[$name] ?? $min));
    }
    return $values;
}

/** Kebijakan umum + batas paket anggota saat ini. Semua dari database. */
function rules_for(int $memberId): array
{
    return array_merge(settings(), plan_for($memberId));
}

function add_days(string $date, int $days): string
{
    return (new DateTimeImmutable($date))->modify("+{$days} days")->format('Y-m-d');
}

function days_late(string $dueDate, string $onDate): int
{
    $due = new DateTimeImmutable($dueDate);
    $on = new DateTimeImmutable($onDate);
    return $on > $due ? (int) $due->diff($on)->days : 0;
}

function rupiah(int|string|null $amount): string
{
    return 'Rp' . number_format((int) $amount, 0, ',', '.');
}

/* ------------------------------ Helper aturan ----------------------------- */

/** Kunci baris anggota. Hanya akun anggota yang aktif yang boleh bertransaksi. */
function lock_member(int $memberId): array
{
    $member = q_one('SELECT id, role, status, email_verified_at FROM users WHERE id = ? FOR UPDATE', [$memberId]);
    if ($member === null || $member['role'] !== 'member') {
        throw new UserError('Akun anggota tidak ditemukan.');
    }
    if ($member['status'] !== 'active') {
        throw new UserError('Akun anggota sedang dinonaktifkan.');
    }
    if ($member['email_verified_at'] === null) {
        throw new UserError('Email belum diverifikasi.');
    }
    return $member;
}

/** Kondisi anggota saat ini, dihitung langsung dari database. */
function member_standing(int $memberId): array
{
    $row = q_one(
        "SELECT
            (SELECT COUNT(*) FROM loans WHERE member_id = ? AND status IN ('pending', 'approved', 'borrowed')) AS open_loans,
            (SELECT COUNT(*) FROM loans WHERE member_id = ? AND status = 'borrowed' AND due_date < ?) AS overdue,
            (SELECT COALESCE(SUM(amount), 0) FROM invoices WHERE member_id = ? AND kind = 'fine' AND status = 'unpaid') AS unpaid,
            (SELECT COUNT(*) FROM reservations WHERE member_id = ? AND status = 'active') AS reservations",
        [$memberId, $memberId, today(), $memberId, $memberId]
    );
    return array_map('intval', $row);
}

function assert_good_standing(array $standing): void
{
    if ($standing['overdue'] > 0) {
        throw new UserError('Masih ada pinjaman yang terlambat. Kembalikan dulu sebelum meminjam lagi.');
    }
    if ($standing['unpaid'] > 0) {
        throw new UserError('Masih ada denda ' . rupiah($standing['unpaid']) . ' yang belum dibayar.');
    }
}

/** Kuota: pengajuan + pinjaman aktif + reservasi aktif tidak boleh melewati batas. */
function assert_quota(array $standing, array $rules): void
{
    if ($standing['open_loans'] + $standing['reservations'] >= $rules['max_active_loans']) {
        throw new UserError("Batas {$rules['max_active_loans']} buku (pengajuan, pinjaman, dan reservasi) sudah tercapai.");
    }
}

function has_open_loan(int $memberId, int $bookId): bool
{
    return (int) q_val("SELECT COUNT(*) FROM loans WHERE member_id = ? AND book_id = ? AND status IN ('pending', 'approved', 'borrowed')", [$memberId, $bookId]) > 0;
}

function available_copies(int $bookId): int
{
    return (int) q_val("SELECT COUNT(*) FROM book_copies WHERE book_id = ? AND status = 'available'", [$bookId]);
}

/**
 * Eksemplar yang baru bebas (dikembalikan, dibatalkan, ditemukan, atau baru
 * ditambahkan) diberikan ke antrean reservasi tertua yang masih valid.
 * Jika tidak ada antrean, eksemplar menjadi tersedia. Wajib dipanggil di dalam
 * transaksi setelah eksemplar dikunci.
 */
function release_copy(int $copyId, ?int $actorId): void
{
    $bookId = (int) q_val('SELECT book_id FROM book_copies WHERE id = ?', [$copyId]);
    $rules = settings();
    while (true) {
        // Hanya baris reservasi yang dikunci (bukan baris users) agar tidak
        // bertabrakan dengan urutan kunci anggota → pinjaman → eksemplar.
        $reservation = q_one(
            "SELECT id, member_id, created_at FROM reservations
             WHERE book_id = ? AND status = 'active'
             ORDER BY created_at, id LIMIT 1 FOR UPDATE",
            [$bookId]
        );
        if ($reservation === null) {
            q("UPDATE book_copies SET status = 'available' WHERE id = ?", [$copyId]);
            return;
        }
        $memberId = (int) $reservation['member_id'];
        $memberStatus = q_val('SELECT status FROM users WHERE id = ?', [$memberId]);
        if ($memberStatus !== 'active' || has_open_loan($memberId, $bookId)) {
            q("UPDATE reservations SET status = 'cancelled', closed_at = ? WHERE id = ?", [now(), (int) $reservation['id']]);
            audit('reservation.skipped', 'reservation', (int) $reservation['id'], [], $actorId);
            continue;
        }
        q(
            "INSERT INTO loans (member_id, book_id, copy_id, reservation_id, status, requested_at, decided_by, decided_at, pickup_deadline)
             VALUES (?, ?, ?, ?, 'approved', ?, ?, ?, ?)",
            [$memberId, $bookId, $copyId, (int) $reservation['id'], $reservation['created_at'], $actorId, now(), add_days(today(), $rules['pickup_days'])]
        );
        $loanId = (int) db()->lastInsertId();
        q("UPDATE reservations SET status = 'fulfilled', closed_at = ? WHERE id = ?", [now(), (int) $reservation['id']]);
        q("UPDATE book_copies SET status = 'on_hold' WHERE id = ?", [$copyId]);
        audit('reservation.fulfilled', 'loan', $loanId, ['reservation_id' => (int) $reservation['id']], $actorId);
        return;
    }
}

/* -------------------------------- Anggota --------------------------------- */

/** Anggota mengajukan peminjaman satu judul. Eksemplar dipilih saat disetujui. */
function loan_request(int $memberId, int $bookId): int
{
    $rules = rules_for($memberId);
    try {
        return db_transaction(function () use ($memberId, $bookId, $rules): int {
            lock_member($memberId);
            if (q_one('SELECT id FROM books WHERE id = ?', [$bookId]) === null) {
                throw new HttpException('', 404);
            }
            $standing = member_standing($memberId);
            assert_good_standing($standing);
            assert_quota($standing, $rules);
            if (has_open_loan($memberId, $bookId)) {
                throw new UserError('Kamu sudah punya pengajuan atau pinjaman aktif untuk buku ini.');
            }
            if ((int) q_val("SELECT COUNT(*) FROM reservations WHERE member_id = ? AND book_id = ? AND status = 'active'", [$memberId, $bookId]) > 0) {
                throw new UserError('Kamu sudah mereservasi buku ini. Eksemplar akan disiapkan otomatis saat tersedia.');
            }
            if (available_copies($bookId) === 0) {
                throw new UserError('Tidak ada eksemplar yang tersedia. Gunakan reservasi untuk masuk antrean.');
            }
            q("INSERT INTO loans (member_id, book_id, status, requested_at) VALUES (?, ?, 'pending', ?)", [$memberId, $bookId, now()]);
            $loanId = (int) db()->lastInsertId();
            audit('loan.requested', 'loan', $loanId, ['book_id' => $bookId]);
            return $loanId;
        });
    } catch (PDOException $error) {
        if (is_duplicate_key($error)) { // uq_loans_open: request ganda yang lolos bersamaan
            throw new UserError('Kamu sudah punya pengajuan atau pinjaman aktif untuk buku ini.');
        }
        throw $error;
    }
}

/** Anggota membatalkan pengajuan miliknya yang belum diambil. */
function loan_cancel_by_member(int $memberId, int $loanId): void
{
    db_transaction(function () use ($memberId, $loanId): void {
        q('SELECT id FROM users WHERE id = ? FOR UPDATE', [$memberId]); // urutan kunci: anggota dulu
        $loan = q_one('SELECT id, status, copy_id FROM loans WHERE id = ? AND member_id = ? FOR UPDATE', [$loanId, $memberId]);
        if ($loan === null) {
            throw new HttpException('', 404);
        }
        if (!in_array($loan['status'], ['pending', 'approved'], true)) {
            throw new UserError('Hanya pengajuan yang belum diambil yang bisa dibatalkan.');
        }
        q("UPDATE loans SET status = 'cancelled', closed_by = ? WHERE id = ?", [$memberId, $loanId]);
        if ($loan['status'] === 'approved') {
            q('SELECT id FROM book_copies WHERE id = ? FOR UPDATE', [(int) $loan['copy_id']]);
            release_copy((int) $loan['copy_id'], $memberId);
        }
        audit('loan.cancelled', 'loan', $loanId, ['from' => $loan['status']]);
    });
}

/** Perpanjangan oleh anggota pemilik pinjaman. */
function loan_renew(int $memberId, int $loanId): string
{
    $rules = rules_for($memberId);
    return db_transaction(function () use ($memberId, $loanId, $rules): string {
        $loan = q_one('SELECT id, book_id, status, due_date, renew_count FROM loans WHERE id = ? AND member_id = ? FOR UPDATE', [$loanId, $memberId]);
        if ($loan === null) {
            throw new HttpException('', 404);
        }
        if ($loan['status'] !== 'borrowed') {
            throw new UserError('Hanya buku yang sedang dipinjam yang bisa diperpanjang.');
        }
        if ($loan['due_date'] < today()) {
            throw new UserError('Pinjaman yang sudah terlambat tidak bisa diperpanjang. Silakan kembalikan ke perpustakaan.');
        }
        if ((int) $loan['renew_count'] >= $rules['max_renewals']) {
            throw new UserError('Batas perpanjangan untuk pinjaman ini sudah tercapai.');
        }
        $waiting = (int) q_val("SELECT COUNT(*) FROM reservations WHERE book_id = ? AND status = 'active' AND member_id <> ?", [(int) $loan['book_id'], $memberId]);
        if ($waiting > 0) {
            throw new UserError('Buku ini sedang direservasi anggota lain, jadi tidak bisa diperpanjang.');
        }
        $newDue = add_days($loan['due_date'], $rules['loan_period_days']);
        q('UPDATE loans SET due_date = ?, renew_count = renew_count + 1 WHERE id = ?', [$newDue, $loanId]);
        audit('loan.renewed', 'loan', $loanId, ['old_due' => $loan['due_date'], 'new_due' => $newDue]);
        return $newDue;
    });
}

/** Reservasi hanya untuk buku yang semua eksemplarnya sedang tidak tersedia. */
function reservation_create(int $memberId, int $bookId): int
{
    $rules = rules_for($memberId);
    try {
        return db_transaction(function () use ($memberId, $bookId, $rules): int {
            lock_member($memberId);
            if (q_one('SELECT id FROM books WHERE id = ?', [$bookId]) === null) {
                throw new HttpException('', 404);
            }
            $inCirculation = (int) q_val("SELECT COUNT(*) FROM book_copies WHERE book_id = ? AND status IN ('available', 'on_hold', 'borrowed')", [$bookId]);
            if ($inCirculation === 0) {
                throw new UserError('Buku ini belum memiliki eksemplar yang bisa dipinjam.');
            }
            if (available_copies($bookId) > 0) {
                throw new UserError('Masih ada eksemplar tersedia. Ajukan peminjaman saja.');
            }
            $standing = member_standing($memberId);
            assert_good_standing($standing);
            assert_quota($standing, $rules);
            if ($standing['reservations'] >= $rules['max_reservations']) {
                throw new UserError("Batas {$rules['max_reservations']} reservasi aktif sudah tercapai.");
            }
            if (has_open_loan($memberId, $bookId)) {
                throw new UserError('Kamu sudah punya pengajuan atau pinjaman untuk buku ini.');
            }
            q("INSERT INTO reservations (member_id, book_id, status, created_at) VALUES (?, ?, 'active', ?)", [$memberId, $bookId, now()]);
            $id = (int) db()->lastInsertId();
            audit('reservation.created', 'reservation', $id, ['book_id' => $bookId]);
            return $id;
        });
    } catch (PDOException $error) {
        if (is_duplicate_key($error)) { // uq_reservations_active
            throw new UserError('Kamu sudah mereservasi buku ini.');
        }
        throw $error;
    }
}

function reservation_cancel(int $memberId, int $reservationId): void
{
    db_transaction(function () use ($memberId, $reservationId): void {
        $reservation = q_one('SELECT id, status FROM reservations WHERE id = ? AND member_id = ? FOR UPDATE', [$reservationId, $memberId]);
        if ($reservation === null) {
            throw new HttpException('', 404);
        }
        if ($reservation['status'] !== 'active') {
            throw new UserError('Reservasi ini sudah tidak aktif.');
        }
        q("UPDATE reservations SET status = 'cancelled', closed_at = ? WHERE id = ?", [now(), $reservationId]);
        audit('reservation.cancelled', 'reservation', $reservationId);
    });
}

/* ------------------------------- Pustakawan -------------------------------- */

/** Muat pinjaman lalu kunci anggota → pinjaman (urutan kunci konsisten). */
function lock_loan_for_staff(int $loanId): array
{
    $memberId = (int) q_val('SELECT member_id FROM loans WHERE id = ?', [$loanId]);
    if ($memberId === 0) {
        throw new HttpException('', 404);
    }
    q('SELECT id FROM users WHERE id = ? FOR UPDATE', [$memberId]);
    return q_one('SELECT * FROM loans WHERE id = ? FOR UPDATE', [$loanId]);
}

function loan_approve(int $staffId, int $loanId): string
{
    $rules = settings();
    try {
        return db_transaction(function () use ($staffId, $loanId, $rules): string {
            $loan = lock_loan_for_staff($loanId);
            if ($loan['status'] !== 'pending') {
                throw new UserError('Pengajuan ini sudah diproses sebelumnya.');
            }
            $member = q_one('SELECT status FROM users WHERE id = ?', [(int) $loan['member_id']]);
            if ($member['status'] !== 'active') {
                throw new UserError('Akun anggota sedang dinonaktifkan. Tolak pengajuan ini.');
            }
            assert_good_standing(member_standing((int) $loan['member_id']));

            $copy = q_one(
                "SELECT id, code FROM book_copies WHERE book_id = ? AND status = 'available' ORDER BY id LIMIT 1 FOR UPDATE",
                [(int) $loan['book_id']]
            );
            if ($copy === null) {
                throw new UserError('Tidak ada eksemplar tersedia untuk pengajuan ini saat ini.');
            }
            $held = q("UPDATE book_copies SET status = 'on_hold' WHERE id = ? AND status = 'available'", [(int) $copy['id']]);
            if ($held->rowCount() !== 1) {
                throw new UserError('Eksemplar baru saja dipakai transaksi lain. Coba lagi.');
            }
            q(
                "UPDATE loans SET status = 'approved', copy_id = ?, decided_by = ?, decided_at = ?, pickup_deadline = ? WHERE id = ? AND status = 'pending'",
                [(int) $copy['id'], $staffId, now(), add_days(today(), $rules['pickup_days']), $loanId]
            );
            audit('loan.approved', 'loan', $loanId, ['copy' => $copy['code']]);
            return $copy['code'];
        });
    } catch (PDOException $error) {
        if (is_duplicate_key($error)) { // uq_loans_held_copy
            throw new UserError('Eksemplar baru saja dipakai transaksi lain. Coba lagi.');
        }
        throw $error;
    }
}

function loan_reject(int $staffId, int $loanId, string $reason): void
{
    db_transaction(function () use ($staffId, $loanId, $reason): void {
        $loan = lock_loan_for_staff($loanId);
        if ($loan['status'] !== 'pending') {
            throw new UserError('Pengajuan ini sudah diproses sebelumnya.');
        }
        q("UPDATE loans SET status = 'rejected', decided_by = ?, decided_at = ?, reject_reason = ? WHERE id = ?", [$staffId, now(), $reason, $loanId]);
        audit('loan.rejected', 'loan', $loanId);
    });
}

/** Pengambilan buku: approved → borrowed. Syarat anggota dicek ulang. */
function loan_pickup(int $staffId, int $loanId): string
{
    return db_transaction(function () use ($staffId, $loanId): string {
        $loan = lock_loan_for_staff($loanId);
        if ($loan['status'] !== 'approved') {
            throw new UserError('Hanya pengajuan yang sudah disetujui yang bisa diambil.');
        }
        $member = q_one('SELECT status FROM users WHERE id = ?', [(int) $loan['member_id']]);
        if ($member['status'] !== 'active') {
            throw new UserError('Akun anggota sedang dinonaktifkan.');
        }
        assert_good_standing(member_standing((int) $loan['member_id']));
        $copy = q_one('SELECT id, status FROM book_copies WHERE id = ? FOR UPDATE', [(int) $loan['copy_id']]);
        if ($copy['status'] !== 'on_hold') {
            throw new UserError('Status eksemplar tidak sesuai. Periksa data eksemplar.');
        }
        $rules = rules_for((int) $loan['member_id']); // durasi & diskon mengikuti paket saat diambil
        $due = add_days(today(), $rules['loan_period_days']);
        q("UPDATE loans SET status = 'borrowed', borrowed_at = ?, issued_by = ?, due_date = ?, fine_discount = ? WHERE id = ? AND status = 'approved'", [now(), $staffId, $due, $rules['fine_discount'], $loanId]);
        q("UPDATE book_copies SET status = 'borrowed' WHERE id = ?", [(int) $copy['id']]);
        audit('loan.picked_up', 'loan', $loanId, ['due_date' => $due]);
        return $due;
    });
}

/** Pustakawan membatalkan pengajuan yang disetujui tapi tidak diambil. */
function loan_cancel_by_staff(int $staffId, int $loanId): void
{
    db_transaction(function () use ($staffId, $loanId): void {
        $loan = lock_loan_for_staff($loanId);
        if ($loan['status'] !== 'approved') {
            throw new UserError('Hanya pengajuan berstatus siap diambil yang bisa dibatalkan petugas.');
        }
        q("UPDATE loans SET status = 'cancelled', closed_by = ? WHERE id = ?", [$staffId, $loanId]);
        q('SELECT id FROM book_copies WHERE id = ? FOR UPDATE', [(int) $loan['copy_id']]);
        release_copy((int) $loan['copy_id'], $staffId);
        audit('loan.cancelled_by_staff', 'loan', $loanId);
    });
}

/**
 * Pengembalian ($lost = false) atau buku hilang. Denda dihitung di sini dari
 * due_date di database dan tarif di settings; input browser tidak dipakai.
 */
function loan_close(int $staffId, int $loanId, bool $lost): int
{
    $rules = settings();
    return db_transaction(function () use ($staffId, $loanId, $lost, $rules): int {
        $loan = lock_loan_for_staff($loanId);
        if ($loan['status'] !== 'borrowed') {
            throw new UserError('Pinjaman ini tidak sedang dipinjam atau sudah ditutup.');
        }
        q('SELECT id FROM book_copies WHERE id = ? FOR UPDATE', [(int) $loan['copy_id']]);

        $late = days_late($loan['due_date'], today());
        $lostFee = $lost ? $rules['lost_book_fee'] : 0;
        $amount = intdiv($late * $rules['fine_per_day'] * (100 - (int) $loan['fine_discount']), 100) + $lostFee;
        q(
            "UPDATE loans SET status = ?, returned_at = ?, closed_by = ? WHERE id = ? AND status = 'borrowed'",
            [$lost ? 'lost' : 'returned', now(), $staffId, $loanId]
        );
        if ($amount > 0) {
            q(
                "INSERT INTO invoices (kind, loan_id, member_id, amount, late_days, lost_fee, status, created_at) VALUES ('fine', ?, ?, ?, ?, ?, 'unpaid', ?)",
                [$loanId, (int) $loan['member_id'], $amount, $late, $lostFee, now()]
            );
        }
        if ($lost) {
            q("UPDATE book_copies SET status = 'lost' WHERE id = ?", [(int) $loan['copy_id']]);
        } else {
            release_copy((int) $loan['copy_id'], $staffId);
        }
        audit($lost ? 'loan.lost' : 'loan.returned', 'loan', $loanId, ['days_late' => $late, 'fine' => $amount]);
        return $amount;
    });
}

/** Cron: batalkan pengajuan yang lewat batas ambil dan lepas eksemplarnya. */
function loans_expire_unclaimed(): int
{
    $count = 0;
    foreach (q_all("SELECT id FROM loans WHERE status = 'approved' AND pickup_deadline < ? ORDER BY id", [today()]) as $row) {
        $loanId = (int) $row['id'];
        $count += db_transaction(function () use ($loanId): int {
            $loan = lock_loan_for_staff($loanId);
            // Dicek ulang setelah dikunci: bisa saja baru diambil pustakawan.
            if ($loan['status'] !== 'approved' || $loan['pickup_deadline'] >= today()) {
                return 0;
            }
            q("UPDATE loans SET status = 'cancelled' WHERE id = ?", [$loanId]);
            q('SELECT id FROM book_copies WHERE id = ? FOR UPDATE', [(int) $loan['copy_id']]);
            release_copy((int) $loan['copy_id'], null);
            audit('loan.expired', 'loan', $loanId, ['deadline' => $loan['pickup_deadline']]);
            return 1;
        });
    }
    return $count;
}

/* --------------------------- Buku dan eksemplar --------------------------- */

/** Menambah eksemplar dengan kode otomatis B{buku}-{urut}. Antrean reservasi dilayani dulu. */
function copies_add(int $bookId, int $count, ?int $actorId): array
{
    return db_transaction(function () use ($bookId, $count, $actorId): array {
        if (q_one('SELECT id FROM books WHERE id = ? FOR UPDATE', [$bookId]) === null) {
            throw new HttpException('', 404);
        }
        $existing = (int) q_val('SELECT COUNT(*) FROM book_copies WHERE book_id = ?', [$bookId]);
        if ($existing + $count > 999) {
            throw new UserError('Jumlah eksemplar per buku maksimal 999.');
        }
        $codes = [];
        for ($i = 1; $i <= $count; $i++) {
            $code = sprintf('B%05d-%03d', $bookId, $existing + $i);
            q("INSERT INTO book_copies (book_id, code, status) VALUES (?, ?, 'available')", [$bookId, $code]);
            release_copy((int) db()->lastInsertId(), $actorId);
            $codes[] = $code;
        }
        audit('copy.added', 'book', $bookId, ['codes' => $codes]);
        return $codes;
    });
}

/**
 * Perubahan status/kondisi manual. Eksemplar yang sedang disiapkan atau
 * dipinjam hanya berubah lewat alur peminjaman.
 */
function copy_update(int $copyId, string $newStatus, string $condition, ?int $actorId): int
{
    // status baru => status asal yang diizinkan
    $allowedFrom = [
        'available' => ['available', 'withdrawn', 'lost'],
        'withdrawn' => ['available', 'withdrawn'],
        'lost' => ['available', 'lost'],
    ];
    return db_transaction(function () use ($copyId, $newStatus, $condition, $allowedFrom, $actorId): int {
        $copy = q_one('SELECT id, book_id, code, status, book_condition FROM book_copies WHERE id = ? FOR UPDATE', [$copyId]);
        if ($copy === null) {
            throw new HttpException('', 404);
        }
        if (!in_array($copy['status'], $allowedFrom[$newStatus] ?? [], true)) {
            throw new UserError('Status eksemplar ' . COPY_STATUS_LABELS[$copy['status']] . ' hanya bisa diubah lewat alur peminjaman.');
        }
        q('UPDATE book_copies SET book_condition = ? WHERE id = ?', [$condition, $copyId]);
        if ($newStatus !== $copy['status']) {
            if ($newStatus === 'available') {
                release_copy($copyId, $actorId);
            } else {
                q('UPDATE book_copies SET status = ? WHERE id = ?', [$newStatus, $copyId]);
            }
        }
        audit('copy.updated', 'copy', $copyId, [
            'code' => $copy['code'],
            'status' => [$copy['status'], $newStatus],
            'condition' => [$copy['book_condition'], $condition],
        ]);
        return (int) $copy['book_id'];
    });
}
