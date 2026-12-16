<?php
require_once __DIR__ . '/../includes/render_jobs.php';

$admin = require_admin();
session_write_close();
if (!in_array($_SERVER['REQUEST_METHOD'], ['GET','HEAD'], true)) {
    header('Allow: GET, HEAD');
    http_response_code(405);
    exit;
}
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0;
$query = main_database()->prepare("SELECT id,status,output_dir,output_bytes,thumbnail_bytes,
    JSON_UNQUOTE(JSON_EXTRACT(snapshot,'$.encoding.render_output_folder')) AS folder
    FROM render_jobs WHERE id=? AND admin_id=? AND status='completed'");
$query->execute([$id, $admin['id']]);
$job = $query->fetch(PDO::FETCH_ASSOC);
$thumbnail = ($_GET['thumbnail'] ?? '') === '1';
stream_private_asset($job ? render_output_file($job, $thumbnail) : null, $thumbnail ? 'image/jpeg' : 'video/mp4',
    (int) ($job[$thumbnail ? 'thumbnail_bytes' : 'output_bytes'] ?? 0), 'creativeops-video-' . $id . ($thumbnail ? '.jpg' : '.mp4'));
