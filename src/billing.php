<?php
declare(strict_types=1);

/* Paket, tagihan, dan callback pembayaran. Harga dan batas selalu dari database. */

const PLAN_LABELS = ['basic' => 'Basic', 'premium' => 'Premium'];
const PLAN_FIELDS = [
    'price' => ['Harga (Rp)', 0, 10000000],
    'period_days' => ['Masa berlaku (hari)', 0, 366],
    'max_active_loans' => ['Buku sekaligus', 1, 20],
    'loan_period_days' => ['Durasi pinjam (hari)', 1, 60],
    'max_renewals' => ['Perpanjangan per pinjaman', 0, 5],
    'max_reservations' => ['Reservasi aktif', 0, 10],
    'fine_discount' => ['Diskon denda (%)', 0, 100],
    'reminder_days' => ['Pengingat mulai H- (hari)', 0, 14],
];

function plans(): array
{
    $plans = [];
    foreach (q_all('SELECT code, price, period_days, max_active_loans, loan_period_days, max_renewals, max_reservations, fine_discount, reminder_days FROM plans') as $row) {
        $code = $row['code'];
        unset($row['code']);
        $plans[$code] = array_map('intval', $row);
    }
    return $plans;
}

function plan_code(int $memberId): string
{
    return (int) q_val('SELECT COUNT(*) FROM subscriptions WHERE member_id = ? AND starts_at <= ? AND ends_at > ?', [$memberId, now(), now()]) > 0 ? 'premium' : 'basic';
}

function plan_for(int $memberId): array
{
    $code = plan_code($memberId);
    return ['plan' => $code] + plans()[$code];
}

function invoice_number(int|string $id): string
{
    return sprintf('INV-%06d', (int) $id);
}

/** Tagihan Premium. Harga dan masa berlaku dikunci di baris tagihan saat dibuat. */
function subscription_invoice(int $memberId): int
{
    return db_transaction(function () use ($memberId): int {
        lock_member($memberId);
        $open = q_one("SELECT id FROM invoices WHERE member_id = ? AND kind = 'subscription' AND status = 'unpaid'", [$memberId]);
        if ($open !== null) {
            return (int) $open['id'];
        }
        $plan = plans()['premium'];
        if ($plan['price'] < 1 || $plan['period_days'] < 1) {
            throw new UserError('Paket Premium sedang tidak tersedia.');
        }
        q("INSERT INTO invoices (kind, member_id, amount, period_days, status, created_at) VALUES ('subscription', ?, ?, ?, 'unpaid', ?)", [$memberId, $plan['price'], $plan['period_days'], now()]);
        $id = (int) db()->lastInsertId();
        audit('invoice.created', 'invoice', $id, ['kind' => 'subscription', 'amount' => $plan['price']]);
        return $id;
    });
}

/** Kunci anggota → tagihan, urutan yang sama dengan modul pinjaman. */
function lock_invoice(int $invoiceId): array
{
    $memberId = (int) q_val('SELECT member_id FROM invoices WHERE id = ?', [$invoiceId]);
    if ($memberId === 0) {
        throw new HttpException('', 404);
    }
    q('SELECT id FROM users WHERE id = ? FOR UPDATE', [$memberId]);
    return q_one('SELECT * FROM invoices WHERE id = ? FOR UPDATE', [$invoiceId]);
}

/** Satu-satunya jalan menuju status paid: unpaid → paid. Wajib setelah lock_invoice(). */
function invoice_settle(array $invoice, string $via, ?int $staffId): void
{
    $id = (int) $invoice['id'];
    $memberId = (int) $invoice['member_id'];
    $updated = q("UPDATE invoices SET status = 'paid', paid_at = ?, paid_via = ?, received_by = ? WHERE id = ? AND status = 'unpaid'", [now(), $via, $staffId, $id]);
    if ($updated->rowCount() !== 1) {
        throw new UserError('Tagihan ini sudah lunas atau dibatalkan.');
    }
    if ($invoice['kind'] === 'subscription') {
        $latest = (string) q_val('SELECT COALESCE(MAX(ends_at), ?) FROM subscriptions WHERE member_id = ?', [now(), $memberId]);
        $start = max($latest, now()); // perpanjangan menyambung masa aktif
        $end = (new DateTimeImmutable($start))->modify('+' . (int) $invoice['period_days'] . ' days')->format('Y-m-d H:i:s');
        q('INSERT INTO subscriptions (member_id, invoice_id, starts_at, ends_at) VALUES (?, ?, ?, ?)', [$memberId, $id, $start, $end]);
        audit('subscription.activated', 'user', $memberId, ['invoice_id' => $id, 'ends_at' => $end]);
    }
    audit('invoice.paid', 'invoice', $id, ['via' => $via, 'amount' => (int) $invoice['amount']]);
}

