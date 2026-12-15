<?php
/**
 * CreativeOps Studio — Creative Workspace Dashboard
 */
require_once __DIR__ . '/includes/settings.php';
require_admin();
$db = main_database();
$settings = app_settings($db);
$month = (new DateTimeImmutable('now', new DateTimeZone($settings['timezone'])))
    ->modify('first day of this month')->setTime(0, 0)->setTimezone(new DateTimeZone('UTC'));
$usageQuery = $db->prepare("SELECT COALESCE(SUM(cost_inr),0) FROM api_usage_logs WHERE status = 'measured' AND created_at >= ?");
$usageQuery->execute([$month->format('Y-m-d H:i:s')]);
$monthlySpend = $usageQuery->fetchColumn();
$providerQuery = $db->prepare('SELECT name, service_type, active FROM api_providers ORDER BY service_type, name');
$providerQuery->execute();
$providers = $providerQuery->fetchAll(PDO::FETCH_ASSOC);
$services = ['script' => 'Scripts & Storyboards', 'tts' => 'Voiceover', 'stock' => 'Stock Media'];
$history = $db->prepare('SELECT event_name, record_type FROM activity_logs ORDER BY id DESC LIMIT 3');
$history->execute();
$recentChanges = $history->fetchAll(PDO::FETCH_ASSOC);
$pageTitle = 'Dashboard';
$pageSubtitle = 'Creative workspace overview, render queue, and provider status';
$activePage = 'dashboard';
include __DIR__ . '/includes/header.php';
?>

<!-- Compact Creative Workspace Banner -->
<section class="co-hero-banner mb-3">
    <div class="row align-items-center g-3">
        <div class="col-12 col-lg-8">
            <h2 class="h5 fw-bold mb-1">Welcome to CreativeOps Studio</h2>
            <p class="mb-0 text-white-50 small" style="max-width: 580px;">
                Produce marketing videos from product catalogs, AI scripts, natural voiceovers, and cached stock media.
            </p>
        </div>
        <div class="col-12 col-lg-4 text-lg-end">
            <a href="<?= e(app_url('videos/create.php')) ?>" class="btn btn-light fw-semibold px-3">
                <i class="bi bi-plus-circle me-1 text-primary"></i>Create New Video
            </a>
        </div>
    </div>
</section>

<!-- Compact KPI Metric Strip -->
<section class="row g-3 mb-4" aria-label="Workspace Metrics">
    <div class="col-6 col-md-4 col-xl">
        <div class="co-card co-kpi-card h-100">
            <div>
                <div class="co-kpi-label">Total Projects</div>
                <div class="co-kpi-value">0</div>
                <div class="co-kpi-meta">No projects yet</div>
            </div>
            <div class="co-kpi-icon co-icon-indigo"><i class="bi bi-collection-play"></i></div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl">
        <div class="co-card co-kpi-card h-100">
            <div>
                <div class="co-kpi-label">Completed Videos</div>
                <div class="co-kpi-value">0</div>
                <div class="co-kpi-meta">Ready to download</div>
            </div>
            <div class="co-kpi-icon co-icon-success"><i class="bi bi-check-circle"></i></div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl">
        <div class="co-card co-kpi-card h-100">
            <div>
                <div class="co-kpi-label">Pending Renders</div>
                <div class="co-kpi-value">0</div>
                <div class="co-kpi-meta">Queue is idle</div>
            </div>
            <div class="co-kpi-icon co-icon-warning"><i class="bi bi-hourglass-split"></i></div>
        </div>
    </div>
    <div class="col-6 col-md-6 col-xl">
        <div class="co-card co-kpi-card h-100">
            <div>
                <div class="co-kpi-label">Failed Renders</div>
                <div class="co-kpi-value">0</div>
                <div class="co-kpi-meta">0 errors logged</div>
            </div>
            <div class="co-kpi-icon co-icon-danger"><i class="bi bi-exclamation-octagon"></i></div>
        </div>
    </div>
    <div class="col-12 col-md-6 col-xl">
        <div class="co-card co-kpi-card h-100">
            <div>
                <div class="co-kpi-label">Monthly API Spend</div>
                <div class="co-kpi-value">&#8377;<?= e(number_format((float) $monthlySpend, 2)) ?></div>
                <div class="co-kpi-meta">Actual recorded cost</div>
            </div>
            <div class="co-kpi-icon co-icon-sky"><i class="bi bi-currency-rupee"></i></div>
        </div>
    </div>
