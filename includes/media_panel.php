<?php
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}
?>
<section class="co-card co-step-panel co-media-panel d-none" data-step-panel="4" id="sceneMediaPanel"
    data-action-url="<?= e(app_url('videos/media.php')) ?>"
    data-file-url="<?= e(app_url('libraries/media_file.php')) ?>">
    <div class="co-card-header flex-wrap gap-2">
        <h2 class="h6 fw-bold mb-0">Step 4 — Scene Media</h2>
        <a href="<?= e(app_url('libraries/media.php')) ?>" class="btn btn-outline-secondary">Media Library</a>
    </div>
    <div class="co-card-body">
        <p class="small alert alert-success mb-2" id="selectedVoiceoverNote" hidden></p>
        <p class="small mb-2" id="mediaTimeline"></p>
        <p class="small text-warning-emphasis mb-2" id="mediaTimingWarning" hidden></p>
        <div class="d-flex flex-wrap gap-2 mb-3">
            <button type="button" class="btn btn-primary co-btn-primary" id="saveMediaPlan">Save Media Plan</button>
            <button type="button" class="btn btn-outline-primary" id="findAllMedia">Find Media for All Scenes</button>
            <button type="button" class="btn btn-outline-secondary" id="addMediaScene">Add Scene</button>
            <button type="button" class="btn btn-outline-secondary" id="loadMediaStoryboard">Load Step 2 Storyboard</button>
        </div>
        <div id="mediaPlanStatus" role="status" hidden></div>
        <div id="sceneMediaList" class="vstack gap-3"></div>
        <template id="mediaSceneTemplate">
            <article class="border rounded-3 p-3 co-media-scene">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                    <h3 class="h6 mb-0" data-scene-heading></h3>
                    <div class="d-flex flex-wrap gap-1">
                        <button type="button" class="btn btn-outline-secondary" data-scene-action="up" aria-label="Move scene earlier"><i class="bi bi-arrow-up" aria-hidden="true"></i></button>
                        <button type="button" class="btn btn-outline-secondary" data-scene-action="down" aria-label="Move scene later"><i class="bi bi-arrow-down" aria-hidden="true"></i></button>
                        <button type="button" class="btn btn-outline-danger" data-scene-action="delete">Remove Scene</button>
                    </div>
                </div>
                <div class="row g-2">
                    <label class="col-6 col-lg-3 small">
                        Duration (Seconds)
                        <input type="number" min="0.1" max="90" step="0.001" class="form-control" data-scene-edit="duration">
                    </label>
                    <label class="col-6 col-lg-3 small">
                        Frame Fit
                        <select class="form-select" data-scene-edit="fit" data-select2="false">
                            <option value="fit">Fit</option><option value="crop">Crop</option>
                        </select>
                    </label>
                    <label class="col-6 col-lg-3 small" data-trim-field hidden>
                        Trim Start (s)
                        <input type="number" min="0" step="0.001" class="form-control" data-scene-edit="trim_start">
                    </label>
                    <label class="col-6 col-lg-3 small" data-trim-field hidden>
                        Trim End (s)
                        <input type="number" min="0" step="0.001" class="form-control" data-scene-edit="trim_end">
                    </label>
                    <label class="col-12 col-lg-6 small">Visual Description<textarea class="form-control" data-scene-edit="visual" maxlength="1200" rows="2"></textarea></label>
                    <label class="col-12 col-lg-6 small">Scene Narration<textarea class="form-control" data-scene-edit="narration" maxlength="1600" rows="2"></textarea></label>
                    <label class="col-12 col-lg-6 small">Subtitle Text<input class="form-control" data-scene-edit="subtitle" maxlength="400"></label>
                    <label class="col-12 col-lg-6 small">Search Keywords<input class="form-control" data-scene-edit="keywords" maxlength="255"></label>
                </div>
                <p data-keyword-suggestion class="small text-muted mt-2 mb-1"></p>
                <details class="mb-2">
                    <summary class="co-settings-summary" data-related-label>Related Products</summary>
                    <div data-product-options class="d-flex flex-wrap gap-2"></div>
                </details>
                <div data-selected-media class="mb-2"></div>
                <p data-media-warning class="small text-warning-emphasis mb-2" hidden></p>
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-outline-primary" data-scene-action="find">Find Media</button>
                    <button type="button" class="btn btn-outline-secondary" data-scene-action="change">Change Media</button>
                    <button type="button" class="btn btn-outline-danger" data-scene-action="clear" hidden>Remove Media</button>
                    <label class="co-settings-summary d-inline-flex align-items-center gap-2" data-scene-approval hidden>
                        <input type="checkbox" data-scene-edit="approved"> Approve Scene Media
                    </label>
                </div>
                <p class="small mt-2 mb-0" data-scene-status role="status" hidden></p>
            </article>
        </template>
    </div>
