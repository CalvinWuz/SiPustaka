-- User pemeliharaan, HANYA dipakai cron untuk retensi audit log.
-- Aplikasi web tidak pernah memegang password user ini.
GRANT SELECT, DELETE ON `perpustakaan`.`audit_logs` TO 'perpus_maint'@'localhost';
