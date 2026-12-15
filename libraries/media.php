<?php
/**
 * CreativeOps Studio — Media Library
 *
 * Phase 1: Digital asset management UI for product photos, uploads,
 * cached Pixabay stock images/videos, generated audio, and brand assets.
 */
$pageTitle = 'Media Library';
$pageSubtitle = 'Cached stock footage, uploaded media, generated audio, and brand assets';
$activePage = 'lib_media';
include __DIR__ . '/../includes/header.php';
?>

<div class="co-card mb-4">
    <div class="co-card-body">
        <div class="row g-2 align-items-center">
            <div class="col-12 col-lg-4">
                <div class="input-group">
                    <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                    <input type="search" class="form-control" placeholder="Search media filename or tag...">
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <select class="form-select" aria-label="Filter by media type">
                    <option value="">All Media Types</option>
                    <option value="image">Images</option>
                    <option value="video">Video Footage</option>
                    <option value="audio">Generated Audio</option>
                </select>
            </div>
            <div class="col-6 col-lg-3">
                <select class="form-select" aria-label="Filter by source">
                    <option value="">All Sources</option>
                    <option value="product">Product Photos</option>
                    <option value="upload">Uploaded Media</option>
                    <option value="pixabay">Pixabay (Cached)</option>
                    <option value="brand">Brand Assets</option>
                </select>
            </div>
            <div class="col-12 col-lg-2 text-lg-end">
                <button type="button" class="btn btn-primary co-btn-primary w-100" data-unavailable-action="Uploading media">
                    <i class="bi bi-upload me-1"></i>Upload
                </button>
            </div>
        </div>
    </div>
</div>

<div class="co-card">
    <div class="co-card-header">
        <h2 class="h6 fw-bold mb-0">Cached &amp; Uploaded Assets (0)</h2>
        <span class="small text-muted">Stored privately outside webroot</span>
    </div>
    <div class="co-card-body">
        <?php render_empty_state(
            'bi-images',
            'No media assets cached yet',
            'Approved Pixabay stock footage, uploaded clips, and generated voiceovers will be cached here to minimize repeat API requests.'
        ); ?>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
