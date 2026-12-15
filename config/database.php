<?php
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}

function verify_http_protection_files(): void
{
    if (PHP_SAPI === 'cli') {
        return;
    }
    $appRoot = dirname(__DIR__);
    $required = [
        $appRoot . '/.htaccess',
        __DIR__ . '/.htaccess',
        $appRoot . '/storage/.htaccess',
        $appRoot . '/database/.htaccess',
    ];
    foreach ($required as $file) {
        if (!is_file($file)) {
            throw new RuntimeException('HTTP access protection files are missing.');
        }
    }
}

function private_config_candidates(): array
{
    $appRoot = dirname(__DIR__);
    $candidates = [
        $appRoot . '/config/private.php',
    ];

    // Optional legacy fallback for existing installations migrating from external storage.
    $envPath = getenv('CREATIVEOPS_CONFIG_FILE');
    if (is_string($envPath) && $envPath !== '') {
        $candidates[] = $envPath;
    }

    $docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? @realpath($_SERVER['DOCUMENT_ROOT']) : false;
    $bases = [];
    if ($docRoot) {
        $bases[] = dirname($docRoot);
        $bases[] = dirname($docRoot, 2);
    }
    $bases[] = dirname($appRoot);
    $bases[] = dirname($appRoot, 2);

    foreach (array_unique($bases) as $base) {
        if ($base !== '' && $base !== DIRECTORY_SEPARATOR) {
            $candidates[] = rtrim($base, DIRECTORY_SEPARATOR) . '/creativeops-storage/secrets/config.php';
        }
    }
    return $candidates;
}

function is_valid_encryption_key($key): bool
{
    if (!is_string($key) || $key === '' || !function_exists('sodium_crypto_secretbox')) {
        return false;
    }
    $decoded = base64_decode($key, true);
    return is_string($decoded) && strlen($decoded) === SODIUM_CRYPTO_SECRETBOX_KEYBYTES;
}

function load_raw_private_config(bool $reload = false): array
{
    static $cached;
    if ($reload) {
        $cached = null;
    }
    if ($cached !== null) {
        return $cached;
    }

    verify_http_protection_files();

    $path = false;
    foreach (private_config_candidates() as $candidate) {
        $resolved = @realpath($candidate);
        if (!$resolved || !@is_file($resolved) || !@is_readable($resolved)) {
            continue;
        }
        $path = $resolved;
        break;
    }

    if (!$path) {
        throw new RuntimeException('Private configuration unavailable.');
    }

    $loaded = require $path;
    if (!is_array($loaded) || !isset($loaded['database']) || !is_array($loaded['database'])) {
        throw new RuntimeException('Private configuration is invalid.');
    }

    $cached = ['path' => $path, 'data' => $loaded];
    return $cached;
}

function ensure_private_encryption_key(): string
{
    $raw = load_raw_private_config(true);
    $path = $raw['path'];
    $data = $raw['data'];
    $existing = $data['encryption_key'] ?? '';

    if (is_valid_encryption_key($existing)) {
        return $existing;
    }
    if (is_string($existing) && trim($existing) !== '') {
        throw new RuntimeException('Existing encryption key is invalid. Restore the original key rather than regenerating.');
    }
    if (!function_exists('sodium_crypto_secretbox')) {
        throw new RuntimeException('Sodium extension is required to generate the encryption key.');
    }

    $newKey = base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES));
    $data['encryption_key'] = $newKey;

    $content = "<?php\n"
        . "if (PHP_SAPI !== 'cli' && realpath(\$_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {\n"
        . "    http_response_code(403);\n"
        . "    exit('Forbidden');\n"
        . "}\n\n"
        . 'return ' . var_export($data, true) . ";\n";

    $dir = dirname($path);
    $written = false;
    if (is_writable($dir)) {
        $tmp = @tempnam($dir, 'priv_');
        if ($tmp !== false) {
            if (@file_put_contents($tmp, $content, LOCK_EX) !== false) {
                @chmod($tmp, 0600);
                if (@rename($tmp, $path)) {
                    $written = true;
                } else {
                    @unlink($tmp);
                }
            } else {
                @unlink($tmp);
            }
        }
    }
    if (!$written) {
        if (!is_writable($path) || @file_put_contents($path, $content, LOCK_EX) === false) {
            throw new RuntimeException('Private configuration file is not writable.');
        }
        @chmod($path, 0600);
    }

    if (function_exists('opcache_invalidate')) {
        @opcache_invalidate($path, true);
    }
    load_raw_private_config(true);
    private_config(true);

    return $newKey;
}

function private_config(bool $reload = false): array
{
    static $config;
    if ($reload) {
        $config = null;
    }
    if ($config !== null) {
        return $config;
    }

    $raw = load_raw_private_config($reload);
    $loaded = $raw['data'];
    if (!is_valid_encryption_key($loaded['encryption_key'] ?? null)) {
        throw new RuntimeException('Private configuration is invalid.');
    }

    $config = $loaded;
    return $config;
}

function mysql_connection_options(int $timeout, ?string $ca = null): array
{
    // PHP 8.5 deprecates the legacy PDO driver constants, which PHP 7.3 still needs.
    $prefix = class_exists('Pdo\\Mysql') ? 'Pdo\\Mysql::ATTR_' : 'PDO::MYSQL_ATTR_';
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_TIMEOUT => $timeout,
        constant($prefix . 'MULTI_STATEMENTS') => false,
        constant($prefix . 'LOCAL_INFILE') => false,
    ];
    if ($ca !== null) {
        $options[constant($prefix . 'SSL_CA')] = $ca;
        $options[constant($prefix . 'SSL_VERIFY_SERVER_CERT')] = true;
    }
    return $options;
}

function connect_main_database(bool $allowMissingKey = false): PDO
{
    $settings = $allowMissingKey
        ? load_raw_private_config()['data']['database']
        : private_config()['database'];

    if (!isset($settings['name'], $settings['username'], $settings['password'])
        || !preg_match('/\A[A-Za-z0-9_][A-Za-z0-9_-]{0,63}\z/', $settings['name'])) {
        throw new RuntimeException('Main database settings are invalid.');
    }
    $ca = null;
    if (!empty($settings['socket'])) {
        if ($settings['socket'][0] !== '/' || preg_match('/[;\x00-\x1f]/', $settings['socket'])) {
            throw new RuntimeException('Main database socket is invalid.');
        }
        $address = 'unix_socket=' . $settings['socket'];
    } else {
        $host = $settings['host'] ?? '';
        $port = filter_var($settings['port'] ?? 3306, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
        if (!preg_match('/\A[A-Za-z0-9.-]+\z/', $host) || !$port) {
            throw new RuntimeException('Main database address is invalid.');
        }
        if ($host !== 'localhost' && $host !== '127.0.0.1') {
            $ca = $settings['tls_ca'] ?? '';
            if (!is_string($ca) || !is_readable($ca)) {
                throw new RuntimeException('Main database TLS configuration is unavailable.');
            }
        }
        $address = 'host=' . $host . ';port=' . $port;
    }

    $db = new PDO('mysql:' . $address . ';dbname=' . $settings['name'] . ';charset=utf8mb4',
        $settings['username'], $settings['password'], mysql_connection_options(3, $ca));
    $db->prepare("SET time_zone = '+00:00'")->execute();
    return $db;
}

function main_database(): PDO
{
    static $db;
    if ($db === null) {
        $db = connect_main_database();
    }
    return $db;
}
