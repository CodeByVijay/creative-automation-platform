<?php
require_once __DIR__ . '/../integrations/sarvam_tts.php';
require_once __DIR__ . '/private_assets.php';

function voiceover_directory(bool $create = false): string
{
    return private_asset_directory('voiceovers', $create);
}

function voiceover_ffprobe(): ?string
{
    if (!function_exists('proc_open')) return null;
    foreach (explode(PATH_SEPARATOR, (getenv('PATH') ?: '') . ':/usr/local/bin:/usr/bin:/bin') as $directory) {
        if (str_starts_with($directory, '/') && is_file($directory . '/ffprobe') && is_executable($directory . '/ffprobe')) {
            return $directory . '/ffprobe';
        }
    }
    return null;
}

function voiceover_wav_duration(string $audio, int $rate): float
{
    $size = strlen($audio);
    if ($size < 44 || substr($audio, 0, 4) !== 'RIFF' || substr($audio, 8, 4) !== 'WAVE'
        || unpack('V', $audio, 4)[1] + 8 !== $size) {
        return 0;
    }
    $format = null;
    $bytes = 0;
    $offset = 12;
    while ($offset + 8 <= $size) {
        $type = substr($audio, $offset, 4);
        $length = unpack('V', $audio, $offset + 4)[1];
        $offset += 8;
        if ($offset + $length > $size) return 0;
        if ($type === 'fmt ' && $length >= 16) {
            $format = unpack('vcodec/vchannels/Vrate/Vbytes_per_second/valignment/vbits', $audio, $offset);
        } elseif ($type === 'data') {
            $bytes = $length;
        }
        $offset += $length + ($length % 2);
    }
    if ($offset !== $size || !$format || !in_array($format['codec'], [1, 3], true)
        || !in_array($format['channels'], [1, 2], true) || $format['rate'] !== $rate
        || !in_array($format['bits'], $format['codec'] === 3 ? [32, 64] : [8, 16, 24, 32], true)
        || $format['alignment'] !== $format['channels'] * intdiv($format['bits'], 8)
        || $format['bytes_per_second'] !== $format['alignment'] * $rate || $bytes % $format['alignment'] !== 0) {
        return 0;
    }
    return $bytes / $format['bytes_per_second'];
}

function save_voiceover_audio($audios, string $name, string $format, int $rate): array
{
    $encoded = is_array($audios) && array_is_list($audios) && count($audios) === 1 ? $audios[0] : null;
    $bytes = is_string($encoded) ? base64_decode($encoded, true) : false;
    if ($bytes === false || $bytes === '' || strlen($bytes) > 24 * 1024 * 1024) {
        throw new SarvamError('The voice provider returned missing or invalid audio.', 'invalid_base64');
    }
    $duration = $format === 'wav' ? voiceover_wav_duration($bytes, $rate) : 0;
    if ($format === 'wav' && $duration <= 0) {
        throw new SarvamError('The voice provider returned an invalid WAV file.', 'invalid_wav');
    }
    $size = strlen($bytes);
    $path = voiceover_directory() . '/' . $name;
    $temporary = $path . '.tmp';
    try {
        $file = @fopen($temporary, 'xb');
        if ($file === false) throw new SarvamError('The server could not save the audio file.', 'audio_open');
        $written = @fwrite($file, $bytes);
        $closed = @fclose($file);
        unset($bytes);
        if ($written !== $size || !$closed || !@chmod($temporary, 0600)) {
            throw new SarvamError('The server could not save the audio file.', 'audio_write');
        }
        $ffprobe = voiceover_ffprobe();
        if ($ffprobe !== null) {
            // Force the expected demuxer and allow local file input only.
            $process = @proc_open([$ffprobe, '-v', 'error', '-protocol_whitelist', 'file', '-f', $format,
                '-select_streams', 'a:0', '-show_entries', 'stream=codec_name,sample_rate:format=duration',
                '-of', 'json', $temporary], [['file', '/dev/null', 'r'], ['pipe', 'w'], ['file', '/dev/null', 'w']], $pipes);
            if (is_resource($process)) {
                $probe = json_decode(stream_get_contents($pipes[1], 4096), true);
                fclose($pipes[1]);
                $exit = proc_close($process);
                $stream = $probe['streams'][0] ?? [];
                $probed = (float) ($probe['format']['duration'] ?? 0);
                if ($exit === 0 && $probed > 0 && (int) ($stream['sample_rate'] ?? 0) === $rate
                    && ($format !== 'mp3' || ($stream['codec_name'] ?? '') === 'mp3')) {
                    $duration = $probed;
                } elseif ($format !== 'wav') {
                    $duration = 0;
                }
            }
        }
        if ($duration < 0.001 || $duration > 3600) {
            throw new SarvamError('The provider audio could not be verified as playable.', 'invalid_duration');
        }
        if (!@rename($temporary, $path)) {
            throw new SarvamError('The server could not finish saving the audio file.', 'audio_rename');
        }
        return ['audio_file' => $name, 'audio_bytes' => $size, 'duration_seconds' => round($duration, 3)];
    } finally {
        if (is_file($temporary)) @unlink($temporary);
    }
}
