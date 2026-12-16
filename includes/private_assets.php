<?php
require_once __DIR__ . '/settings.php';

function private_asset_directory(string $subdirectory = '', bool $create = false): string
{
    $configured = private_config()['asset_storage_path'] ?? '';
    $root = is_string($configured) && str_starts_with($configured, '/') ? realpath($configured) : false;
    $documentRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
    $application = dirname(__DIR__);
    if ($root === false || !is_dir($root) || $root === '/' || $root === $application || str_starts_with($root, $application . '/') || str_starts_with($application, $root . '/')
        || (PHP_SAPI !== 'cli' && ($documentRoot === false || $root === $documentRoot || str_starts_with($root, $documentRoot . '/')))
        || preg_match('~/(?:public_html|public_ftp|htdocs|wwwroot)(?:/|$)~i', $root)) {
        throw new InvalidArgumentException('Configure a private asset directory outside the website document root.');
    }
    foreach ((array) (private_config()['public_document_roots'] ?? []) as $publicDirectory) {
        $public = is_string($publicDirectory) ? realpath($publicDirectory) : false;
        if ($public && ($root === $public || str_starts_with($root, $public . '/'))) {
            throw new InvalidArgumentException('Configure a private asset directory outside every website document root.');
        }
    }
    $directory = $root;
    if ($subdirectory !== '') {
        $directory .= '/' . $subdirectory;
        if ($create && !is_dir($directory) && !@mkdir($directory, 0700) && !is_dir($directory)) {
            throw new InvalidArgumentException('The private asset directory is unavailable.');
        }
        if (is_link($directory) || (is_dir($directory) && realpath($directory) !== $directory)) {
            throw new InvalidArgumentException('The private asset directory is unavailable.');
        }
    }
    if ($create && !is_writable($directory)) {
        throw new InvalidArgumentException('The private asset directory is not writable.');
    }
    return $directory;
}

function private_asset_file(string $directory, string $name): ?string
{
    if (!preg_match('/\A[a-f0-9]{32}\.(?:jpeg|png|webp|mp4|wav|mp3)\z/', $name)) return null;
    $path = $directory . '/' . $name;
    return !is_link($path) && is_file($path) && realpath($path) === $path ? $path : null;
}

function private_asset_lock(string $name)
{
    $path = private_asset_directory('', true) . '/' . $name . '.lock';
    $file = is_link($path) ? false : @fopen($path, 'c');
    if ($file === false || !flock($file, LOCK_EX | LOCK_NB)) {
        if (is_resource($file)) fclose($file);
        throw new InvalidArgumentException('Another request is processing. Try again in a moment.');
    }
    return $file;
}

function stream_private_asset(?string $path, string $mime, int $expectedSize, string $name): void
{
    $file = $path === null ? false : @fopen($path, 'rb');
    if ($file === false) {
        http_response_code(404);
        return;
    }
    $size = (int) fstat($file)['size'];
    if ($size !== $expectedSize || $size <= 0) {
        fclose($file);
        http_response_code(404);
        return;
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
            return;
        }
        http_response_code(206);
        header("Content-Range: bytes $start-$end/$size");
    }
    $disposition = ($_GET['download'] ?? '') === '1' ? 'attachment' : 'inline';
    header('Content-Type: ' . $mime);
    header('Content-Disposition: ' . $disposition . '; filename="' . $name . '"');
    header('Content-Length: ' . ($end - $start + 1));
    if ($_SERVER['REQUEST_METHOD'] !== 'HEAD') {
        fseek($file, $start);
        $remaining = $end - $start + 1;
        while ($remaining > 0 && !connection_aborted()) {
            $chunk = fread($file, min(65536, $remaining));
            if ($chunk === false || $chunk === '') break;
            echo $chunk;
            $remaining -= strlen($chunk);
        }
    }
    fclose($file);
}
