<?php
declare(strict_types=1);

/* Utilitas kecil untuk test runner: HTTP client, assertion, server, database. */

final class Resp
{
    public function __construct(public int $status, public array $headers, public string $body)
    {
    }

    public static function parse(string $raw, int $headerSize, int $status): self
    {
        $headers = [];
        foreach (explode("\r\n", substr($raw, 0, $headerSize)) as $line) {
            if (str_contains($line, ':')) {
                [$name, $value] = explode(':', $line, 2);
                $headers[strtolower(trim($name))][] = trim($value);
            }
        }
        return new self($status, $headers, substr($raw, $headerSize));
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)][0] ?? null;
    }

    public function location(): string
    {
        return $this->header('location') ?? '';
    }

    /** Teks di dalam elemen dengan class tertentu (pesan alert, password sementara). */
    public function textOf(string $class): string
    {
        return preg_match('/class="[^"]*\b' . preg_quote($class, '/') . '\b[^"]*"[^>]*>(.*?)</s', $this->body, $m) === 1
            ? html_entity_decode(trim($m[1]), ENT_QUOTES | ENT_HTML5)
            : '';
    }
}

final class Client
{
    private CurlHandle $handle;
    public string $csrf = '';

    public function __construct(public string $base)
    {
        $this->handle = curl_init();
        curl_setopt_array($this->handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEFILE => '',          // cookie engine di memori, per client
            CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTPHEADER => ['Expect:'],
        ]);
    }

    public function handle(): CurlHandle
    {
        return $this->handle;
    }

    public function prepare(string $method, string $path, array $fields = []): void
    {
        curl_setopt($this->handle, CURLOPT_URL, $this->base . $path);
        if ($method === 'POST') {
            curl_setopt($this->handle, CURLOPT_POST, true);
            curl_setopt($this->handle, CURLOPT_POSTFIELDS, http_build_query($fields));
        } else {
            curl_setopt($this->handle, CURLOPT_HTTPGET, true);
        }
    }

    public function absorb(string|false $raw): Resp
    {
        if ($raw === false || $raw === '') {
            throw new RuntimeException('HTTP gagal: ' . curl_error($this->handle));
        }
        $resp = Resp::parse($raw, curl_getinfo($this->handle, CURLINFO_HEADER_SIZE), curl_getinfo($this->handle, CURLINFO_RESPONSE_CODE));
        if (preg_match('/name="_csrf" value="([a-f0-9]{64})"/', $resp->body, $m) === 1) {
            $this->csrf = $m[1];
        }
        return $resp;
    }

    public function get(string $path): Resp
    {
        $this->prepare('GET', $path);
        return $this->absorb(curl_exec($this->handle));
    }

    /** $csrf: true = pakai token session ini, false = tanpa token, string = token tertentu. */
    public function post(string $path, array $fields = [], bool|string $csrf = true): Resp
    {
        if ($csrf === true) {
            $fields['_csrf'] = $this->csrf;
        } elseif (is_string($csrf)) {
            $fields['_csrf'] = $csrf;
        }
        $this->prepare('POST', $path, $fields);
        return $this->absorb(curl_exec($this->handle));
    }

    /** POST multipart/form-data dengan satu file (untuk uji upload). */
    public function upload(string $path, string $field, string $file, string $filename, string $mime, array $fields = []): Resp
    {
        $fields['_csrf'] = $this->csrf;
        $fields[$field] = new CURLFile($file, $mime, $filename);
        curl_setopt($this->handle, CURLOPT_URL, $this->base . $path);
        curl_setopt($this->handle, CURLOPT_POST, true);
        curl_setopt($this->handle, CURLOPT_POSTFIELDS, $fields);
        return $this->absorb(curl_exec($this->handle));
    }

    public function login(string $email, string $password, string $next = ''): Resp
    {
        $this->get('/masuk');
        $resp = $this->post('/masuk', ['email' => $email, 'password' => $password, 'next' => $next]);
        $location = $resp->location();
        if ($resp->status === 303 && str_starts_with($location, '/') && !str_starts_with($location, '//')) {
            $this->get($location); // ambil token CSRF baru (token dirotasi saat login)
        }
        return $resp;
    }

    public function cookie(string $name = 'PERPUS_SID'): ?string
    {
        foreach (curl_getinfo($this->handle, CURLINFO_COOKIELIST) ?: [] as $line) {
            $parts = explode("\t", $line);
            if (($parts[5] ?? '') === $name) {
                return $parts[6] ?? null;
            }
        }
        return null;
    }

    public function setCookie(string $name, string $value): void
    {
        curl_setopt($this->handle, CURLOPT_COOKIELIST, "127.0.0.1\tFALSE\t/\tFALSE\t0\t{$name}\t{$value}");
    }
}

