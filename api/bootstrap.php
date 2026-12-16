<?php
declare(strict_types=1);

/**
 * Synbarq backend bootstrap: configuration, database, HTTP helpers,
 * admin session/auth, rate limiting and structured logging.
 *
 * Every API entry point starts with: require __DIR__ . '/../bootstrap.php';
 */

define('APP_ROOT', dirname(__DIR__));

final class Config
{
    private static array $values = [];

    public static function get(string $key, ?string $default = null): ?string
    {
        if (array_key_exists($key, self::$values)) {
            return self::$values[$key];
        }
        $value = getenv($key);
        if ($value === false || $value === '') {
            $value = $default;
        }
        return self::$values[$key] = $value;
    }

    /** Loads KEY=value pairs from .env without overriding real environment variables. */
    public static function loadEnvFile(string $path): void
    {
        if (!is_readable($path)) {
            return;
        }
        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
                continue;
            }
            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value, " \t\"'");
            if ($key !== '' && getenv($key) === false) {
                putenv("{$key}={$value}");
            }
        }
    }
}

Config::loadEnvFile(APP_ROOT . '/.env');

final class Db
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            Config::get('DB_HOST', '127.0.0.1'),
            Config::get('DB_PORT', '3306'),
            Config::get('DB_NAME', 'synbarq')
        );
        try {
            self::$pdo = new PDO(
                $dsn,
                Config::get('DB_USER', 'synbarq'),
                Config::get('DB_PASSWORD', ''),
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]
            );
        } catch (PDOException $e) {
            Log::event('db_connect_failed', ['error' => $e->getMessage()]);
            Http::error(503, 'service_unavailable', 'The service is temporarily unavailable.');
        }
        return self::$pdo;
    }
}

final class Log
{
    public static function event(string $event, array $context = []): void
    {
        $line = [
            'ts' => gmdate('c'),
            'event' => $event,
            'request_id' => Http::requestId(),
            'method' => $_SERVER['REQUEST_METHOD'] ?? null,
            'path' => $_SERVER['REQUEST_URI'] ?? null,
        ] + $context;
        error_log(json_encode($line, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }
}

final class Http
{
    private static string $requestId = '';

    public static function requestId(): string
    {
        if (self::$requestId === '') {
            $incoming = $_SERVER['HTTP_X_REQUEST_ID'] ?? '';
            self::$requestId = preg_match('/^[A-Za-z0-9\-]{8,64}$/', $incoming) === 1
                ? $incoming
                : bin2hex(random_bytes(8));
        }
        return self::$requestId;
    }

    public static function isHttps(): bool
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    }

    public static function allowMethod(string ...$allowed): void
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        if (!in_array($method, $allowed, true)) {
            header('Allow: ' . implode(', ', $allowed));
            self::error(405, 'method_not_allowed', 'This endpoint only accepts ' . implode(', ', $allowed) . '.');
        }
    }

    /** Decodes a JSON request body; rejects anything that is not JSON. */
    public static function jsonBody(): array
    {
        $type = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]));
        if ($type !== 'application/json') {
            self::error(415, 'unsupported_media_type', 'Send the body as application/json.');
        }
        $raw = file_get_contents('php://input');
        if ($raw === false || trim($raw) === '') {
            self::error(400, 'invalid_body', 'A JSON body is required.');
        }
        try {
            $body = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            self::error(400, 'invalid_json', 'The request body is not valid JSON.');
        }
        if (!is_array($body)) {
            self::error(400, 'invalid_body', 'The JSON body must be an object.');
        }
        return $body;
    }

    public static function json(int $status, array $payload): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Request-Id: ' . self::requestId());
        header('X-Content-Type-Options: nosniff');
        echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    public static function ok(array $data, int $status = 200): never
    {
        self::json($status, ['data' => $data, 'request_id' => self::requestId()]);
    }

    public static function error(int $status, string $code, string $message, ?array $details = null): never
    {
        $error = ['code' => $code, 'message' => $message];
        if ($details !== null) {
            $error['details'] = $details;
        }
        self::json($status, ['error' => $error, 'request_id' => self::requestId()]);
    }

    public static function input(array $body, string $key): ?string
    {
        $value = $body[$key] ?? null;
        if ($value === null) {
            return null;
        }
        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            self::error(422, 'validation_failed', 'Some fields are invalid.', [$key => ['Must be a string.']]);
        }
        return trim((string) $value);
    }
}

