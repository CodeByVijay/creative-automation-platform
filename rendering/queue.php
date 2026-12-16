<?php
require_once __DIR__ . '/../includes/render_jobs.php';

$admin = require_admin();
$db = main_database();
$defaults = render_configuration($db);
$filters = ['' => 'All Jobs', 'scheduled' => 'Scheduled', 'queued' => 'Queued', 'rendering' => 'Rendering',
    'completed' => 'Completed', 'failed' => 'Failed', 'cancelled' => 'Cancelled'];
$filter = $_GET['status'] ?? '';
if (!is_string($filter) || !isset($filters[$filter])) $filter = '';
$clause = $filter === 'rendering' ? " AND status IN ('preparing','rendering','finalizing')" : ($filter ? ' AND status=?' : '');
$before = filter_input(INPUT_GET, 'before', FILTER_VALIDATE_INT) ?: PHP_INT_MAX;
$args = [$admin['id'], $before];
if ($filter && $filter !== 'rendering') $args[] = $filter;
$query = $db->prepare("SELECT id,draft_id,campaign_name,aspect_ratio,status,stage,progress,attempts,scheduled_at,error_message,
    output_dir,output_bytes,thumbnail_bytes, JSON_UNQUOTE(JSON_EXTRACT(snapshot,'$.encoding.render_output_folder')) AS folder,
    JSON_UNQUOTE(JSON_EXTRACT(snapshot,'$.encoding.render_attempts')) AS max_attempts
    FROM render_jobs WHERE admin_id=? AND id<?" . $clause . ' ORDER BY id DESC LIMIT 51');
$query->execute($args);
$jobs = $query->fetchAll(PDO::FETCH_ASSOC);
$more = count($jobs) > 50;
if ($more) array_pop($jobs);
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
$pageTitle = 'Render Queue';
$pageSubtitle = 'Scheduled videos, active renders and finished exports';
$activePage = 'render_queue';
include __DIR__ . '/../includes/header.php';
?>
<div id="renderQueue" data-endpoint="<?= e(app_url('videos/render.php')) ?>" data-csrf="<?= e($_SESSION['csrf']) ?>">
    <div class="co-card mb-3">
        <div class="co-card-body d-flex align-items-end gap-3 flex-wrap justify-content-between">
            <form method="get">
                <label for="queueFilter" class="form-label fw-semibold small">Filter by status</label>
                <select class="form-select" id="queueFilter" name="status" data-select2="false" onchange="this.form.submit()">
                    <?php foreach ($filters as $key => $label): ?><option value="<?= e($key) ?>"<?= selected_option($filter, $key) ?>><?= e($label) ?></option><?php endforeach; ?>
                </select>
            </form>
            <a class="btn btn-outline-secondary" href="<?= e(app_url('settings/render.php')) ?>">Render Settings</a>
        </div>
    </div>
    <?php if ($defaults['render_schedule'] === 'manual'): ?>
        <div class="alert alert-info"><i class="bi bi-info-circle-fill me-2"></i>Manual-only mode is active. The server operator can run a worker manually.</div>
    <?php endif; ?>
    <div data-queue-notice hidden></div>
    <div class="row row-cols-1 row-cols-lg-2 g-3">
        <?php foreach ($jobs as $row):
            $job = render_public_job($row, $defaults['timezone'], (int) $defaults['render_attempts']);
            $maxAttempts = (int) $job['max_attempts'];
            $resume = app_url('videos/create.php?draft=' . $row['draft_id'] . '&step=6');
            $pending = in_array($row['status'], ['queued','scheduled'], true);
            $running = in_array($row['status'], ['preparing','rendering','finalizing'], true);
            $label = ucfirst($row['status']);
            ?>
            <div class="col" data-render-job="<?= (int) $row['id'] ?>" data-draft="<?= (int) $row['draft_id'] ?>" data-state="<?= e($row['status']) ?>">
                <article class="co-card h-100">
                    <div class="co-card-body">
                        <div class="d-flex flex-wrap gap-2 justify-content-between align-items-start mb-2">
                            <h2 class="h6 text-break mb-0"><?= e($row['campaign_name']) ?></h2>
                            <span class="co-badge <?= $row['status'] === 'completed' ? 'co-badge-success' : 'co-badge-neutral' ?>"><?= e($row['aspect_ratio']) ?></span>
                        </div>
                        <?php if (isset($job['thumbnail'])): ?>
                            <img class="co-render-thumb mb-2" loading="lazy" src="<?= e($job['thumbnail']) ?>" alt="Frame from the completed video">
                        <?php endif; ?>
                        <div data-render-stage class="small fw-semibold"><?= e($label . ($row['stage'] && $row['stage'] !== $label ? ' · ' . $row['stage'] : '')) ?></div>
                        <div class="small text-muted">Eligible <?= e($job['scheduled']) ?> · Attempts <?= (int) $row['attempts'] ?>/<?= $maxAttempts ?> <strong data-render-progress><?= $row['progress'] === null ? '' : (int) $row['progress'] . '%' ?></strong></div>
                        <?php if ($row['error_message']): ?>
                            <div class="alert alert-<?= $row['status'] === 'failed' ? 'danger' : 'warning' ?> small mt-2 mb-0" role="status">
                                <i class="bi <?= $row['status'] === 'failed' ? 'bi-x-circle-fill' : 'bi-exclamation-triangle-fill' ?> me-1"></i><?= e($row['error_message']) ?>
                            </div>
                        <?php endif; ?>
                        <div class="d-flex flex-wrap gap-2 mt-3">
                            <a href="<?= e($resume) ?>" class="btn btn-outline-primary btn-sm">Open Campaign</a>
                            <?php if (isset($job['download'])): ?>
                                <a class="btn btn-outline-secondary btn-sm" href="<?= e($job['download']) ?>">Download MP4</a>
                            <?php endif; ?>
                            <?php if (isset($job['diagnostic_url'])): ?>
                                <a class="btn btn-outline-secondary btn-sm" href="<?= e($job['diagnostic_url']) ?>">Failure Details</a>
                            <?php endif; ?>
                            <?php if ($pending): ?>
                                <button type="button" class="btn btn-outline-secondary btn-sm" data-job-action="reschedule">Reschedule</button>
                            <?php endif; ?>
                            <?php if ($pending || $running): ?>
                                <button type="button" class="btn btn-outline-danger btn-sm" data-job-action="cancel">Cancel Job</button>
                            <?php elseif ($row['status'] === 'failed' && (int) $row['attempts'] < $maxAttempts): ?>
                                <button type="button" class="btn btn-outline-primary btn-sm" data-job-action="retry">Retry Same Video</button>
                            <?php elseif ($row['status'] === 'failed' && (int) $row['attempts'] >= $maxAttempts && (int) $row['attempts'] < 10): ?>
                                <button type="button" class="btn btn-outline-warning btn-sm" data-job-action="recover">Recover &amp; Retry</button>
                            <?php endif; ?>
                        </div>
                    </div>
                </article>
            </div>
        <?php endforeach; ?>
    </div>
    <?php if (!$jobs) render_empty_state('bi-cpu', 'No matching render jobs', 'Submit or schedule a video from Step 6 of your campaign.'); ?>
    <?php if ($more): ?><a class="btn btn-outline-secondary mt-3" href="<?= e(app_url('rendering/queue.php?status=' . $filter . '&before=' . end($jobs)['id'])) ?>">Older Jobs</a><?php endif; ?>
</div>

<div class="modal fade" id="queueScheduleModal" tabindex="-1" aria-labelledby="queueScheduleTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content">
            <div class="modal-header"><h2 class="h5 modal-title" id="queueScheduleTitle">Reschedule Video</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <div data-queue-error hidden></div>
                <label class="form-label fw-semibold" for="queueScheduleMode">New render time</label>
                <select class="form-select" id="queueScheduleMode" name="mode" data-select2="false">
                    <option value="overnight">Render Overnight</option>
                    <option value="custom">Choose Date and Time</option>
                    <option value="now">As Soon as a Worker Is Available</option>
                </select>
                <div class="mt-3" hidden>
                    <label class="form-label" for="queueScheduleDate">Date and time (<?= e($defaults['timezone']) ?>)</label>
                    <input class="form-control" type="datetime-local" id="queueScheduleDate" name="scheduled">
                </div>
            </div>
            <div class="modal-footer"><button class="btn btn-primary co-btn-primary" type="submit">Save Schedule</button></div>
        </form>
    </div>
</div>
<script defer src="<?= e(asset_url('js/render.js')) ?>"></script>
<?php include __DIR__ . '/../includes/footer.php'; ?>
