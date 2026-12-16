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
        <div>
            <h2 class="h6 fw-bold mb-0">Step 4 — Visual Timeline &amp; Scene Media</h2>
            <small class="text-muted">Arrange scenes, pick product photos or stock clips, and approve each frame</small>
        </div>
        <a href="<?= e(app_url('libraries/media.php')) ?>" class="btn btn-outline-secondary btn-sm">Media Library</a>
    </div>
    <div class="co-card-body">
        <!-- Selected Voiceover Audio Bar (No fabricated waveform) -->
        <div class="alert alert-success small d-flex align-items-center justify-content-between gap-2 mb-3" id="selectedVoiceoverNote" hidden></div>

        <!-- Horizontal Visual Timeline Strip -->
        <div class="co-timeline-shell mb-3">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                <span class="small fw-semibold"><i class="bi bi-film me-1 text-primary"></i>Scene Timeline</span>
                <span class="small text-muted" id="mediaTimeline"></span>
            </div>
            <div id="visualTimelineTrack" class="co-timeline-track" role="list" aria-label="Horizontal scene timeline"></div>
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-2 pt-2 border-top small text-muted">
                <span><i class="bi bi-soundwave me-1"></i>Audio track: <span id="timelineVoiceTrackLabel">Select a voiceover in Step 3</span></span>
                <canvas id="timelineVoiceWaveform" class="co-voice-waveform" width="320" height="36" role="img" aria-label="Measured voiceover waveform" hidden></canvas>
            </div>
        </div>

        <p class="small text-warning-emphasis mb-2" id="mediaTimingWarning" hidden></p>

        <!-- Timeline & Smart Media Toolbar -->
        <div class="d-flex flex-wrap gap-2 mb-3">
            <button type="button" class="btn btn-primary co-btn-primary btn-sm" id="saveMediaPlan">
                <i class="bi bi-save me-1"></i>Save Media Plan
            </button>
            <button type="button" class="btn btn-outline-primary btn-sm" id="findAllMedia">
                <i class="bi bi-search me-1"></i>Find Media for All Scenes
            </button>
            <button type="button" class="btn btn-outline-success btn-sm" id="approveAllAssignedBtn">
                <i class="bi bi-check2-all me-1"></i>Approve Assigned
            </button>
            <button type="button" class="btn btn-outline-secondary btn-sm" id="autoSelectMediaBtn" data-unavailable-action="AI Smart Media auto-selection (pending backend)">
                <i class="bi bi-stars me-1"></i>Auto Select Media (AI Pending)
            </button>
            <button type="button" class="btn btn-outline-secondary btn-sm" id="addMediaScene">
                <i class="bi bi-plus-lg me-1"></i>Add Scene
            </button>
            <button type="button" class="btn btn-outline-secondary btn-sm" id="loadMediaStoryboard">
                <i class="bi bi-arrow-repeat me-1"></i>Load Step 2 Storyboard
            </button>
        </div>

        <div id="mediaPlanStatus" role="status" hidden></div>

        <!-- Scene Cards List -->
        <div id="sceneMediaList" class="vstack gap-3"></div>

        <template id="mediaSceneTemplate">
            <article class="border rounded-3 p-3 co-media-scene bg-white">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <h3 class="h6 fw-bold mb-0" data-scene-heading></h3>
                    </div>
                    <div class="d-flex flex-wrap gap-1">
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-scene-action="up" aria-label="Move scene earlier" title="Move earlier"><i class="bi bi-arrow-up" aria-hidden="true"></i></button>
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-scene-action="down" aria-label="Move scene later" title="Move later"><i class="bi bi-arrow-down" aria-hidden="true"></i></button>
                        <button type="button" class="btn btn-outline-danger btn-sm" data-scene-action="delete" aria-label="Remove scene" title="Remove scene"><i class="bi bi-trash" aria-hidden="true"></i></button>
                    </div>
                </div>

                <!-- Smart Media Recommendation & Context Strip -->
                <div class="p-2 rounded-2 bg-light border mb-2 small d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <span class="co-badge co-badge-neutral" title="AI Smart Media recommendation will appear here once backend automation is added">
                            <i class="bi bi-cpu"></i>Recommended: Unassigned (Manual)
                        </span>
                        <span data-keyword-suggestion class="text-muted"></span>
                    </div>
                    <span class="text-muted" style="font-size: 0.74rem;" data-related-summary></span>
                </div>

                <!-- Selected Media & Quick Controls -->
                <div class="row g-3 align-items-start mb-2">
                    <div class="col-12 col-md-5">
                        <div data-selected-media></div>
                    </div>
                    <div class="col-12 col-md-7">
                        <div class="row g-2 mb-2">
                            <label class="col-6 small fw-semibold">
                                Duration (s)
                                <input type="number" min="0.1" max="90" step="0.001" class="form-control form-control-sm mt-1" data-scene-edit="duration">
                            </label>
                            <label class="col-6 small fw-semibold">
                                Frame Fit
                                <select class="form-select form-select-sm mt-1" data-scene-edit="fit" data-select2="false">
                                    <option value="fit">Fit (Show Full)</option>
                                    <option value="crop">Crop (Fill Frame)</option>
                                </select>
                            </label>
                            <label class="col-6 small fw-semibold" data-trim-field hidden>
                                Trim Start (s)
                                <input type="number" min="0" step="0.001" class="form-control form-control-sm mt-1" data-scene-edit="trim_start">
                            </label>
                            <label class="col-6 small fw-semibold" data-trim-field hidden>
                                Trim End (s)
                                <input type="number" min="0" step="0.001" class="form-control form-control-sm mt-1" data-scene-edit="trim_end">
                            </label>
                        </div>

                        <p data-media-warning class="small text-warning-emphasis mb-2" hidden></p>

                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <button type="button" class="btn btn-outline-primary btn-sm" data-scene-action="find">
                                <i class="bi bi-search me-1"></i>Find Media
                            </button>
                            <button type="button" class="btn btn-outline-secondary btn-sm" data-scene-action="change">
                                <i class="bi bi-arrow-left-right me-1"></i>Replace Media
                            </button>
                            <button type="button" class="btn btn-outline-danger btn-sm" data-scene-action="clear" hidden>
                                <i class="bi bi-x-lg me-1"></i>Clear
                            </button>
                            <label class="co-settings-summary d-inline-flex align-items-center gap-2 ms-auto small fw-semibold" data-scene-approval hidden>
                                <input type="checkbox" class="form-check-input mt-0" data-scene-edit="approved"> Approve Scene
                            </label>
                        </div>
                    </div>
                </div>

                <!-- Collapsible Scene Text & Product Details -->
                <details class="border-top pt-2 mt-2">
                    <summary class="co-settings-summary small fw-semibold text-secondary">
                        <i class="bi bi-pencil-square me-1"></i>Edit Scene Text, Keywords &amp; Related Products
                    </summary>
                    <div class="row g-2 mt-1">
                        <label class="col-12 col-lg-6 small">Visual Description
                            <textarea class="form-control form-control-sm" data-scene-edit="visual" maxlength="1200" rows="2"></textarea>
                        </label>
                        <label class="col-12 col-lg-6 small">Scene Narration
                            <textarea class="form-control form-control-sm" data-scene-edit="narration" maxlength="1600" rows="2"></textarea>
                        </label>
                        <label class="col-12 col-lg-6 small">Subtitle Text
                            <input class="form-control form-control-sm" data-scene-edit="subtitle" maxlength="400">
                        </label>
                        <label class="col-12 col-lg-6 small">Search Keywords
                            <input class="form-control form-control-sm" data-scene-edit="keywords" maxlength="255">
                        </label>
                        <div class="col-12 pt-1">
                            <div class="small fw-semibold mb-1" data-related-label>Related Products</div>
                            <div data-product-options class="d-flex flex-wrap gap-2"></div>
                        </div>
                    </div>
                </details>
                <p class="small mt-2 mb-0" data-scene-status role="status" hidden></p>
            </article>
        </template>
    </div>
