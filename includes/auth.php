<?php
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once __DIR__ . '/functions.php';

const STUDIO_IDLE_LIMIT = 1800;
const STUDIO_SESSION_LIMIT = 28800;
const STUDIO_PASSWORD_OPTIONS = ['cost' => 12];

if (PHP_SAPI !== 'cli') {
    set_exception_handler(function (Throwable $error): void {
        error_log('CreativeOps request failed (' . get_class($error) . ').');
        http_response_code(503);
        header('Content-Type: text/plain; charset=UTF-8');
        exit('CreativeOps Studio is temporarily unavailable.');
    });
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_cookies', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.gc_maxlifetime', (string) STUDIO_SESSION_LIMIT);
    ini_set('session.use_trans_sid', '0');
    $sessionDir = STORAGE_PATH . '/sessions';
    if (!is_dir($sessionDir) && is_writable(STORAGE_PATH)) {
        @mkdir($sessionDir, 0750, true);
    }
    if (is_dir($sessionDir) && is_writable($sessionDir)) {
        session_save_path($sessionDir);
    }
    session_name('creativeops_session');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => app_url(),
        'secure' => !empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    if (!session_start()) {
        throw new RuntimeException('Session unavailable.');
    }
    header('Cache-Control: no-store, private');
}

function post_value(string $key): string
{
    return isset($_POST[$key]) && is_string($_POST[$key]) ? $_POST[$key] : '';
}

function redirect_to(string $path): void
{
    header('Location: ' . app_url($path), true, 303);
    exit;
}

function csrf_field(): void
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    echo '<input type="hidden" name="csrf_token" value="' . e($_SESSION['csrf']) . '">';
}

function require_csrf(): void
{
    if (empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], post_value('csrf_token'))) {
        http_response_code(403);
        exit('This form has expired. Reload the page and try again.');
    }
}

function clear_studio_session(): void
{
    $_SESSION = [];
    $cookie = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires' => time() - 3600, 'path' => $cookie['path'], 'secure' => $cookie['secure'],
        'httponly' => true, 'samesite' => 'Lax',
    ]);
    session_destroy();
}

function signed_in_admin(array $resume = []): ?array
{
    static $admin;
    if (empty($_SESSION['admin_id'])) {
        return null;
    }
    $now = time();
    if ($now - $_SESSION['last_seen'] >= STUDIO_IDLE_LIMIT || $now - $_SESSION['signed_in_at'] >= STUDIO_SESSION_LIMIT) {
        clear_studio_session();
        redirect_to('index.php?' . http_build_query(['expired' => 1] + $resume));
    }
    if ($admin === null) {
        $query = main_database()->prepare('SELECT id, name, email, auth_version FROM admin_users WHERE id = ? AND active = 1');
        $query->execute([$_SESSION['admin_id']]);
        $admin = $query->fetch(PDO::FETCH_ASSOC);
        if (!$admin || (int) $admin['auth_version'] !== $_SESSION['auth_version']) {
            clear_studio_session();
            redirect_to('index.php?' . http_build_query(['expired' => 1] + $resume));
        }
    }
    $_SESSION['last_seen'] = $now;
    return $admin;
}

function require_admin(array $resume = []): array
{
    $admin = signed_in_admin($resume);
    if ($admin === null) {
        redirect_to('index.php' . ($resume ? '?' . http_build_query($resume) : ''));
    }
    return $admin;
}

function admin_initial(array $admin): string
{
    return mb_strtoupper(mb_substr($admin['name'], 0, 1, 'UTF-8'), 'UTF-8');
}

function valid_admin_email(string $email): bool
{
    return strlen($email) <= 254 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function valid_admin_password(string $password): bool
{
    return strlen($password) <= 72 && strpos($password, "\0") === false && mb_strlen($password, 'UTF-8') >= 8;
}

function reserve_login_attempt(PDO $db, string $email): bool
{
    $key = base64_decode(private_config()['encryption_key'], true);
    $buckets = [
        ['ip:' . ($_SERVER['REMOTE_ADDR'] ?? ''), 25],
        ['account:' . $email, 8],
    ];
    $db->beginTransaction();
    try {
        $write = $db->prepare('INSERT INTO login_attempts (bucket, attempts, expires_at)
            VALUES (?, 1, UTC_TIMESTAMP() + INTERVAL 15 MINUTE)
            ON DUPLICATE KEY UPDATE attempts = IF(expires_at <= UTC_TIMESTAMP(), 1, LEAST(attempts + 1, 1000)),
            expires_at = IF(expires_at <= UTC_TIMESTAMP(), UTC_TIMESTAMP() + INTERVAL 15 MINUTE, expires_at)');
        $read = $db->prepare('SELECT attempts FROM login_attempts WHERE bucket = ?');
        $allowed = true;
        foreach ($buckets as [$scope, $limit]) {
            $bucket = hash_hmac('sha256', $scope, $key);
            $write->execute([$bucket]);
            $read->execute([$bucket]);
            $allowed = $read->fetchColumn() <= $limit && $allowed;
            // Avoid creating unlimited account buckets from an already blocked address.
            if (!$allowed) {
                break;
            }
        }
        $db->commit();
    } catch (Throwable $error) {
        $db->rollBack();
        throw $error;
    }
    if (random_int(1, 100) === 1) {
        $db->prepare('DELETE FROM login_attempts WHERE expires_at < UTC_TIMESTAMP() LIMIT 1000')->execute();
    }
    return $allowed;
}

function login_admin(PDO $db, string $email, string $password): bool
{
    $find = $db->prepare('SELECT id, password_hash, auth_version, active FROM admin_users WHERE email = ?');
    $find->execute([$email]);
    $user = $find->fetch(PDO::FETCH_ASSOC);
    // A password hash with no corresponding account keeps unknown-email checks comparable.
    $hash = $user['password_hash'] ?? '$2y$12$Crviw3NEz8F4dWilj49.KeFNtpPkL9bu8UvI7LOcQMmp//RRACPxW';
    if (!password_verify($password, $hash) || !$user || !$user['active']) {
        return false;
    }
    if (!session_regenerate_id(true)) {
        throw new RuntimeException('Session regeneration failed.');
    }
    $_SESSION = [
        'admin_id' => (int) $user['id'], 'auth_version' => (int) $user['auth_version'],
        'signed_in_at' => time(), 'last_seen' => time(),
    ];
    return true;
}

function audit_change(PDO $db, int $actor, string $event, string $type, ?int $id, array $fields): void
{
    $query = $db->prepare('INSERT INTO activity_logs (admin_id, event_name, record_type, record_id, changed_fields)
        VALUES (?, ?, ?, ?, ?)');
    $query->execute([$actor, $event, $type, $id, json_encode(array_values($fields), JSON_THROW_ON_ERROR)]);
}

function flash_success(string $message): void
{
    $_SESSION['success'] = $message;
}