final class Validate
{
    /** Returns a field => [messages] map; empty means valid. */
    public static function contact(array $body): array
    {
        $errors = [];
        $name = Http::input($body, 'name') ?? '';
        $email = Http::input($body, 'email') ?? '';
        $company = Http::input($body, 'company') ?? '';
        $message = Http::input($body, 'message') ?? '';

        $len = mb_strlen($name);
        if ($len < 2 || $len > 120) {
            $errors['name'][] = 'Enter your name (2 to 120 characters).';
        }
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($email) > 190) {
            $errors['email'][] = 'Enter a valid email address.';
        }
        if (mb_strlen($company) > 190) {
            $errors['company'][] = 'Company name must be 190 characters or fewer.';
        }
        $msgLen = mb_strlen($message);
        if ($msgLen < 10) {
            $errors['message'][] = 'Tell us a little more (at least 10 characters).';
        } elseif ($msgLen > 5000) {
            $errors['message'][] = 'Keep the message under 5000 characters.';
        }
        return $errors;
    }
}

final class Limit
{
    /** Fixed-window counter. Returns false when the caller is over the limit for this window. */
    public static function hit(string $bucket, int $max, int $windowSeconds): bool
    {
        $windowStart = intdiv(time(), $windowSeconds) * $windowSeconds;
        $stmt = Db::pdo()->prepare(
            'INSERT INTO rate_limits (bucket, window_start, hits) VALUES (?, ?, 1)
             ON DUPLICATE KEY UPDATE
               hits = IF(window_start = VALUES(window_start), LAST_INSERT_ID(hits + 1), LAST_INSERT_ID(1)),
               window_start = VALUES(window_start)'
        );
        $stmt->execute([$bucket, $windowStart]);
        $hits = (int) Db::pdo()->lastInsertId();
        return $hits <= $max;
    }

    public static function retryAfter(int $windowSeconds): int
    {
        return $windowSeconds - (time() % $windowSeconds);
    }
}

final class Auth
{
    private const IDLE_TIMEOUT = 1800;

    public static function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $secure = match (Config::get('COOKIE_SECURE', 'auto')) {
            '1' => true,
            '0' => false,
            default => Http::isHttps(),
        };
        session_name('synbarq_admin');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'httponly' => true,
            'secure' => $secure,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    public static function login(int $adminId): void
    {
        self::startSession();
        session_regenerate_id(true);
        $_SESSION = ['admin_id' => $adminId, 'last_seen' => time(), 'csrf' => bin2hex(random_bytes(32))];
    }

    public static function admin(): ?array
    {
        self::startSession();
        $id = $_SESSION['admin_id'] ?? null;
        if (!is_int($id)) {
            return null;
        }
        if (time() - (int) ($_SESSION['last_seen'] ?? 0) > self::IDLE_TIMEOUT) {
            self::logout();
            return null;
        }
        $stmt = Db::pdo()->prepare('SELECT id, email, name, last_login_at FROM admins WHERE id = ?');
        $stmt->execute([$id]);
        $admin = $stmt->fetch();
        if (!$admin) {
            self::logout();
            return null;
        }
        $_SESSION['last_seen'] = time();
        $admin['csrf_token'] = $_SESSION['csrf'] ?? '';
        return $admin;
    }

    public static function requireAdmin(string $method): array
    {
        $admin = self::admin();
        if ($admin === null) {
            Http::error(401, 'unauthenticated', 'Sign in to continue.');
        }
        if (!in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) {
            $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
            if (!is_string($token) || !hash_equals($admin['csrf_token'], $token)) {
                Http::error(403, 'csrf_failed', 'Missing or invalid CSRF token. Reload the page and try again.');
            }
        }
        return $admin;
    }

    public static function logout(): void
    {
        self::startSession();
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $p['path'],
                'httponly' => true,
                'secure' => $p['secure'],
                'samesite' => 'Lax',
            ]);
        }
        session_destroy();
    }

    public static function clientIpHash(): string
    {
        $ip = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '';
        $ip = trim(explode(',', $ip)[0]);
        return hash('sha256', $ip . '|' . Config::get('APP_SALT', 'synbarq'));
    }
}

// Anything fatal becomes a JSON error instead of an HTML stack trace.
set_exception_handler(function (Throwable $e): void {
    Log::event('unhandled_exception', ['exception' => $e::class, 'error' => $e->getMessage()]);
    Http::error(500, 'internal_error', 'Something went wrong. Please try again.');
});
ini_set('display_errors', '0');
