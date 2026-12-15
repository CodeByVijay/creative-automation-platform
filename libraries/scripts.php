<?php
/**
 * CreativeOps Studio — Script Library
 *
 * Phase 1: Reusable video scripts and storyboards library UI.
 */
$pageTitle = 'Script Library';
$pageSubtitle = 'Reusable video scripts and scene storyboards';
$activePage = 'lib_scripts';
include __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-end mb-3">
    <a class="btn btn-outline-secondary" href="<?= e(app_url('settings/prompt_templates.php')) ?>">Manage Prompt Templates</a>
</div>
<div class="co-card mb-4">
    <div class="co-card-body">
        <div class="row g-2 align-items-center">
            <div class="col-12 col-md-5">
                <div class="input-group">
                    <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                    <input type="search" class="form-control" placeholder="Search script title or audience...">
                </div>
            </div>
            <div class="col-6 col-md-3">
                <select class="form-select" aria-label="Filter by objective">
                    <option value="">All Objectives</option>
                    <option value="product_promotion">Product Promotion</option>
                    <option value="customer_acquisition">Customer Acquisition</option>
                    <option value="partner_recruitment">Partner Recruitment</option>
                    <option value="brand_awareness">Brand Awareness</option>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <select class="form-select" aria-label="Filter by language">
                    <option value="">All Languages</option>
                    <option value="en">English</option>
                    <option value="hi">Hindi</option>
                </select>
            </div>
            <div class="col-12 col-md-2 text-md-end">
                <a href="<?= e(app_url('videos/create.php')) ?>" class="btn btn-primary co-btn-primary w-100">
                    <i class="bi bi-plus-lg me-1"></i>New Script
                </a>
            </div>
        </div>
    </div>
</div>

<div class="co-card">
    <div class="co-card-header">
        <h2 class="h6 fw-bold mb-0">Saved Scripts &amp; Storyboards (0)</h2>
    </div>
    <div class="co-card-body">
        <?php render_empty_state(
            'bi-file-earmark-text',
            'No saved scripts yet',
            'Scripts generated or written in the Video Creation Studio can be saved here for quick reuse and duplication.',
            'Create in Studio',
            app_url('videos/create.php')
        ); ?>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
