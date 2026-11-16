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

        // Autentikasi
        ['GET', '/masuk', 'login_form', 'guest'],
        ['POST', '/masuk', 'login_submit', 'guest'],
        ['GET', '/daftar', 'register_form', 'guest'],
        ['POST', '/daftar', 'register_submit', 'guest'],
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
        ['GET', '/akun/denda', 'my_fines', 'history.own'],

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
        ['GET', '/petugas/denda', 'fine_index', 'loans.manage'],
        ['POST', "/petugas/denda/{$id}/lunas", 'fine_paid_submit', 'loans.manage'],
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
        ['GET', '/admin/audit', 'admin_audit', 'admin.audit'],
    ];
}