</section>

<div class="row g-3">
    <!-- Main Workspace Column -->
    <div class="col-12 col-xl-8 d-flex flex-column gap-3">
        <!-- Setup Guidance -->
        <div class="co-card">
            <div class="co-card-header">
                <div>
                    <h3 class="h6 fw-bold mb-0">First-Time Setup</h3>
                    <small class="text-muted">Complete these steps to start producing marketing videos</small>
                </div>
            </div>
            <div class="co-card-body py-2">
                <div class="list-group list-group-flush">
                    <a href="<?= e(app_url('settings/api_configuration.php')) ?>" class="list-group-item list-group-item-action px-0 py-2 d-flex align-items-center justify-content-between gap-3">
                        <div class="d-flex align-items-center gap-3">
                            <span class="co-kpi-icon co-icon-indigo" style="width:34px;height:34px;"><i class="bi bi-plug"></i></span>
                            <div>
                                <div class="fw-semibold small">1. Connect AI &amp; Media Providers</div>
                                <div class="text-muted" style="font-size: 0.76rem;">Configure Auvryn Claude, Sarvam AI, and Pixabay keys with daily spend limits.</div>
                            </div>
                        </div>
                        <i class="bi bi-chevron-right text-muted"></i>
                    </a>
                    <a href="<?= e(app_url('settings/brand.php')) ?>" class="list-group-item list-group-item-action px-0 py-2 d-flex align-items-center justify-content-between gap-3">
                        <div class="d-flex align-items-center gap-3">
                            <span class="co-kpi-icon co-icon-sky" style="width:34px;height:34px;"><i class="bi bi-palette"></i></span>
                            <div>
                                <div class="fw-semibold small">2. Configure Video Brand Profile</div>
                                <div class="text-muted" style="font-size: 0.76rem;">Set your business logo, colors, call to action, and subtitle appearance.</div>
                            </div>
                        </div>
                        <i class="bi bi-chevron-right text-muted"></i>
                    </a>
                    <a href="<?= e(app_url('videos/create.php')) ?>" class="list-group-item list-group-item-action px-0 py-2 border-bottom-0 d-flex align-items-center justify-content-between gap-3">
                        <div class="d-flex align-items-center gap-3">
                            <span class="co-kpi-icon co-icon-success" style="width:34px;height:34px;"><i class="bi bi-film"></i></span>
                            <div>
                                <div class="fw-semibold small">3. Set Up a Video</div>
                                <div class="text-muted" style="font-size: 0.76rem;">Use the guided 6-step Video Creation Studio to compose and preview scenes.</div>
                            </div>
                        </div>
                        <i class="bi bi-chevron-right text-muted"></i>
                    </a>
                </div>
            </div>
        </div>

        <!-- Recent Video Projects -->
        <div class="co-card">
            <div class="co-card-header">
                <h3 class="h6 fw-bold mb-0">Recent Video Projects</h3>
                <a href="<?= e(app_url('videos/index.php')) ?>" class="btn btn-outline-secondary btn-sm">View All</a>
            </div>
            <div class="co-card-body">
                <?php render_empty_state(
                    'bi-camera-video',
                    'No video projects yet',
                    'Create your first vertical marketing video to see drafts and completed exports here.',
                    'Create Video',
                    app_url('videos/create.php')
                ); ?>
            </div>
        </div>

        <!-- Render Queue Overview -->
        <div class="co-card">
            <div class="co-card-header">
                <h3 class="h6 fw-bold mb-0">Render Queue</h3>
                <a href="<?= e(app_url('rendering/queue.php')) ?>" class="btn btn-outline-secondary btn-sm">Open Queue</a>
            </div>
            <div class="co-card-body">
                <?php render_empty_state(
                    'bi-cpu',
                    'Render queue is idle',
                    'Your queued videos will appear here.'
                ); ?>
            </div>
        </div>
    </div>

    <!-- Right Column -->
    <div class="col-12 col-xl-4 d-flex flex-column gap-3">
        <!-- Quick Actions -->
        <div class="co-card">
            <div class="co-card-header">
                <h3 class="h6 fw-bold mb-0">Quick Actions</h3>
            </div>
            <div class="co-card-body d-grid gap-2">
                <a href="<?= e(app_url('videos/create.php')) ?>" class="btn btn-primary co-btn-primary text-start d-flex align-items-center justify-content-between">
                    <span><i class="bi bi-film me-2"></i>New <?= e($settings['aspect_ratio']) ?> Video Project</span>
                    <i class="bi bi-arrow-right"></i>
                </a>
                <a href="<?= e(app_url('libraries/products.php')) ?>" class="btn btn-outline-secondary text-start d-flex align-items-center justify-content-between">
                    <span><i class="bi bi-box-seam me-2"></i>Browse Product Library</span>
                    <i class="bi bi-arrow-right"></i>
                </a>
                <a href="<?= e(app_url('libraries/voices.php')) ?>" class="btn btn-outline-secondary text-start d-flex align-items-center justify-content-between">
                    <span><i class="bi bi-mic me-2"></i>Voice Selection Studio</span>
                    <i class="bi bi-arrow-right"></i>
                </a>
                <a href="<?= e(app_url('settings/api_usage.php')) ?>" class="btn btn-outline-secondary text-start d-flex align-items-center justify-content-between">
                    <span><i class="bi bi-graph-up-arrow me-2"></i>API Usage &amp; Budgets</span>
                    <i class="bi bi-arrow-right"></i>
                </a>
            </div>
        </div>

        <!-- Provider Status -->
        <div class="co-card">
            <div class="co-card-header">
                <h3 class="h6 fw-bold mb-0">API Providers</h3>
                <a href="<?= e(app_url('settings/api_configuration.php')) ?>" class="small text-decoration-none fw-semibold">Configure</a>
            </div>
            <div class="co-card-body p-0">
                <ul class="list-group list-group-flush">
                    <?php foreach ($providers as $provider): ?>
                        <li class="list-group-item d-flex gap-2 align-items-center justify-content-between px-3 py-2">
                            <div class="text-break">
                                <div class="fw-semibold small"><?= e($provider['name']) ?></div>
                                <div class="text-muted small"><?= e($services[$provider['service_type']]) ?></div>
                            </div>
                            <span class="co-badge <?= $provider['active'] ? 'co-badge-success' : 'co-badge-neutral' ?>"><?= $provider['active'] ? 'Active' : 'Inactive' ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>

        <!-- Recent Activity -->
        <div class="co-card">
            <div class="co-card-header">
                <h3 class="h6 fw-bold mb-0">Recent Activity</h3>
            </div>
            <div class="co-card-body py-3">
                <?php if (!$recentChanges): ?>
                    <p class="small text-muted mb-0">No workspace activity recorded yet.</p>
                <?php else: ?>
                    <ul class="list-unstyled small mb-2">
                        <?php foreach ($recentChanges as $event): ?>
                            <li class="mb-1"><?= e(ucfirst($event['event_name']) . ' ' . str_replace('_', ' ', $event['record_type'])) ?></li>
                        <?php endforeach; ?>
                    </ul>
                    <a class="small" href="<?= e(app_url('settings/activity.php')) ?>">View history</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
