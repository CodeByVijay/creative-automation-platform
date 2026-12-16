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
$file = @fopen(voiceover_directory() . '/' . $clip['audio_file'], 'rb');
if ($file === false) {
    http_response_code(404);
    exit;
}
$size = (int) fstat($file)['size'];
if ($size !== (int) $clip['audio_bytes'] || $size <= 0) {
    fclose($file);
    http_response_code(404);
    exit;
}
$start = 0;
$end = $size - 1;
header('Accept-Ranges: bytes');
if (isset($_SERVER['HTTP_RANGE'])) {
    $valid = preg_match('/\Abytes=(\d{0,16})-(\d{0,16})\z/', $_SERVER['HTTP_RANGE'], $range);
    if ($valid && $range[1] !== '') {
        $start = (int) $range[1];
        if ($range[2] !== '') $end = min($end, (int) $range[2]);
    } elseif ($valid && (int) $range[2] > 0) {
        $start = max(0, $size - (int) $range[2]);
    } else {
        $valid = false;
    }
    if (!$valid || $start > $end) {
        fclose($file);
        header('Content-Range: bytes */' . $size);
        http_response_code(416);
        exit;
    }
    http_response_code(206);
    header("Content-Range: bytes $start-$end/$size");
}
$attachment = ($_GET['download'] ?? '') === '1' ? 'attachment' : 'inline';
header('Content-Type: ' . ($clip['audio_format'] === 'wav' ? 'audio/wav' : 'audio/mpeg'));
header('Content-Disposition: ' . $attachment . '; filename="voiceover-' . $id . '.' . $clip['audio_format'] . '"');
header('Content-Length: ' . ($end - $start + 1));
if ($_SERVER['REQUEST_METHOD'] !== 'HEAD') {
    fseek($file, $start);
    $remaining = $end - $start + 1;
    while ($remaining > 0 && !feof($file) && !connection_aborted()) {
        $data = fread($file, min(65536, $remaining));
        if ($data === false || $data === '') break;
        echo $data;
        $remaining -= strlen($data);
    }
}
fclose($file);
