<?php
require_once __DIR__ . '/../includes/settings.php';
require_admin();
$defaults = app_settings(main_database());
$pageTitle = 'Render Queue';
$pageSubtitle = 'Video rendering and scheduled jobs';
$activePage = 'render_queue';
include __DIR__ . '/../includes/header.php';
?>

<div class="alert alert-light border d-flex flex-wrap align-items-center justify-content-between gap-2 small">
    <div>
        <strong>Render Preferences</strong>
        <span class="ms-1"><?= e(render_schedules()[$defaults['render_schedule']]) ?></span>
        <?php if ($defaults['render_schedule'] === 'nighttime'): ?>
            <span><?= e($defaults['render_start'] . '–' . $defaults['render_end'] . ' ' . $defaults['timezone']) ?></span>
        <?php endif; ?>
        <span class="ms-1">&middot; Up to <?= (int) $defaults['simultaneous_renders'] ?> simultaneous jobs</span>
    </div>
    <a class="btn btn-outline-secondary btn-sm" href="<?= e(app_url('settings/general.php')) ?>">Edit Preferences</a>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-md-4 col-lg">
        <div class="co-card co-kpi-card">
            <div>
                <div class="co-kpi-label">Pending</div>
                <div class="co-kpi-value">0</div>
            </div>
            <div class="co-kpi-icon co-icon-warning"><i class="bi bi-clock"></i></div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-lg">
        <div class="co-card co-kpi-card">
            <div>
                <div class="co-kpi-label">Scheduled</div>
                <div class="co-kpi-value">0</div>
            </div>
            <div class="co-kpi-icon co-icon-indigo"><i class="bi bi-calendar-event"></i></div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-lg">
        <div class="co-card co-kpi-card">
            <div>
                <div class="co-kpi-label">Processing</div>
                <div class="co-kpi-value">0</div>
            </div>
            <div class="co-kpi-icon co-icon-sky"><i class="bi bi-gear-wide-connected"></i></div>
        </div>
    </div>
    <div class="col-6 col-md-6 col-lg">
        <div class="co-card co-kpi-card">
            <div>
                <div class="co-kpi-label">Completed</div>
                <div class="co-kpi-value">0</div>
            </div>
            <div class="co-kpi-icon co-icon-success"><i class="bi bi-check2-all"></i></div>
        </div>
    </div>
    <div class="col-12 col-md-6 col-lg">
        <div class="co-card co-kpi-card">
            <div>
                <div class="co-kpi-label">Failed</div>
                <div class="co-kpi-value">0</div>
            </div>
            <div class="co-kpi-icon co-icon-danger"><i class="bi bi-x-octagon"></i></div>
        </div>
    </div>
</div>

<div class="co-card">
    <div class="co-card-header flex-wrap">
        <ul class="nav nav-pills gap-1" role="tablist">
            <li class="nav-item"><button class="nav-link active btn-sm" data-bs-toggle="pill" type="button">All Jobs</button></li>
            <li class="nav-item"><button class="nav-link btn-sm" data-bs-toggle="pill" type="button">Pending</button></li>
            <li class="nav-item"><button class="nav-link btn-sm" data-bs-toggle="pill" type="button">Processing</button></li>
            <li class="nav-item"><button class="nav-link btn-sm" data-bs-toggle="pill" type="button">Completed</button></li>
            <li class="nav-item"><button class="nav-link btn-sm" data-bs-toggle="pill" type="button">Failed</button></li>
        </ul>
        <button type="button" class="btn btn-outline-secondary btn-sm" data-unavailable-action="Refreshing queue status">
            <i class="bi bi-arrow-clockwise me-1"></i>Refresh
        </button>
    </div>
    <div class="co-card-body">
        <?php render_empty_state(
            'bi-cpu',
            'No render jobs in queue',
            'When you submit a video in Step 6, its progress, timestamps, retry, and cancel controls will appear here.'
        ); ?>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
