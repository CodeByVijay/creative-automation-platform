<?php
require_once __DIR__ . '/../config/product_database.php';
require_admin();
$db = main_database();
$defaults = app_settings($db);
$brandQuery = $db->prepare('SELECT business_name, website_url, cta, subtitle_style FROM brand_settings WHERE id = 1');
$brandQuery->execute();
$brand = $brandQuery->fetch(PDO::FETCH_ASSOC);
$duration = (int) $defaults['video_duration'];
$ratio = $defaults['aspect_ratio'];
$sizes = ['9:16' => '1080×1920', '1:1' => '1080×1080', '16:9' => '1920×1080'];
$sizes[$ratio] = $defaults['video_width'] . '×' . $defaults['video_height'];
$providerQuery = $db->prepare('SELECT id, name, service_type FROM api_providers WHERE active = 1 ORDER BY name');
$providerQuery->execute();
$providers = $providerQuery->fetchAll(PDO::FETCH_ASSOC);
$modelQuery = $db->prepare('SELECT m.id, m.name, m.provider_id FROM ai_models m JOIN api_providers p ON p.id = m.provider_id
    WHERE m.active = 1 AND p.active = 1 ORDER BY m.name');
$modelQuery->execute();
$models = $modelQuery->fetchAll(PDO::FETCH_ASSOC);
$voiceQuery = $db->prepare('SELECT v.id, v.name, v.language, v.gender, v.provider_id, v.speed FROM voice_configurations v
    JOIN api_providers p ON p.id = v.provider_id WHERE v.active = 1 AND p.active = 1 ORDER BY v.name');
$voiceQuery->execute();
$voices = $voiceQuery->fetchAll(PDO::FETCH_ASSOC);
$voiceLanguages = array_unique(array_column($voices, 'language'));
sort($voiceLanguages);
$products = [];
$source = product_source($db);
if (!empty($source['active']) && in_array($defaults['media_source'], ['catalog_and_stock', 'catalog'], true)) {
    try {
        $products = product_catalog($source);
    } catch (Throwable $error) {
        error_log('CreativeOps product catalog unavailable in video studio.');
    }
}
$pageTitle = 'Create Video';
$pageSubtitle = 'Guided 6-step marketing video studio';
$activePage = 'videos_create';
include __DIR__ . '/../includes/header.php';
?>

<!-- Compact Stepper + Mobile Preview Toggle -->
<div class="co-card mb-3">
    <div class="co-card-body py-2 px-3">
        <div class="d-flex align-items-center justify-content-between gap-2 mb-2 d-xl-none">
            <span class="small fw-semibold text-muted" id="mobileStepProgressLabel">Step 1 of 6 &middot; Campaign</span>
            <button class="btn btn-outline-secondary btn-sm" type="button" data-bs-toggle="collapse" data-bs-target="#studioPreviewCollapse" aria-expanded="false" aria-controls="studioPreviewCollapse">
                <i class="bi bi-phone me-1"></i>Preview Frame
            </button>
        </div>
        <div class="co-stepper" id="studioStepper" role="tablist" aria-label="Video creation steps">
            <button type="button" class="co-step-pill active" data-step="1" role="tab" aria-selected="true">
                <span class="co-step-num">1</span><span>Campaign</span>
            </button>
            <button type="button" class="co-step-pill" data-step="2" role="tab" aria-selected="false">
                <span class="co-step-num">2</span><span>Script</span>
            </button>
            <button type="button" class="co-step-pill" data-step="3" role="tab" aria-selected="false">
                <span class="co-step-num">3</span><span>Voiceover</span>
            </button>
            <button type="button" class="co-step-pill" data-step="4" role="tab" aria-selected="false">
                <span class="co-step-num">4</span><span>Media</span>
            </button>
            <button type="button" class="co-step-pill" data-step="5" role="tab" aria-selected="false">
                <span class="co-step-num">5</span><span>Branding</span>
            </button>
            <button type="button" class="co-step-pill" data-step="6" role="tab" aria-selected="false">
                <span class="co-step-num">6</span><span>Render</span>
            </button>
        </div>
    </div>
</div>

<div class="row g-3 align-items-start">
    <!-- Persistent Desktop Preview / Expandable Mobile Preview (First in DOM on mobile collapse, Right on xl) -->
    <div class="col-12 col-xl-4 order-xl-2">
        <div class="collapse d-xl-block" id="studioPreviewCollapse">
            <div class="co-card">
                <div class="co-card-header">
                    <h3 class="h6 fw-bold mb-0">Live Frame Preview</h3>
                    <span class="co-badge co-badge-indigo" id="previewRatioBadge"><?= e($ratio . " · " . $sizes[$ratio]) ?></span>
                </div>
                <div class="co-card-body">
                    <div class="co-phone-preview" id="phonePreviewFrame">
                        <div class="d-flex align-items-center justify-content-between">
                            <span class="badge bg-white bg-opacity-25 text-white" style="font-size: 0.65rem;">BRAND LOGO</span>
                            <span class="badge bg-dark bg-opacity-50 text-white" style="font-size: 0.65rem;" id="previewDurationBadge"><?= sprintf("%02d:%02d", intdiv($duration, 60), $duration % 60) ?></span>
                        </div>

                        <div class="text-center my-auto px-2">
                            <div class="mb-2 opacity-75"><i class="bi bi-play-circle fs-1"></i></div>
                            <div class="fw-bold small" id="previewCampaignTitle">Untitled Campaign</div>
                            <div class="text-white-50" style="font-size: 0.72rem;">Scene preview</div>
                        </div>

                        <div>
                            <div class="p-2 rounded bg-dark bg-opacity-50 text-center mb-2" style="font-size: 0.7rem;" id="previewSubtitleBox">
                                Subtitles appear here
                            </div>
                            <div class="btn btn-light btn-sm w-100 fw-bold" style="font-size: 0.74rem;" id="previewCtaBtn">
                                <?= e($brand['cta']) ?>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex justify-content-between align-items-center mt-3 pt-2 border-top small text-muted">
                        <span>Target: <strong class="text-dark" id="previewMetaDuration"><?= $duration ?>s</strong></span>
                        <span>Est. Cost: <strong class="text-dark">&#8377;0.00</strong></span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Main Step Workspace -->
    <div class="col-12 col-xl-8 order-xl-1">
        <!-- STEP 1: Campaign Setup -->
        <section class="co-card co-step-panel" data-step-panel="1">
            <div class="co-card-header">
                <div>
                    <h2 class="h6 fw-bold mb-0">Step 1 — Campaign Setup</h2>
                    <small class="text-muted">Set campaign objective, audience, duration, and product focus</small>
                </div>
                <span class="co-badge co-badge-indigo"><?= e(aspect_ratios()[$ratio]) ?></span>
            </div>
            <div class="co-card-body">
                <div class="row g-3">
                    <div class="col-12 col-md-8">
                        <label for="campaignName" class="form-label small fw-semibold">Campaign Name</label>
                        <input type="text" class="form-control" id="campaignName" placeholder="e.g., Fresh Harvest Weekend Offer">
                    </div>
                    <div class="col-12 col-md-4">
                        <label for="campaignObjective" class="form-label small fw-semibold">Campaign Objective</label>
                        <select class="form-select" id="campaignObjective">
                            <?php foreach (campaign_types() as $key => $label): ?>
                                <option value="<?= e($key) ?>"<?= selected_option('product_promotion', $key) ?>><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12 col-md-6">
                        <label for="targetAudience" class="form-label small fw-semibold">Target Audience</label>
                        <input type="text" class="form-control" id="targetAudience" placeholder="e.g., Urban families, daily shoppers">
                    </div>
                    <div class="col-6 col-md-3">
                        <label for="campaignLanguage" class="form-label small fw-semibold">Language</label>
                        <select class="form-select" id="campaignLanguage">
                            <option value="en">English</option>
                            <option value="hi">Hindi</option>
                            <option value="hinglish">Hinglish</option>
                            <option value="ta">Tamil</option>
                            <option value="te">Telugu</option>
                            <option value="mr">Marathi</option>
                        </select>
                    </div>
                    <div class="col-6 col-md-3">
                        <label for="videoDuration" class="form-label small fw-semibold">Duration (sec)</label>
                        <div class="input-group">
                            <input type="number" class="form-control" id="videoDuration" min="15" max="90" step="1" value="<?= $duration ?>" aria-label="Video duration in seconds" aria-describedby="typicalDuration">
                            <span class="input-group-text bg-white small">sec</span>
                        </div>
                        <div class="form-text" id="typicalDuration">Typical: <?= (int) $defaults['typical_min'] ?>–<?= (int) $defaults['typical_max'] ?> sec</div>
                    </div>
                    <div class="col-12 col-md-4">
                        <label for="aspectRatio" class="form-label small fw-semibold">Aspect Ratio</label>
                        <select class="form-select" id="aspectRatio">
                            <?php foreach (aspect_ratios() as $key => $label): ?>
                                <option value="<?= e($key) ?>" data-size="<?= e($sizes[$key]) ?>"<?= selected_option($ratio, $key) ?>><?= e($label . ' (' . $sizes[$key] . ')') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12 col-md-8">
                        <label class="form-label small fw-semibold">Target Platforms</label>
                        <div class="d-flex flex-wrap gap-2">
                            <div>
                                <input class="btn-check" type="checkbox" id="platIg" checked>
                                <label class="btn btn-outline-secondary btn-sm" for="platIg"><i class="bi bi-instagram me-1"></i>Instagram Reels</label>
                            </div>
                            <div>
                                <input class="btn-check" type="checkbox" id="platFb" checked>
                                <label class="btn btn-outline-secondary btn-sm" for="platFb"><i class="bi bi-facebook me-1"></i>Facebook Reels</label>
                            </div>
                            <div>
                                <input class="btn-check" type="checkbox" id="platYt" checked>
                                <label class="btn btn-outline-secondary btn-sm" for="platYt"><i class="bi bi-youtube me-1"></i>YouTube Shorts</label>
                            </div>
                        </div>
                    </div>
                    <div class="col-12">
                        <label for="productSelection" class="form-label small fw-semibold">Featured Product</label>
                        <div class="input-group">
                            <select class="form-select" id="productSelection">
                                <option value="">Select a product from your catalog (optional)</option>
                                <?php foreach ($products as $product): ?>
                                    <option value="<?= e((string) $product['id']) ?>"><?= e((string) $product['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <a href="<?= e(app_url('libraries/products.php')) ?>" class="btn btn-outline-secondary" title="Browse Product Library">
                                <i class="bi bi-box-seam"></i>
                            </a>
                        </div>
                    </div>
                    <div class="col-12">
                        <label for="campaignNotes" class="form-label small fw-semibold">Creative Brief &amp; Instructions</label>
                        <textarea class="form-control" id="campaignNotes" rows="3" placeholder="Key product benefits, promotional offer, or opening hook ideas..."></textarea>
                    </div>
                </div>
            </div>
        </section>

        <!-- STEP 2: Script & Storyboard -->
        <section class="co-card co-step-panel d-none" data-step-panel="2">
            <div class="co-card-header">
                <div>
                    <h2 class="h6 fw-bold mb-0">Step 2 — Script &amp; Storyboard</h2>
                    <small class="text-muted">Generate an AI script or write manually, then structure scenes</small>
                </div>
                <span class="co-badge co-badge-neutral" id="scriptApprovalBadge">Draft</span>
            </div>
            <div class="co-card-body">
                <div class="row g-3 mb-3">
                    <div class="col-12 col-md-5">
                        <label class="form-label small fw-semibold" for="scriptProvider">AI Provider</label>
                        <select class="form-select" id="scriptProvider">
                            <option value="">Select configured provider</option>
                            <?php foreach ($providers as $provider): ?>
                                <?php if ($provider['service_type'] === 'script'): ?>
                                    <option value="<?= (int) $provider['id'] ?>"><?= e($provider['name']) ?></option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label small fw-semibold" for="scriptModel">AI Model</label>
                        <select class="form-select" id="scriptModel">
                            <option value="">Select a model</option>
                            <?php foreach ($models as $model): ?>
                                <option value="<?= (int) $model['id'] ?>" data-provider="<?= (int) $model['provider_id'] ?>"><?= e($model['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12 col-md-3 d-flex align-items-end">
                        <button type="button" class="btn btn-primary co-btn-primary w-100" data-unavailable-action="AI script generation">
                            <i class="bi bi-magic me-1"></i>Generate
                        </button>
                    </div>
                </div>

                <div class="mb-3">
                    <div class="d-flex align-items-center justify-content-between mb-1">
                        <label for="scriptEditor" class="form-label small fw-semibold mb-0">Voiceover Script</label>
                        <span class="small text-muted">Est. Read Time: <strong id="estScriptDuration">0s</strong></span>
                    </div>
                    <textarea class="form-control" id="scriptEditor" rows="4" placeholder="Write your marketing script here..."></textarea>
                </div>

                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-unavailable-action="Script regeneration">
                            <i class="bi bi-arrow-clockwise me-1"></i>Regenerate
                        </button>
                        <button type="button" class="btn btn-outline-success btn-sm" id="approveScriptBtn">
                            <i class="bi bi-check2-circle me-1"></i>Approve Script
                        </button>
                    </div>
                    <button type="button" class="btn btn-outline-primary btn-sm" id="addStoryboardSceneBtn">
                        <i class="bi bi-plus-lg me-1"></i>Add Scene
                    </button>
                </div>

                <h3 class="small fw-bold text-uppercase text-muted mb-2">Scene Storyboard</h3>
                <div id="storyboardList" class="d-flex flex-column gap-2">
                    <div class="p-3 border rounded-3 bg-light">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="co-badge co-badge-indigo">Scene 1 (Opening)</span>
                            <span class="small text-muted">Opening Hook</span>
                        </div>
                        <input type="text" class="form-control form-control-sm" placeholder="Visual direction &amp; on-screen hook text...">
                    </div>
                    <div class="p-3 border rounded-3 bg-light">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="co-badge co-badge-indigo">Scene 2 (Main Message)</span>
                            <span class="small text-muted">Product Showcase</span>
                        </div>
                        <input type="text" class="form-control form-control-sm" placeholder="Key features, freshness, or customer benefit...">
                    </div>
                    <div class="p-3 border rounded-3 bg-light">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="co-badge co-badge-indigo">Scene 3 (Closing)</span>
                            <span class="small text-muted">Call to Action</span>
                        </div>
                        <input type="text" class="form-control form-control-sm" placeholder="Closing CTA &amp; website URL...">
                    </div>
                </div>
            </div>
        </section>

        <!-- STEP 3: Voiceover -->
        <section class="co-card co-step-panel d-none" data-step-panel="3">
            <div class="co-card-header">
                <div>
                    <h2 class="h6 fw-bold mb-0">Step 3 — AI Voiceover</h2>
                    <small class="text-muted">Choose a voice profile, adjust pacing, and preview audio</small>
                </div>
                <span class="co-badge co-badge-sky">Est. Cost: &#8377;0.00</span>
            </div>
            <div class="co-card-body">
                <div class="row g-3 mb-3">
                    <div class="col-12 col-md-4">
                        <label class="form-label small fw-semibold" for="voiceProvider">Voice Provider</label>
                        <select class="form-select" id="voiceProvider">
                            <option value="">Select provider</option>
                            <?php foreach ($providers as $provider): ?>
                                <?php if ($provider['service_type'] === 'tts'): ?>
                                    <option value="<?= (int) $provider['id'] ?>"><?= e($provider['name']) ?></option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6 col-md-4">
                        <label class="form-label small fw-semibold" for="voiceGenderFilter">Gender</label>
                        <select class="form-select" id="voiceGenderFilter">
                            <option value="all">All Genders</option>
                            <option value="female">Female</option>
                            <option value="male">Male</option>
                            <option value="neutral">Neutral</option>
                        </select>
                    </div>
                    <div class="col-6 col-md-4">
                        <label class="form-label small fw-semibold" for="voiceLangFilter">Language</label>
                        <select class="form-select" id="voiceLangFilter">
                            <option value="all">All Languages</option>
                            <?php foreach ($voiceLanguages as $language): ?>
                                <option value="<?= e($language) ?>"><?= e($language) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <!-- Voice Selection Cards Area -->
                <div class="mb-3">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="small fw-semibold">Available Voices</span>
                        <a href="<?= e(app_url('libraries/voices.php')) ?>" class="small text-decoration-none">Manage Voice Library</a>
                    </div>
                    <?php if ($voices): ?>
                        <label class="visually-hidden" for="voiceChoice">Select a Voice</label>
                        <select class="form-select" id="voiceChoice">
                            <option value="">Select a voice</option>
                            <?php foreach ($voices as $voice): ?>
                                <option value="<?= (int) $voice['id'] ?>" data-provider="<?= (int) $voice['provider_id'] ?>" data-gender="<?= e($voice['gender']) ?>" data-language="<?= e($voice['language']) ?>" data-speed="<?= e((string) $voice['speed']) ?>"><?= e($voice['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php else: ?>
                        <?php render_empty_state(
                            'bi-mic', 'No active voices configured', 'Add a voice for an active provider in the Voice Library.',
                            'Open Voice Library', app_url('libraries/voices.php')
                        ); ?>
                    <?php endif; ?>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-12 col-md-6">
                        <label class="form-label small fw-semibold d-flex justify-content-between" for="voiceSpeed">
                            <span>Speaking Speed</span><span id="voiceSpeedVal">1.0x</span>
                        </label>
                        <input type="range" class="form-range" min="0.1" max="5" step="0.01" value="1.0" id="voiceSpeed">
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label small fw-semibold d-flex justify-content-between" for="voicePitch">
                            <span>Pitch / Expressiveness</span><span id="voicePitchVal">Default</span>
                        </label>
                        <input type="range" class="form-range" min="-5" max="5" step="1" value="0" id="voicePitch">
                    </div>
                </div>

                <div class="p-3 rounded-3 border bg-light d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-soundwave fs-4 text-primary"></i>
                        <div>
                            <div class="small fw-semibold">Voiceover Audio Preview</div>
                            <div class="text-muted" style="font-size: 0.75rem;">Generate audio after finalizing your script</div>
                        </div>
                    </div>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-primary btn-sm co-btn-primary" data-unavailable-action="Voiceover generation">
                            <i class="bi bi-mic me-1"></i>Generate Voice
                        </button>
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-unavailable-action="Voiceover regeneration" title="Regenerate">
                            <i class="bi bi-arrow-clockwise"></i>
                        </button>
                    </div>
                </div>
            </div>
        </section>

        <!-- STEP 4: Scene & Media Selection -->
        <section class="co-card co-step-panel d-none" data-step-panel="4">
            <div class="co-card-header">
                <div>
                    <h2 class="h6 fw-bold mb-0">Step 4 — Scene &amp; Media Selection</h2>
                    <small class="text-muted">Pair product photos, uploads, or cached stock media with each scene</small>
                </div>
            </div>
            <div class="co-card-body">
                <ul class="nav nav-pills mb-3 gap-1" role="tablist">
                    <li class="nav-item"><button class="nav-link active btn-sm" data-bs-toggle="pill" data-bs-target="#mediaTabProduct" type="button">Product Photos</button></li>
                    <li class="nav-item"><button class="nav-link btn-sm" data-bs-toggle="pill" data-bs-target="#mediaTabUpload" type="button">Uploads</button></li>
                    <li class="nav-item"><button class="nav-link btn-sm" data-bs-toggle="pill" data-bs-target="#mediaTabStockImg" type="button">Stock Images</button></li>
                    <li class="nav-item"><button class="nav-link btn-sm" data-bs-toggle="pill" data-bs-target="#mediaTabStockVid" type="button">Stock Videos</button></li>
                </ul>

                <div class="tab-content mb-4">
                    <div class="tab-pane fade show active" id="mediaTabProduct">
                        <div class="p-3 border rounded-3 text-center text-muted small bg-light">
                            Connect your product catalog to browse product photography here.
                        </div>
                    </div>
                    <div class="tab-pane fade" id="mediaTabUpload">
                        <div class="p-3 border rounded-3 text-center bg-light">
                            <p class="small text-muted mb-2">Upload custom images or video clips</p>
                            <button type="button" class="btn btn-outline-secondary btn-sm" data-unavailable-action="Media upload">
                                <i class="bi bi-upload me-1"></i>Choose File
                            </button>
                        </div>
                    </div>
                    <div class="tab-pane fade" id="mediaTabStockImg">
                        <div class="input-group">
                            <input type="search" class="form-control" placeholder="Search stock images...">
                            <button class="btn btn-outline-secondary" type="button" data-unavailable-action="Stock image search">Search</button>
                        </div>
                    </div>
                    <div class="tab-pane fade" id="mediaTabStockVid">
                        <div class="input-group">
                            <input type="search" class="form-control" placeholder="Search stock video footage...">
                            <button class="btn btn-outline-secondary" type="button" data-unavailable-action="Stock video search">Search</button>
                        </div>
                    </div>
                </div>

                <div class="d-flex align-items-center justify-content-between mb-2">
                    <h3 class="small fw-bold text-uppercase text-muted mb-0">Scene Timeline</h3>
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-unavailable-action="Adding timeline scene">
                        <i class="bi bi-plus-lg me-1"></i>Add Scene
                    </button>
                </div>
                <div class="d-flex flex-column gap-2" id="sceneMediaList">
                    <div class="p-3 border rounded-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <div class="d-flex align-items-center gap-3">
                            <div class="rounded bg-secondary bg-opacity-10 d-flex align-items-center justify-content-center" style="width:44px;height:60px;">
                                <i class="bi bi-image text-muted"></i>
                            </div>
                            <div>
                                <div class="fw-semibold small">Scene 1 — Opening Hook</div>
                                <div class="text-muted" style="font-size: 0.75rem;">Duration: 6s &middot; Fit: Cover (9:16)</div>
                            </div>
                        </div>
                        <div class="d-flex gap-1">
                            <button type="button" class="btn btn-outline-secondary btn-sm" data-unavailable-action="Crop &amp; fit controls" title="Crop & Fit"><i class="bi bi-crop"></i></button>
                            <button type="button" class="btn btn-outline-secondary btn-sm" data-unavailable-action="Replace scene media" title="Replace Media"><i class="bi bi-arrow-left-right"></i></button>
                            <button type="button" class="btn btn-outline-danger btn-sm" data-unavailable-action="Remove scene" title="Remove"><i class="bi bi-trash"></i></button>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- STEP 5: Branding & Audio -->
        <section class="co-card co-step-panel d-none" data-step-panel="5">
            <div class="co-card-header">
                <div>
                    <h2 class="h6 fw-bold mb-0">Step 5 — Branding &amp; Audio</h2>
                    <small class="text-muted">Apply business logo, brand colors, subtitles, music, and transitions</small>
                </div>
            </div>
            <div class="co-card-body">
                <div class="row g-3">
                    <div class="col-12 col-md-6">
                        <label class="form-label small fw-semibold" for="brandProfileSelect">Business Brand Profile</label>
                        <select class="form-select" id="brandProfileSelect">
                            <option value="default"><?= e($brand['business_name'] ?: 'Default Brand Profile') ?></option>
                        </select>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label small fw-semibold" for="videoTransition">Scene Transition</label>
                        <select class="form-select" id="videoTransition">
                            <option value="crossfade" selected>Smooth Crossfade</option>
                            <option value="cut">Hard Cut</option>
                            <option value="slide">Slide Up</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label small fw-semibold" for="ctaText">Call to Action (CTA)</label>
                        <input type="text" class="form-control" id="ctaText" placeholder="e.g., Order Fresh Today" value="<?= e($brand['cta']) ?>">
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label small fw-semibold" for="ctaWebsite">Website URL Overlay</label>
                        <input type="url" class="form-control" id="ctaWebsite" value="<?= e($brand['website_url'] ?: ($source['website_url'] ?? '')) ?>" placeholder="https://example.com">
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label small fw-semibold" for="subtitleStyle">Subtitle Style</label>
                        <select class="form-select" id="subtitleStyle">
                            <?php foreach (subtitle_styles() + ['none' => 'Disabled'] as $key => $label): ?>
                                <option value="<?= e($key) ?>"<?= selected_option($brand['subtitle_style'], $key) ?>><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label small fw-semibold" for="bgMusicSelect">Background Music</label>
                        <select class="form-select" id="bgMusicSelect">
                            <option value="">No background music selected</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label small fw-semibold d-flex justify-content-between" for="voiceVol">
                            <span>Voiceover Volume</span><span id="voiceVolVal">100%</span>
                        </label>
                        <input type="range" class="form-range" min="0" max="100" value="100" id="voiceVol">
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label small fw-semibold d-flex justify-content-between" for="musicVol">
                            <span>Music Volume</span><span id="musicVolVal">20%</span>
                        </label>
                        <input type="range" class="form-range" min="0" max="100" value="20" id="musicVol">
                    </div>
                </div>
            </div>
        </section>

        <!-- STEP 6: Preview & Render -->
        <section class="co-card co-step-panel d-none" data-step-panel="6">
            <div class="co-card-header">
                <div>
                    <h2 class="h6 fw-bold mb-0">Step 6 — Preview &amp; Render</h2>
                    <small class="text-muted">Review final specifications and queue video rendering</small>
                </div>
                <span class="co-badge co-badge-neutral">Ready to Queue</span>
            </div>
            <div class="co-card-body">
                <div class="row g-3 mb-4">
                    <div class="col-6 col-md-3">
                        <div class="p-3 rounded-3 bg-light border">
                            <div class="text-muted" style="font-size:0.72rem;">Resolution</div>
                            <div class="fw-bold small" id="summaryResolution"><?= e($sizes[$ratio]) ?></div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="p-3 rounded-3 bg-light border">
                            <div class="text-muted" style="font-size:0.72rem;">Aspect Ratio</div>
                            <div class="fw-bold small" id="summaryAspect"><?= e($ratio) ?></div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="p-3 rounded-3 bg-light border">
                            <div class="text-muted" style="font-size:0.72rem;">Duration</div>
                            <div class="fw-bold small" id="summaryDuration"><?= $duration ?>s</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="p-3 rounded-3 bg-light border">
                            <div class="text-muted" style="font-size:0.72rem;">Estimated Cost</div>
                            <div class="fw-bold small">&#8377;0.00</div>
                        </div>
                    </div>
                </div>

                <div class="alert alert-light border small mb-4">
                    <i class="bi bi-clock me-1 text-primary"></i>
                    Videos render sequentially in the Render Queue. You can start immediately or schedule for your nighttime batch window.
                </div>

                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-primary co-btn-primary" data-unavailable-action="Video rendering">
                        <i class="bi bi-play-circle me-1"></i>Render Now
                    </button>
                    <button type="button" class="btn btn-outline-secondary" data-unavailable-action="Scheduled rendering">
                        <i class="bi bi-calendar-event me-1"></i>Schedule Render
                    </button>
                    <button type="button" class="btn btn-outline-secondary" disabled title="Available after render completes">
                        <i class="bi bi-download me-1"></i>Download MP4
                    </button>
                </div>
            </div>
        </section>

        <!-- Step Navigation Controls (Sticky on Mobile) -->
        <div class="co-studio-nav-bar d-flex align-items-center justify-content-between gap-2 mt-3">
            <button type="button" class="btn btn-outline-secondary" id="prevStepBtn" disabled>
                <i class="bi bi-arrow-left me-1"></i>Previous
            </button>
            <span class="small fw-semibold text-muted" id="stepCounterLabel">Step 1 of 6</span>
            <button type="button" class="btn btn-primary co-btn-primary" id="nextStepBtn">
                Next Step<i class="bi bi-arrow-right ms-1"></i>
            </button>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var currentStep = 1;
    var totalSteps = 6;
    var stepNames = ['Campaign', 'Script', 'Voiceover', 'Media', 'Branding', 'Render'];
    var stepButtons = document.querySelectorAll('#studioStepper .co-step-pill');
    var stepPanels = document.querySelectorAll('.co-step-panel');
    var prevBtn = document.getElementById('prevStepBtn');
    var nextBtn = document.getElementById('nextStepBtn');
    var counterLabel = document.getElementById('stepCounterLabel');
    var mobileProgressLabel = document.getElementById('mobileStepProgressLabel');

    function goToStep(step) {
        currentStep = Math.max(1, Math.min(totalSteps, step));

        stepButtons.forEach(function (btn) {
            var s = parseInt(btn.getAttribute('data-step'), 10);
            btn.classList.toggle('active', s === currentStep);
            btn.classList.toggle('is-done', s < currentStep);
            btn.setAttribute('aria-selected', s === currentStep ? 'true' : 'false');
            if (s === currentStep) {
                btn.scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'center' });
            }
        });

        stepPanels.forEach(function (panel) {
            var s = parseInt(panel.getAttribute('data-step-panel'), 10);
            panel.classList.toggle('d-none', s !== currentStep);
        });

        prevBtn.disabled = currentStep === 1;
        nextBtn.disabled = currentStep === totalSteps;
        nextBtn.innerHTML = currentStep === totalSteps
            ? 'Final Step'
            : 'Next Step<i class="bi bi-arrow-right ms-1"></i>';
        counterLabel.textContent = 'Step ' + currentStep + ' of ' + totalSteps;
        if (mobileProgressLabel) {
            mobileProgressLabel.textContent = 'Step ' + currentStep + ' of ' + totalSteps + ' · ' + stepNames[currentStep - 1];
        }
    }

    stepButtons.forEach(function (btn) {
        btn.addEventListener('click', function () {
            goToStep(parseInt(btn.getAttribute('data-step'), 10));
        });
    });

    prevBtn.addEventListener('click', function () { goToStep(currentStep - 1); });
    nextBtn.addEventListener('click', function () { goToStep(currentStep + 1); });

    var campaignName = document.getElementById('campaignName');
    var previewTitle = document.getElementById('previewCampaignTitle');
    var videoDuration = document.getElementById('videoDuration');
    var previewDuration = document.getElementById('previewDurationBadge');
    var previewMetaDuration = document.getElementById('previewMetaDuration');
    var summaryDuration = document.getElementById('summaryDuration');
    var aspectRatio = document.getElementById('aspectRatio');
    var previewRatioBadge = document.getElementById('previewRatioBadge');
    var summaryAspect = document.getElementById('summaryAspect');
    var ctaText = document.getElementById('ctaText');
    var previewCtaBtn = document.getElementById('previewCtaBtn');

    campaignName.addEventListener('input', function () {
        previewTitle.textContent = campaignName.value.trim() || 'Untitled Campaign';
    });

    videoDuration.addEventListener('input', function () {
        var sec = Math.max(15, Math.min(90, parseInt(videoDuration.value || videoDuration.defaultValue, 10)));
        var mins = Math.floor(sec / 60);
        var rem = sec % 60;
        var formatted = (mins < 10 ? '0' : '') + mins + ':' + (rem < 10 ? '0' : '') + rem;
        previewDuration.textContent = formatted;
        previewMetaDuration.textContent = sec + 's';
        summaryDuration.textContent = sec + 's';
    });

    aspectRatio.addEventListener('change', function () {
        var size = aspectRatio.selectedOptions[0].dataset.size;
        previewRatioBadge.textContent = aspectRatio.value + ' · ' + size;
        document.getElementById('summaryResolution').textContent = size;
        summaryAspect.textContent = aspectRatio.value;
    });

    ctaText.addEventListener('input', function () {
        previewCtaBtn.textContent = ctaText.value.trim();
    });

    var voiceSpeed = document.getElementById('voiceSpeed');
    var voiceSpeedVal = document.getElementById('voiceSpeedVal');
    voiceSpeed.addEventListener('input', function () { voiceSpeedVal.textContent = voiceSpeed.value + 'x'; });

    var scriptProvider = document.getElementById('scriptProvider');
    var scriptModel = document.getElementById('scriptModel');
    var voiceProvider = document.getElementById('voiceProvider');
    var voiceGender = document.getElementById('voiceGenderFilter');
    var voiceLanguage = document.getElementById('voiceLangFilter');
    var voiceChoice = document.getElementById('voiceChoice');

    function updateChoices(select, matches) {
        if (!select) return;
        Array.from(select.options).slice(1).forEach(function (option) {
            option.disabled = !matches(option.dataset);
            option.hidden = option.disabled;
            if (option.disabled && option.selected) select.value = '';
        });
    }
    function updateModels() {
        updateChoices(scriptModel, function (option) {
            return scriptProvider.value === '' || option.provider === scriptProvider.value;
        });
    }
    function updateVoices() {
        updateChoices(voiceChoice, function (option) {
            return (voiceProvider.value === '' || option.provider === voiceProvider.value)
                && (voiceGender.value === 'all' || option.gender === voiceGender.value)
                && (voiceLanguage.value === 'all' || option.language === voiceLanguage.value);
        });
    }
    scriptProvider.addEventListener('change', updateModels);
    [voiceProvider, voiceGender, voiceLanguage].forEach(function (filter) {
        filter.addEventListener('change', updateVoices);
    });
    if (voiceChoice) {
        voiceChoice.addEventListener('change', function () {
            var option = voiceChoice.selectedOptions[0];
            if (option.dataset.speed) {
                voiceSpeed.value = option.dataset.speed;
                voiceSpeed.dispatchEvent(new Event('input'));
            }
        });
    }

    var voicePitch = document.getElementById('voicePitch');
    var voicePitchVal = document.getElementById('voicePitchVal');
    voicePitch.addEventListener('input', function () {
        voicePitchVal.textContent = voicePitch.value === '0' ? 'Default' : (voicePitch.value > 0 ? '+' + voicePitch.value : voicePitch.value);
    });

    var voiceVol = document.getElementById('voiceVol');
    var voiceVolVal = document.getElementById('voiceVolVal');
    voiceVol.addEventListener('input', function () { voiceVolVal.textContent = voiceVol.value + '%'; });

    var musicVol = document.getElementById('musicVol');
    var musicVolVal = document.getElementById('musicVolVal');
    musicVol.addEventListener('input', function () { musicVolVal.textContent = musicVol.value + '%'; });

    var approveBtn = document.getElementById('approveScriptBtn');
    var approvalBadge = document.getElementById('scriptApprovalBadge');
    var approved = false;
    approveBtn.addEventListener('click', function () {
        approved = !approved;
        approvalBadge.textContent = approved ? 'Approved' : 'Draft';
        approvalBadge.className = approved ? 'co-badge co-badge-success' : 'co-badge co-badge-neutral';
    });

    var addSceneBtn = document.getElementById('addStoryboardSceneBtn');
    var storyboardList = document.getElementById('storyboardList');
    addSceneBtn.addEventListener('click', function () {
        var count = storyboardList.children.length + 1;
        var item = document.createElement('div');
        item.className = 'p-3 border rounded-3 bg-light';
        item.innerHTML = '<div class="d-flex justify-content-between align-items-center mb-1">' +
            '<span class="co-badge co-badge-indigo">Scene ' + count + '</span>' +
            '<span class="small text-muted">Custom Scene</span></div>' +
            '<input type="text" class="form-control form-control-sm" placeholder="Visual direction &amp; on-screen text...">';
        storyboardList.appendChild(item);
    });
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
