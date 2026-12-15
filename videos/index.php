<?php
/**
 * CreativeOps Studio — Video Projects
 *
 * Phase 1: Project listing, filtering, preview & delete confirmation UI.
 */
$pageTitle = 'Video Projects';
$pageSubtitle = 'Manage drafts, rendered videos, and campaign exports';
$activePage = 'videos_index';
include __DIR__ . '/../includes/header.php';
?>

<div class="co-card mb-4">
    <div class="co-card-body">
        <div class="row g-2 align-items-center">
            <div class="col-12 col-md-5">
                <div class="input-group">
                    <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                    <input type="search" class="form-control" placeholder="Search video projects..." aria-label="Search video projects">
                </div>
            </div>
            <div class="col-6 col-md-3">
                <select class="form-select" aria-label="Filter by status">
                    <option value="">All Statuses</option>
                    <option value="draft">Draft</option>
                    <option value="queued">Queued</option>
                    <option value="rendering">Rendering</option>
                    <option value="completed">Completed</option>
                    <option value="failed">Failed</option>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <select class="form-select" aria-label="Filter by aspect ratio">
                    <option value="">All Ratios</option>
                    <option value="9:16">9:16 Vertical</option>
                    <option value="1:1">1:1 Square</option>
                    <option value="16:9">16:9 Landscape</option>
                </select>
            </div>
            <div class="col-12 col-md-2 text-md-end">
                <a href="<?= e(app_url('videos/create.php')) ?>" class="btn btn-primary co-btn-primary w-100">
                    <i class="bi bi-plus-lg me-1"></i>New Video
                </a>
            </div>
        </div>
    </div>
</div>

<div class="co-card">
    <div class="co-card-header">
        <h2 class="h6 fw-bold mb-0">All Projects (0)</h2>
        <span class="small text-muted">Sorted by newest</span>
    </div>
    <div class="co-card-body">
        <?php render_empty_state(
            'bi-collection-play',
            'No video projects found',
            'Create your first 9:16 marketing video in the guided Video Creation Studio.',
            'Create Video',
            app_url('videos/create.php')
        ); ?>
    </div>
</div>

<!-- Delete Confirmation Modal (Ready for Phase 2) -->
<div class="modal fade" id="deleteProjectModal" tabindex="-1" aria-labelledby="deleteProjectModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title h6 fw-bold" id="deleteProjectModalLabel">Delete Video Project</h3>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body small text-muted">
                Are you sure you want to delete this video project and its temporary render artifacts? This action cannot be undone.
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger btn-sm" data-unavailable-action="Deleting project">Delete Project</button>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
