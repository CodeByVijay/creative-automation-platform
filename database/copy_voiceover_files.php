<?php
// Optional CLI verification and copy for an existing Phase 3.2 installation.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden');
}
require_once __DIR__ . '/../includes/private_assets.php';

if ($argc > 2 || ($argc === 2 && $argv[1] !== '--copy')) {
    fwrite(STDERR, "Usage: php database/copy_voiceover_files.php [--copy]\n");
    exit(2);
}
$copy = $argc === 2;
try {
    $target = private_asset_directory('voiceovers', $copy);
    $query = main_database()->prepare("SELECT id,audio_file,audio_bytes FROM voiceover_generations WHERE status='ready' ORDER BY id");
    $query->execute();
    $checked = $copied = $missing = 0;
    while ($row = $query->fetch(PDO::FETCH_ASSOC)) {
        $checked++;
        $name = $row['audio_file'];
        if (!is_string($name) || !preg_match('/\A[a-f0-9]{32}\.(?:wav|mp3)\z/', $name)) {
            $missing++;
            fwrite(STDERR, 'Invalid file reference for voiceover #' . $row['id'] . PHP_EOL);
            continue;
        }
        $source = private_asset_file(STORAGE_PATH . '/voiceovers', $name);
        $destination = private_asset_file($target, $name);
        $bytes = (int) $row['audio_bytes'];
        if ($destination !== null && filesize($destination) === $bytes
            && ($source === null || hash_file('sha256', $source) === hash_file('sha256', $destination))) continue;
        if ($destination !== null || is_link($target . '/' . $name) || !$copy || $source === null || filesize($source) !== $bytes) {
            $missing++;
            fwrite(STDERR, 'Copy missing or mismatch for voiceover #' . $row['id'] . PHP_EOL);
            continue;
        }
        $temp = tempnam($target, '.voice-copy-');
        if ($temp === false) throw new RuntimeException('Could not open private storage for migration.');
        try {
            if (!copy($source, $temp) || !chmod($temp, 0600) || filesize($temp) !== $bytes
                || hash_file('sha256', $source) !== hash_file('sha256', $temp) || !link($temp, $target . '/' . $name)) {
                throw new RuntimeException('Copy verification failed for voiceover #' . $row['id'] . '.');
            }
            $copied++;
        } finally {
            unlink($temp);
        }
    }
    printf("Voiceover records checked: %d. Files copied: %d. Missing or mismatched: %d.\n", $checked, $copied, $missing);
    exit($missing ? 1 : 0);
} catch (Throwable $error) {
    fwrite(STDERR, "Voiceover verification or copying could not complete. Check the configured directories and permissions.\n");
    exit(1);
}
