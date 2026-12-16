<?php
require_once __DIR__ . '/../includes/render_jobs.php';

$admin = require_admin();
if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
    header('Allow: GET, HEAD');
    http_response_code(405);
    exit;
}
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0;
$db = main_database();
$query = $db->prepare('SELECT id, draft_id, campaign_name, aspect_ratio, status, stage, progress, attempts, error_message, finished_at
    FROM render_jobs WHERE id=? AND admin_id=?');
$query->execute([$id, $admin['id']]);
$job = $query->fetch(PDO::FETCH_ASSOC);
if (!$job) {
    http_response_code(404);
    exit('Render job not found.');
}
$diagnostic = render_read_diagnostic((int) $job['id']);
$download = ($_GET['download'] ?? '') === '1';
if ($download) {
    session_write_close();
    if (!$diagnostic) {
        http_response_code(404);
        exit('No diagnostic log is available for this job.');
    }
    $lines = [
        'CreativeOps Studio — Render Failure Diagnostic',
        'Job ID: ' . (int) $job['id'],
        'Campaign: ' . (string) $job['campaign_name'],
        'Recorded At: ' . (string) ($diagnostic['recorded_at'] ?? ''),
        'Failed Stage: ' . (string) ($diagnostic['stage'] ?? $job['stage']),
        'Progress: ' . ($diagnostic['progress'] !== null ? (int) $diagnostic['progress'] . '%' : 'N/A'),
        'Category: ' . (string) ($diagnostic['category'] ?? 'unknown'),
        'Exit Code: ' . ($diagnostic['exit_code'] !== null ? (string) $diagnostic['exit_code'] : 'N/A'),
        'Signal: ' . ($diagnostic['signal'] !== null ? (string) $diagnostic['signal'] : 'N/A'),
        'Summary: ' . (string) ($diagnostic['error_message'] ?? $job['error_message']),
        '',
        '--- Command Summary ---',
        (string) ($diagnostic['command'] ?: '(none)'),
        '',
        '--- Input Metadata ---',
        json_encode($diagnostic['input_metadata'] ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '{}',
        '',
        '--- FFmpeg / Tool Stderr ---',
        (string) ($diagnostic['stderr'] ?: '(empty)'),
        '',
    ];
    $body = implode("\n", $lines);
    header('Content-Type: text/plain; charset=UTF-8');
    header('Content-Disposition: attachment; filename="render-job-' . (int) $job['id'] . '-diagnostic.txt"');
    header('Content-Length: ' . strlen($body));
    header('Cache-Control: no-store');
    if ($_SERVER['REQUEST_METHOD'] === 'GET') echo $body;
    exit;
}

$pageTitle = 'Render Failure Diagnostics · Job #' . (int) $job['id'];
$pageSubtitle = 'Sanitized failure details for ' . (string) $job['campaign_name'];
$activePage = 'render_queue';
include __DIR__ . '/../includes/header.php';
?>
<div class="co-card mb-3">
    <div class="co-card-body d-flex flex-wrap gap-2 justify-content-between align-items-center">
        <div>
            <h2 class="h6 mb-1"><?= e($job['campaign_name']) ?> (Job #<?= (int) $job['id'] ?>)</h2>
            <div class="small text-muted">Status: <?= e(ucfirst($job['status'])) ?> · Attempts: <?= (int) $job['attempts'] ?></div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <?php if ($diagnostic): ?>
                <a class="btn btn-outline-primary btn-sm" href="<?= e(app_url('videos/render_diagnostic.php?id=' . (int) $job['id'] . '&download=1')) ?>">
                    <i class="bi bi-download me-1"></i>Download Diagnostic Log
                </a>
            <?php endif; ?>
            <a class="btn btn-outline-secondary btn-sm" href="<?= e(app_url('rendering/queue.php')) ?>">Back to Render Queue</a>
        </div>
    </div>
</div>
<?php if (!$diagnostic): ?>
    <div class="alert alert-info">
        <i class="bi bi-info-circle-fill me-2"></i>No detailed diagnostic log was recorded for this job.
        <?php if ($job['error_message']): ?>
            <div class="mt-2 small">Recorded message: <?= e($job['error_message']) ?></div>
        <?php endif; ?>
    </div>
<?php else: ?>
    <div class="co-card">
        <div class="co-card-body">
            <dl class="row small mb-3">
                <dt class="col-sm-3">Failed Stage</dt>
                <dd class="col-sm-9"><?= e((string) ($diagnostic['stage'] ?? $job['stage'])) ?><?= $diagnostic['progress'] !== null ? ' (' . (int) $diagnostic['progress'] . '%)' : '' ?></dd>
                <dt class="col-sm-3">Failure Category</dt>
                <dd class="col-sm-9"><code><?= e((string) ($diagnostic['category'] ?? 'unknown')) ?></code></dd>
                <dt class="col-sm-3">Exit Code / Signal</dt>
                <dd class="col-sm-9">
                    Exit: <?= $diagnostic['exit_code'] !== null ? (int) $diagnostic['exit_code'] : 'N/A' ?>
                    · Signal: <?= $diagnostic['signal'] !== null ? (int) $diagnostic['signal'] : 'N/A' ?>
                </dd>
                <dt class="col-sm-3">Recorded At (UTC)</dt>
                <dd class="col-sm-9"><?= e((string) ($diagnostic['recorded_at'] ?? '')) ?></dd>
                <dt class="col-sm-3">Error Summary</dt>
                <dd class="col-sm-9 text-danger"><?= e((string) ($diagnostic['error_message'] ?? $job['error_message'])) ?></dd>
            </dl>
            <?php if (!empty($diagnostic['command'])): ?>
                <h3 class="h6 small fw-bold text-uppercase text-muted">Command Summary</h3>
                <pre class="bg-light border rounded p-2 small text-break mb-3" style="white-space:pre-wrap;"><?= e((string) $diagnostic['command']) ?></pre>
            <?php endif; ?>
            <h3 class="h6 small fw-bold text-uppercase text-muted">FFmpeg / Tool Output (Sanitized)</h3>
            <pre class="bg-light border rounded p-2 small text-break mb-3" style="white-space:pre-wrap;max-height:320px;overflow:auto;"><?= e((string) ($diagnostic['stderr'] ?: '(no stderr output captured)')) ?></pre>
            <h3 class="h6 small fw-bold text-uppercase text-muted">Input Metadata</h3>
            <pre class="bg-light border rounded p-2 small text-break mb-0" style="white-space:pre-wrap;max-height:280px;overflow:auto;"><?= e(json_encode($diagnostic['input_metadata'] ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '{}') ?></pre>
        </div>
    </div>
<?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