/**
 * Proses callback. Mengembalikan [status HTTP, kode]. Urutan: tanda tangan,
 * umur, bentuk data, lalu idempotensi dan jumlah di dalam transaksi.
 */
function payment_process(string $body, string $timestamp, string $signature): array
{
    $secret = (string) config('PAYMENT_SECRET', '');
    if (strlen($secret) < 32) {
        return [503, 'unavailable'];
    }
    if (preg_match('/^\d{10}$/', $timestamp) !== 1
        || !hash_equals(hash_hmac('sha256', $timestamp . '.' . $body, $secret), $signature)
        || abs(time() - (int) $timestamp) > 300) {
        audit('payment.rejected', null, null, ['reason' => 'signature']);
        return [401, 'invalid_signature'];
    }
    $data = json_decode($body, true, 4);
    if (!is_array($data) || !is_string($data['event_id'] ?? null) || !is_string($data['invoice'] ?? null)
        || preg_match('/^[A-Za-z0-9_-]{8,64}$/', $data['event_id']) !== 1
        || preg_match('/^INV-(\d{6,9})$/', $data['invoice'], $m) !== 1
        || !is_int($data['amount'] ?? null) || ($data['status'] ?? null) !== 'paid') {
        return [422, 'invalid_payload'];
    }
    try {
        return db_transaction(function () use ($data, $m): array {
            if (q_one('SELECT event_id FROM payment_events WHERE event_id = ?', [$data['event_id']]) !== null) {
                return [200, 'duplicate'];
            }
            $invoice = lock_invoice((int) $m[1]);
            if ((int) $invoice['amount'] !== $data['amount']) {
                audit('payment.rejected', 'invoice', (int) $invoice['id'], ['reason' => 'amount']);
                return [422, 'amount_mismatch'];
            }
            if ($invoice['status'] !== 'unpaid') {
                audit('payment.rejected', 'invoice', (int) $invoice['id'], ['reason' => 'status_' . $invoice['status']]);
                return [409, 'not_payable'];
            }
            q('INSERT INTO payment_events (event_id, invoice_id, amount, received_at) VALUES (?, ?, ?, ?)', [$data['event_id'], (int) $invoice['id'], $data['amount'], now()]);
            invoice_settle($invoice, 'callback', null);
            return [200, 'paid'];
        });
    } catch (PDOException $error) {
        if (is_duplicate_key($error)) {
            return [200, 'duplicate'];
        }
        throw $error;
    } catch (HttpException) {
        return [404, 'unknown_invoice'];
    }
}

/* ------------------------------ Tautan beli ------------------------------ */

function buy_domains(): array
{
    return array_values(array_filter(array_map('trim', explode(',', strtolower((string) config('BUY_DOMAINS', 'www.gramedia.com,www.tokopedia.com,shopee.co.id'))))));
}

/** Hanya https, host persis ada di allowlist, tanpa userinfo dan port. */
function buy_url_is_safe(string $url): bool
{
    return strlen($url) <= 500
        && !str_contains($url, '\\')
        && preg_match('#^https://([A-Za-z0-9.-]+)(?:[/?][\x21-\x7E]*)?$#D', $url, $m) === 1
        && in_array(strtolower($m[1]), buy_domains(), true);
}

function v_buy_url(array &$errors): ?string
{
    $url = input('buy_url');
    if ($url === '') {
        return null;
    }
    if (!buy_url_is_safe($url)) {
        $errors['buy_url'] = 'Tautan harus https dan mengarah ke toko mitra: ' . implode(', ', buy_domains()) . '.';
        return null;
    }
    return $url;
}

/* --------------------------- Laporan & CSV --------------------------- */

function reading_stats(int $memberId): array
{
    return [
        'total' => (int) q_val("SELECT COUNT(*) FROM loans WHERE member_id = ? AND status = 'returned'", [$memberId]),
        'categories' => plan_code($memberId) === 'premium' ? q_all("SELECT COALESCE(c.name, 'Tanpa kategori') AS name, COUNT(*) AS total FROM loans l JOIN books b ON b.id = l.book_id LEFT JOIN categories c ON c.id = b.category_id WHERE l.member_id = ? AND l.status = 'returned' GROUP BY c.name ORDER BY total DESC LIMIT 5", [$memberId]) : null,
    ];
}

