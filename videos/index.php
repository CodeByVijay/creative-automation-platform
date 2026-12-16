<?php
/**
 * CreativeOps Studio — Video Projects
 * Displays saved campaign drafts with real thumbnails, status, duration, and quick-resume links.
 */
require_once __DIR__ . '/../includes/render_jobs.php';
$admin = require_admin();
$db = main_database();
$settings = app_settings($db);

$q = trim((string) ($_GET['q'] ?? ''));
$statusFilter = (string) ($_GET['status'] ?? '');
$ratioFilter = (string) ($_GET['ratio'] ?? '');

$query = $db->prepare(
    'SELECT d.id, d.title, d.approved, d.updated_at,
            p.target_seconds, p.aspect_ratio,
            COALESCE(d.working_content, (SELECT v.content FROM script_versions v WHERE v.draft_id = d.id ORDER BY v.id DESC LIMIT 1)) AS latest_content,
            (SELECT v.created_at FROM script_versions v WHERE v.draft_id = d.id ORDER BY v.id ASC LIMIT 1) AS created_at,
            (SELECT COUNT(*) FROM campaign_media_scenes s WHERE s.draft_id = d.id) AS scene_count,
            (SELECT COUNT(*) FROM campaign_media_scenes s WHERE s.draft_id = d.id AND s.media_id IS NOT NULL AND s.approved = 1) AS approved_scene_count,
            (SELECT s.media_id FROM campaign_media_scenes s WHERE s.draft_id = d.id AND s.media_id IS NOT NULL ORDER BY s.position ASC LIMIT 1) AS thumb_media_id,
            (SELECT m.kind FROM campaign_media_scenes s JOIN media_assets m ON m.id = s.media_id WHERE s.draft_id = d.id AND s.media_id IS NOT NULL ORDER BY s.position ASC LIMIT 1) AS thumb_kind
     FROM script_drafts d
     LEFT JOIN campaign_media_plans p ON p.draft_id = d.id
     WHERE d.admin_id = ?
     ORDER BY d.updated_at DESC, d.id DESC'
);
$query->execute([$admin['id']]);
$allProjects = $query->fetchAll(PDO::FETCH_ASSOC);

$projects = array_values(array_filter($allProjects, static function (array $row) use ($q, $statusFilter, $ratioFilter, $settings): bool {
    $title = (string) ($row['title'] ?? '');
    if ($q !== '' && stripos($title, $q) === false) {
        return false;
    }
    $isApproved = (int) $row['approved'] === 1;
    if ($statusFilter === 'draft' && $isApproved) {
        return false;
    }
    if ($statusFilter === 'approved' && !$isApproved) {
        return false;
    }
    if (in_array($statusFilter, ['queued', 'rendering', 'completed', 'failed'], true)) {
        return false;
    }
    $rowRatio = (string) ($row['aspect_ratio'] ?: $settings['aspect_ratio']);
    if ($ratioFilter !== '' && $rowRatio !== $ratioFilter) {
        return false;
    }
    return true;
}));

