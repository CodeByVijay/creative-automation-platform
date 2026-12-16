<?php
require_once __DIR__ . '/../integrations/pixabay.php';
require_once __DIR__ . '/voiceover_audio.php';
require_once __DIR__ . '/../config/product_database.php';

function media_tokens(string $text): array
{
    preg_match_all('/[\p{L}\p{M}\p{N}]+/u', mb_strtolower($text, 'UTF-8'), $matches);
    return array_slice(array_values(array_unique(array_filter($matches[0], static fn ($word) => mb_strlen($word, 'UTF-8') >= 2))), 0, 8);
}

function media_list(PDO $db, int $admin, array $filters, int $page = 1): array
{
    $where = ['m.admin_id=?'];
    $values = [$admin];
    foreach (['kind', 'source', 'active'] as $key) {
        if (isset($filters[$key]) && $filters[$key] !== '') {
            $where[] = 'm.' . $key . '=?';
            $values[] = $filters[$key];
        }
    }
    $words = media_tokens($filters['q'] ?? '');
    $scores = [];
    foreach ($words as $word) {
        $scores[] = '(m.title LIKE ? OR m.tags LIKE ?)';
    }
    $rank = $scores ? implode(' + ', $scores) : '0';
    $params = [];
    foreach ($words as $word) {
        array_push($params, '%' . $word . '%', '%' . $word . '%');
    }
    $recentDays = (int) ($filters['recent'] ?? 0);
    $avoid = array_values(array_filter(array_map('intval', $filters['avoid'] ?? []), static fn (int $id) => $id > 0));
    $avoidOrder = $avoid ? '(m.id IN (' . implode(',', array_fill(0, count($avoid), '?')) . ')) ASC, ' : '';
    $sort = $filters['picker'] ?? false ? 'm.approved DESC, relevance DESC, m.id DESC' : 'relevance DESC, m.id DESC';
    $where = implode(' AND ', $where);
    $query = $db->prepare("SELECT m.id,m.title,m.tags,m.kind,m.source,m.source_metadata,m.width,m.height,m.duration,m.mime,m.bytes,
        m.active,m.approved,m.created_at, $rank AS relevance,
        (SELECT COUNT(DISTINCT s.draft_id) FROM campaign_media_scenes s WHERE s.media_id=m.id) AS campaigns,
        EXISTS(SELECT 1 FROM campaign_media_scenes s JOIN campaign_media_plans p ON p.draft_id=s.draft_id
            WHERE s.media_id=m.id AND p.updated_at>=TIMESTAMPADD(DAY,-?,UTC_TIMESTAMP())) AS recent
        FROM media_assets m WHERE $where " . ($words ? 'HAVING relevance > 0 ' : '') . 'ORDER BY ' . $avoidOrder
        . ($recentDays > 0 ? 'recent ASC, ' : '') . $sort . ' LIMIT 13 OFFSET ' . ((max(1, min(500, $page)) - 1) * 12));
    $query->execute(array_merge($params, [$recentDays], $values, $avoid));
    $items = $query->fetchAll(PDO::FETCH_ASSOC);
    foreach ($items as &$item) {
        $item['metadata'] = json_decode($item['source_metadata'], true);
        unset($item['source_metadata']);
    }
    unset($item);
    return ['items' => array_slice($items, 0, 12), 'more' => count($items) > 12];
}

function media_products(PDO $db, array $ids, int $page = 1): array
{
    $source = product_source($db);
    if (empty($source['active'])) throw new InvalidArgumentException('No active product source is configured.');
    try {
        return product_catalog($source, $ids ? max(1, count($ids)) : 13, null, $ids, $ids ? 0 : ($page - 1) * 12);
    } catch (Throwable $error) {
        error_log('CreativeOps media product catalog unavailable (' . get_class($error) . ').');
        throw new InvalidArgumentException('The product catalog is unavailable. My Media and stock search are still available.');
    }
}

function product_media_images(array $product): array
{
    $results = [];
    foreach ($product['product_gallery'] ?? $product['gallery'] ?? [] as $row) {
        $url = $row['url'] ?? '';
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        // HTTP links may be displayed in the existing catalog. Local copies require HTTPS.
        $valid = stock_url($url, [$host]);
        if (!$valid || preg_match('/\A(?:localhost|.*\.(?:local|internal|test|invalid))\z/i', $host)
            || filter_var($host, FILTER_VALIDATE_IP) || !str_contains($host, '.')) continue;
        $type = strtolower((string) ($row['type'] ?? 'image'));
        if ($type !== '' && !str_contains($type, 'image') && !in_array($type, ['photo', 'picture'], true)) continue;
        $results[] = ['id' => hash('sha256', $url), 'preview' => $url, 'title' => (string) ($row['alt'] ?: $product['name']),
            'product' => (string) $product['id'], 'product_name' => (string) $product['name'], 'primary' => (bool) $row['is_primary']];
    }
    return $results;
}

