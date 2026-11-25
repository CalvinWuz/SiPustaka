<?php
declare(strict_types=1);

/*
 * Berperan sebagai gateway pembayaran: menandatangani lalu mengirim callback.
 *   php bin/simulate-payment.php INV-000001 [event_id]
 * Hanya operator server yang bisa menjalankannya, jadi anggota tidak bisa
 * melunasi tagihannya sendiri.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/src/bootstrap.php';

if (preg_match('/^INV-(\d{6,9})$/', $argv[1] ?? '', $m) !== 1) {
    fwrite(STDERR, "Pemakaian: php bin/simulate-payment.php INV-000001 [event_id]\n");
    exit(1);
}
$amount = q_val('SELECT amount FROM invoices WHERE id = ?', [(int) $m[1]]);
$body = json_encode(['event_id' => $argv[2] ?? 'evt_' . bin2hex(random_bytes(12)), 'invoice' => $argv[1], 'amount' => (int) $amount, 'status' => 'paid'], JSON_THROW_ON_ERROR);
$timestamp = (string) time();
$signature = hash_hmac('sha256', $timestamp . '.' . $body, (string) config('PAYMENT_SECRET', ''));
$context = stream_context_create(['http' => ['method' => 'POST', 'content' => $body, 'ignore_errors' => true, 'header' => "Content-Type: application/json\r\nX-Timestamp: {$timestamp}\r\nX-Signature: {$signature}"]]);
echo file_get_contents((string) config('PAYMENT_CALLBACK_URL', 'http://127.0.0.1:8080/pembayaran/callback'), false, $context), PHP_EOL;