</section>

<!-- Improved Media Picker Modal -->
<div class="modal fade co-media-picker" id="sceneMediaPicker" tabindex="-1" aria-labelledby="sceneMediaPickerTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable modal-fullscreen-sm-down">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h2 class="modal-title h6 fw-bold mb-0" id="sceneMediaPickerTitle">Choose Scene Media</h2>
                    <small class="text-muted">Pick an actual product photo, stock video, stock image, or uploaded asset</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="d-flex flex-wrap gap-1 mb-3" role="group" aria-label="Media sources">
                    <?php foreach ([
                        'products' => ['Actual Product Gallery', 'bi-box-seam'],
                        'video' => ['Stock Video', 'bi-camera-video'],
                        'image' => ['Stock Image', 'bi-image'],
                        'library' => ['Approved / My Media', 'bi-folder2-open'],
                    ] as $tab => [$name, $icon]): ?>
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-picker-tab="<?= e($tab) ?>" aria-pressed="false">
                            <i class="bi <?= e($icon) ?> me-1"></i><?= e($name) ?>
                        </button>
                    <?php endforeach; ?>
                </div>
                <form id="sceneMediaSearch" class="row g-2 mb-2">
                    <label class="col-12 col-md-8 small">Search
                        <input type="search" class="form-control" id="sceneMediaQuery" maxlength="100" placeholder="Search keywords (e.g., fresh vegetables, kitchen, happy family)...">
                    </label>
                    <div class="col-12 col-md-4 d-flex align-items-end">
                        <button class="btn btn-primary co-btn-primary w-100">
                            <i class="bi bi-search me-1"></i>Search
                        </button>
                    </div>
                    <div class="col-12" id="stockMediaFilters" hidden>
                        <div class="row g-2">
                            <label class="col-12 col-md-4 small">Stock Provider
                                <select class="form-select form-select-sm" id="sceneStockProvider" data-select2="false">
                                    <?php foreach ($stockChoices as $provider): ?><option value="<?= (int) $provider['id'] ?>"><?= e($provider['name']) ?></option><?php endforeach; ?>
                                </select>
                            </label>
                            <label class="col-6 col-md-4 small">Category
                                <select class="form-select form-select-sm" id="sceneStockCategory" data-select2="false">
                                    <?php foreach (stock_categories() as $id => $name): ?><option value="<?= e($id) ?>"><?= e($name) ?></option><?php endforeach; ?>
                                </select>
                            </label>
                            <label class="col-6 col-md-4 small">Orientation
                                <select class="form-select form-select-sm" id="sceneStockOrientation" data-select2="false">
                                    <?php foreach (stock_orientation() as $id => $name): ?><option value="<?= e($id) ?>"><?= e($name) ?></option><?php endforeach; ?>
                                </select>
                            </label>
                        </div>
                    </div>
                    <label class="col-12 col-md-4 small" id="pickerLibraryFilter" hidden>Media Type
                        <select class="form-select form-select-sm" id="pickerLibraryKind" data-select2="false"><option value="">All</option><option value="image">Images</option><option value="video">Videos</option></select>
                    </label>
                </form>
                <details class="mb-3" id="pickerUpload" hidden>
                    <summary class="co-settings-summary small fw-semibold">Upload to My Media</summary>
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
