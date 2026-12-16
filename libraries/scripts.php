<?php
require_once __DIR__ . '/../includes/settings.php';
$admin = require_admin();
$db = main_database();
$query = $db->prepare('SELECT d.id,d.title,d.approved,d.updated_at,v.id AS version_id,v.created_at
    FROM script_drafts d JOIN script_versions v ON v.draft_id=d.id
    WHERE d.admin_id=? ORDER BY d.updated_at DESC,d.id DESC,v.id DESC');
$query->execute([$admin['id']]);
$drafts = [];
foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $drafts[$row['id']][] = $row;
}
$pageTitle = 'Script History';
$activePage = 'lib_scripts';
include __DIR__ . '/../includes/header.php';
?>
<a class="btn btn-primary mb-3" href="<?= e(app_url('videos/create.php')) ?>">New Campaign</a>
<?php if (!$drafts): ?>
    <?php render_empty_state('bi-file-text', 'No saved scripts', 'Save or approve a script in the video wizard to keep it here.'); ?>
<?php endif; ?>
<?php foreach ($drafts as $id => $versions): $latest = $versions[0]; ?>
    <article class="co-card mb-3">
        <div class="co-card-header flex-wrap gap-2">
            <h2 class="h6 mb-0 text-break"><?= e($latest['title']) ?> · <?= $latest['approved'] ? 'Approved' : 'Draft' ?></h2>
            <div class="d-flex flex-wrap gap-2">
                <a class="btn btn-outline-primary" href="<?= e(app_url('videos/create.php?draft=' . $id)) ?>">Reopen</a>
                <a class="btn btn-outline-secondary" href="<?= e(app_url('videos/create.php?draft=' . $id . '&step=3')) ?>">Voiceover</a>
                <a class="btn btn-outline-secondary" href="<?= e(app_url('videos/create.php?draft=' . $id . '&step=4')) ?>">Scene Media</a>
            </div>
        </div>
        <details class="co-card-body">
            <summary class="co-settings-summary">Version History (<?= count($versions) ?>)</summary>
            <?php foreach ($versions as $index => $version): ?>
                <a class="btn btn-outline-secondary mb-1" href="<?= e(app_url('videos/create.php?draft=' . $id . '&version=' . $version['version_id'])) ?>">
                    Version <?= count($versions) - $index ?> · <?= e($version['created_at']) ?> UTC
                </a>
            <?php endforeach; ?>
        </details>
    </article>
<?php endforeach; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
