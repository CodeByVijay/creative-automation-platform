<?php
require_once __DIR__ . '/../includes/private_assets.php';
$admin = require_admin();
session_write_close();
if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
    header('Allow: GET, HEAD');
    http_response_code(405);
    exit;
}
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$query = main_database()->prepare('SELECT file_name,mime,bytes FROM media_assets WHERE id=? AND admin_id=?');
$query->execute([$id ?: 0, $admin['id']]);
$asset = $query->fetch(PDO::FETCH_ASSOC);
if (!$asset || !in_array($asset['mime'], ['image/jpeg', 'image/png', 'image/webp', 'video/mp4'], true)) {
    http_response_code(404);
    exit;
}
try {
    $path = private_asset_file(private_asset_directory('media'), $asset['file_name']);
} catch (InvalidArgumentException $error) {
    $path = null;
}
stream_private_asset($path, $asset['mime'], (int) $asset['bytes'], 'media-' . $id . '.' . pathinfo($asset['file_name'], PATHINFO_EXTENSION));
