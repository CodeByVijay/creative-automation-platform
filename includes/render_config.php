<?php
require_once __DIR__ . '/private_assets.php';

class RenderProcessException extends InvalidArgumentException
{
    public function __construct(
        string $message,
        public readonly string $category = 'process_error',
        public readonly ?int $exitCode = null,
        public readonly ?int $signal = null,
        public readonly string $stderr = '',
        public readonly string $commandSummary = ''
    ) {
        parent::__construct($message);
    }
}

function render_sanitize_diagnostic(string $text): string
{
    $replacements = [];
    try {
        $privateRoot = private_asset_directory('', false);
        if ($privateRoot !== '') {
            $replacements[$privateRoot] = '[private]';
        }
    } catch (Throwable $ignored) {
    }
    $appRoot = realpath(dirname(__DIR__)) ?: dirname(__DIR__);
    $replacements[$appRoot] = '[app]';
    $text = strtr($text, $replacements);
    $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', ' ', $text) ?? $text;
    $text = trim($text);
    if (strlen($text) > 16384) {
        $text = "...(truncated)\n" . substr($text, -16384);
    }
    return $text;
}

function render_command_summary(array $arguments): string
{
    if (!$arguments) return '';
    $parts = $arguments;
    $parts[0] = basename((string) $parts[0]);
    return substr(render_sanitize_diagnostic(implode(' ', array_map('strval', $parts))), 0, 1024);
}

function render_diagnostic_path(int $jobId): ?string
{
    if ($jobId < 1) return null;
    try {
        return private_asset_directory('render-logs', true) . '/job-' . $jobId . '.json';
    } catch (Throwable $ignored) {
        return null;
    }
}

function render_write_diagnostic(int $jobId, array $payload): void
{
    $path = render_diagnostic_path($jobId);
    if ($path === null) return;
    $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    if (!is_string($json)) return;
    if (strlen($json) > 32768) {
        $payload['stderr'] = substr((string) ($payload['stderr'] ?? ''), -8192);
        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        if (!is_string($json)) return;
    }
    @file_put_contents($path, $json, LOCK_EX);
}

function render_read_diagnostic(int $jobId): ?array
{
    $path = render_diagnostic_path($jobId);
    if ($path === null || !is_file($path) || !is_readable($path) || realpath($path) !== $path) return null;
    $raw = @file_get_contents($path);
    if (!is_string($raw) || $raw === '') return null;
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : null;
}

