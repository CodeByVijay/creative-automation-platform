<?php
require_once __DIR__ . '/../includes/render_config.php';

$admin = require_admin();
session_write_close();
header('Content-Type: application/json; charset=UTF-8');
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit;
}
try {
    $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0;
    $db = main_database();
    $query = $db->prepare("SELECT audio_file AS file_name,audio_bytes AS bytes FROM voiceover_generations
        WHERE id=? AND admin_id=? AND selected=1 AND status='ready' AND kind='voiceover'");
    $query->execute([$id, $admin['id']]);
    $clip = $query->fetch(PDO::FETCH_ASSOC);
    if (!$clip) {
        http_response_code(404);
        exit('{}');
    }
    $settings = render_configuration($db);
    $path = render_checked_asset('voiceovers', $clip, 'The selected voiceover file is unavailable.');
    // Cache peaks measured from a bounded mono PCM decode.
    $directory = private_asset_directory('voice-peaks', true);
    $cache = $directory . '/' . hash('sha256', $clip['file_name'] . ':' . filesize($path) . ':' . filemtime($path)) . '.json';
    if (!is_link($cache) && is_file($cache) && filesize($cache) < 2048) {
        $saved = json_decode((string) file_get_contents($cache), true);
        if (is_array($saved['peaks'] ?? null)) exit(json_encode($saved, JSON_THROW_ON_ERROR));
    }
    $binary = render_binary('ffmpeg', $settings['render_ffmpeg']);
    $lock = private_asset_lock('voice-peaks');
    // 180 seconds at 600 Hz yields at most 216,000 bytes of PCM.
    $pcm = render_process(array_merge([$binary, '-v', 'error', '-nostdin'], render_input($path),
        ['-map', '0:a:0', '-t', '180', '-ac', '1', '-ar', '600', '-f', 's16le', 'pipe:1']), null, microtime(true) + 5);
    $samples = unpack('v*', $pcm);
    if (!$samples) throw new InvalidArgumentException('The waveform is unavailable.');
    $size = max(1, (int) ceil(count($samples) / 80));
    $peaks = [];
    foreach (array_chunk($samples, $size) as $window) {
        $peak = 0;
        foreach ($window as $sample) $peak = max($peak, abs($sample > 32767 ? $sample - 65536 : $sample));
        $peaks[] = round($peak / 32768, 3);
    }
    $json = json_encode(['peaks' => $peaks], JSON_THROW_ON_ERROR);
    if (!is_link($cache)) @file_put_contents($cache, $json, LOCK_EX);
    fclose($lock);
    echo $json;
} catch (Throwable $error) {
    http_response_code(422);
    echo '{}';
}