function inspect_media(string $path, ?string $expectedKind): array
{
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
    $extensions = ['image/jpeg' => 'jpeg', 'image/png' => 'png', 'image/webp' => 'webp', 'video/mp4' => 'mp4'];
    if (!isset($extensions[$mime])) throw new InvalidArgumentException('Choose a real JPEG, PNG, WebP or MP4 file.');
    $kind = $mime === 'video/mp4' ? 'video' : 'image';
    if ($expectedKind !== null && $kind !== $expectedKind) throw new InvalidArgumentException('The media content did not match the selected file type.');
    $duration = null;
    if ($kind === 'image') {
        $dimensions = @getimagesize($path);
        if (!$dimensions || $dimensions['mime'] !== $mime || $dimensions[0] * $dimensions[1] > 40000000) {
            throw new InvalidArgumentException('The image is invalid or exceeds 40 megapixels.');
        }
        [$width, $height] = $dimensions;
    } else {
        $probe = voiceover_ffprobe();
        if ($probe === null) throw new InvalidArgumentException('The host needs FFprobe to verify MP4 video files.');
        $process = @proc_open([$probe, '-v', 'error', '-protocol_whitelist', 'file', '-f', 'mov', '-enable_drefs', '0',
            '-select_streams', 'v:0', '-show_entries', 'stream=codec_name,width,height:format=duration',
            '-of', 'json', $path], [['file', '/dev/null', 'r'], ['pipe', 'w'], ['file', '/dev/null', 'w']], $pipes);
        if (!is_resource($process)) throw new InvalidArgumentException('The host could not check this video.');
        $metadata = json_decode(stream_get_contents($pipes[1], 4096), true);
        fclose($pipes[1]);
        $exit = proc_close($process);
        $stream = $metadata['streams'][0] ?? [];
        $width = (int) ($stream['width'] ?? 0);
        $height = (int) ($stream['height'] ?? 0);
        $duration = round((float) ($metadata['format']['duration'] ?? 0), 3);
        if ($exit !== 0 || ($stream['codec_name'] ?? '') !== 'h264' || $duration < 0.001 || $duration > 3600) {
            throw new InvalidArgumentException('Choose a valid H.264 MP4 clip no longer than one hour.');
        }
    }
    if ($width < 1 || $height < 1 || max($width, $height) > 8192) {
        throw new InvalidArgumentException('The file has unsupported dimensions.');
    }
    return compact('mime', 'kind', 'width', 'height', 'duration') + ['extension' => $extensions[$mime]];
}

function media_size_label(int $bytes): string
{
    return number_format($bytes / 1048576, 2) . ' MiB (' . number_format($bytes) . ($bytes === 1 ? ' byte)' : ' bytes)');
}

function media_size_error(array $limits, int $limit, ?int $bytes, string $sizeLabel = 'File size'): string
{
    $reason = array_search($limit, $limits, true);
    return ucfirst($reason) . ' allows ' . media_size_label(max(0, $limit)) . ' for this file.'
        . ($bytes !== null ? ' ' . $sizeLabel . ' is ' . media_size_label($bytes) . '.' : '');
}