// Labels and bounds shared by the settings page and server-side validation.
function render_fields(): array
{
    return [
        'render_ffmpeg' => ['FFmpeg path (Optional)', 'path', 'Leave blank to find ffmpeg in the standard server binary directories.'],
        'render_ffprobe' => ['FFprobe path (Optional)', 'path', 'Leave blank to find ffprobe in the standard server binary directories.'],
        'render_qrencode' => ['QR encoder path (Optional)', 'path', 'For website QR codes, enter an absolute path to qrencode. Register a custom binary directory in config/private.php.'],
        'render_output_folder' => ['Final video folder *', 'folder', 'A folder under private asset storage. Recommended: renders. Keep old folders when changing this setting.'],
        'render_work_folder' => ['Temporary working folder *', 'folder', 'A separate folder under private asset storage. Recommended: render-work.'],
        'render_fps' => ['Frames per second *', [24 => '24 FPS', 25 => '25 FPS', 30 => '30 FPS'], '25 FPS is recommended for shared hosting.'],
        'render_video_codec' => ['Video encoder *', ['libx264' => 'H.264 (libx264)'], 'H.264 works with mobile playback and major social platforms.'],
        'render_audio_codec' => ['Audio encoder *', ['aac' => 'AAC'], 'AAC is widely supported in MP4.'],
        'render_preset' => ['Encoding speed *', ['ultrafast' => 'Ultrafast', 'veryfast' => 'Very fast', 'fast' => 'Fast', 'medium' => 'Medium'], 'Very fast keeps shared hosting jobs short. Slower settings can reduce file size.'],
        'render_crf' => ['Quality (CRF) *', [16, 30], '16–30. Lower gives higher quality and larger files. Start at 22.'],
        'render_audio_kbps' => ['Audio bitrate (kbps) *', [64, 256], '64–256 kbps. 128 is suitable for narration and music.'],
        'render_threads' => ['Encoding threads *', [1, 4], '1–4. Keep at 1 on a single-core hosting account.'],
        'render_max_seconds' => ['Maximum video length (seconds) *', [15, 180], '15–180 seconds. Start at 90.'],
        'render_timeout' => ['Maximum execution time (seconds) *', [30, 3600], '30–3,600 seconds per attempt. Start at 900.'],
        'render_attempts' => ['Maximum attempts *', [1, 5], '1–5 total attempts, including the first. Start at 3.'],
        'render_retry_delay' => ['Retry delay (minutes) *', [1, 120], '1–120 minutes before an automatic retry. Start at 5.'],
        'render_storage_mb' => ['Render storage capacity (MiB) *', [64, 1048576], '64–1,048,576 MiB for completed videos and active working files. Start at 4,096.'],
        'render_free_mb' => ['Minimum free disk space (MiB) *', [64, 65536], '64–65,536 MiB to keep free on the server. Start at 256 and allow for your cPanel quota.'],
        'render_short_video' => ['When a video clip runs short *', ['hold' => 'Hold the last frame', 'reject' => 'Require longer media'], 'Holding preserves the source speed and the approved timeline.'],
        'render_fit_color' => ['Fit background color *', 'color', 'Solid fill behind the original frame in Fit mode.'],
        'render_font' => ['Subtitle font *', ['Noto Sans Devanagari' => 'Noto Sans Devanagari', 'Noto Serif Devanagari' => 'Noto Serif Devanagari'], 'Both bundled fonts support Hindi shaping, with a Latin fallback for English.'],
        'render_subtitle_size' => ['Subtitle size (% of shorter side) *', [2, 7], '2–7%. Start at 4% for mobile.'],
        'render_subtitle_color' => ['Subtitle text color *', 'color', 'White works well over a dark background.'],
        'render_subtitle_background' => ['Subtitle background color *', 'color', 'Used for the pill style and the Modern Bold outline.'],
        'render_transition' => ['Default transition *', ['cut' => 'Hard cut', 'crossfade' => 'Crossfade', 'slide' => 'Slide up'], 'Use Hard cut for the fastest render.'],
        'render_voice_volume' => ['Default voice volume (%) *', [1, 100], '1–100%. Start at 100%.'],
        'render_music_volume' => ['Default music volume (%) *', [0, 100], '0–100%. Start at 20% so speech stays clear.'],
    ];
}

function render_binary(string $name, string $configured): string
{
    $directories = array_merge(['/usr/bin', '/bin', '/usr/local/bin'], private_config()['render_binary_dirs'] ?? []);
    $candidates = $configured !== '' ? [$configured] : array_map(static fn ($directory) => rtrim($directory, '/') . '/' . $name, $directories);
    $trusted = array_filter(array_map('realpath', $directories));
    foreach ($candidates as $candidate) {
        if (!str_starts_with($candidate, '/') || preg_match('/[\x00-\x1f\x7f]/', $candidate) || basename($candidate) !== $name) continue;
        $path = realpath($candidate);
        if ($path && basename($path) === $name && in_array(dirname($path), $trusted, true) && is_file($path) && is_executable($path)) {
            return $path;
        }
    }
    throw new InvalidArgumentException('Set an absolute path to an executable ' . $name
        . ' in Render Settings. For a custom location, register its trusted directory in config/private.php (render_binary_dirs).');
}

function render_folder(string $name, bool $create = false): string
{
    if (!preg_match('/\A(?!media\z|voiceovers\z|music\z)[a-z][a-z0-9_-]{0,47}\z/', $name)) {
        throw new InvalidArgumentException('Use a separate private folder name with up to 48 lowercase letters, digits, hyphens or underscores.');
    }
    return private_asset_directory($name, $create);
}

function render_configuration(PDO $db): array
{
    $settings = app_settings($db);
    if (!isset($settings['render_fps'])) throw new InvalidArgumentException('Apply the Phase 4.1 database upgrade in the Studio database.');
    return $settings;
}