/** Pesan flash terakhir di halaman (dipakai setelah redirect). */
function flash_text(Resp $resp): string
{
    return preg_match_all('/class="alert alert-(?:success|danger|warning|info)"[^>]*>(.*?)</s', $resp->body, $m) > 0
        ? html_entity_decode(implode(' | ', $m[1]), ENT_QUOTES | ENT_HTML5)
        : '';
}

/** Kirim beberapa POST sekaligus (curl_multi) untuk menguji race condition. */
function parallel_posts(array $requests): array
{
    $multi = curl_multi_init();
    foreach ($requests as [$client, $path, $fields]) {
        $client->prepare('POST', $path, $fields + ['_csrf' => $client->csrf]);
        curl_multi_add_handle($multi, $client->handle());
    }
    do {
        $status = curl_multi_exec($multi, $running);
        if ($running > 0) {
            curl_multi_select($multi, 1.0);
        }
    } while ($running > 0 && $status === CURLM_OK);

    $responses = [];
    foreach ($requests as [$client]) {
        $responses[] = $client->absorb(curl_multi_getcontent($client->handle()));
        curl_multi_remove_handle($multi, $client->handle());
    }
    return $responses;
}

/* ------------------------------- Assertion ------------------------------- */

final class TestFailure extends RuntimeException
{
}

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new TestFailure($message);
    }
}

function check_status(Resp $resp, int $expected, string $context): void
{
    check($resp->status === $expected, "{$context}: status {$resp->status}, diharapkan {$expected}");
}

function check_redirect(Resp $resp, string $prefix, string $context): void
{
    check(
        $resp->status === 303 && str_starts_with($resp->location(), $prefix),
        "{$context}: diharapkan redirect ke {$prefix}, dapat {$resp->status} {$resp->location()}"
    );
}

$GLOBALS['__results'] = [];

function test(string $name, callable $body): void
{
    $start = microtime(true);
    try {
        $body();
        $GLOBALS['__results'][] = [$name, true, ''];
        printf("  PASS  %s (%.1fs)\n", $name, microtime(true) - $start);
    } catch (Throwable $error) {
        $message = $error instanceof TestFailure ? $error->getMessage() : get_class($error) . ': ' . $error->getMessage();
        $GLOBALS['__results'][] = [$name, false, $message];
        printf("  FAIL  %s\n        %s\n", $name, $message);
    }
}

/* -------------------------------- Server --------------------------------- */

function start_server(int $port, array $env, string $logFile): mixed
{
    $command = [PHP_BINARY, '-S', "127.0.0.1:{$port}", '-t', APP_DIR . '/public', APP_DIR . '/public/index.php'];
    file_put_contents($logFile, '');
    $process = proc_open(
        $command,
        [0 => ['pipe', 'r'], 1 => ['file', $logFile, 'a'], 2 => ['file', $logFile, 'a']],
        $pipes,
        APP_DIR,
        $env + ['PATH' => (string) getenv('PATH')]
    );
    if (!is_resource($process)) {
        throw new RuntimeException("Server port {$port} gagal dijalankan");
    }
    for ($i = 0; $i < 100; $i++) {
        $socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1);
        if ($socket !== false) {
            fclose($socket);
            return $process;
        }
        usleep(100_000);
    }
    throw new RuntimeException("Server port {$port} tidak merespons");
}

/**
 * Hentikan server beserta worker-nya. Dengan PHP_CLI_SERVER_WORKERS, proses
 * induk tidak menghentikan worker saat menerima sinyal, jadi worker dicari
 * lewat pgrep (PID dari proc_get_status, bukan input pengguna).
 */
function stop_server(mixed $process): void
{
    $pid = (int) (proc_get_status($process)['pid'] ?? 0);
    if ($pid > 0 && PHP_OS_FAMILY !== 'Windows') {
        $children = [];
        exec('pgrep -P ' . $pid, $children);
        $children = array_filter(array_map('intval', $children));
        if ($children !== []) {
            exec('kill ' . implode(' ', $children));
        }
    }
    proc_terminate($process);
    proc_close($process);
}

function free_port(): int
{
    $socket = stream_socket_server('tcp://127.0.0.1:0');
    $name = stream_socket_get_name($socket, false);
    fclose($socket);
    return (int) substr((string) strrchr((string) $name, ':'), 1);
}

/* ------------------------------- Database -------------------------------- */

function split_sql(string $sql): array
{
    $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? '';
    return array_values(array_filter(array_map('trim', preg_split('/;\s*(\n|$)/', $sql) ?: []), static fn ($s) => $s !== ''));
}

function dbv(string $sql, array $params = []): mixed
{
    $stmt = $GLOBALS['__testdb']->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchColumn();
}

function dbrow(string $sql, array $params = []): ?array
{
    $stmt = $GLOBALS['__testdb']->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row === false ? null : $row;
}

function dbexec(string $sql, array $params = []): int
{
    $stmt = $GLOBALS['__testdb']->prepare($sql);
    $stmt->execute($params);
    return $stmt->rowCount();
}
