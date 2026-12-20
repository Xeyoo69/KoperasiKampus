<?php
declare(strict_types=1);

/**
 * Fondasi semua endpoint: konfigurasi, koneksi DB, JSON, sesi/login, validasi, galat.
 */

class ApiError extends Exception
{
    public int $status;
    public string $kode;
    public array $detail;

    public function __construct(int $status, string $kode, string $pesan, array $detail = [])
    {
        parent::__construct($pesan);
        $this->status = $status;
        $this->kode = $kode;
        $this->detail = $detail;
    }
}

function config(): array
{
    static $cfg = null;
    if ($cfg === null) {
        $cfg = require __DIR__ . '/../config/config.php';
    }
    return $cfg;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }
    $c = config()['db'];
    $testDsn = getenv('KOPERASI_TEST_DSN'); // hanya untuk tes lokal (SQLite)
    if ($testDsn) {
        $pdo = new PDO($testDsn);
    } else {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $c['host'], (int)$c['port'], $c['name'], $c['charset']);
        $pdo = new PDO($dsn, $c['user'], $c['pass']);
        $pdo->exec("SET time_zone = '+07:00'");
    }
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    return $pdo;
}

/** Akhiran penguncian baris (kosong di SQLite yang hanya dipakai untuk tes). */
function for_update(): string
{
    return db()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

// ---------------------------------------------------------------- Keluaran JSON

function send_json(int $status, array $payload): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
    exit;
}

function ok($data, int $status = 200): void
{
    send_json($status, ['ok' => true, 'data' => $data]);
}

function fail(int $status, string $kode, string $pesan, array $detail = []): void
{
    $err = ['kode' => $kode, 'pesan' => $pesan];
    if ($detail) {
        $err['detail'] = $detail;
    }
    send_json($status, ['ok' => false, 'error' => $err]);
}

function api_boot(): void
{
    date_default_timezone_set(config()['timezone']);
    ini_set('display_errors', '0');
    error_reporting(E_ALL);

    set_exception_handler(function (Throwable $e) {
        if ($e instanceof ApiError) {
            fail($e->status, $e->kode, $e->getMessage(), $e->detail);
        }
        error_log('[koperasi] ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
        fail(500, 'galat_server', 'Terjadi galat pada server. Coba lagi atau hubungi pengurus.');
    });
    set_error_handler(function ($no, $str, $file, $line) {
        if (!(error_reporting() & $no)) {
            return false;
        }
        throw new ErrorException($str, 0, $no, $file, $line);
    });
}

/**
 * Mulai endpoint: cek metode, Content-Type untuk metode tulis, dan login.
 */
function api_start(array $methods, bool $login = true, bool $needJson = true): string
{
    api_boot();
    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    if (!in_array($method, $methods, true)) {
        header('Allow: ' . implode(', ', $methods));
        throw new ApiError(405, 'metode_salah', 'Metode ' . $method . ' tidak didukung. Gunakan: ' . implode(', ', $methods) . '.');
    }
    if ($needJson && in_array($method, ['POST', 'PUT', 'PATCH'], true)) {
        $ct = strtolower($_SERVER['CONTENT_TYPE'] ?? '');
        if (strpos($ct, 'application/json') !== 0) {
            throw new ApiError(415, 'content_type_salah', 'Content-Type harus application/json.');
        }
    }
    start_session();
    if ($login) {
        require_login();
    }
    return $method;
}

// ---------------------------------------------------------------- Sesi & login

function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_name('KOPERASI_SESI');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']),
    ]);
    session_start();
}

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function require_login(): array
{
    $u = current_user();
    if (!$u) {
        throw new ApiError(401, 'belum_login', 'Anda belum masuk. Silakan login dulu.');
    }
    return $u;
}

// ---------------------------------------------------------------- Input & validasi

function body_json(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $data = json_decode($raw, true);
    if (!is_array($data) || json_last_error() !== JSON_ERROR_NONE) {
        throw new ApiError(400, 'json_rusak', 'Isi permintaan bukan JSON yang valid.');
    }
    return $data;
}

class Validator
{
    public array $errors = [];
    private array $data;

    public function __construct(array $data)
    {
        $this->data = $data;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->data);
    }

    public function string(string $key, int $min, int $max, bool $required = true): ?string
    {
        if (!$this->has($key) || $this->data[$key] === null) {
            if ($required) {
                $this->errors[$key] = 'Wajib diisi.';
            }
            return null;
        }
        $v = $this->data[$key];
        if (!is_string($v)) {
            $this->errors[$key] = 'Harus berupa teks.';
            return null;
        }
        $v = trim(preg_replace('/\s+/u', ' ', $v) ?? $v);
        $len = mb_strlen($v);
        if ($len < $min || $len > $max) {
            $this->errors[$key] = $min > 0 ? "Panjang harus $min-$max karakter." : "Maksimal $max karakter.";
            return null;
        }
        return $v;
    }

    public function int(string $key, int $min, int $max, bool $required = true, ?int $default = null): ?int
    {
        if (!$this->has($key) || $this->data[$key] === null || $this->data[$key] === '') {
            if ($required) {
                $this->errors[$key] = 'Wajib diisi.';
            }
            return $default;
        }
        $v = $this->data[$key];
        if (is_string($v) && preg_match('/^-?\d+$/', $v)) {
            $v = (int)$v;
        }
        if (!is_int($v)) {
            $this->errors[$key] = 'Harus berupa bilangan bulat.';
            return null;
        }
        if ($v < $min || $v > $max) {
            $this->errors[$key] = "Harus antara $min dan $max.";
            return null;
        }
        return $v;
    }

    public function check(): void
    {
        if ($this->errors) {
            throw new ApiError(422, 'validasi_gagal', 'Data tidak valid. Periksa kembali isian Anda.', $this->errors);
        }
    }
}

function query_int(string $key, bool $required = false): ?int
{
    if (!isset($_GET[$key]) || $_GET[$key] === '') {
        if ($required) {
            throw new ApiError(422, 'validasi_gagal', "Parameter $key wajib diisi.", [$key => 'Wajib diisi.']);
        }
        return null;
    }
    if (!preg_match('/^\d{1,10}$/', (string)$_GET[$key])) {
        throw new ApiError(422, 'validasi_gagal', "Parameter $key harus bilangan bulat positif.", [$key => 'Harus bilangan bulat positif.']);
    }
    return (int)$_GET[$key];
}

/** Escape % _ dan ! untuk LIKE ... ESCAPE '!' */
function like_escape(string $s): string
{
    return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $s);
}