function render_process(array $arguments, ?string $directory, float $deadline, ?callable $tick = null): string
{
    if (!function_exists('proc_open')) throw new InvalidArgumentException('Enable proc_open for the PHP rendering environment.');
    $descriptors = [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    // A child keeps the worker slot locked until it exits if the PHP process is interrupted.
    if (isset($GLOBALS['render_worker_lock'])) $descriptors[3] = $GLOBALS['render_worker_lock'];
    $process = @proc_open($arguments, $descriptors, $pipes, $directory);
    if (!is_resource($process)) throw new InvalidArgumentException('The configured rendering executable could not start.');
    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);
    $output = $buffer = $diagnostic = '';
    $seconds = 0.0;
    $nextTick = 0.0;
    try {
        do {
            $chunk = (string) stream_get_contents($pipes[1], 65536);
            $output = substr($output . $chunk, -262144);
            $diagnostic = substr($diagnostic . (string) stream_get_contents($pipes[2], 65536), -8192);
            if ($tick) {
                $lines = explode("\n", $buffer . $chunk);
                $buffer = substr(array_pop($lines), -256);
                foreach ($lines as $line) {
                    if (preg_match('/\Aout_time_us=(\d+)\r?\z/', $line, $match)) $seconds = (float) $match[1] / 1000000;
                }
            }
            $status = proc_get_status($process);
            $now = microtime(true);
            if ($now >= $deadline) {
                $diagnostic .= (string) stream_get_contents($pipes[2], 8192);
                throw new RenderProcessException(
                    'Rendering reached its time limit. Check the source files or increase the limit in Render Settings.',
                    'timeout',
                    null,
                    null,
                    render_sanitize_diagnostic($diagnostic),
                    render_command_summary($arguments)
                );
            }
            if ($tick && $now >= $nextTick) {
                $tick($seconds);
                $nextTick = $now + 2;
            }
            if ($status['running']) usleep(75000);
        } while ($status['running']);
        $output = substr($output . (string) stream_get_contents($pipes[1]), -262144);
        $signaled = !empty($status['signaled']);
        $exitCode = isset($status['exitcode']) ? (int) $status['exitcode'] : null;
        $signal = $signaled && isset($status['termsig']) ? (int) $status['termsig'] : null;
        if ($exitCode !== 0 || $signaled) {
            $diagnostic = substr($diagnostic . (string) stream_get_contents($pipes[2], 16384), -16384);
            $cleanStderr = render_sanitize_diagnostic($diagnostic);
            [$category, $message] = match (true) {
                (bool) preg_match('/No space left|Disk quota exceeded/i', $diagnostic) => [
                    'disk_space',
                    'The server ran out of private disk space or account quota.'
                ],
                (bool) preg_match('/Permission denied|Operation not permitted/i', $diagnostic) => [
                    'permission',
                    'Check PHP access to the private files and configured executable.'
                ],
                ($signal !== null && in_array($signal, [6, 9, 11], true))
                    || (bool) preg_match('/Cannot allocate memory|out of memory|malloc.*failed|Resource temporarily unavailable|pthread_create.*failed/i', $diagnostic) => [
                    'memory_resource',
                    'Rendering ran out of server memory or process limits. Try Hard cut transition or lower resolution.'
                ],
                (bool) preg_match('/Unknown encoder|No such filter|Filter not found|Option not found|Error initializing filter|Error reinitializing filters|Failed to configure output pad|constant frame rate|Error configuring filter|Parsed_xfade/i', $diagnostic) => [
                    'unsupported_filter',
                    'A video filter or transition could not be configured (such as frame rate or format mismatch). Check Failure Details and Render Settings.'
                ],
                (bool) preg_match('/invalid data|error while decoding|moov atom not found|Could not find codec parameters|Error opening input/i', $diagnostic) => [
                    'invalid_media',
                    'A source file is damaged or uses an unsupported format. Replace it before rendering.'
                ],
                default => [
                    'process_error',
                    'The rendering tool could not process the selected input. Check its format and run the environment test.'
                ],
            };
            throw new RenderProcessException($message, $category, $exitCode, $signal, $cleanStderr, render_command_summary($arguments));
        }
        return $output;
    } finally {
        if (!isset($status) || $status['running']) proc_terminate($process, 9);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);
    }
}

