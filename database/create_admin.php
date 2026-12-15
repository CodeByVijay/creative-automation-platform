<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden');
}
require_once dirname(__DIR__) . '/includes/auth.php';

if ($argc !== 3) {
    fwrite(STDERR, "Usage: php database/create_admin.php EMAIL 'FULL NAME'\n");
    exit(1);
}
$email = strtolower(trim($argv[1]));
$name = trim($argv[2]);
if (!valid_admin_email($email) || $name === '' || mb_strlen($name, 'UTF-8') > 120 || !mb_check_encoding($name, 'UTF-8')) {
    fwrite(STDERR, "Enter a valid email and a name of up to 120 characters.\n");
    exit(1);
}

$interactive = stream_isatty(STDIN);
if ($interactive && (!function_exists('system') || system('stty -echo', $status) === false || $status !== 0)) {
    fwrite(STDERR, "The terminal cannot hide password input.\n");
    exit(1);
}
try {
    if ($interactive) {
        fwrite(STDERR, 'Password: ');
    }
    $password = rtrim((string) fgets(STDIN), "\r\n");
    if ($interactive) {
        fwrite(STDERR, "\nConfirm password: ");
    }
    $confirmation = rtrim((string) fgets(STDIN), "\r\n");
} finally {
    if ($interactive) {
        system('stty echo');
        fwrite(STDERR, "\n");
    }
}
if (!valid_admin_password($password) || $password !== $confirmation) {
    fwrite(STDERR, "Passwords must match and contain at least 14 characters and at most 72 bytes.\n");
    exit(1);
}

try {
    $db = main_database();
    $db->beginTransaction();
    $create = $db->prepare('INSERT INTO admin_users (name, email, password_hash) VALUES (?, ?, ?)');
    $create->execute([$name, $email, password_hash($password, PASSWORD_BCRYPT, STUDIO_PASSWORD_OPTIONS)]);
    $id = (int) $db->lastInsertId();
    audit_change($db, $id, 'created', 'admin_user', $id, ['name', 'email', 'password']);
    $db->commit();
    fwrite(STDOUT, "Administrator created.\n");
} catch (Throwable $error) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }
    fwrite(STDERR, "Administrator could not be created. Check the private configuration, schema and email availability.\n");
    exit(1);
}
