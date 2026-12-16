<?php
require_once __DIR__ . '/../includes/settings.php';
$admin = require_admin();
$db = main_database();
$query = $db->prepare('SELECT d.id,d.title,d.approved,d.updated_at,v.id AS version_id,v.created_at
    FROM script_drafts d LEFT JOIN script_versions v ON v.draft_id=d.id
    WHERE d.admin_id=? ORDER BY d.updated_at DESC,d.id DESC,v.id DESC');
$query->execute([$admin['id']]);
$drafts = [];
foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $drafts[$row['id']][] = $row;
}
$pageTitle = 'Script Library';
$pageSubtitle = 'Saved script drafts and immutable version history';
$activePage = 'lib_scripts';
include __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <div class="small text-muted">Reopen any saved script version directly in the Video Creation Studio.</div>
    <a class="btn btn-primary co-btn-primary btn-sm" href="<?= e(app_url('videos/create.php')) ?>">
        <i class="bi bi-plus-lg me-1"></i>New Campaign
    </a>
</div>
<?php if (!$drafts): ?>
    <div class="co-card">
        <div class="co-card-body">
            <?php render_empty_state('bi-file-text', 'No saved scripts', 'Save or approve a script in the video wizard to keep it here.', 'Create Video', app_url('videos/create.php')); ?>
        </div>
    </div>
<?php endif; ?>
<div class="vstack gap-3">
<?php foreach ($drafts as $id => $versions): $latest = $versions[0]; ?>
    <article class="co-card">
        <div class="co-card-header flex-wrap gap-2">
            <div class="d-flex align-items-center gap-2 min-width-0">
                <h2 class="h6 fw-bold mb-0 text-truncate"><?= e($latest['title']) ?></h2>
                <span class="co-badge <?= $latest['approved'] ? 'co-badge-success' : 'co-badge-neutral' ?>">
                    <?= $latest['approved'] ? 'Approved' : 'Draft' ?>
                </span>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <a class="btn btn-outline-primary btn-sm" href="<?= e(app_url('videos/create.php?draft=' . $id)) ?>">Resume Draft</a>
                <a class="btn btn-outline-secondary btn-sm" href="<?= e(app_url('videos/create.php?draft=' . $id . '&step=3')) ?>">Voiceover</a>
                <a class="btn btn-outline-secondary btn-sm" href="<?= e(app_url('videos/create.php?draft=' . $id . '&step=4')) ?>">Timeline</a>
            </div>
        </div>
        <?php if ($latest["version_id"]): ?>
        <details class="co-card-body py-2">
            <summary class="co-settings-summary small fw-semibold text-secondary">Version History (<?= count($versions) ?>)</summary>
            <div class="d-flex flex-wrap gap-2 mt-2">
                <?php foreach ($versions as $index => $version): ?>
                    <a class="btn btn-outline-secondary btn-sm" href="<?= e(app_url('videos/create.php?draft=' . $id . '&version=' . $version['version_id'])) ?>">
                        Version <?= count($versions) - $index ?> &middot; <?= e($version['created_at']) ?> UTC
                    </a>
                <?php endforeach; ?>
            </div>
        </details>
        <?php endif; ?>
    </article>
<?php endforeach; ?>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
