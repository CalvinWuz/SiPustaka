-- Schema SiPustaka (MariaDB 10.4+ / MySQL 8+).
-- Jalankan pada database KOSONG. Tidak ada DROP TABLE di sini supaya
-- tidak sengaja menghapus data; untuk reset development, hapus databasenya.

SET NAMES utf8mb4;

CREATE TABLE users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(190) NOT NULL,
  phone VARCHAR(20) NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('member', 'librarian', 'admin') NOT NULL DEFAULT 'member',
  status ENUM('active', 'suspended') NOT NULL DEFAULT 'active',
  must_change_password TINYINT(1) NOT NULL DEFAULT 0,
  -- Dinaikkan saat ganti/reset password atau dinonaktifkan: semua sesi lama gugur.
  session_version INT UNSIGNED NOT NULL DEFAULT 1,
  last_login_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_users_email (email),
  KEY idx_users_role_status (role, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE categories (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(60) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_categories_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE books (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  category_id INT UNSIGNED NULL,
  isbn VARCHAR(13) NULL,
  title VARCHAR(200) NOT NULL,
  author VARCHAR(150) NOT NULL,
  publisher VARCHAR(150) NULL,
  published_year SMALLINT UNSIGNED NULL,
  description TEXT NULL,
  -- Nama file acak hasil re-encode, disimpan di storage/covers (di luar public/).
  cover VARCHAR(40) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_books_isbn (isbn),
  KEY idx_books_title (title),
  KEY idx_books_author (author),
  CONSTRAINT fk_books_category FOREIGN KEY (category_id) REFERENCES categories (id) ON DELETE RESTRICT,
  CONSTRAINT chk_books_year CHECK (published_year IS NULL OR published_year BETWEEN 1000 AND 2100),
  CONSTRAINT chk_books_cover CHECK (cover IS NULL OR cover REGEXP '^[a-f0-9]{32}\\.(jpg|png)$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Satu baris = satu eksemplar fisik. on_hold = disiapkan untuk pengajuan yang
-- sudah disetujui dan menunggu diambil.
CREATE TABLE book_copies (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  book_id INT UNSIGNED NOT NULL,
  code VARCHAR(20) NOT NULL,
  book_condition ENUM('good', 'damaged') NOT NULL DEFAULT 'good',
  status ENUM('available', 'on_hold', 'borrowed', 'lost', 'withdrawn') NOT NULL DEFAULT 'available',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_copies_code (code),
  KEY idx_copies_book_status (book_id, status),
  CONSTRAINT fk_copies_book FOREIGN KEY (book_id) REFERENCES books (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE reservations (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  member_id INT UNSIGNED NOT NULL,
  book_id INT UNSIGNED NOT NULL,
  status ENUM('active', 'fulfilled', 'cancelled') NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL,
  closed_at DATETIME NULL,
  -- Satu reservasi aktif per anggota per judul (anti-spam & anti double submit).
  active_key VARCHAR(24) AS (IF(status = 'active', CONCAT(member_id, '-', book_id), NULL)) STORED,
  UNIQUE KEY uq_reservations_active (active_key),
  KEY idx_reservations_queue (book_id, status, created_at),
  KEY idx_reservations_member (member_id, status),
  CONSTRAINT fk_reservations_member FOREIGN KEY (member_id) REFERENCES users (id) ON DELETE RESTRICT,
  CONSTRAINT fk_reservations_book FOREIGN KEY (book_id) REFERENCES books (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Siklus: pending → approved → borrowed → returned/lost,
-- atau pending → rejected, atau pending/approved → cancelled.
-- "Terlambat" (overdue) diturunkan dari status borrowed + due_date < hari ini,
-- sehingga tidak butuh cron untuk memperbarui status.
CREATE TABLE loans (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  member_id INT UNSIGNED NOT NULL,
  book_id INT UNSIGNED NOT NULL,
  copy_id INT UNSIGNED NULL,
  reservation_id INT UNSIGNED NULL,
  status ENUM('pending', 'approved', 'rejected', 'cancelled', 'borrowed', 'returned', 'lost') NOT NULL DEFAULT 'pending',
  requested_at DATETIME NOT NULL,
  decided_by INT UNSIGNED NULL,
  decided_at DATETIME NULL,
  reject_reason VARCHAR(200) NULL,
  pickup_deadline DATE NULL,
  borrowed_at DATETIME NULL,
  issued_by INT UNSIGNED NULL,
  due_date DATE NULL,
  renew_count TINYINT UNSIGNED NOT NULL DEFAULT 0,
  returned_at DATETIME NULL,
  closed_by INT UNSIGNED NULL,
  -- Satu eksemplar hanya boleh dipegang satu pinjaman (approved/borrowed).
  held_copy_id INT UNSIGNED AS (IF(status IN ('approved', 'borrowed'), copy_id, NULL)) STORED,
  -- Satu pengajuan terbuka per anggota per judul (anti double submit).
  open_key VARCHAR(24) AS (IF(status IN ('pending', 'approved', 'borrowed'), CONCAT(member_id, '-', book_id), NULL)) STORED,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_loans_held_copy (held_copy_id),
  UNIQUE KEY uq_loans_open (open_key),
  KEY idx_loans_member_status (member_id, status),
  KEY idx_loans_status_due (status, due_date),
  KEY idx_loans_book (book_id, status),
  CONSTRAINT fk_loans_member FOREIGN KEY (member_id) REFERENCES users (id) ON DELETE RESTRICT,
  CONSTRAINT fk_loans_book FOREIGN KEY (book_id) REFERENCES books (id) ON DELETE RESTRICT,
  CONSTRAINT fk_loans_copy FOREIGN KEY (copy_id) REFERENCES book_copies (id) ON DELETE RESTRICT,
  CONSTRAINT fk_loans_reservation FOREIGN KEY (reservation_id) REFERENCES reservations (id) ON DELETE RESTRICT,
  CONSTRAINT fk_loans_decided_by FOREIGN KEY (decided_by) REFERENCES users (id) ON DELETE RESTRICT,
  CONSTRAINT fk_loans_issued_by FOREIGN KEY (issued_by) REFERENCES users (id) ON DELETE RESTRICT,
  CONSTRAINT fk_loans_closed_by FOREIGN KEY (closed_by) REFERENCES users (id) ON DELETE RESTRICT,
  CONSTRAINT chk_loans_copy CHECK (status IN ('pending', 'rejected', 'cancelled') OR copy_id IS NOT NULL),
  CONSTRAINT chk_loans_borrowed CHECK (status NOT IN ('borrowed', 'returned', 'lost') OR (borrowed_at IS NOT NULL AND due_date IS NOT NULL)),
  CONSTRAINT chk_loans_closed CHECK (status NOT IN ('returned', 'lost') OR returned_at IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Denda selalu dihitung server dari tarif di settings, satu baris per pinjaman.
CREATE TABLE fines (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  loan_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  amount INT UNSIGNED NOT NULL,
  late_days INT UNSIGNED NOT NULL DEFAULT 0,
  lost_fee INT UNSIGNED NOT NULL DEFAULT 0,
  status ENUM('unpaid', 'paid') NOT NULL DEFAULT 'unpaid',
  created_at DATETIME NOT NULL,
  paid_at DATETIME NULL,
  received_by INT UNSIGNED NULL,
  UNIQUE KEY uq_fines_loan (loan_id),
  KEY idx_fines_member_status (member_id, status),
  CONSTRAINT fk_fines_loan FOREIGN KEY (loan_id) REFERENCES loans (id) ON DELETE RESTRICT,
  CONSTRAINT fk_fines_member FOREIGN KEY (member_id) REFERENCES users (id) ON DELETE RESTRICT,
  CONSTRAINT fk_fines_received_by FOREIGN KEY (received_by) REFERENCES users (id) ON DELETE RESTRICT,
  CONSTRAINT chk_fines_amount CHECK (amount > 0),
  CONSTRAINT chk_fines_paid CHECK ((status = 'paid') = (paid_at IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Kebijakan yang boleh diubah admin. Semua bernilai bilangan bulat.
CREATE TABLE settings (
  name VARCHAR(50) PRIMARY KEY,
  value INT NOT NULL,
  updated_by INT UNSIGNED NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_settings_user FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO settings (name, value) VALUES
  ('loan_period_days', 7),
  ('max_active_loans', 3),
  ('max_renewals', 1),
  ('max_reservations', 2),
  ('pickup_days', 2),
  ('fine_per_day', 1000),
  ('lost_book_fee', 100000);

-- Append-only bagi user database aplikasi (lihat grants.sql).
CREATE TABLE audit_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  actor_id INT UNSIGNED NULL,
  action VARCHAR(50) NOT NULL,
  target_type VARCHAR(30) NULL,
  target_id INT UNSIGNED NULL,
  ip VARCHAR(45) NULL,
  details TEXT NULL,
  created_at DATETIME NOT NULL,
  KEY idx_audit_created (created_at),
  KEY idx_audit_actor (actor_id),
  KEY idx_audit_action (action),
  CONSTRAINT fk_audit_actor FOREIGN KEY (actor_id) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Jejak percobaan untuk rate limit dan lockout (login, daftar, re-autentikasi,
-- pengajuan, reservasi). Email disimpan sebagai hash SHA-256, bukan teks asli.
CREATE TABLE rate_limit_hits (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  bucket VARCHAR(120) NOT NULL,
  hit_at DATETIME NOT NULL,
  KEY idx_rl_bucket_time (bucket, hit_at)
) ENGINE=InnoDB DEFAULT CHARSET=ascii COLLATE=ascii_bin;