function save_media_file(PDO $db, int $admin, string $source, string $sourceKey, string $title, string $tags, array $metadata,
    ?array $provider = null, ?string $remoteUrl = null, ?string $upload = null, ?string $expectedKind = null): int
{
    $directory = private_asset_directory('media', true);
    $lock = private_asset_lock('media-writes');
    $temporary = $directory . '/' . bin2hex(random_bytes(16)) . '.tmp';
    $destination = null;
    $usage = null;
    try {
        $find = $db->prepare('SELECT id,active,file_name FROM media_assets WHERE admin_id=? AND source=? AND source_key=?');
        $find->execute([$admin, $source, $sourceKey]);
        $existing = $find->fetch(PDO::FETCH_ASSOC);
        $providerId = $provider ? (int) $provider['id'] : null;
        if ($existing) {
            if (!$existing['active']) throw new InvalidArgumentException('This asset is inactive. Enable it in My Media before reusing it.');
            if (private_asset_file($directory, $existing['file_name']) === null) {
                throw new InvalidArgumentException('The existing library file is missing. Restore it from private storage.');
            }
            return (int) $existing['id'];
        }
        $settings = app_settings($db);
        $workspaceCapacity = (int) $settings['media_storage_mb'] * 1048576;
        $sum = $db->prepare('SELECT COALESCE(SUM(bytes),0) FROM media_assets');
        $sum->execute();
        $limits = [
            'the workspace Maximum Media File setting' => (int) $settings['media_max_mb'] * 1048576,
            'remaining workspace storage (capacity ' . media_size_label($workspaceCapacity) . ')' => $workspaceCapacity - (int) $sum->fetchColumn(),
        ];
        if ($provider) {
            $options = stock_options($provider['stock_options']);
            $limits['the provider’s Maximum Download setting'] = (int) $options['max_mb'] * 1048576;
            $providerCapacity = (int) $options['storage_mb'] * 1048576;
            $sum = $db->prepare('SELECT COALESCE(SUM(bytes),0) FROM media_assets WHERE provider_id=?');
            $sum->execute([$providerId]);
            $limits['remaining provider storage (capacity ' . media_size_label($providerCapacity) . ')'] = $providerCapacity - (int) $sum->fetchColumn();
            $count = $db->prepare("SELECT COUNT(*) FROM media_usage_logs WHERE provider_id=? AND action='download'
                AND status IN ('pending','success') AND created_at>=UTC_TIMESTAMP()-INTERVAL 24 HOUR");
            $count->execute([$providerId]);
            if ((int) $count->fetchColumn() >= $options['daily_downloads']) {
                throw new InvalidArgumentException('The provider’s download limit for the last 24 hours was reached.');
            }
        }
        $free = @disk_free_space($directory);
        if ($free === false) throw new InvalidArgumentException('The server could not check free disk space for private media storage.');
        $limits['the available server disk space after the 16 MiB reserve'] = (int) $free - 16 * 1048576;
        $limit = min($limits);
        if ($limit < 1) throw new InvalidArgumentException(media_size_error($limits, $limit, $metadata['source_bytes'] ?? null, 'Estimated file size'));
        if ($remoteUrl !== null) {
            $usage = media_usage($db, $admin, $providerId, 'download', 'pending');
            $file = @fopen($temporary, 'xb');
            if ($file === false) throw new InvalidArgumentException('The media download could not open private storage.');
            try {
                media_https_get($remoteUrl, '', (int) ($options['download_timeout'] ?? 25), $limit, $file);
            } catch (StockRequestError $error) {
                if ($error->diagnostic !== 'response_size') throw $error;
                throw new StockRequestError(media_size_error($limits, $limit, $error->responseBytes,
                    $error->sizeDeclared ? 'Download size reported by the media host' : 'File size so far'), 'response_size');
            } finally {
                fclose($file);
            }
        } else {
            if ($upload === null || !is_uploaded_file($upload)) throw new InvalidArgumentException('Choose a file to upload.');
            $bytes = filesize($upload);
            if ($bytes > $limit) throw new InvalidArgumentException(media_size_error($limits, $limit, $bytes));
            if (!@move_uploaded_file($upload, $temporary)) throw new InvalidArgumentException('The upload could not be saved to private storage.');
        }
        if (!@chmod($temporary, 0600)) throw new InvalidArgumentException('Private file permissions could not be set.');
        $bytes = (int) filesize($temporary);
        if ($bytes < 1) throw new InvalidArgumentException('The media file is empty.');
        if ($bytes > $limit) throw new InvalidArgumentException(media_size_error($limits, $limit, $bytes));
        $info = inspect_media($temporary, $expectedKind);
        if ($expectedKind === 'video' && isset($metadata['source_width'], $metadata['source_height'])
            && ($info['width'] !== $metadata['source_width'] || $info['height'] !== $metadata['source_height'])) {
            throw new InvalidArgumentException('The media host delivered ' . $info['width'] . ' × ' . $info['height'] . ' video. The selected result was '
                . $metadata['source_width'] . ' × ' . $metadata['source_height'] . '. Search again to refresh the result.');
        }
        $fileName = bin2hex(random_bytes(16)) . '.' . $info['extension'];
        $destination = $directory . '/' . $fileName;
        if (!@rename($temporary, $destination)) throw new InvalidArgumentException('The media file could not be saved.');
        $db->beginTransaction();
        $db->prepare('INSERT INTO media_assets (admin_id,provider_id,source,source_key,kind,title,tags,source_metadata,file_name,mime,bytes,width,height,duration)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([$admin, $providerId, $source, $sourceKey, $info['kind'], $title, $tags,
                json_encode($metadata, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE), $fileName,
                $info['mime'], $bytes, $info['width'], $info['height'], $info['duration']]);
        $id = (int) $db->lastInsertId();
        if ($usage) settle_media_usage($db, $usage, 'success', $bytes);
        $db->commit();
        return $id;
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        if ($destination !== null && is_file($destination)) @unlink($destination);
        if ($usage) settle_media_usage($db, $usage, 'failed', null, $error instanceof StockRequestError ? $error : null);
        throw $error;
    } finally {
        if (is_file($temporary)) @unlink($temporary);
        fclose($lock);
    }
}