$completed = [];
if ($statusFilter === '' || $statusFilter === 'completed') {
    $query = $db->prepare("SELECT id,draft_id,campaign_name,aspect_ratio,status,output_dir,output_bytes,thumbnail_bytes,output_seconds,
        output_width,output_height,finished_at,recorded_cost,JSON_UNQUOTE(JSON_EXTRACT(snapshot,'$.encoding.render_output_folder')) AS folder
        FROM render_jobs WHERE admin_id=? AND status='completed' AND (?='' OR aspect_ratio=?) AND (?='' OR LOCATE(?,campaign_name)>0)
        ORDER BY id DESC LIMIT 100");
    $query->execute([$admin['id'], $ratioFilter, $ratioFilter, $q, $q]);
    $completed = $query->fetchAll(PDO::FETCH_ASSOC);
}
$pageTitle = 'Video Projects';
$pageSubtitle = 'Manage campaign drafts, timelines, and upcoming exports';
$activePage = 'videos_index';
include __DIR__ . '/../includes/header.php';
?>

<div class="co-card mb-3">
    <div class="co-card-body">
        <form class="row g-2 align-items-center" method="get">
            <div class="col-12 col-md-5">
                <div class="input-group">
                    <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                    <input type="search" class="form-control" name="q" value="<?= e($q) ?>" placeholder="Search video projects..." aria-label="Search video projects">
                </div>
            </div>
            <div class="col-6 col-md-3">
                <select class="form-select" name="status" aria-label="Filter by status" data-select2="false" onchange="this.form.submit()">
                    <option value="">All Statuses</option>
                    <option value="draft"<?= selected_option($statusFilter, 'draft') ?>>Draft</option>
                    <option value="approved"<?= selected_option($statusFilter, 'approved') ?>>Approved</option>
                    <option value="completed"<?= selected_option($statusFilter, 'completed') ?>>Completed</option>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <select class="form-select" name="ratio" aria-label="Filter by aspect ratio" data-select2="false" onchange="this.form.submit()">
                    <option value="">All Ratios</option>
                    <option value="9:16"<?= selected_option($ratioFilter, '9:16') ?>>9:16 Vertical</option>
                    <option value="1:1"<?= selected_option($ratioFilter, '1:1') ?>>1:1 Square</option>
                    <option value="16:9"<?= selected_option($ratioFilter, '16:9') ?>>16:9 Landscape</option>
                </select>
            </div>
            <div class="col-12 col-md-2 text-md-end">
                <a href="<?= e(app_url('videos/create.php')) ?>" class="btn btn-primary co-btn-primary w-100">
                    <i class="bi bi-stars me-1"></i>New Video
                </a>
            </div>
        </form>
    </div>
</div>

<?php if ($completed || $statusFilter === 'completed'): ?>
<section class="co-card mb-3">
    <div class="co-card-header"><h2 class="h6 fw-bold mb-0">Completed Videos</h2></div>
    <div class="co-card-body">
        <?php if (!$completed) render_empty_state('bi-film', 'No completed videos found', 'Finished renders will appear here.'); ?>
        <div class="row row-cols-1 row-cols-lg-2 g-3">
            <?php foreach ($completed as $video):
                $valid = render_output_file($video) !== null;
                $play = app_url('videos/render_file.php?id=' . $video['id']);
                $open = app_url('videos/create.php?draft=' . $video['draft_id']);
                $date = (new DateTimeImmutable($video['finished_at'], new DateTimeZone('UTC')))
                    ->setTimezone(new DateTimeZone($settings['timezone']))->format('j M Y');
                ?>
                <div class="col">
                    <article class="co-card h-100"><div class="co-card-body">
                        <h3 class="h6 text-break"><?= e($video['campaign_name']) ?></h3>
                        <p class="small text-muted"><?= number_format((float) $video['output_seconds'], 2) ?>s ·
                            <?= (int) $video['output_width'] ?> × <?= (int) $video['output_height'] ?> ·
                            <?= number_format((float) $video['output_bytes'] / 1048576, 2) ?> MiB · <?= e($date) ?>
                            <?php if ($video['recorded_cost'] !== null): ?> · Voiceover costs ₹<?= number_format((float) $video['recorded_cost'], 2) ?><?php endif; ?>
                        </p>
                        <?php if ($valid): ?>
                            <video class="co-render-player" controls preload="none" src="<?= e($play) ?>" <?php if (render_output_file($video, true)): ?>poster="<?= e($play . '&thumbnail=1') ?>"<?php endif; ?>></video>
                        <?php else: ?><p class="alert alert-warning small">The completed video file is unavailable. Check private storage or render another version.</p><?php endif; ?>
                        <div class="d-flex flex-wrap gap-2 mt-2">
                            <?php if ($valid): ?><a class="btn btn-primary btn-sm" href="<?= e($play . '&download=1') ?>">Download MP4</a><?php endif; ?>
                            <a class="btn btn-outline-secondary btn-sm" href="<?= e($open) ?>">Reopen Campaign</a>
                            <a class="btn btn-outline-primary btn-sm" href="<?= e($open . '&step=6') ?>">Render Another Version</a>
                        </div>
                    </div></article>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>
<?php if ($statusFilter !== 'completed'): ?>
<div class="co-card">
    <div class="co-card-header">
        <h2 class="h6 fw-bold mb-0">All Projects (<?= count($projects) ?>)</h2>
        <span class="small text-muted">Sorted by recently updated</span>
    </div>
    <div class="co-card-body">
        <?php if (!$projects): ?>
            <?php render_empty_state(
                'bi-collection-play',
                'No video projects found',
                'Create your first marketing video in the Video Creation Studio to see it here.',
                'Create Video',
                app_url('videos/create.php')
            ); ?>
        <?php else: ?>
            <div class="row g-3">
                <?php foreach ($projects as $proj):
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
                    <div class="col-12 col-lg-6">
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
                                        <h3 class="small fw-bold mb-0 text-truncate"><?= e($proj['title'] ?: 'Untitled Campaign') ?></h3>
                                        <span class="co-badge flex-shrink-0 <?= $isApproved ? 'co-badge-success' : 'co-badge-neutral' ?>">
                                            <?= $isApproved ? 'Approved' : 'Draft' ?>
                                        </span>
                                    </div>
                                    <div class="text-muted mb-2" style="font-size: 0.75rem;">
                                        <?= e($projRatio) ?> &middot; <?= $projDuration ?>s &middot; Created <?= e($createdLabel) ?>
                                        <?php if ($sceneCount > 0): ?>
                                            &middot; <?= $approvedScenes ?>/<?= $sceneCount ?> scenes ready
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="d-flex flex-wrap gap-1">
                                    <a href="<?= e(app_url('videos/create.php?draft=' . (int) $proj['id'])) ?>" class="btn btn-outline-primary btn-sm">Resume Draft</a>
                                    <a href="<?= e(app_url('videos/create.php?draft=' . (int) $proj['id'] . '&step=3')) ?>" class="btn btn-outline-secondary btn-sm">Voiceover</a>
                                    <a href="<?= e(app_url('videos/create.php?draft=' . (int) $proj['id'] . '&step=4')) ?>" class="btn btn-outline-secondary btn-sm">Timeline</a>
                                    <a href="<?= e(app_url('videos/create.php?draft=' . (int) $proj['id'] . '&step=6')) ?>" class="btn btn-outline-secondary btn-sm">Review</a>
                                </div>
                            </div>
                        </article>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
