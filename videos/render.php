<?php
require_once __DIR__ . '/../includes/render_jobs.php';

$admin = (int) require_admin()['id'];
$db = main_database();
header('Content-Type: application/json; charset=UTF-8');
try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        session_write_close();
        $draft = filter_input(INPUT_GET, 'draft', FILTER_VALIDATE_INT) ?: 0;
        $id = filter_input(INPUT_GET, 'job', FILTER_VALIDATE_INT) ?: 0;
        $settings = render_configuration($db);
        $ids = $_GET['queue'] ?? '';
        if (is_string($ids) && preg_match('/\A\d{1,10}(?:,\d{1,10}){0,49}\z/', $ids)) {
            $ids = explode(',', $ids);
            $query = $db->prepare('SELECT id,status,stage,progress FROM render_jobs WHERE admin_id=? AND id IN ('
                . implode(',', array_fill(0, count($ids), '?')) . ')');
            $query->execute(array_merge([$admin], $ids));
            $result = ['jobs' => $query->fetchAll(PDO::FETCH_ASSOC)];
        } else {
            $result = ['job' => render_public_job(render_job_state($db, $admin, $draft, $id), $settings['timezone'], (int) $settings['render_attempts'])];
        }
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();
        session_write_close();
        $draft = setting_integer('draft_id', 'Campaign', 1, 4294967295);
        $action = setting_choice('action', 'render action', array_fill_keys(['save', 'review', 'submit', 'cancel', 'retry', 'recover', 'reschedule'], true));
        $settings = render_configuration($db);
        $db->beginTransaction();
        $campaign = render_lock_campaign($db, $admin, $draft);
        if ($action === 'save') {
            render_save_preferences($db, $admin, $draft);
            $result = ['saved' => true];
        } elseif ($action === 'review' || $action === 'submit') {
            $key = post_value('request_key');
            if (!preg_match('/\A[a-f0-9]{32}\z/', $key)) throw new InvalidArgumentException('Reload Final Review to start a new submission.');
            $query = $db->prepare('SELECT id,draft_id FROM render_jobs WHERE admin_id=? AND request_key=?');
            $query->execute([$admin, $key]);
            $existing = $query->fetch(PDO::FETCH_ASSOC);
            if ($action === 'submit' && $existing && (int) $existing['draft_id'] === $draft) {
                $result = ['id' => (int) $existing['id']];
            } else {
                $version = setting_integer('version', 'Script version', 1, 4294967295);
                $revision = setting_integer('revision', 'Saved timeline revision', 1, 4294967295);
                $timing = setting_choice('timing', 'timing option', ['exact' => 1, 'match' => 1, 'pad' => 1]);
                $mode = setting_choice('mode', 'scheduling option', ['now' => 1, 'overnight' => 1, 'custom' => 1]);
                $schedule = render_schedule($settings, $mode, post_value('scheduled'));
                $snapshot = render_snapshot($db, $admin, $draft, $campaign, $version, $revision, $timing);
                $hash = hash('sha256', json_encode([$snapshot, $key, $mode, post_value('scheduled'), $schedule['window'], $schedule['until']], JSON_THROW_ON_ERROR));
                if ($action === 'review') {
                    $result = ['fingerprint' => $hash, 'duration' => $snapshot['duration'], 'narration' => $snapshot['voice']['seconds'],
                        'width' => $snapshot['width'], 'height' => $snapshot['height'], 'fps' => $snapshot['fps'],
                        'scheduled' => $mode === 'now' ? 'As soon as a worker is available' : $schedule['local'],
                        'scenes' => count($snapshot['scenes'])];
                } else {
                    if (!checked_setting('approved') || !hash_equals($hash, post_value('fingerprint'))) {
                        throw new RenderReadinessError('The saved campaign or render settings changed. Review the current video and confirm again.', 6);
                    }
                    $query = $db->prepare("SELECT id FROM render_jobs WHERE draft_id=? AND status IN ('scheduled','queued','preparing','rendering','finalizing') LIMIT 1");
                    $query->execute([$draft]);
                    if ($query->fetchColumn()) throw new InvalidArgumentException('This campaign already has an active render. Open Render Queue to manage it.');
                    $snapshot['schedule'] = $schedule;
                    $query = $db->prepare("SELECT COALESCE(SUM(cost_inr),0) FROM api_usage_logs WHERE id IN
                        (SELECT usage_id FROM voiceover_generations WHERE draft_id=? AND admin_id=?)
                        AND status IN ('calculated','estimated','measured')");
                    $query->execute([$draft, $admin]);
                    // Historical script generation logs are not linked to a campaign.
                    $voiceCost = $query->fetchColumn();
                    $db->prepare('INSERT INTO render_jobs (draft_id,admin_id,script_version_id,voiceover_id,music_id,campaign_name,
                        aspect_ratio,snapshot,request_key,status,scheduled_at,schedule_mode,window_until,schedule_window,recorded_cost) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
                        ->execute([$draft, $admin, $version, $snapshot['voice']['id'], $snapshot['music']['id'] ?? null, $campaign['title'],
                            $snapshot['aspect'], json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE), $key,
                            $schedule['at'] > gmdate('Y-m-d H:i:s') ? 'scheduled' : 'queued', $schedule['at'], $mode,
                            $schedule['until'], json_encode($schedule['window'], JSON_THROW_ON_ERROR), $voiceCost]);
                    $id = (int) $db->lastInsertId();
                    $ids = array_map(static fn ($scene) => (int) $scene['asset']['id'], $snapshot['scenes']);
                    if ($snapshot['logo']) $ids[] = (int) $snapshot['logo']['id'];
                    $query = $db->prepare('INSERT INTO render_job_media (job_id,media_id) VALUES (?,?)');
                    foreach (array_unique($ids) as $assetId) $query->execute([$id, $assetId]);
                    $result = ['id' => $id];
                }
            }
        } else {
            $id = setting_integer('job_id', 'Render job', 1, 4294967295);
            $query = $db->prepare('SELECT status,attempts,snapshot FROM render_jobs WHERE id=? AND admin_id=? AND draft_id=? FOR UPDATE');
            $query->execute([$id, $admin, $draft]);
            $job = $query->fetch(PDO::FETCH_ASSOC);
            if (!$job) throw new InvalidArgumentException('Render job could not be found.');
            if ($action === 'cancel' && in_array($job['status'], ['scheduled','queued','preparing','rendering','finalizing'], true)) {
                $db->prepare("UPDATE render_jobs SET status='cancelled',stage='Cancelled',finished_at=UTC_TIMESTAMP(),error_message=NULL WHERE id=?")
                    ->execute([$id]);
            } elseif ($action === 'reschedule' && in_array($job['status'], ['scheduled','queued'], true)) {
                $mode = setting_choice('mode', 'scheduling option', ['now' => 1, 'overnight' => 1, 'custom' => 1]);
                $schedule = render_schedule($settings, $mode, post_value('scheduled'));
                $db->prepare("UPDATE render_jobs SET status=?,scheduled_at=?,schedule_mode=?,window_until=?,schedule_window=?,stage='',error_message=NULL WHERE id=?")
                    ->execute([$schedule['at'] > gmdate('Y-m-d H:i:s') ? 'scheduled' : 'queued', $schedule['at'], $mode, $schedule['until'], json_encode($schedule['window'], JSON_THROW_ON_ERROR), $id]);
            } elseif (($action === 'retry' || $action === 'recover') && $job['status'] === 'failed') {
                $snapshot = json_decode($job['snapshot'], true, 32, JSON_THROW_ON_ERROR);
                $attempts = (int) $job['attempts'];
                $maxAttempts = max(1, (int) ($snapshot['encoding']['render_attempts'] ?? $settings['render_attempts']));
                if ($action === 'retry' && $attempts >= $maxAttempts) {
                    throw new InvalidArgumentException('This job reached its attempt limit. Use Recover & Retry after resolving the issue, or review and render another version.');
                }
                if ($action === 'recover') {
                    if ($attempts < $maxAttempts) {
                        throw new InvalidArgumentException('This job still has standard retries remaining. Use Retry Same Video.');
                    }
                    if ($attempts >= 10) {
                        throw new InvalidArgumentException('This job reached the maximum recovery limit (10 attempts). Review and submit a new render.');
                    }
                }
                render_checked_asset('voiceovers', $snapshot['voice'] ?? [], 'The saved narration file is no longer available. Review and render a new version.');
                foreach ($snapshot['scenes'] ?? [] as $index => $scene) {
                    render_checked_asset('media', $scene['asset'] ?? [], 'The saved media file for scene ' . ($index + 1) . ' is no longer available. Review and render a new version.');
                }
                if (!empty($snapshot['logo'])) {
                    render_checked_asset('media', $snapshot['logo'], 'The saved logo file is no longer available. Review and render a new version.');
                }
                if (!empty($snapshot['music'])) {
                    render_checked_asset('music', $snapshot['music'], 'The saved music file is no longer available. Review and render a new version.');
                }
                $check = $db->prepare("SELECT id FROM render_jobs WHERE draft_id=? AND status IN ('scheduled','queued','preparing','rendering','finalizing') LIMIT 1");
                $check->execute([$draft]);
                if ($check->fetchColumn()) throw new InvalidArgumentException('Finish or cancel the active job for this campaign first.');
                if ($action === 'recover') {
                    $snapshot['encoding']['render_attempts'] = $attempts + 1;
                    $db->prepare("UPDATE render_jobs SET status='queued',scheduled_at=UTC_TIMESTAMP(),schedule_mode='now',window_until=NULL,
                        stage='Admin recovery queued',progress=NULL,finished_at=NULL,error_message=NULL,snapshot=? WHERE id=?")
                        ->execute([json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE), $id]);
                    audit_change($db, $admin, 'recovered', 'render_job', $id, ['status', 'render_attempts']);
                } else {
                    $db->prepare("UPDATE render_jobs SET status='queued',scheduled_at=UTC_TIMESTAMP(),schedule_mode='now',window_until=NULL,
                        stage='',progress=NULL,finished_at=NULL,error_message=NULL WHERE id=?")->execute([$id]);
                }
            } else {
                throw new InvalidArgumentException('This action is no longer available for the job’s current status.');
            }
            $result = ['id' => $id];
        }
        $db->commit();
        if (isset($result['id'])) $result['job'] = render_public_job(render_job_state($db, $admin, $draft, $result['id']), $settings['timezone'], (int) $settings['render_attempts']);
    } else {
        header('Allow: GET, POST');
        http_response_code(405);
        exit;
    }
    echo json_encode($result, JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    if ($db->inTransaction()) $db->rollBack();
    $expected = $error instanceof InvalidArgumentException;
    if (!$expected) error_log('CreativeOps render request failed (' . get_class($error) . ').');
    http_response_code($expected ? 422 : 503);
    echo json_encode(['error' => $expected ? $error->getMessage() : 'Rendering is temporarily unavailable. Check the database upgrade and try again.',
        'step' => $error instanceof RenderReadinessError ? $error->step : null]);
}