function delete_unused_media(PDO $db, int $admin, int $id): void
{
    $directory = private_asset_directory('media', true);
    $lock = private_asset_lock('media-writes');
    $path = $temporary = null;
    $committed = false;
    try {
        $db->beginTransaction();
        $query = $db->prepare('SELECT file_name FROM media_assets WHERE id=? AND admin_id=? FOR UPDATE');
        $query->execute([$id, $admin]);
        $name = $query->fetchColumn();
        if ($name === false) throw new InvalidArgumentException('Media could not be found.');
        $query = $db->prepare('SELECT 1 FROM campaign_media_scenes WHERE media_id=? LIMIT 1 LOCK IN SHARE MODE');
        $query->execute([$id]);
        if ($query->fetchColumn()) throw new InvalidArgumentException('This asset is assigned to a saved scene. Remove the assignment first.');
        // Detect the render schema on installations applying the upgrade in stages.
        $query = $db->prepare("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='render_job_media'");
        $query->execute();
        if ($query->fetchColumn()) {
            $query = $db->prepare('SELECT 1 FROM render_job_media WHERE media_id=? LIMIT 1 LOCK IN SHARE MODE');
            $query->execute([$id]);
            if ($query->fetchColumn()) throw new InvalidArgumentException('This file is retained by a render job.');
        }
        $path = private_asset_file($directory, $name);
        if ($path !== null) {
            $temporary = $path . '.deleting';
            if (!@rename($path, $temporary)) throw new InvalidArgumentException('The server could not remove the unused file.');
        }
        $db->prepare('DELETE FROM media_assets WHERE id=? AND admin_id=?')->execute([$id, $admin]);
        audit_change($db, $admin, 'deleted', 'media_asset', $id, ['file']);
        $db->commit();
        $committed = true;
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        if ($temporary !== null && is_file($temporary) && $path !== null) @rename($temporary, $path);
        throw $error;
    } finally {
        if ($committed && $temporary !== null && is_file($temporary)) @unlink($temporary);
        fclose($lock);
    }
}

function upload_media_file(PDO $db, int $admin): int
{
    $file = $_FILES['media_file'] ?? [];
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new InvalidArgumentException('Choose a media file within the server’s upload limit.');
    }
    $name = basename((string) $file['name']);
    $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    $kind = ['jpg' => 'image', 'jpeg' => 'image', 'png' => 'image', 'webp' => 'image', 'mp4' => 'video'][$extension] ?? null;
    if (!$kind || !is_uploaded_file($file['tmp_name'])) throw new InvalidArgumentException('Only JPEG, PNG, WebP and MP4 uploads are supported.');
    $settings = app_settings($db);
    if ((int) $file['size'] > (int) $settings['media_max_mb'] * 1048576) throw new InvalidArgumentException('The file exceeds the workspace upload limit.');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $expected = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'mp4' => 'video/mp4'];
    if ($mime !== $expected[$extension]) throw new InvalidArgumentException('The upload extension does not match its content.');
    $title = setting_text('title', 'Media title', 160, false) ?: mb_substr(pathinfo($name, PATHINFO_FILENAME), 0, 160, 'UTF-8');
    $tags = setting_text('tags', 'Tags', 255, false);
    $hash = hash_file('sha256', $file['tmp_name']);
    if ($hash === false) throw new InvalidArgumentException('The upload could not be read.');
    return save_media_file($db, $admin, 'upload', $hash, $title ?: 'Uploaded media', $tags,
        ['original_name' => mb_substr($name, 0, 255, 'UTF-8')], null, null, $file['tmp_name'], $kind);
}

function media_asset_summary(PDO $db, int $admin, int $id): array
{
    $query = $db->prepare('SELECT id,title,kind,source,width,height,duration,approved,active FROM media_assets WHERE id=? AND admin_id=?');
    $query->execute([$id, $admin]);
    return $query->fetch(PDO::FETCH_ASSOC);
}