/** Jenis laporan (whitelist): judul, kolom, baris. */
function report(string $type): ?array
{
    return match ($type) {
        'pendapatan' => ['Pendapatan per bulan', ['Bulan', 'Jenis', 'Transaksi', 'Jumlah (Rp)'], q_all("SELECT DATE_FORMAT(paid_at, '%Y-%m') AS a, IF(kind = 'fine', 'Denda', 'Premium') AS b, COUNT(*) AS c, SUM(amount) AS d FROM invoices WHERE status = 'paid' GROUP BY a, b ORDER BY a DESC, b LIMIT 200")],
        'populer' => ['Buku terpopuler', ['Judul', 'Pengarang', 'Dipinjam'], q_all("SELECT b.title AS a, b.author AS b, COUNT(*) AS c FROM loans l JOIN books b ON b.id = l.book_id WHERE l.status IN ('borrowed', 'returned', 'lost') GROUP BY b.id, b.title, b.author ORDER BY c DESC, b.title LIMIT 100")],
        'terlambat' => ['Keterlambatan', ['Anggota', 'Judul', 'Jatuh tempo', 'Hari terlambat'], array_map(static fn ($r) => $r + ['d' => days_late($r['c'], today())], q_all("SELECT u.name AS a, b.title AS b, l.due_date AS c FROM loans l JOIN users u ON u.id = l.member_id JOIN books b ON b.id = l.book_id WHERE l.status = 'borrowed' AND l.due_date < ? ORDER BY l.due_date LIMIT 500", [today()]))],
        'paket' => ['Anggota per paket', ['Paket', 'Anggota'], q_all("SELECT IF(s.member_id IS NULL, 'Basic', 'Premium') AS a, COUNT(*) AS b FROM users u LEFT JOIN (SELECT DISTINCT member_id FROM subscriptions WHERE starts_at <= ? AND ends_at > ?) s ON s.member_id = u.id WHERE u.role = 'member' GROUP BY a ORDER BY a", [now(), now()])],
        'klik' => ['Klik tautan beli', ['Judul', 'Klik'], q_all('SELECT b.title AS a, COUNT(*) AS b FROM buy_clicks k JOIN books b ON b.id = k.book_id GROUP BY b.id, b.title ORDER BY COUNT(*) DESC LIMIT 100')],
        default => null,
    };
}

/** Sel yang diawali simbol rumus diberi apostrof agar tidak dieksekusi spreadsheet. */
function csv_cell(mixed $value): string
{
    $text = (string) $value;
    return preg_match('/^[\s\x00]*[=+\-@|]|^[\t\r\n]/', $text) === 1 ? "'" . $text : $text;
}

/* ------------------------------ Pengingat ------------------------------ */

/** Kirim sekali per kunci; kunci dicatat dulu supaya dua cron tidak mengirim ganda. */
function remind_once(string $key, string $email, string $subject, string $text): int
{
    try {
        q('INSERT INTO reminders (dedupe_key, created_at) VALUES (?, ?)', [$key, now()]);
    } catch (PDOException $error) {
        if (is_duplicate_key($error)) {
            return 0;
        }
        throw $error;
    }
    // Isi sengaja minimal: tanpa judul buku, nama, atau nominal.
    send_mail($email, $subject, [$text, 'Detail: ' . absolute_url('/akun/pinjaman')]);
    return 1;
}

function send_reminders(): int
{
    $sent = 0;
    $rows = q_all("SELECT l.id, l.member_id, l.status, l.due_date, l.pickup_deadline, u.email FROM loans l JOIN users u ON u.id = l.member_id WHERE l.status IN ('approved', 'borrowed') AND u.status = 'active' AND u.email_verified_at IS NOT NULL");
    foreach ($rows as $loan) {
        $id = (int) $loan['id'];
        if ($loan['status'] === 'approved') {
            if ($loan['pickup_deadline'] >= today() && $loan['pickup_deadline'] <= add_days(today(), 1)) {
                $sent += remind_once("pickup:{$id}", $loan['email'], 'Batas pengambilan buku', 'Buku yang kamu ajukan menunggu diambil sebelum batas waktunya habis.');
            }
            continue;
        }
        $late = days_late($loan['due_date'], today());
        if ($late > 0) {
            $sent += remind_once("late:{$id}:{$loan['due_date']}:" . intdiv($late - 1, 3), $loan['email'], 'Pinjaman terlambat', 'Pinjamanmu melewati jatuh tempo. Segera kembalikan untuk menghentikan denda.');
            continue;
        }
        $remaining = days_late(today(), $loan['due_date']);
        if ($remaining <= plan_for((int) $loan['member_id'])['reminder_days']) {
            $sent += remind_once("due:{$id}:{$loan['due_date']}:{$remaining}", $loan['email'], 'Pengingat jatuh tempo', 'Pinjamanmu jatuh tempo ' . ($remaining === 0 ? 'hari ini.' : "dalam {$remaining} hari."));
        }
    }
    return $sent;
}
