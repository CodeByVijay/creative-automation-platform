<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
require_once __DIR__ . '/../includes/render_engine.php';

umask(0077);

function worker_lock(string $root, string $name)
{
    $path = $root . '/' . $name . '.lock';
    if (is_link($path)) return null;
    $file = @fopen($path, 'c');
    if ($file && flock($file, LOCK_EX | LOCK_NB)) return $file;
    if ($file) fclose($file);
    return null;
}

function worker_cleanup(string $parent, string $key, bool $output = false): void
{
    if (!preg_match('/\Ajob-\d+-[a-f0-9]{32}\z/', $key)) return;
    $dir = $parent . '/' . $key;
    if (!is_dir($dir) || realpath($dir) !== $dir) return;
    $pattern = $output ? '/\A(?:video\.mp4|thumbnail\.jpg)\z/'
        : '/\A(?:base-\d+\.mp4|scene-\d+\.mp4|video\.mp4|thumbnail\.jpg|website-qr\.png|captions\.ass|timeline\.txt)\z/';
    foreach (new DirectoryIterator($dir) as $entry) {
        if ($entry->isFile() && !$entry->isLink() && preg_match($pattern, $entry->getFilename())) @unlink($entry->getPathname());
    }
    if (!$output && realpath($dir . '/fonts') === $dir . '/fonts') {
        foreach (glob($dir . '/fonts/*.ttf') as $font) {
            if (is_file($font) && !is_link($font)) @unlink($font);
        }
        @rmdir($dir . '/fonts');
    }
    @rmdir($dir);
}

function worker_usage(string $work): int
{
    $size = 0;
    foreach (glob(dirname($work) . '/job-*/*') as $file) {
        if (!is_link($file) && is_file($file)) {
            clearstatcache(true, $file);
            $size += (int) @filesize($file);
        }
    }
    return $size;
}

function worker_recover(PDO $db, array $slots, array $settings): void
{
    $query = $db->prepare("SELECT id,status,attempts,worker_slot,run_key,snapshot,heartbeat_at FROM render_jobs WHERE worker_slot IS NOT NULL");
    $query->execute();
    foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $job) {
        if (empty($slots[(int) $job['worker_slot']])) continue;
        $snapshot = json_decode($job['snapshot'], true, 32, JSON_THROW_ON_ERROR);
        $encoding = $snapshot['encoding'];
        $key = 'job-' . $job['id'] . '-' . $job['run_key'];
        try {
            worker_cleanup(render_folder($encoding['render_work_folder']), $key);
            worker_cleanup(render_folder($encoding['render_output_folder']), $key, true);
        } catch (InvalidArgumentException $error) {
            // The storage may be offline. The job can still leave its interrupted status.
        }
        $retry = $job['status'] !== 'cancelled' && (int) $job['attempts'] < (int) $encoding['render_attempts'];
        $status = $job['status'] === 'cancelled' ? 'cancelled' : ($retry ? 'scheduled' : 'failed');
        $at = gmdate('Y-m-d H:i:s', time() + (int) $encoding['render_retry_delay'] * 60);
        $db->prepare("UPDATE render_jobs SET status=?,worker_slot=NULL,run_key=NULL,progress=NULL,stage=?,
            error_message=?,scheduled_at=IF(?='scheduled',?,scheduled_at),finished_at=IF(?='scheduled',NULL,UTC_TIMESTAMP()) WHERE id=? AND run_key=?")
            ->execute([$status, $retry ? 'Interrupted · retry scheduled' : ucfirst($status),
                $status === 'cancelled' ? null : 'The previous worker stopped before finishing. Check the cron log and hosting limits.',
                $status, $at, $status, $job['id'], $job['run_key']]);
    }

    $work = render_folder($settings['render_work_folder'], true);
    $cutoff = time() - (int) $settings['temp_retention_hours'] * 3600;
    foreach (glob($work . '/job-*', GLOB_ONLYDIR) as $directory) {
        if (filemtime($directory) >= $cutoff || !preg_match('/\Ajob-(\d+)-([a-f0-9]{32})\z/', basename($directory), $match)) continue;
        $query = $db->prepare('SELECT 1 FROM render_jobs WHERE id=? AND run_key=? AND worker_slot IS NOT NULL');
        $query->execute([$match[1], $match[2]]);
        if (!$query->fetchColumn()) worker_cleanup($work, basename($directory));
    }
}

