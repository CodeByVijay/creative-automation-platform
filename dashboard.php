<?php
/**
 * CreativeOps Studio — Creative Workspace Dashboard
 */
require_once __DIR__ . '/includes/settings.php';
$admin = require_admin();
$db = main_database();
$settings = app_settings($db);

$month = (new DateTimeImmutable('now', new DateTimeZone($settings['timezone'])))
    ->modify('first day of this month')->setTime(0, 0)->setTimezone(new DateTimeZone('UTC'));
$usageQuery = $db->prepare("SELECT COALESCE(SUM(cost_inr),0) FROM api_usage_logs WHERE status <> 'failed' AND created_at >= ?");
$usageQuery->execute([$month->format('Y-m-d H:i:s')]);
$monthlySpend = (float) $usageQuery->fetchColumn();
$monthlyBudget = (float) ($settings['monthly_budget_inr'] ?? 0);
$remainingBudget = $monthlyBudget > 0 ? max(0.0, $monthlyBudget - $monthlySpend) : null;
$budgetPct = $monthlyBudget > 0 ? min(100, (int) round(($monthlySpend / $monthlyBudget) * 100)) : 0;

$providerQuery = $db->prepare('SELECT name, service_type, active FROM api_providers ORDER BY service_type, name');
$providerQuery->execute();
$providers = $providerQuery->fetchAll(PDO::FETCH_ASSOC);
$activeProviderCount = count(array_filter($providers, static fn ($p) => (int) $p['active'] === 1));
$services = ['script' => 'Scripts & Storyboards', 'tts' => 'Voiceover', 'stock' => 'Stock Media'];

$brandQuery = $db->prepare('SELECT business_name, primary_color, secondary_color, logo_url FROM brand_settings WHERE id = 1');
$brandQuery->execute();
$brand = $brandQuery->fetch(PDO::FETCH_ASSOC) ?: ['business_name' => '', 'primary_color' => '#1E3A8A', 'secondary_color' => '#4F46E5', 'logo_url' => ''];

$countsQuery = $db->prepare('SELECT COUNT(*) AS total, COALESCE(SUM(approved = 1), 0) AS approved FROM script_drafts WHERE admin_id = ?');
$countsQuery->execute([$admin['id']]);
$projectCounts = $countsQuery->fetch(PDO::FETCH_ASSOC) ?: ['total' => 0, 'approved' => 0];
$totalProjects = (int) $projectCounts['total'];
$approvedProjects = (int) $projectCounts['approved'];
$draftProjects = max(0, $totalProjects - $approvedProjects);

$failedVoiceQuery = $db->prepare("SELECT COUNT(*) FROM voiceover_generations WHERE admin_id = ? AND status = 'failed'");
$failedVoiceQuery->execute([$admin['id']]);
$failedGenerations = (int) $failedVoiceQuery->fetchColumn();
$renderCounts = $db->prepare("SELECT status,COUNT(*) AS total FROM render_jobs WHERE admin_id=? GROUP BY status");
$renderCounts->execute([$admin['id']]);
$renderTotals = $renderCounts->fetchAll(PDO::FETCH_KEY_PAIR);
$activeRenders = (int) ($renderTotals['preparing'] ?? 0) + (int) ($renderTotals['rendering'] ?? 0) + (int) ($renderTotals['finalizing'] ?? 0);
$waitingRenders = (int) ($renderTotals['queued'] ?? 0) + (int) ($renderTotals['scheduled'] ?? 0);


$projectsQuery = $db->prepare(
    'SELECT d.id, d.title, d.approved, d.updated_at,
            p.target_seconds, p.aspect_ratio, p.voiceover_id,
            (SELECT v.content FROM script_versions v WHERE v.draft_id = d.id ORDER BY v.id DESC LIMIT 1) AS latest_content,
            (SELECT v.created_at FROM script_versions v WHERE v.draft_id = d.id ORDER BY v.id ASC LIMIT 1) AS created_at,
            (SELECT COUNT(*) FROM campaign_media_scenes s WHERE s.draft_id = d.id) AS scene_count,
            (SELECT COUNT(*) FROM campaign_media_scenes s WHERE s.draft_id = d.id AND s.media_id IS NOT NULL AND s.approved = 1) AS approved_scene_count,
            (SELECT s.media_id FROM campaign_media_scenes s WHERE s.draft_id = d.id AND s.media_id IS NOT NULL ORDER BY s.position ASC LIMIT 1) AS thumb_media_id,
            (SELECT m.kind FROM campaign_media_scenes s JOIN media_assets m ON m.id = s.media_id WHERE s.draft_id = d.id AND s.media_id IS NOT NULL ORDER BY s.position ASC LIMIT 1) AS thumb_kind
     FROM script_drafts d
     LEFT JOIN campaign_media_plans p ON p.draft_id = d.id
     WHERE d.admin_id = ?
     ORDER BY d.updated_at DESC, d.id DESC
     LIMIT 6'
);
$projectsQuery->execute([$admin['id']]);
$recentProjects = $projectsQuery->fetchAll(PDO::FETCH_ASSOC);

