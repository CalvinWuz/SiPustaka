<?php
declare(strict_types=1);

/* Tugas terjadwal: pengingat, batal otomatis, pembersihan, retensi audit. */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/src/bootstrap.php';

$expired = loans_expire_unclaimed();
$sent = send_reminders();
$ago = static fn (int $days): string => date('Y-m-d H:i:s', time() - $days * 86400);
q('DELETE FROM rate_limit_hits WHERE hit_at < ?', [$ago(1)]);
q('DELETE FROM email_tokens WHERE expires_at < ?', [$ago(7)]);
q('DELETE FROM reminders WHERE created_at < ?', [$ago(180)]);

// Aplikasi web tidak boleh menghapus audit log. Retensi memakai user database
// terpisah yang password-nya hanya ada di container cron.
$purged = 0;
$maintPassword = (string) config('MAINT_DB_PASSWORD', '');
if ($maintPassword !== '') {
    $statement = db_connect((string) config('MAINT_DB_USER', 'perpus_maint'), $maintPassword)->prepare('DELETE FROM audit_logs WHERE created_at < ?');
    $statement->execute([$ago(settings()['audit_retention_days'])]);
    $purged = $statement->rowCount();
    if ($purged > 0) {
        audit('audit.purged', null, null, ['rows' => $purged]);
    }
}
fwrite(STDOUT, sprintf("%s dibatalkan=%d pengingat=%d audit_dihapus=%d\n", now(), $expired, $sent, $purged));
