<?php
declare(strict_types=1);

/* Paket, tagihan, callback, tautan beli, dan laporan. */

function my_plan(): void
{
    $id = current_user()['id'];
    render('my_plan', ['title' => 'Paket', 'plans' => plans(), 'current' => plan_code($id), 'until' => q_val('SELECT MAX(ends_at) FROM subscriptions WHERE member_id = ? AND ends_at > ?', [$id, now()])]);
}

function my_plan_upgrade(): void
{
    $id = current_user()['id'];
    if (!rl_attempt('upgrade:user:' . $id, 10, 3600)) {
        flash('danger', 'Terlalu banyak permintaan. Coba lagi nanti.');
        redirect('/akun/paket');
    }
    try {
        redirect('/akun/tagihan/' . subscription_invoice($id));
    } catch (UserError $error) {
        flash('danger', $error->getMessage());
        redirect('/akun/paket');
    }
}

const INVOICE_SELECT = 'SELECT i.*, u.name AS member_name, b.title FROM invoices i JOIN users u ON u.id = i.member_id LEFT JOIN loans l ON l.id = i.loan_id LEFT JOIN books b ON b.id = l.book_id';

function my_invoices(): void
{
    render('my_invoices', ['title' => 'Tagihan saya', 'rules' => settings(), 'invoices' => q_all(INVOICE_SELECT . " WHERE i.member_id = ? ORDER BY i.status = 'unpaid' DESC, i.id DESC LIMIT 200", [current_user()['id']])]);
}

function find_own_invoice(int $id): array
{
    $invoice = q_one(INVOICE_SELECT . ' WHERE i.id = ? AND i.member_id = ?', [$id, current_user()['id']]);
    if ($invoice === null) {
        if ((int) q_val('SELECT COUNT(*) FROM invoices WHERE id = ?', [$id]) > 0) {
            audit('authz.object_denied', 'invoice', $id);
        }
        throw new HttpException('', 404);
    }
    return $invoice;
}

function my_invoice_show(int $id): void
{
    render('my_invoice', ['title' => invoice_number($id), 'invoice' => find_own_invoice($id)]);
}

function my_invoice_cancel(int $id): void
{
    find_own_invoice($id);
    $cancelled = db_transaction(function () use ($id): bool {
        lock_invoice($id);
        // Denda tidak bisa dibatalkan anggota; hanya langganan yang belum dibayar.
        $updated = q("UPDATE invoices SET status = 'cancelled' WHERE id = ? AND kind = 'subscription' AND status = 'unpaid'", [$id]);
        if ($updated->rowCount() === 1) {
            audit('invoice.cancelled', 'invoice', $id);
            return true;
        }
        return false;
    });
    flash($cancelled ? 'success' : 'danger', $cancelled ? 'Tagihan dibatalkan.' : 'Tagihan ini tidak bisa dibatalkan.');
    redirect('/akun/tagihan');
}

function invoice_index(): void
{
    $status = query_param('status', 10) === 'lunas' ? 'paid' : 'unpaid';
    render('staff/invoices', ['title' => 'Tagihan', 'status' => $status, 'invoices' => q_all(INVOICE_SELECT . ' WHERE i.status = ? ORDER BY i.id DESC LIMIT 300', [$status])]);
}

/** Pembayaran tunai di meja. */
function invoice_cash_submit(int $id): void
{
    try {
        db_transaction(function () use ($id): void {
            invoice_settle(lock_invoice($id), 'cash', current_user()['id']);
        });
        flash('success', 'Tagihan ditandai lunas (tunai).');
    } catch (UserError $error) {
        flash('danger', $error->getMessage());
    }
    redirect(safe_next(input('return_to'), '/petugas/tagihan'));
}

function payment_callback(): void
{
    $body = (string) file_get_contents('php://input', false, null, 0, 4097);
    [$status, $code] = strlen($body) > 4096
        ? [413, 'too_large']
        : payment_process($body, (string) ($_SERVER['HTTP_X_TIMESTAMP'] ?? ''), (string) ($_SERVER['HTTP_X_SIGNATURE'] ?? ''));
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode(['status' => $code]);
}

/** Tujuan hanya dari database dan dicek ulang; input pengguna hanya ID buku. */
function buy_redirect(int $bookId): void
{
    $target = (string) q_val('SELECT buy_url FROM books WHERE id = ?', [$bookId]);
    if ($target === '' || !buy_url_is_safe($target)) {
        throw new HttpException('', 404);
    }
    // Satu klik per buku per IP per jam, supaya angka tidak mudah digelembungkan.
    if (rl_attempt("buy:{$bookId}:" . client_ip(), 1, 3600)) {
        q('INSERT INTO buy_clicks (book_id, clicked_at) VALUES (?, ?)', [$bookId, now()]);
    }
    header('Referrer-Policy: no-referrer');
    header('Location: ' . $target, true, 302);
    exit;
}

function admin_plans(array $errors = [], ?array $values = null, int $status = 200): void
{
    render('admin/plans', ['title' => 'Paket', 'plans' => $values ?? plans(), 'errors' => $errors], $status);
}

function admin_plans_update(): void
{
    $errors = [];
    $new = $old = [];
    foreach (array_keys(PLAN_LABELS) as $code) {
        foreach (PLAN_FIELDS as $field => [$label, $min, $max]) {
            $new[$code][$field] = v_int($errors, "{$code}_{$field}", $label, $min, $max);
            $old[$code][$field] = input("{$code}_{$field}");
        }
    }
    if ($errors !== []) {
        admin_plans($errors, $old, 422);
    }
    $before = plans();
    db_transaction(function () use ($new, $before): void {
        foreach ($new as $code => $values) {
            if ($values != $before[$code]) {
                q('UPDATE plans SET price = ?, period_days = ?, max_active_loans = ?, loan_period_days = ?, max_renewals = ?, max_reservations = ?, fine_discount = ?, reminder_days = ? WHERE code = ?', [...array_values($values), $code]);
                audit('plan.updated', 'plan', null, ['plan' => $code, 'before' => $before[$code], 'after' => $values]);
            }
        }
    });
    flash('success', 'Paket disimpan.');
    redirect('/admin/paket');
}

const REPORT_TYPES = ['pendapatan', 'populer', 'terlambat', 'paket', 'klik'];

function admin_reports(): void
{
    $reports = [];
    foreach (REPORT_TYPES as $type) {
        $reports[$type] = report($type);
    }
    render('admin/reports', ['title' => 'Laporan', 'reports' => $reports]);
}

function admin_report_csv(): void
{
    $type = query_param('jenis', 20);
    $report = report($type);
    if ($report === null) {
        throw new HttpException('', 404);
    }
    audit('report.exported', 'report', null, ['type' => $type]);
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="sipustaka-' . $type . '-' . today() . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, $report[1], ',', '"', '');
    foreach ($report[2] as $row) {
        fputcsv($out, array_map('csv_cell', array_values($row)), ',', '"', '');
    }
    fclose($out);
}
