<?php
declare(strict_types=1);

/**
 * Daftar route: [method, pola path, handler, akses].
 * Akses: 'public', 'guest' (hanya yang belum login), atau nama izin dari
 * PERMISSIONS. Route tanpa akses akan ditolak router (deny by default).
 */
function routes(): array
{
    $id = '(\d{1,10})';

    return [
        // Publik
        ['GET', '/', 'catalog_index', 'public'],
        ['GET', '/katalog', 'catalog_index', 'public'],
        ['GET', "/buku/{$id}", 'book_show', 'public'],
        ['GET', "/sampul/{$id}", 'cover_show', 'public'],
        ['GET', "/buku/{$id}/beli", 'buy_redirect', 'public'],

        // Callback pembayaran (HMAC, tanpa cookie)
        ['POST', '/pembayaran/callback', 'payment_callback', 'webhook'],

        // Autentikasi
        ['GET', '/masuk', 'login_form', 'guest'],
        ['POST', '/masuk', 'login_submit', 'guest'],
        ['GET', '/daftar', 'register_form', 'guest'],
        ['POST', '/daftar', 'register_submit', 'guest'],
        ['GET', '/lupa-password', 'forgot_form', 'guest'],
        ['POST', '/lupa-password', 'forgot_submit', 'guest'],
        ['GET', '/reset-password', 'reset_form', 'public'],
        ['POST', '/reset-password', 'reset_submit', 'public'],
        ['GET', '/verifikasi-email', 'verify_notice', 'account.self'],
        ['POST', '/verifikasi-email/kirim-ulang', 'verify_resend', 'account.self'],
        ['GET', '/verifikasi-email/konfirmasi', 'verify_form', 'public'],
        ['POST', '/verifikasi-email/konfirmasi', 'verify_submit', 'public'],
        ['POST', '/keluar', 'logout_submit', 'account.self'],
        ['GET', '/konfirmasi-password', 'reauth_form', 'account.self'],
        ['POST', '/konfirmasi-password', 'reauth_submit', 'account.self'],

        // Akun sendiri
        ['GET', '/akun', 'account_show', 'account.self'],
        ['POST', '/akun', 'account_update', 'account.self'],
        ['GET', '/akun/password', 'password_form', 'account.self'],
        ['POST', '/akun/password', 'password_submit', 'account.self'],
        ['GET', '/akun/pinjaman', 'my_loans', 'history.own'],
        ['GET', "/akun/pinjaman/{$id}", 'my_loan_show', 'history.own'],
        ['GET', '/akun/tagihan', 'my_invoices', 'history.own'],
        ['GET', "/akun/tagihan/{$id}", 'my_invoice_show', 'history.own'],
        ['POST', "/akun/tagihan/{$id}/batal", 'my_invoice_cancel', 'loans.request'],
        ['GET', '/akun/paket', 'my_plan', 'loans.request'],
        ['POST', '/akun/paket/premium', 'my_plan_upgrade', 'loans.request'],

        // Transaksi anggota
        ['POST', "/buku/{$id}/pinjam", 'loan_request_submit', 'loans.request'],
        ['POST', "/buku/{$id}/reservasi", 'reservation_submit', 'loans.request'],
        ['POST', "/akun/pinjaman/{$id}/perpanjang", 'my_loan_renew', 'loans.request'],
        ['POST', "/akun/pinjaman/{$id}/batal", 'my_loan_cancel', 'loans.request'],
        ['POST', "/akun/reservasi/{$id}/batal", 'my_reservation_cancel', 'loans.request'],

        // Pustakawan
        ['GET', '/petugas', 'staff_dashboard', 'staff.area'],
        ['GET', '/petugas/pinjaman', 'loan_index', 'loans.manage'],
        ['POST', "/petugas/pinjaman/{$id}/setujui", 'loan_approve_submit', 'loans.manage'],
        ['POST', "/petugas/pinjaman/{$id}/tolak", 'loan_reject_submit', 'loans.manage'],
        ['POST', "/petugas/pinjaman/{$id}/ambil", 'loan_pickup_submit', 'loans.manage'],
        ['POST', "/petugas/pinjaman/{$id}/batal", 'loan_cancel_submit', 'loans.manage'],
        ['POST', "/petugas/pinjaman/{$id}/kembali", 'loan_return_submit', 'loans.manage'],
        ['POST', "/petugas/pinjaman/{$id}/hilang", 'loan_lost_submit', 'loans.manage'],
        ['GET', '/petugas/tagihan', 'invoice_index', 'loans.manage'],
        ['POST', "/petugas/tagihan/{$id}/lunas", 'invoice_cash_submit', 'loans.manage'],
        ['GET', '/petugas/reservasi', 'reservation_index', 'loans.manage'],
        ['GET', '/petugas/kategori', 'category_index', 'catalog.manage'],
        ['POST', '/petugas/kategori', 'category_store', 'catalog.manage'],
        ['POST', "/petugas/kategori/{$id}/hapus", 'category_delete', 'catalog.manage'],
        ['GET', '/petugas/buku', 'staff_book_index', 'catalog.manage'],
        ['GET', '/petugas/buku/baru', 'staff_book_create', 'catalog.manage'],
        ['POST', '/petugas/buku', 'staff_book_store', 'catalog.manage'],
        ['GET', "/petugas/buku/{$id}", 'staff_book_show', 'catalog.manage'],
        ['GET', "/petugas/buku/{$id}/ubah", 'staff_book_edit', 'catalog.manage'],
        ['POST', "/petugas/buku/{$id}", 'staff_book_update', 'catalog.manage'],
        ['POST', "/petugas/buku/{$id}/sampul", 'cover_upload', 'catalog.manage'],
        ['POST', "/petugas/buku/{$id}/sampul/hapus", 'cover_delete', 'catalog.manage'],
        ['POST', "/petugas/buku/{$id}/eksemplar", 'copy_store', 'catalog.manage'],
        ['POST', "/petugas/eksemplar/{$id}", 'copy_update_submit', 'catalog.manage'],
        ['GET', '/petugas/anggota', 'member_index', 'members.view'],
        ['GET', "/petugas/anggota/{$id}", 'member_show', 'members.view'],

        // Admin (butuh konfirmasi password ≤ 15 menit)
        ['GET', '/admin/pengguna', 'admin_users_index', 'admin.users'],
        ['POST', '/admin/pengguna', 'admin_librarian_store', 'admin.users'],
        ['POST', "/admin/pengguna/{$id}/status", 'admin_user_status', 'admin.users'],
        ['POST', "/admin/pengguna/{$id}/reset-password", 'admin_user_reset', 'admin.users'],
        ['GET', '/admin/pengaturan', 'admin_settings', 'admin.settings'],
        ['POST', '/admin/pengaturan', 'admin_settings_update', 'admin.settings'],
        ['GET', '/admin/paket', 'admin_plans', 'admin.settings'],
        ['POST', '/admin/paket', 'admin_plans_update', 'admin.settings'],
        ['GET', '/admin/laporan', 'admin_reports', 'admin.reports'],
        ['GET', '/admin/laporan/ekspor', 'admin_report_csv', 'admin.reports'],
        ['GET', '/admin/audit', 'admin_audit', 'admin.audit'],
    ];
}
