<?php
require_once __DIR__ . '/../includes/voiceover_audio.php';
$admin = require_admin();
session_write_close();
if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
    header('Allow: GET, HEAD');
    http_response_code(405);
    exit;
}
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$query = main_database()->prepare("SELECT audio_file, audio_format, audio_bytes FROM voiceover_generations
    WHERE id=? AND admin_id=? AND status='ready'");
$query->execute([$id ?: 0, $admin['id']]);
$clip = $query->fetch(PDO::FETCH_ASSOC);
if (!$clip || !preg_match('/\A[a-f0-9]{32}\.(wav|mp3)\z/', $clip['audio_file'])
    || !in_array($clip['audio_format'], ['wav', 'mp3'], true)) {
    http_response_code(404);
    exit;
}
try {
    $path = private_asset_file(voiceover_directory(), $clip['audio_file']);
} catch (InvalidArgumentException $error) {
    $path = null;
}
stream_private_asset($path, $clip['audio_format'] === 'wav' ? 'audio/wav' : 'audio/mpeg',
    (int) $clip['audio_bytes'], 'voiceover-' . $id . '.' . $clip['audio_format']);