$history = $db->prepare('SELECT event_name, record_type, created_at FROM activity_logs ORDER BY id DESC LIMIT 4');
$history->execute();
$recentChanges = $history->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = 'Dashboard';
$pageSubtitle = 'Your AI video creation workspace';
$activePage = 'dashboard';
include __DIR__ . '/includes/header.php';
?>

<!-- Creative Workspace Hero -->
<section class="co-hero-banner mb-3">
    <div class="row align-items-center g-3">
        <div class="col-12 col-lg-7">
            <div class="co-hero-pill mb-2">
                <i class="bi bi-stars"></i>
                <span>Creative Studio</span>
                <?php if ($brand['business_name'] !== ''): ?>
                    <span>&middot; <?= e($brand['business_name']) ?></span>
                <?php endif; ?>
            </div>
            <h2 class="h4 fw-bold mb-1">Create marketing videos in minutes</h2>
            <p class="mb-0 text-white-50 small" style="max-width: 560px;">
                Start from a simple campaign idea or open the step-by-step studio to write scripts, generate natural voiceovers, and assemble scenes.
            </p>
        </div>
        <div class="col-12 col-lg-5 d-flex flex-wrap gap-2 justify-content-lg-end">
            <a href="<?= e(app_url('videos/create.php?mode=auto')) ?>" class="btn btn-light fw-semibold px-3">
                <i class="bi bi-stars me-1 text-primary"></i>Create AI Video
            </a>
            <a href="<?= e(app_url('videos/create.php?mode=manual')) ?>" class="btn btn-outline-light fw-semibold px-3">
                <i class="bi bi-sliders2 me-1"></i>Manual Studio
            </a>
        </div>
    </div>
</section>

