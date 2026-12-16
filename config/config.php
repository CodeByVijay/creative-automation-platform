<?php
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}
if (defined('CREATIVEOPS_CONFIG_LOADED')) {
    return;
}
define('CREATIVEOPS_CONFIG_LOADED', true);

// Application Identity
define('APP_NAME', 'CreativeOps Studio');
define('APP_TAGLINE', 'AI-Powered Creative Automation Platform');
define('APP_VERSION', '0.2.2');
define('STORAGE_PATH', dirname(__DIR__) . '/storage');
define('LOGS_PATH', STORAGE_PATH . '/logs');

// Dynamic Base Path Detection (works in subdirectories like /creativeops-studio and root subdomains)
$docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : '';
$appRoot = realpath(dirname(__DIR__));
$detectedBasePath = '';

if ($docRoot && $appRoot && ($appRoot === $docRoot || strpos($appRoot, rtrim($docRoot, '/') . '/') === 0)) {
    $relative = str_replace('\\', '/', substr($appRoot, strlen($docRoot)));
    $detectedBasePath = $relative === '' ? '' : '/' . ltrim($relative, '/');
}

define('BASE_PATH', rtrim($detectedBasePath, '/'));

if (PHP_SAPI !== 'cli') {
    ini_set('display_errors', '0');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: no-referrer');
}
