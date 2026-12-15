<?php
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}

function private_config(): array
{
    static $config;
    if ($config !== null) {
        return $config;
    }
    $configuredPath = getenv('CREATIVEOPS_CONFIG_FILE');
    $path = $configuredPath ? realpath($configuredPath) : false;
    $documentRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
    $appRoot = dirname(__DIR__);
    if (!$path || !is_file($path) || !is_readable($path)
        || strpos($path, $appRoot . DIRECTORY_SEPARATOR) === 0
        || (PHP_SAPI !== 'cli' && (!$documentRoot
            || strpos($path, rtrim($documentRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR) === 0))) {
        throw new RuntimeException('Private configuration unavailable.');
    }

    $loaded = require $path;
    if (!is_array($loaded) || !isset($loaded['database'], $loaded['encryption_key'])
        || !is_array($loaded['database']) || !is_string($loaded['encryption_key'])
        || !function_exists('sodium_crypto_secretbox')
        || strlen((string) base64_decode($loaded['encryption_key'], true)) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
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

function connect_main_database(): PDO
{
    $settings = private_config()['database'];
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