<!-- Compact KPI Metric Strip (Real Data Only) -->
<section class="row g-3 mb-4" aria-label="Workspace Metrics">
    <div class="col-6 col-md-4 col-xl">
        <div class="co-card co-kpi-card h-100">
            <div>
                <div class="co-kpi-label">Campaign Drafts</div>
                <div class="co-kpi-value"><?= $totalProjects ?></div>
                <div class="co-kpi-meta"><?= $draftProjects ?> in progress &middot; <?= $approvedProjects ?> approved</div>
            </div>
            <div class="co-kpi-icon co-icon-indigo"><i class="bi bi-collection-play"></i></div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl">
        <div class="co-card co-kpi-card h-100">
            <div>
                <div class="co-kpi-label">Ready Videos</div>
                <div class="co-kpi-value"><?= (int) ($renderTotals['completed'] ?? 0) ?></div>
                <div class="co-kpi-meta">Completed MP4 exports</div>
            </div>
            <div class="co-kpi-icon co-icon-success"><i class="bi bi-check-circle"></i></div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl">
        <div class="co-card co-kpi-card h-100">
            <div>
                <div class="co-kpi-label">Failed Jobs</div>
                <div class="co-kpi-value"><?= (int) ($renderTotals['failed'] ?? 0) ?></div>
                <div class="co-kpi-meta"><?= $failedGenerations ?> failed voiceover attempt(s)</div>
            </div>
            <div class="co-kpi-icon co-icon-danger"><i class="bi bi-exclamation-octagon"></i></div>
        </div>
    </div>
    <div class="col-12 col-md-12 col-xl-4">
        <div class="co-card co-kpi-card h-100 flex-column align-items-stretch gap-2">
            <div class="d-flex align-items-start justify-content-between gap-2">
                <div>
                    <div class="co-kpi-label">Monthly API Spend</div>
                    <div class="co-kpi-value">&#8377;<?= e(number_format($monthlySpend, 2)) ?></div>
                    <div class="co-kpi-meta">
                        <?php if ($remainingBudget !== null): ?>
                            &#8377;<?= e(number_format($remainingBudget, 2)) ?> remaining of &#8377;<?= e(number_format($monthlyBudget, 0)) ?> budget
                        <?php else: ?>
                            Actual recorded &amp; reserved spend this month
                        <?php endif; ?>
                    </div>
                </div>
                <div class="co-kpi-icon co-icon-sky"><i class="bi bi-currency-rupee"></i></div>
            </div>
            <?php if ($monthlyBudget > 0): ?>
                <div class="progress" style="height: 6px;" aria-label="Monthly budget usage">
                    <div class="progress-bar <?= $budgetPct >= 85 ? 'bg-danger' : ($budgetPct >= 60 ? 'bg-warning' : 'bg-primary') ?>"
                         role="progressbar" style="width: <?= $budgetPct ?>%" aria-valuenow="<?= $budgetPct ?>" aria-valuemin="0" aria-valuemax="100"></div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<div class="row g-3">
    <!-- Main Workspace Column -->
    <div class="col-12 col-xl-8 d-flex flex-column gap-3">
        <!-- Continue Recent Drafts / Recent Video Projects -->
        <div class="co-card">
            <div class="co-card-header">
                <div>
                    <h3 class="h6 fw-bold mb-0">Recent Video Projects</h3>
                    <small class="text-muted">Continue a saved campaign draft or open its timeline</small>
                </div>
                <a href="<?= e(app_url('videos/index.php')) ?>" class="btn btn-outline-secondary btn-sm">View All</a>
            </div>
            <div class="co-card-body">
                <?php if (!$recentProjects): ?>
                    <?php render_empty_state(
                        'bi-camera-video',
                        'No video projects yet',
                        'Create your first marketing video to see saved drafts, storyboards, and ready exports here.',
                        'Create AI Video',
                        app_url('videos/create.php')
                    ); ?>
                <?php else: ?>
                    <div class="row g-2">
                        <?php foreach ($recentProjects as $proj):
                            $decoded = $proj['latest_content'] ? json_decode($proj['latest_content'], true) : [];
                            $fields = is_array($decoded['fields'] ?? null) ? $decoded['fields'] : [];
                            $projDuration = (int) ($proj['target_seconds'] ?: ($fields['duration'] ?? $settings['video_duration']));
                            $projRatio = (string) ($proj['aspect_ratio'] ?: $settings['aspect_ratio']);
                            $isApproved = (int) $proj['approved'] === 1;
                            $thumbId = (int) ($proj['thumb_media_id'] ?? 0);
                            $thumbKind = (string) ($proj['thumb_kind'] ?? 'image');
                            $sceneCount = (int) ($proj['scene_count'] ?? 0);
                            $approvedScenes = (int) ($proj['approved_scene_count'] ?? 0);
                            $createdLabel = $proj['created_at'] ? date('M j, Y', strtotime($proj['created_at'])) : date('M j, Y', strtotime($proj['updated_at']));
                        ?>
                            <div class="col-12 col-md-6">
                                <article class="co-project-card h-100">
                                    <div class="co-project-thumb" aria-hidden="true">
                                        <?php if ($thumbId > 0 && $thumbKind === 'image'): ?>
                                            <img src="<?= e(app_url('libraries/media_file.php?id=' . $thumbId)) ?>" alt="" loading="lazy">
                                        <?php elseif ($thumbId > 0 && $thumbKind === 'video'): ?>
                                            <video src="<?= e(app_url('libraries/media_file.php?id=' . $thumbId)) ?>" muted preload="metadata"></video>
                                        <?php else: ?>
                                            <i class="bi bi-film fs-4"></i>
                                        <?php endif; ?>
                                    </div>
                                    <div class="flex-grow-1 min-width-0 d-flex flex-column justify-content-between">
                                        <div>
                                            <div class="d-flex align-items-start justify-content-between gap-2 mb-1">
                                                <h4 class="small fw-bold mb-0 text-truncate"><?= e($proj['title'] ?: 'Untitled Campaign') ?></h4>
                                                <span class="co-badge flex-shrink-0 <?= $isApproved ? 'co-badge-success' : 'co-badge-neutral' ?>">
                                                    <?= $isApproved ? 'Approved' : 'Draft' ?>
                                                </span>
                                            </div>
                                            <div class="text-muted mb-2" style="font-size: 0.74rem;">
                                                <?= e($projRatio) ?> &middot; <?= $projDuration ?>s &middot; <?= e($createdLabel) ?>
                                                <?php if ($sceneCount > 0): ?>
                                                    &middot; <?= $approvedScenes ?>/<?= $sceneCount ?> scenes ready
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <div class="d-flex flex-wrap gap-1">
                                            <a href="<?= e(app_url('videos/create.php?draft=' . (int) $proj['id'])) ?>" class="btn btn-outline-primary btn-sm">
                                                Continue
                                            </a>
                                            <a href="<?= e(app_url('videos/create.php?draft=' . (int) $proj['id'] . '&step=4')) ?>" class="btn btn-outline-secondary btn-sm">
                                                Timeline
                                            </a>
                                        </div>
                                    </div>
                                </article>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Render Queue Overview -->
        <div class="co-card">
            <div class="co-card-header">
                <div>
                    <h3 class="h6 fw-bold mb-0">Render Queue</h3>
                    <small class="text-muted"><?= $activeRenders ?> processing · <?= $waitingRenders ?> queued or scheduled</small>
                </div>
                <a href="<?= e(app_url('rendering/queue.php')) ?>" class="btn btn-outline-secondary btn-sm">Open Queue</a>
            </div>
            <div class="co-card-body">
                <?php if ($activeRenders || $waitingRenders): ?>
                    <p class="small mb-0">Check progress, reschedule pending videos or cancel a job from the queue.</p>
                <?php else:
                    render_empty_state('bi-cpu', 'Render queue is idle', 'Review a campaign in Step 6 to render or schedule it.');
                endif; ?>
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
                <a href="<?= e(app_url('videos/create.php?mode=auto')) ?>" class="btn btn-primary co-btn-primary text-start d-flex align-items-center justify-content-between">
                    <span><i class="bi bi-stars me-2"></i>New <?= e($settings['aspect_ratio']) ?> AI Video</span>
                    <i class="bi bi-arrow-right"></i>
                </a>
                <a href="<?= e(app_url('libraries/products.php')) ?>" class="btn btn-outline-secondary text-start d-flex align-items-center justify-content-between">
                    <span><i class="bi bi-box-seam me-2"></i>Browse Product Library</span>
                    <i class="bi bi-arrow-right"></i>
                </a>
                <a href="<?= e(app_url('libraries/media.php')) ?>" class="btn btn-outline-secondary text-start d-flex align-items-center justify-content-between">
                    <span><i class="bi bi-images me-2"></i>Upload &amp; Manage Media</span>
                    <i class="bi bi-arrow-right"></i>
                </a>
                <a href="<?= e(app_url('settings/brand.php')) ?>" class="btn btn-outline-secondary text-start d-flex align-items-center justify-content-between">
                    <span><i class="bi bi-palette me-2"></i>Brand Profile &amp; Logo</span>
                    <i class="bi bi-arrow-right"></i>
                </a>
                <a href="<?= e(app_url('settings/api_usage.php')) ?>" class="btn btn-outline-secondary text-start d-flex align-items-center justify-content-between">
                    <span><i class="bi bi-graph-up-arrow me-2"></i>API Usage &amp; Budgets</span>
                    <i class="bi bi-arrow-right"></i>
                </a>
            </div>
        </div>

        <!-- Workspace Readiness & Providers -->
        <div class="co-card">
            <div class="co-card-header">
                <h3 class="h6 fw-bold mb-0">Connected Services</h3>
                <a href="<?= e(app_url('settings/api_configuration.php')) ?>" class="small text-decoration-none fw-semibold">Configure</a>
            </div>
            <div class="co-card-body p-0">
                <ul class="list-group list-group-flush">
                    <?php foreach ($providers as $provider): ?>
                        <li class="list-group-item d-flex gap-2 align-items-center justify-content-between px-3 py-2">
                            <div class="text-break">
                                <div class="fw-semibold small"><?= e($provider['name']) ?></div>
                                <div class="text-muted" style="font-size: 0.75rem;"><?= e($services[$provider['service_type']] ?? $provider['service_type']) ?></div>
                            </div>
                            <span class="co-badge <?= $provider['active'] ? 'co-badge-success' : 'co-badge-neutral' ?>"><?= $provider['active'] ? 'Active' : 'Inactive' ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <?php if ($activeProviderCount === 0): ?>
                <div class="co-card-body border-top py-2 bg-light small text-muted">
                    Enable at least one provider in <a href="<?= e(app_url('settings/api_configuration.php')) ?>">API Configuration</a> to unlock AI scripts, voices, and stock search.
                </div>
            <?php endif; ?>
        </div>

        <!-- Recent Activity -->
        <div class="co-card">
            <div class="co-card-header">
                <h3 class="h6 fw-bold mb-0">Recent Activity</h3>
                <?php if ($recentChanges): ?>
                    <a class="small text-decoration-none fw-semibold" href="<?= e(app_url('settings/activity.php')) ?>">History</a>
                <?php endif; ?>
            </div>
            <div class="co-card-body py-3">
                <?php if (!$recentChanges): ?>
                    <p class="small text-muted mb-0">No workspace activity recorded yet.</p>
                <?php else: ?>
                    <ul class="list-unstyled small mb-0 d-flex flex-column gap-1">
                        <?php foreach ($recentChanges as $event): ?>
                            <li class="d-flex align-items-center justify-content-between gap-2">
                                <span><?= e(ucfirst($event['event_name']) . ' ' . str_replace('_', ' ', $event['record_type'])) ?></span>
                                <span class="text-muted" style="font-size: 0.72rem;"><?= e(date('M j', strtotime($event['created_at']))) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
