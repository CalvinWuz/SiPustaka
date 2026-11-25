-- Izin minimum untuk user database aplikasi.
-- Jalankan sebagai root SETELAH membuat user (lihat README, bagian Database).
-- Tidak ada DROP/ALTER/CREATE/GRANT, tidak ada DELETE pada data transaksi,
-- dan audit_logs hanya SELECT + INSERT (append-only).

GRANT SELECT, INSERT, UPDATE ON `perpustakaan`.`users` TO 'perpus_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON `perpustakaan`.`categories` TO 'perpus_app'@'localhost';
GRANT SELECT, INSERT, UPDATE ON `perpustakaan`.`books` TO 'perpus_app'@'localhost';
GRANT SELECT, INSERT, UPDATE ON `perpustakaan`.`book_copies` TO 'perpus_app'@'localhost';
GRANT SELECT, INSERT, UPDATE ON `perpustakaan`.`reservations` TO 'perpus_app'@'localhost';
GRANT SELECT, INSERT, UPDATE ON `perpustakaan`.`loans` TO 'perpus_app'@'localhost';
GRANT SELECT, UPDATE ON `perpustakaan`.`plans` TO 'perpus_app'@'localhost';
GRANT SELECT, INSERT, UPDATE ON `perpustakaan`.`invoices` TO 'perpus_app'@'localhost';
GRANT SELECT, INSERT ON `perpustakaan`.`subscriptions` TO 'perpus_app'@'localhost';
GRANT SELECT, INSERT ON `perpustakaan`.`payment_events` TO 'perpus_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON `perpustakaan`.`email_tokens` TO 'perpus_app'@'localhost';
GRANT SELECT, INSERT, DELETE ON `perpustakaan`.`reminders` TO 'perpus_app'@'localhost';
GRANT SELECT, INSERT ON `perpustakaan`.`buy_clicks` TO 'perpus_app'@'localhost';
GRANT SELECT, UPDATE ON `perpustakaan`.`settings` TO 'perpus_app'@'localhost';
GRANT SELECT, INSERT ON `perpustakaan`.`audit_logs` TO 'perpus_app'@'localhost';
GRANT SELECT, INSERT, DELETE ON `perpustakaan`.`rate_limit_hits` TO 'perpus_app'@'localhost';
