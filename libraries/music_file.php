<?php
require_once __DIR__ . '/../includes/private_assets.php';
$admin = require_admin();
session_write_close();
if (!in_array($_SERVER['REQUEST_METHOD'], ['GET','HEAD'], true)) {
    header('Allow: GET, HEAD');
    http_response_code(405);
    exit;
}
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0;
$query = main_database()->prepare('SELECT file_name,bytes FROM render_music WHERE id=? AND admin_id=?');
$query->execute([$id, $admin['id']]);
$track = $query->fetch(PDO::FETCH_ASSOC);
$path = null;
if ($track) {
    try {
        $path = private_asset_file(private_asset_directory('music'), $track['file_name']);
    } catch (InvalidArgumentException $error) {
        $path = null;
    }
}
$wav = $path && str_ends_with($path, '.wav');
stream_private_asset($path, $wav ? 'audio/wav' : 'audio/mpeg', (int) ($track['bytes'] ?? 0), 'music-' . $id . ($wav ? '.wav' : '.mp3'));