function worker_claim(PDO $db, array $settings, int $slot): ?array
{
    $query = $db->prepare("SELECT id,attempts,schedule_mode,window_until,snapshot FROM render_jobs
        WHERE status IN ('scheduled','queued') AND worker_slot IS NULL AND scheduled_at<=UTC_TIMESTAMP()
        ORDER BY scheduled_at,id LIMIT 25");
    $query->execute();
    foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $job) {
        $snapshot = json_decode($job['snapshot'], true, 32, JSON_THROW_ON_ERROR);
        $db->beginTransaction();
        try {
            $check = $db->prepare('SELECT status,scheduled_at,schedule_mode,window_until,schedule_window FROM render_jobs WHERE id=? FOR UPDATE');
            $check->execute([$job['id']]);
            $current = $check->fetch(PDO::FETCH_ASSOC);
            $now = gmdate('Y-m-d H:i:s');
            if (!in_array($current['status'], ['scheduled','queued'], true) || $current['scheduled_at'] > $now) {
                $db->rollBack();
                continue;
            }
            if ($current['schedule_mode'] === 'overnight' && $current['window_until'] <= $now) {
                // The approved time zone and overnight window survive workspace setting changes.
                $window = json_decode($current['schedule_window'] ?? 'null', true) ?? $snapshot['schedule']['window'];
                $schedule = render_schedule($window + $settings, 'overnight', '');
                $db->prepare("UPDATE render_jobs SET status='scheduled',scheduled_at=?,window_until=?,
                    stage='Next overnight window' WHERE id=?")->execute([$schedule['at'], $schedule['until'], $job['id']]);
                $db->commit();
                continue;
            }
            $key = bin2hex(random_bytes(16));
            $db->prepare("UPDATE render_jobs SET status='preparing',stage='Preparing assets',progress=NULL,attempts=attempts+1,
                started_at=UTC_TIMESTAMP(),heartbeat_at=UTC_TIMESTAMP(),finished_at=NULL,worker_slot=?,run_key=?,error_message=NULL WHERE id=?")
                ->execute([$slot, $key, $job['id']]);
            $db->commit();
            return ['id' => (int) $job['id'], 'run_key' => $key, 'snapshot' => $snapshot];
        } catch (Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
    }
    return null;
}

function worker_render(PDO $db, array $job, array $liveSettings): void
{
    $id = $job['id'];
    $token = $job['run_key'];
    $key = "job-$id-$token";
    $snapshot = $job['snapshot'];
    $settings = $snapshot['encoding'];
    $started = microtime(true);
    $work = $output = null;
    $published = false;
    $lastStage = 'Preparing assets';
    $lastPercent = null;
    try {
        foreach (['ffmpeg', 'ffprobe', 'qrencode'] as $binary) {
            $name = 'render_' . $binary;
            if ($settings[$name] !== '') $settings[$name] = render_binary($binary, $settings[$name]);
        }
        $snapshot['encoding'] = $settings;
        $work = render_folder($settings['render_work_folder'], true);
        $output = render_folder($settings['render_output_folder'], true);
        $workDir = $work . '/' . $key;
        if (!@mkdir($workDir, 0700)) throw new InvalidArgumentException('The private working folder could not be created.');
        $statusQuery = $db->prepare('SELECT status FROM render_jobs WHERE id=? AND run_key=?');
        $update = $db->prepare("UPDATE render_jobs SET status=?,stage=?,progress=COALESCE(GREATEST(COALESCE(progress,0),?),progress),
            heartbeat_at=UTC_TIMESTAMP() WHERE id=? AND run_key=? AND status IN ('preparing','rendering','finalizing')");
        $progress = static function ($status, $stage, $percent) use ($db, $liveSettings, $workDir, $work, $output, $id, $token, $statusQuery, $update, &$lastStage, &$lastPercent): void {
            $statusQuery->execute([$id, $token]);
            if (!in_array($statusQuery->fetchColumn(), ['preparing','rendering','finalizing'], true)) {
                throw new InvalidArgumentException('Rendering was cancelled.');
            }
            $lastStage = (string) $stage;
            if ($percent !== null) {
                $capped = min(99, (int) floor($percent));
                $lastPercent = $lastPercent === null ? $capped : max($lastPercent, $capped);
            }
            render_space($db, $liveSettings, [$work, $output], worker_usage($workDir));
            $update->execute([$status, $stage, $percent === null ? null : min(99, (int) floor($percent)), $id, $token]);
        };
        $progress('preparing', 'Preparing assets', null);
        $results = render_compose($snapshot, $workDir, $started + (int) $settings['render_timeout'], $progress);
        $progress('finalizing', 'Publishing verified MP4', 99);
        $outputDir = $output . '/' . $key;
        if (!@mkdir($outputDir, 0700)) throw new InvalidArgumentException('Check permissions on the private render output folder.');
        foreach (['thumbnail.jpg','video.mp4'] as $file) {
            if (!@rename($workDir . '/' . $file, $outputDir . '/' . $file)) throw new InvalidArgumentException('The verified video could not be moved into private output storage.');
        }
        $db->beginTransaction();
        $quota = $db->prepare("SELECT setting_value FROM app_settings WHERE setting_key='render_storage_mb' FOR UPDATE");
        $quota->execute();
        $limits = ['render_storage_mb' => (int) $quota->fetchColumn()] + $liveSettings;
        render_space($db, $limits, [$output], $results['bytes'] + $results['thumbnail_bytes']);
        $update = $db->prepare("UPDATE render_jobs SET status='completed',stage=?,progress=100,finished_at=UTC_TIMESTAMP(),
            worker_slot=NULL,run_key=NULL,output_dir=?,output_bytes=?,thumbnail_bytes=?,output_seconds=?,output_width=?,output_height=?,processing_ms=?
            WHERE id=? AND run_key=? AND status='finalizing'");
        $update->execute([$results['cut_fallback'] ? 'Completed with hard cuts' : 'Completed', $key, $results['bytes'], $results['thumbnail_bytes'],
            $results['seconds'], $snapshot['width'], $snapshot['height'], (int) round((microtime(true) - $started) * 1000), $id, $token]);
        $written = $update->rowCount() === 1;
        $db->commit();
        $published = $written;
        if ($published) fwrite(STDOUT, gmdate('c') . " Job $id completed.\n");
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        $message = $error instanceof InvalidArgumentException ? $error->getMessage() : 'A worker error stopped rendering. Check the worker log and server configuration.';
        $category = $error instanceof RenderProcessException ? $error->category : ($error instanceof InvalidArgumentException ? 'validation' : 'worker_error');
        $scenesMeta = [];
        foreach ($snapshot['scenes'] ?? [] as $index => $scene) {
            $asset = $scene['asset'] ?? [];
            $scenesMeta[] = [
                'scene' => $index + 1,
                'kind' => $asset['kind'] ?? null,
                'width' => isset($asset['width']) ? (int) $asset['width'] : null,
                'height' => isset($asset['height']) ? (int) $asset['height'] : null,
                'frames' => (int) ($scene['frames'] ?? 0),
                'fit' => $scene['fit'] ?? null,
                'trim_start' => isset($scene['trim_start']) ? number_format((float) $scene['trim_start'], 3, '.', '') : null,
                'trim_end' => isset($scene['trim_end']) ? number_format((float) $scene['trim_end'], 3, '.', '') : null,
            ];
        }
        render_write_diagnostic($id, [
            'job_id' => $id,
            'recorded_at' => gmdate('c'),
            'stage' => $lastStage,
            'progress' => $lastPercent,
            'category' => $category,
            'error_message' => $message,
            'exit_code' => $error instanceof RenderProcessException ? $error->exitCode : null,
            'signal' => $error instanceof RenderProcessException ? $error->signal : null,
            'command' => $error instanceof RenderProcessException ? $error->commandSummary : '',
            'stderr' => $error instanceof RenderProcessException ? $error->stderr : '',
            'input_metadata' => [
                'aspect' => $snapshot['aspect'] ?? null,
                'width' => $snapshot['width'] ?? null,
                'height' => $snapshot['height'] ?? null,
                'fps' => $snapshot['fps'] ?? null,
                'duration' => isset($snapshot['duration']) ? number_format((float) $snapshot['duration'], 2, '.', '') : null,
                'voice_seconds' => isset($snapshot['voice']['seconds']) ? number_format((float) $snapshot['voice']['seconds'], 2, '.', '') : null,
                'transition' => $snapshot['preferences']['transition'] ?? null,
                'subtitle' => $snapshot['preferences']['subtitle'] ?? null,
                'qr' => !empty($snapshot['preferences']['qr']),
                'branding' => !empty($snapshot['preferences']['branding']),
                'threads' => (int) ($settings['render_threads'] ?? 1),
                'preset' => $settings['render_preset'] ?? null,
                'scenes' => $scenesMeta,
            ],
        ]);
        $update = $db->prepare("UPDATE render_jobs SET status='failed',stage='Failed',error_message=?,finished_at=UTC_TIMESTAMP()
            WHERE id=? AND run_key=? AND status IN ('preparing','rendering','finalizing')");
        $update->execute([substr($message, 0, 255), $id, $token]);
        if ($update->rowCount()) {
            $detail = $error instanceof RenderProcessException
                ? ' [stage=' . $lastStage . ', category=' . $category . ($error->exitCode !== null ? ', exit=' . $error->exitCode : '') . ($error->signal !== null ? ', signal=' . $error->signal : '') . ']'
                : ' [stage=' . $lastStage . ']';
            fwrite(STDERR, gmdate('c') . " Job $id failed. " . $message . $detail . "\n");
        }
    } finally {
        if ($work !== null) worker_cleanup($work, $key);
        if (!$published && $output !== null) {
            // A lost connection at commit can leave the final outcome unknown to this process.
            $query = $db->prepare("SELECT 1 FROM render_jobs WHERE id=? AND status='completed' AND output_dir=?");
            $query->execute([$id, $key]);
            if (!$query->fetchColumn()) worker_cleanup($output, $key, true);
        }
        $db->prepare('UPDATE render_jobs SET worker_slot=NULL,run_key=NULL WHERE id=? AND run_key=?')->execute([$id, $token]);
    }
}

try {
    $manual = in_array('--manual', $argv, true);
    $db = main_database();
    $settings = render_configuration($db);
    $root = private_asset_directory('', true);
    $coordinator = worker_lock($root, 'render-coordinator');
    if (!$coordinator) exit(0);
    $slots = [];
    for ($slot = 1; $slot <= 10; $slot++) $slots[$slot] = worker_lock($root, 'render-worker-' . $slot);
    worker_recover($db, $slots, $settings);
    $limit = max(1, min(10, (int) $settings['simultaneous_renders']));
    $busy = count(array_filter($slots, static fn ($handle) => !$handle));
    $available = array_keys(array_filter($slots));
    if ($busy >= $limit || !$available || ($settings['render_schedule'] === 'manual' && !$manual)) exit(0);
    $slot = $available[0];
    $job = worker_claim($db, $settings, $slot);
    if (!$job) exit(0);
    $GLOBALS['render_worker_lock'] = $slots[$slot];
    foreach ($slots as $index => $other) {
        if ($index !== $slot && $other) fclose($other);
    }
    fclose($coordinator);
    worker_render($db, $job, $settings);
} catch (Throwable $error) {
    $message = $error instanceof InvalidArgumentException ? $error->getMessage() : 'Check Studio database connectivity, migration and worker permissions.';
    fwrite(STDERR, gmdate('c') . ' Render worker stopped. ' . $message . "\n");
    exit(1);
}
