<?php
declare(strict_types=1);

/*
 * Mutation testing: rusak satu kontrol di SALINAN proyek (folder temp), jalankan
 * tests/run.php, dan pastikan ada test yang gagal. Variabel TEST_DB_* sama.
 *   php tests/mutation.php [nama]
 */
if (PHP_SAPI !== 'cli') {
    exit;
}
$src = dirname(__DIR__);
$consume = "AND purpose = ? AND used_at IS NULL AND expires_at > ?', [now(), \$hash, \$purpose, now()]";
$mutations = [
    'csrf' => ['src/security.php', "\$access !== 'webhook' && !csrf_valid()", 'false'],
    'rbac' => ['src/security.php', 'if (!can($user, $access)) {', 'if (false) {'],
    'idor' => ['src/handlers/account.php', "' WHERE l.id = ? AND l.member_id = ?'", "' WHERE l.id = ? AND ? > 0'"],
    'quota_lock' => ['src/library.php', "SELECT id, role, status, email_verified_at FROM users WHERE id = ? FOR UPDATE", 'SELECT id, role, status, email_verified_at FROM users WHERE id = ?'],
    'upload_reencode' => ['src/upload.php', '$saved = imagepng($image, $target, 6);', '$saved = copy($tmp, $target);'],
    'verify_gate' => ['src/security.php', "\$user['email_verified_at'] === null && !in_array", 'false && !in_array'],
    'token_once' => ['src/mailer.php', $consume, "AND purpose = ? AND expires_at > ?', [now(), \$hash, \$purpose, now()]"],
    'token_expiry' => ['src/mailer.php', $consume, "AND purpose = ? AND used_at IS NULL', [now(), \$hash, \$purpose]"],
    'token_purpose' => ['src/mailer.php', $consume, "AND used_at IS NULL AND expires_at > ?', [now(), \$hash, now()]"],
    'hmac' => ['src/billing.php', "!hash_equals(hash_hmac('sha256', \$timestamp . '.' . \$body, \$secret), \$signature)", 'false'],
    'replay_window' => ['src/billing.php', 'abs(time() - (int) $timestamp) > 300', 'false'],
    'amount' => ['src/billing.php', "(int) \$invoice['amount'] !== \$data['amount']", 'false'],
    'invoice_idor' => ['src/handlers/billing.php', "' WHERE i.id = ? AND i.member_id = ?'", "' WHERE i.id = ? AND ? > 0'"],
    'buy_recheck' => ['src/handlers/billing.php', '|| !buy_url_is_safe($target)', ''],
    'buy_click_limit' => ['src/handlers/billing.php', 'if (rl_attempt("buy:', 'if (true || rl_attempt("buy:'],
    'csv_formula' => ['src/billing.php', "=== 1 ? \"'\" . \$text : \$text", '=== 1 ? $text : $text'],
    'anon_session' => ['src/security.php', "if (isset(\$_COOKIE['PERPUS_SID'])) {", 'if (true) {'],
    'mail_header' => ['src/mailer.php', "    \$subject = mail_header_clean(\$subject);\n", ''],
    'locked_discount' => ['src/library.php', "(int) \$loan['fine_discount']", "rules_for((int) \$loan['member_id'])['fine_discount']"],
];
$missed = 0;
foreach ($mutations as $name => [$file, $from, $to]) {
    if (isset($argv[1]) && $argv[1] !== $name) {
        continue;
    }
    $dir = sys_get_temp_dir() . '/sipustaka-mutant-' . bin2hex(random_bytes(6));
    exec('rsync -a --exclude tests/output --exclude .git --exclude .env ' . escapeshellarg($src . '/') . ' ' . escapeshellarg($dir . '/'));
    $code = (string) file_get_contents("{$dir}/{$file}");
    if (substr_count($code, $from) !== 1) {
        echo "[{$name}] mutasi tidak terpasang\n";
        $missed++;
        continue;
    }
    file_put_contents("{$dir}/{$file}", str_replace($from, $to, $code));
    $output = [];
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg("{$dir}/tests/run.php") . ' 2>&1', $output);
    $failed = array_values(array_filter($output, static fn ($line) => str_starts_with($line, '  FAIL')));
    $missed += $failed === [] ? 1 : 0;
    echo "[{$name}] " . ($failed === [] ? 'LOLOS: ' . end($output) : 'tertangkap: ' . trim(substr($failed[0], 8))) . "\n";
}
echo $missed === 0 ? "Semua mutan tertangkap.\n" : "{$missed} mutan bermasalah.\n";
exit($missed === 0 ? 0 : 1);