function render_demuxer(string $file): string
{
    return match (pathinfo($file, PATHINFO_EXTENSION)) {
        'mp4' => 'mov', 'mp3' => 'mp3', 'wav' => 'wav',
        'jpeg', 'jpg' => 'jpeg_pipe', 'png' => 'png_pipe', 'webp' => 'webp_pipe',
        default => throw new InvalidArgumentException('Choose an MP4 video, JPEG/PNG/WebP image or WAV/MP3 audio file.'),
    };
}

function render_input(string $file, array $options = [], int $threads = 1): array
{
    $format = render_demuxer($file);
    if ($format === 'mov') $options = array_merge(['-enable_drefs', '0'], $options);
    return array_merge(['-protocol_whitelist', 'file', '-threads', (string) $threads, '-f', $format], $options, ['-i', $file]);
}

function render_probe(string $binary, string $file, float $deadline): array
{
    $format = render_demuxer($file);
    $options = $format === 'mov' ? ['-enable_drefs', '0'] : [];
    $output = render_process(array_merge([$binary, '-v', 'error', '-protocol_whitelist', 'file', '-f', $format], $options,
        ['-show_entries', 'stream=codec_type,codec_name,width,height,pix_fmt,duration,avg_frame_rate,nb_frames:format=duration', '-of', 'json', '-i', $file]), null, $deadline);
    return json_decode($output, true) ?? [];
}

function render_checked_asset(string $folder, array $asset, string $message): string
{
    $path = private_asset_file(private_asset_directory($folder), $asset['file_name'] ?? '');
    if (!$path || !is_readable($path) || (int) ($asset['bytes'] ?? 0) <= 0 || filesize($path) !== (int) $asset['bytes']) {
        throw new InvalidArgumentException($message);
    }
    return $path;
}

function render_asset_format(array $asset, array $metadata): bool
{
    $video = array_values(array_filter($metadata['streams'] ?? [], static fn ($row) => $row['codec_type'] === 'video'))[0] ?? [];
    $supported = $asset['kind'] === 'video' ? ['h264'] : ['mjpeg', 'png', 'webp'];
    return in_array($video['codec_name'] ?? '', $supported, true)
        && ($video['width'] ?? 0) > 0 && ($video['height'] ?? 0) > 0
        && $video['width'] <= 4096 && $video['height'] <= 4096;
}

function render_audio_duration(string $probe, string $path, float $deadline): float
{
    $result = render_probe($probe, $path, $deadline);
    $audio = array_values(array_filter($result['streams'] ?? [], static fn ($stream) => $stream['codec_type'] === 'audio'))[0] ?? [];
    $value = (float) ($audio['duration'] ?? $result['format']['duration'] ?? 0);
    if (!isset($audio['codec_name']) || !is_finite($value) || $value <= 0) throw new InvalidArgumentException('Choose a readable WAV or MP3 audio file.');
    return $value;
}

function render_qr_image(string $binary, string $website, int $side, float $deadline): array
{
    $png = render_process([$binary, '-o', '-', '-l', 'M', '-s', '8', '-m', '4', '--', $website], null, $deadline);
    $size = @getimagesizefromstring($png);
    $modules = (int) (($size[0] ?? 0) / 8);
    if (!$modules || ($size[2] ?? 0) !== IMAGETYPE_PNG) throw new InvalidArgumentException('The QR encoder did not return a valid PNG.');
    $scale = max(3, intdiv((int) ($side * .18), $modules));
    if ($scale * $modules > $side * .24) {
        throw new InvalidArgumentException('Choose a shorter website URL or a larger output size to keep the QR code readable.');
    }
    return [$png, $scale * $modules];
}

function render_space(PDO $db, array $settings, array $folders, int $workingBytes = 0, int $estimate = 0): void
{
    $min = (int) $settings['render_free_mb'] * 1048576;
    foreach ($folders as $folder) {
        $free = @disk_free_space($folder);
        if ($free === false || $free < $min + $estimate) throw new InvalidArgumentException('Free private disk space or adjust the reserve in Render Settings.');
    }
    $query = $db->prepare("SELECT COALESCE(SUM(output_bytes + thumbnail_bytes),0) FROM render_jobs WHERE status='completed'");
    $query->execute();
    if ((int) $query->fetchColumn() + $workingBytes + $estimate >= (int) $settings['render_storage_mb'] * 1048576) {
        throw new InvalidArgumentException('The render storage limit has been reached. Increase the capacity or ask the host for more space.');
    }
}
