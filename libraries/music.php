<?php
/**
 * CreativeOps Studio — Music Library
 *
 * Phase 1: Reusable royalty-free / licensed background music management UI.
 */
$pageTitle = 'Music Library';
$pageSubtitle = 'Licensed background tracks with default mix volume';
$activePage = 'lib_music';
include __DIR__ . '/../includes/header.php';
?>

<div class="co-card mb-4">
    <div class="co-card-body">
        <div class="row g-2 align-items-center">
            <div class="col-12 col-md-5">
                <div class="input-group">
                    <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                    <input type="search" class="form-control" placeholder="Search track name or license...">
                </div>
            </div>
            <div class="col-6 col-md-3">
                <select class="form-select" aria-label="Filter by mood">
                    <option value="">All Moods</option>
                    <option value="upbeat">Upbeat</option>
                    <option value="calm">Calm / Acoustic</option>
                    <option value="corporate">Corporate</option>
                    <option value="festive">Festive</option>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <select class="form-select" aria-label="Filter by status">
                    <option value="">All Statuses</option>
                    <option value="active">Active</option>
                    <option value="inactive">Inactive</option>
                </select>
            </div>
            <div class="col-12 col-md-2 text-md-end">
                <button type="button" class="btn btn-primary co-btn-primary w-100" data-unavailable-action="Uploading licensed track">
                    <i class="bi bi-upload me-1"></i>Add Track
                </button>
            </div>
        </div>
    </div>
</div>

<div class="co-card">
    <div class="co-card-header">
        <h2 class="h6 fw-bold mb-0">Background Music Tracks (0)</h2>
        <span class="small text-muted">Ensure valid commercial usage rights</span>
    </div>
    <div class="co-card-body">
        <?php render_empty_state(
            'bi-music-note-beamed',
            'No music tracks added yet',
            'Upload royalty-free or properly licensed background tracks to reuse across your marketing videos.'
        ); ?>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