</section>
<div class="modal fade co-media-picker" id="sceneMediaPicker" tabindex="-1" aria-labelledby="sceneMediaPickerTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable modal-fullscreen-sm-down">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h6" id="sceneMediaPickerTitle">Choose Scene Media</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="d-flex flex-wrap gap-1 mb-3" role="group" aria-label="Media sources">
                    <?php foreach (['products' => 'Product Media', 'video' => 'Stock Videos', 'image' => 'Stock Images', 'library' => 'My Media'] as $tab => $name): ?>
                        <button type="button" class="btn btn-outline-secondary" data-picker-tab="<?= e($tab) ?>" aria-pressed="false"><?= e($name) ?></button>
                    <?php endforeach; ?>
                </div>
                <form id="sceneMediaSearch" class="row g-2 mb-2">
                    <label class="col-12 col-md-8 small">Search
                        <input type="search" class="form-control" id="sceneMediaQuery" maxlength="100">
                    </label>
                    <div class="col-12 col-md-4 d-flex align-items-end"><button class="btn btn-primary w-100">Search</button></div>
                    <div class="col-12" id="stockMediaFilters" hidden>
                        <div class="row g-2">
                            <label class="col-12 col-md-4 small">Stock Provider
                                <select class="form-select" id="sceneStockProvider" data-select2="false">
                                    <?php foreach ($stockChoices as $provider): ?><option value="<?= (int) $provider['id'] ?>"><?= e($provider['name']) ?></option><?php endforeach; ?>
                                </select>
                            </label>
                            <label class="col-6 col-md-4 small">Category
                                <select class="form-select" id="sceneStockCategory" data-select2="false">
                                    <?php foreach (stock_categories() as $id => $name): ?><option value="<?= e($id) ?>"><?= e($name) ?></option><?php endforeach; ?>
                                </select>
                            </label>
                            <label class="col-6 col-md-4 small">Orientation
                                <select class="form-select" id="sceneStockOrientation" data-select2="false">
                                    <?php foreach (stock_orientation() as $id => $name): ?><option value="<?= e($id) ?>"><?= e($name) ?></option><?php endforeach; ?>
                                </select>
                            </label>
                        </div>
                    </div>
                    <label class="col-12 col-md-4 small" id="pickerLibraryFilter" hidden>Media Type
                        <select class="form-select" id="pickerLibraryKind" data-select2="false"><option value="">All</option><option value="image">Images</option><option value="video">Videos</option></select>
                    </label>
                </form>
                <details class="mb-3" id="pickerUpload" hidden>
                    <summary class="co-settings-summary">Upload to My Media</summary>
                    <form class="d-flex flex-wrap gap-2 mt-2" id="pickerUploadForm" enctype="multipart/form-data">
                        <input class="form-control" type="file" name="media_file" accept=".jpg,.jpeg,.png,.webp,.mp4" aria-label="Media file" required>
                        <button class="btn btn-outline-primary">Upload and Select</button>
                    </form>
                </details>
                <p id="pickerStatus" class="small mb-2" role="status"></p>
                <div id="pickerResults" class="co-picker-grid"></div>
                <button type="button" class="btn btn-outline-secondary mt-3" id="pickerMore" hidden>Load More</button>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-danger" id="pickerClear" hidden>Clear Selection</button>
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Done</button>
            </div>
        </div>
    </div>
</div>
