<?php
require_once __DIR__ . '/../includes/script_generation.php';
require_once __DIR__ . '/../includes/voiceover.php';
require_once __DIR__ . '/../includes/scene_media.php';
$admin = require_admin();
$db = main_database();
$loadedDraft = null;
$draftId = filter_input(INPUT_GET, 'draft', FILTER_VALIDATE_INT);
$versionId = filter_input(INPUT_GET, 'version', FILTER_VALIDATE_INT);
if ($draftId) {
    $query = $db->prepare('SELECT v.id, v.content FROM script_versions v JOIN script_drafts d ON d.id=v.draft_id
        WHERE d.id=? AND d.admin_id=? AND (? IS NULL OR v.id=?) ORDER BY v.id DESC LIMIT 1');
    $versionId = $versionId ?: null;
    $query->execute([$draftId, $_SESSION['admin_id'], $versionId, $versionId]);
    $loaded = $query->fetch(PDO::FETCH_ASSOC);
    $loadedDraft = $loaded ? json_decode($loaded['content'], true) : null;
    $versionId = $loaded ? (int) $loaded['id'] : null;
    if (!$loadedDraft) {
        http_response_code(404);
        exit('Draft not found.');
    }
}
$generationToken = new_generation_token();
$defaults = app_settings($db);
$savedMediaPlan = $draftId ? media_plan($db, (int) $draftId) : null;
$stockChoices = stock_choices($db);
$brandQuery = $db->prepare('SELECT business_name, website_url, primary_color, secondary_color, cta, contact, subtitle_style, logo_url FROM brand_settings WHERE id = 1');
$brandQuery->execute();
$brand = $brandQuery->fetch(PDO::FETCH_ASSOC) ?: [
    'business_name' => '', 'website_url' => '', 'primary_color' => '#1E3A8A', 'secondary_color' => '#4F46E5',
    'cta' => '', 'contact' => '', 'subtitle_style' => 'modern_bold', 'logo_url' => '',
];
$duration = (int) $defaults['video_duration'];
$ratio = $defaults['aspect_ratio'];
$sizes = ['9:16' => '1080×1920', '1:1' => '1080×1080', '16:9' => '1920×1080'];
$sizes[$ratio] = $defaults['video_width'] . '×' . $defaults['video_height'];
$providerQuery = $db->prepare("SELECT id, name, service_type FROM api_providers WHERE active = 1
    AND (service_type <> 'script' OR chat_protocol = 'openai_chat') ORDER BY name");
$providerQuery->execute();
$providers = $providerQuery->fetchAll(PDO::FETCH_ASSOC);
$modelQuery = $db->prepare("SELECT m.id, m.name, m.provider_id FROM ai_models m JOIN api_providers p ON p.id = m.provider_id
    WHERE m.active = 1 AND p.active = 1 AND p.service_type = 'script' AND p.chat_protocol = 'openai_chat' ORDER BY m.name");
$modelQuery->execute();
$models = $modelQuery->fetchAll(PDO::FETCH_ASSOC);
$promptQuery = $db->prepare('SELECT id, name, campaign_type, instructions FROM prompt_templates WHERE active = 1 ORDER BY name, id');
$promptQuery->execute();
$templates = $promptQuery->fetchAll(PDO::FETCH_ASSOC);
$voices = voiceover_choices($db);
$voiceHistory = $draftId ? voiceover_history($db, (int) $admin['id'], (int) $draftId) : [];
$scriptQuery = $db->prepare('SELECT v.id,v.draft_id,d.title FROM script_versions v
    JOIN script_drafts d ON d.id=v.draft_id WHERE d.admin_id=? ORDER BY d.updated_at DESC,d.id DESC,v.id DESC');
$scriptQuery->execute([$admin['id']]);
$scriptChoices = $scriptQuery->fetchAll(PDO::FETCH_ASSOC);
$products = [];
$source = product_source($db);
if (!empty($source['active'])) {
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
                <div class="co-card-header flex-wrap gap-2">
                    <div>
                        <h3 class="h6 fw-bold mb-0">Live Frame Preview</h3>
                        <span class="text-muted" style="font-size:0.72rem;">Browser Preview (Not Final Render)</span>
                    </div>
                    <span class="co-badge co-badge-indigo" id="previewRatioBadge"><?= e($ratio . " · " . $sizes[$ratio]) ?></span>
                </div>
                <div class="co-card-body">
                    <div class="d-flex align-items-center gap-1 mb-2">
                        <button type="button" class="btn btn-outline-secondary btn-sm" id="previewPrevScene" aria-label="Previous scene" disabled><i class="bi bi-chevron-left"></i></button>
                        <select class="form-select form-select-sm" id="previewSceneSelect" data-select2="false" aria-label="Preview scene">
                            <option value="0">Scene 1 (No media yet)</option>
                        </select>
                        <button type="button" class="btn btn-outline-secondary btn-sm" id="previewNextScene" aria-label="Next scene" disabled><i class="bi bi-chevron-right"></i></button>
                    </div>
                    <div class="co-phone-preview<?= $ratio === '1:1' ? ' ratio-1-1' : ($ratio === '16:9' ? ' ratio-16-9' : '') ?>" id="phonePreviewFrame"
                        style="--co-brand-primary: <?= e($brand['primary_color'] ?: '#1E3A8A') ?>; --co-brand-secondary: <?= e($brand['secondary_color'] ?: '#4F46E5') ?>;">
                        <div class="co-preview-media-layer" id="previewMediaLayer"></div>
                        <div class="co-preview-scrim"></div>
                        <div class="d-flex align-items-center justify-content-between co-preview-overlay">
                            <span id="previewBrandBadge">
                                <?php if (!empty($brand['logo_url'])): ?>
                                    <img src="<?= e($brand['logo_url']) ?>" alt="<?= e($brand['business_name'] ?: 'Brand Logo') ?>" class="co-preview-logo" referrerpolicy="no-referrer">
                                <?php else: ?>
                                    <span class="badge text-white" style="font-size: 0.65rem; background-color: <?= e($brand['primary_color'] ?: '#1E3A8A') ?>;"><?= e($brand['business_name'] ?: 'No Brand Name') ?></span>
                                <?php endif; ?>
                            </span>
                            <span class="badge bg-dark bg-opacity-75 text-white" style="font-size: 0.65rem;" id="previewDurationBadge"><?= sprintf("%02d:%02d", intdiv($duration, 60), $duration % 60) ?></span>
                        </div>

                        <div class="text-center my-auto px-2 co-preview-overlay" id="previewEmptyState">
                            <div class="mb-1 opacity-75"><i class="bi bi-film fs-2"></i></div>
                            <div class="fw-bold small" id="previewCampaignTitle">Untitled Campaign</div>
                            <div class="text-white-50" style="font-size: 0.72rem;" id="previewSceneCaption">Select media in Step 4 to preview</div>
                        </div>

                        <div class="co-preview-overlay">
                            <div class="p-2 rounded text-center mb-2" style="font-size: 0.72rem; background: rgba(11,17,32,0.72);" id="previewSubtitleBox">
                                Subtitles appear here
                            </div>
                            <div class="btn btn-sm w-100 fw-bold text-white border-0" style="font-size: 0.74rem; background-color: <?= e($brand['primary_color'] ?: '#1E3A8A') ?>;" id="previewCtaBtn">
                                <?= e($brand['cta'] ?: 'Call to Action') ?>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex justify-content-between align-items-center mt-3 pt-2 border-top small text-muted">
                        <span>Target: <strong class="text-dark" id="previewMetaDuration"><?= $duration ?>s</strong></span>
                        <span>Recorded: <strong class="text-dark" id="previewRecordedCost">&#8377;0.00</strong></span>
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
                <div class="alert alert-light border small d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <?php if (!empty($brand['logo_url'])): ?>
                            <img src="<?= e($brand['logo_url']) ?>" alt="Brand Logo" style="max-height:24px; max-width:72px; object-fit:contain;" referrerpolicy="no-referrer">
                        <?php endif; ?>
                        <strong><?= e($brand['business_name'] ?: 'No Business Name Configured') ?></strong>
                        <span class="d-inline-block rounded-circle border" style="width:14px;height:14px;background:<?= e($brand['primary_color'] ?: '#1E3A8A') ?>;" title="Primary color"></span>
                        <span class="d-inline-block rounded-circle border" style="width:14px;height:14px;background:<?= e($brand['secondary_color'] ?: '#4F46E5') ?>;" title="Secondary color"></span>
                        <?php if (!empty($brand['contact'])): ?><span class="text-muted">&middot; <?= e($brand['contact']) ?></span><?php endif; ?>
                    </div>
                    <a href="<?= e(app_url('settings/brand.php')) ?>" class="btn btn-outline-secondary btn-sm">Edit Brand Settings</a>
                </div>
                <div class="row g-3">
                    <div class="col-12 col-md-8">
                        <label for="campaignName" class="form-label small fw-semibold">Campaign Name</label>
                        <input type="text" class="form-control" id="campaignName" maxlength="120" placeholder="e.g., Fresh Harvest Weekend Offer">
                    </div>
                    <div class="col-12 col-md-4">
                        <label for="campaignObjective" class="form-label small fw-semibold">Campaign Type</label>
                        <select class="form-select" id="campaignObjective">
                            <?php foreach (campaign_types() as $key => $label): ?>
                                <option value="<?= e($key) ?>"<?= selected_option('product_promotion', $key) ?>><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12 col-md-6">
                        <label for="targetAudience" class="form-label small fw-semibold">Target Audience</label>
                        <input type="text" class="form-control" id="targetAudience" maxlength="200" placeholder="e.g., Urban families, daily shoppers">
                    </div>
                    <div class="col-6 col-md-3">
                        <label for="campaignLanguage" class="form-label small fw-semibold">Language</label>
                        <select class="form-select" id="campaignLanguage">
                            <?php foreach (campaign_languages() as $key => $label): ?>
                                <option value="<?= e($key) ?>"><?= e($label) ?></option>
                            <?php endforeach; ?>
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
                    <div class="col-12 col-md-8">
                        <label for="campaignGoal" class="form-label small fw-semibold">Campaign Objective</label>
                        <input type="text" class="form-control" id="campaignGoal" maxlength="300" required
                            placeholder="e.g., Encourage new shoppers to place their first order">
                    </div>
                    <div class="col-12 col-md-4">
                        <label for="campaignTone" class="form-label small fw-semibold">Tone (Optional)</label>
                        <input type="text" class="form-control" id="campaignTone" maxlength="100" placeholder="e.g., Warm and conversational">
                    </div>
                    <div class="col-12">
                        <label for="productSelection" class="form-label small fw-semibold">Featured Products (Optional)</label>
                        <?php if ($products): ?>
                            <select class="form-select" id="productSelection" multiple size="3" aria-describedby="productSelectionHelp">
                                <?php foreach ($products as $product): ?>
                                    <option value="<?= e((string) $product['id']) ?>"
                                        data-image="<?= e((string) ($product['image'] ?? '')) ?>"
                                        data-media="<?= e(json_encode($product['media'] ?? [], JSON_INVALID_UTF8_SUBSTITUTE)) ?>"><?= e((string) $product['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div id="productSelectionHelp" class="form-text">Choose up to five. On desktop, hold Ctrl or Command to select more than one.</div>
                        <?php else: ?>
                            <p class="small mb-0"><a href="<?= e(app_url('libraries/products.php')) ?>">Browse the Product Library</a> or continue without products.</p>
                        <?php endif; ?>
                    </div>
                    <div class="col-12 col-md-6">
                        <label for="keyMessage" class="form-label small fw-semibold">Key Message (Optional)</label>
                        <input type="text" class="form-control" id="keyMessage" maxlength="400" placeholder="What should viewers remember?">
                    </div>
                    <div class="col-12 col-md-6">
                        <label for="campaignBenefits" class="form-label small fw-semibold">Benefits (Optional)</label>
                        <input type="text" class="form-control" id="campaignBenefits" maxlength="500" placeholder="e.g., Convenient delivery and clear pricing">
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label small fw-semibold" for="campaignCta">Call to Action (CTA)</label>
                        <input type="text" class="form-control" id="campaignCta" maxlength="100" placeholder="e.g., Shop Now" value="<?= e($brand['cta']) ?>">
                    </div>
                    <div class="col-12">
                        <label for="campaignNotes" class="form-label small fw-semibold">Additional Instructions (Optional)</label>
                        <textarea class="form-control" id="campaignNotes" rows="3" maxlength="2000" placeholder="Mention a seasonal offer, preferred opening hook, or other instructions."></textarea>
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
                <form id="scriptGenerationForm" action="<?= e(app_url('videos/generate_script.php')) ?>" method="post" hidden>
                    <?php csrf_field(); ?>
                    <input type="hidden" name="generation_token" value="<?= e($generationToken) ?>">
                </form>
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
                        <button type="button" class="btn btn-primary co-btn-primary w-100" id="generateScriptBtn">
                            <i class="bi bi-magic me-1"></i>Generate
                        </button>
                    </div>
                </div>

                <p class="form-text mb-3">Generation sends your campaign brief to the selected provider and may incur charges.
                    <a href="<?= e(app_url('settings/api_configuration.php')) ?>">Provider settings</a>
                </p>
                <div id="generationStatus" class="alert small" role="status" aria-live="polite" hidden></div>

                <div class="mb-3">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-1">
                        <label class="form-label small fw-semibold mb-0" for="promptTemplate">Prompt Template (Optional)</label>
                        <a class="small" href="<?= e(app_url('settings/prompt_templates.php')) ?>">Manage Templates</a>
                    </div>
                    <select class="form-select" id="promptTemplate">
                        <option value="">Choose a template for this campaign</option>
                        <?php foreach ($templates as $template): ?>
                            <option value="<?= (int) $template['id'] ?>" data-campaign="<?= e($template['campaign_type']) ?>"
                                data-instructions="<?= e($template['instructions']) ?>"><?= e($template['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <textarea id="promptInstructions" class="form-control mt-2" rows="3" aria-label="Template instructions" readonly hidden></textarea>
                </div>

                <div class="mb-3">
                    <div class="d-flex align-items-center justify-content-between mb-1">
                        <label for="scriptEditor" class="form-label small fw-semibold mb-0">Voiceover Script</label>
                        <span class="small text-muted">Est. Read Time: <strong id="estScriptDuration">0s</strong></span>
                    </div>
                    <textarea class="form-control" id="scriptEditor" rows="4" maxlength="8000" placeholder="Write your marketing script here..."></textarea>
                </div>

                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-outline-secondary btn-sm" id="regenerateScriptBtn">
                            <i class="bi bi-arrow-clockwise me-1"></i>Regenerate
                        </button>
                        <button type="button" class="btn btn-outline-success btn-sm" id="approveScriptBtn" aria-pressed="false">
                            <i class="bi bi-check2-circle me-1"></i>Approve Script
                        </button>
                    </div>
                    <button type="button" class="btn btn-outline-primary btn-sm" id="addStoryboardSceneBtn">
                        <i class="bi bi-plus-lg me-1"></i>Add Scene
                    </button>
                </div>

                <div class="d-flex flex-wrap gap-2 mb-3">
                    <button type="button" id="saveScriptDraft" class="btn btn-primary co-btn-primary">Save Draft</button>
                    <a href="<?= e(app_url('libraries/scripts.php')) ?>" class="btn btn-outline-secondary">Script History</a>
                </div>
                <h3 class="small fw-bold text-uppercase text-muted mb-2">Scene Storyboard</h3>
                <template id="storyboardSceneTemplate">
                    <div class="p-3 border rounded-3 bg-light">
                        <div class="d-flex flex-wrap align-items-center justify-content-between mb-2 gap-2">
                            <h4 class="small fw-semibold mb-0" data-scene-title></h4>
                            <button type="button" class="btn btn-outline-secondary" data-regenerate-scene>Regenerate Scene</button>
                        </div>
                        <div class="row g-2">
                            <label class="col-12 col-sm-4 small">Seconds
                                <input type="number" min="1" max="90" class="form-control" data-scene-field="duration_seconds">
                            </label>
                            <label class="col-12 col-sm-8 small">On-Screen Text
                                <input type="text" maxlength="400" class="form-control" data-scene-field="on_screen_text">
                            </label>
                            <label class="col-12 small">Visual Direction
                                <textarea rows="2" maxlength="1200" class="form-control" data-scene-field="visual"></textarea>
                            </label>
                            <label class="col-12 small">Media Keywords
                                <input maxlength="255" class="form-control" data-scene-field="keywords">
                            </label>
                            <label class="col-12 small">Scene Narration
                                <textarea rows="2" maxlength="1600" class="form-control" data-scene-field="narration"></textarea>
                            </label>
                        </div>
                    </div>
                </template>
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

        <?php include __DIR__ . '/../includes/voiceover_panel.php'; ?>

        <?php include __DIR__ . '/../includes/media_panel.php'; ?>

        <!-- STEP 5: Branding & Audio -->
        <section class="co-card co-step-panel d-none" data-step-panel="5">
            <div class="co-card-header">
                <div>
                    <h2 class="h6 fw-bold mb-0">Step 5 — Branding &amp; Audio</h2>
                    <small class="text-muted">Apply business logo, brand colors, subtitles, music, and transitions</small>
                </div>
            </div>
            <div class="co-card-body">
                <div class="alert alert-light border small d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <?php if (!empty($brand['logo_url'])): ?>
                            <img src="<?= e($brand['logo_url']) ?>" alt="Brand Logo" style="max-height:24px; max-width:72px; object-fit:contain;" referrerpolicy="no-referrer">
                        <?php endif; ?>
                        <strong><?= e($brand['business_name'] ?: 'No Business Name Configured') ?></strong>
                        <span class="d-inline-block rounded-circle border" style="width:14px;height:14px;background:<?= e($brand['primary_color'] ?: '#1E3A8A') ?>;" title="Primary color"></span>
                        <span class="d-inline-block rounded-circle border" style="width:14px;height:14px;background:<?= e($brand['secondary_color'] ?: '#4F46E5') ?>;" title="Secondary color"></span>
                        <?php if (!empty($brand['contact'])): ?><span class="text-muted">&middot; <?= e($brand['contact']) ?></span><?php endif; ?>
                    </div>
                    <a href="<?= e(app_url('settings/brand.php')) ?>" class="btn btn-outline-secondary btn-sm">Edit Brand Settings</a>
                </div>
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
                        <input type="text" class="form-control" id="ctaText" maxlength="100" placeholder="e.g., Shop Now" value="<?= e($brand['cta']) ?>">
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

        <!-- STEP 6: Final Review & Render -->
        <section class="co-card co-step-panel d-none" data-step-panel="6">
            <div class="co-card-header flex-wrap gap-2">
                <div>
                    <h2 class="h6 fw-bold mb-0">Step 6 — Final Review</h2>
                    <small class="text-muted">Verify campaign details, voiceover, approved scenes, branding, and costs before rendering</small>
                </div>
                <span class="co-badge co-badge-warning" id="step6ReadinessBadge">Incomplete</span>
            </div>
            <div class="co-card-body">
                <div class="row g-2 mb-3 small">
                    <div class="col-12 col-md-6">
                        <div class="p-3 rounded-3 bg-light border h-100">
                            <div class="text-muted" style="font-size:0.72rem;">Campaign</div>
                            <div class="fw-bold text-break" id="summaryCampaignName">Untitled Campaign</div>
                            <div class="text-muted mt-1" id="summaryFormatMeta"><?= e($sizes[$ratio] . ' · ' . $ratio . ' · ' . $duration . 's target') ?></div>
                        </div>
                    </div>
                    <div class="col-12 col-md-6">
                        <div class="p-3 rounded-3 bg-light border h-100">
                            <div class="text-muted" style="font-size:0.72rem;">Selected Voiceover</div>
                            <div class="fw-bold text-break" id="summaryVoiceover">No voiceover selected</div>
                        </div>
                    </div>
                    <div class="col-12 col-md-6">
                        <div class="p-3 rounded-3 bg-light border h-100">
                            <div class="text-muted" style="font-size:0.72rem;">Scenes &amp; Media Approval</div>
                            <div class="fw-bold" id="summaryScenes">0 scenes</div>
                        </div>
                    </div>
                    <div class="col-12 col-md-6">
                        <div class="p-3 rounded-3 bg-light border h-100">
                            <div class="text-muted" style="font-size:0.72rem;">Branding</div>
                            <div class="fw-bold text-break" id="summaryBranding"><?= e(($brand['business_name'] ?: 'No business name') . ' · ' . (subtitle_styles()[$brand['subtitle_style']] ?? 'Modern Bold')) ?></div>
                        </div>
                    </div>
                    <div class="col-6 col-md-6">
                        <div class="p-3 rounded-3 bg-light border h-100">
                            <div class="text-muted" style="font-size:0.72rem;">Recorded API Cost</div>
                            <div class="fw-bold" id="summaryRecordedCost">&#8377;0.00</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-6">
                        <div class="p-3 rounded-3 bg-light border h-100">
                            <div class="text-muted" style="font-size:0.72rem;">Estimated Unbilled Cost</div>
                            <div class="fw-bold" id="summaryEstimatedCost">&#8377;0.00</div>
                        </div>
                    </div>
                </div>

                <div id="reviewChecklist" class="alert alert-warning small mb-3" role="status"></div>

                <div class="alert alert-info small d-flex align-items-start gap-2 mb-3" role="status">
                    <i class="bi bi-info-circle-fill flex-shrink-0 mt-1" aria-hidden="true"></i>
                    <div>
                        <strong>Rendering Engine (Phase 4.1):</strong> FFmpeg rendering and scheduled queue processing are not yet installed.
                        Configured schedule: <strong><?= e(render_schedules()[$defaults['render_schedule']]) ?></strong>
                        <?php if ($defaults['render_schedule'] === 'nighttime'): ?>
                            (<?= e($defaults['render_start'] . '–' . $defaults['render_end'] . ' ' . $defaults['timezone']) ?>)
                        <?php endif; ?>
                        &middot; Max <?= (int) $defaults['simultaneous_renders'] ?> simultaneous job(s).
                    </div>
                </div>

                <div id="renderActionNotice" hidden></div>

                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-outline-secondary" id="renderNowBtn">
                        <i class="bi bi-play-circle me-1"></i>Render Now (Phase 4.1)
                    </button>
                    <button type="button" class="btn btn-outline-secondary" id="scheduleRenderBtn">
                        <i class="bi bi-calendar-event me-1"></i>Schedule Render (Phase 4.1)
                    </button>
                    <button type="button" class="btn btn-outline-secondary" disabled title="Available after FFmpeg rendering completes">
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

<script defer src="<?= e(asset_url('js/voiceover.js')) ?>"></script>
<script defer src="<?= e(asset_url('js/scene-media.js')) ?>"></script>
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
    var aspectRatio = document.getElementById('aspectRatio');
    var previewRatioBadge = document.getElementById('previewRatioBadge');
    var ctaText = document.getElementById('ctaText');
    var campaignCta = document.getElementById('campaignCta');
    var previewCtaBtn = document.getElementById('previewCtaBtn');
    var subtitleStyleSelect = document.getElementById('subtitleStyle');
    var previewSubtitleBox = document.getElementById('previewSubtitleBox');
    var phonePreviewFrame = document.getElementById('phonePreviewFrame');
    var previewMediaLayer = document.getElementById('previewMediaLayer');
    var previewEmptyState = document.getElementById('previewEmptyState');
    var previewSceneSelect = document.getElementById('previewSceneSelect');
    var previewPrevScene = document.getElementById('previewPrevScene');
    var previewNextScene = document.getElementById('previewNextScene');
    var previewSceneCaption = document.getElementById('previewSceneCaption');
    var mediaFileEndpoint = <?= json_encode(app_url('libraries/media_file.php'), JSON_HEX_TAG) ?>;
    var brandNameSaved = <?= json_encode($brand['business_name'] ?: '', JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE) ?>;

    var wizardState = {
        scenes: [],
        previewIndex: 0,
        selectedVoice: null,
        recordedVoiceCost: 0,
        estimatedCost: 0
    };

    function formatInr(amount) {
        return '₹' + Number(amount || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 4 });
    }

    function applySubtitleStyle() {
        var style = subtitleStyleSelect ? subtitleStyleSelect.value : 'modern_bold';
        previewSubtitleBox.hidden = style === 'none';
        if (style === 'pill_highlight') {
            previewSubtitleBox.style.background = 'rgba(79, 70, 229, 0.92)';
            previewSubtitleBox.style.borderRadius = '999px';
            previewSubtitleBox.style.fontWeight = '700';
        } else if (style === 'minimal') {
            previewSubtitleBox.style.background = 'rgba(11, 17, 32, 0.45)';
            previewSubtitleBox.style.borderRadius = '6px';
            previewSubtitleBox.style.fontWeight = '400';
        } else {
            previewSubtitleBox.style.background = 'rgba(11, 17, 32, 0.78)';
            previewSubtitleBox.style.borderRadius = '8px';
            previewSubtitleBox.style.fontWeight = '700';
        }
    }

    function renderFramePreview() {
        var scenes = wizardState.scenes;
        var idx = Math.max(0, Math.min(scenes.length - 1, wizardState.previewIndex));
        wizardState.previewIndex = idx;

        if (previewSceneSelect) {
            previewSceneSelect.replaceChildren();
            if (!scenes.length) {
                previewSceneSelect.add(new Option('No scenes in Step 4 yet', '0'));
            } else {
                scenes.forEach(function (s, i) {
                    var label = 'Scene ' + (i + 1) + ' (' + (Number(s.duration) || 0) + 's)' + (s.media_id ? '' : ' — No media');
                    previewSceneSelect.add(new Option(label, String(i)));
                });
                previewSceneSelect.value = String(idx);
            }
            previewPrevScene.disabled = scenes.length <= 1 || idx <= 0;
            previewNextScene.disabled = scenes.length <= 1 || idx >= scenes.length - 1;
        }

        var scene = scenes[idx] || null;
        previewMediaLayer.replaceChildren();
        if (scene && scene.media_id) {
            previewEmptyState.hidden = true;
            var url = mediaFileEndpoint + '?id=' + encodeURIComponent(scene.media_id);
            var fitMode = scene.fit === 'crop' ? 'cover' : 'contain';
            var mediaEl = scene.kind === 'video' ? document.createElement('video') : document.createElement('img');
            mediaEl.src = url;
            mediaEl.style.width = '100%';
            mediaEl.style.height = '100%';
            mediaEl.style.objectFit = fitMode;
            if (scene.kind === 'video') {
                mediaEl.muted = true;
                mediaEl.playsInline = true;
                mediaEl.preload = 'metadata';
            } else {
                mediaEl.alt = scene.title || 'Scene preview';
            }
            previewMediaLayer.appendChild(mediaEl);
        } else {
            previewEmptyState.hidden = false;
            if (previewSceneCaption) {
                previewSceneCaption.textContent = scene ? 'Scene ' + (idx + 1) + ' has no media selected yet' : 'Select media in Step 4 to preview';
            }
        }

        var subText = scene ? (scene.subtitle || scene.narration || '').trim() : '';
        previewSubtitleBox.textContent = subText || 'Subtitles appear here';
        applySubtitleStyle();
    }

    function syncFinalReview() {
        var name = campaignName.value.trim() || 'Untitled Campaign';
        var sec = Math.max(15, Math.min(90, parseInt(videoDuration.value || videoDuration.defaultValue, 10)));
        var selectedOpt = aspectRatio.selectedOptions[0];
        var size = selectedOpt && selectedOpt.dataset.size ? selectedOpt.dataset.size : '';
        var scenes = wizardState.scenes;
        var approvedCount = scenes.filter(function (s) { return s.media_id && Number(s.approved); }).length;
        var missingMedia = scenes.filter(function (s) { return !s.media_id; }).length;
        var unapprovedCount = scenes.filter(function (s) { return s.media_id && !Number(s.approved); }).length;

        var elName = document.getElementById('summaryCampaignName');
        var elFmt = document.getElementById('summaryFormatMeta');
        var elVoice = document.getElementById('summaryVoiceover');
        var elScenes = document.getElementById('summaryScenes');
        var elBrand = document.getElementById('summaryBranding');
        var elRecCost = document.getElementById('summaryRecordedCost');
        var elEstCost = document.getElementById('summaryEstimatedCost');
        var elPreviewCost = document.getElementById('previewRecordedCost');
        var elBadge = document.getElementById('step6ReadinessBadge');
        var elChecklist = document.getElementById('reviewChecklist');

        if (elName) elName.textContent = name;
        if (elFmt) elFmt.textContent = (size ? size + ' · ' : '') + aspectRatio.value + ' · ' + sec + 's target';
        if (elVoice) {
            elVoice.textContent = wizardState.selectedVoice
                ? wizardState.selectedVoice.voice_name + ' · ' + Number(wizardState.selectedVoice.duration_seconds).toFixed(2) + 's'
                : 'No voiceover selected';
        }
        if (elScenes) {
            elScenes.textContent = scenes.length
                ? scenes.length + ' scene(s) · ' + approvedCount + ' approved' + (missingMedia ? ' · ' + missingMedia + ' missing media' : '')
                : 'No scenes configured';
        }
        if (elBrand && subtitleStyleSelect) {
            elBrand.textContent = (brandNameSaved || 'No business name') + ' · ' + (subtitleStyleSelect.selectedOptions[0]?.textContent || '');
        }
        if (elRecCost) elRecCost.textContent = formatInr(wizardState.recordedVoiceCost);
        if (elEstCost) elEstCost.textContent = formatInr(wizardState.estimatedCost);
        if (elPreviewCost) elPreviewCost.textContent = formatInr(wizardState.recordedVoiceCost);

        var issues = [];
        if (!campaignName.value.trim()) issues.push('Enter a Campaign Name in Step 1.');
        if (!wizardState.selectedVoice) issues.push('Generate or select a voiceover in Step 3.');
        if (!scenes.length) issues.push('Add at least one scene in Step 4.');
        if (missingMedia > 0) issues.push(missingMedia + ' scene(s) in Step 4 still have missing media.');
        if (unapprovedCount > 0) issues.push(unapprovedCount + ' scene(s) in Step 4 are not approved yet.');

        if (elBadge && elChecklist) {
            if (issues.length) {
                elBadge.className = 'co-badge co-badge-warning';
                elBadge.textContent = 'Incomplete';
                elChecklist.className = 'alert alert-warning small mb-3';
                elChecklist.replaceChildren();
                var h = document.createElement('div');
                h.className = 'fw-semibold mb-1';
                h.innerHTML = '<i class="bi bi-exclamation-triangle-fill me-1" aria-hidden="true"></i>Items Needed Before Rendering';
                var ul = document.createElement('ul');
                ul.className = 'mb-0 ps-3';
                issues.forEach(function (msg) {
                    var li = document.createElement('li');
                    li.textContent = msg;
                    ul.appendChild(li);
                });
                elChecklist.append(h, ul);
            } else {
                elBadge.className = 'co-badge co-badge-indigo';
                elBadge.textContent = 'Specs Ready · Renderer Pending (Phase 4.1)';
                elChecklist.className = 'alert alert-success small d-flex align-items-start gap-2 mb-3';
                elChecklist.innerHTML = '<i class="bi bi-check-circle-fill flex-shrink-0 mt-1" aria-hidden="true"></i><div><strong>All campaign specifications are complete.</strong> Ready for FFmpeg rendering once Phase 4.1 is installed.</div>';
            }
        }
    }

    campaignName.addEventListener('input', function () {
        previewTitle.textContent = campaignName.value.trim() || 'Untitled Campaign';
        syncFinalReview();
    });

    videoDuration.addEventListener('input', function () {
        var sec = Math.max(15, Math.min(90, parseInt(videoDuration.value || videoDuration.defaultValue, 10)));
        var mins = Math.floor(sec / 60);
        var rem = sec % 60;
        var formatted = (mins < 10 ? '0' : '') + mins + ':' + (rem < 10 ? '0' : '') + rem;
        previewDuration.textContent = formatted;
        previewMetaDuration.textContent = sec + 's';
        syncFinalReview();
    });

    aspectRatio.addEventListener('change', function () {
        var selected = aspectRatio.selectedOptions[0];
        var size = selected && selected.dataset.size ? selected.dataset.size : '';
        previewRatioBadge.textContent = size ? (aspectRatio.value + ' · ' + size) : aspectRatio.value;
        phonePreviewFrame.classList.remove('ratio-1-1', 'ratio-16-9');
        if (aspectRatio.value === '1:1') phonePreviewFrame.classList.add('ratio-1-1');
        if (aspectRatio.value === '16:9') phonePreviewFrame.classList.add('ratio-16-9');
        syncFinalReview();
    });

    ctaText.addEventListener('input', function () {
        campaignCta.value = ctaText.value;
        previewCtaBtn.textContent = ctaText.value.trim() || 'Call to Action';
        syncFinalReview();
    });
    campaignCta.addEventListener('input', function () {
        ctaText.value = campaignCta.value;
        previewCtaBtn.textContent = campaignCta.value.trim() || 'Call to Action';
        syncFinalReview();
    });
    if (subtitleStyleSelect) {
        subtitleStyleSelect.addEventListener('change', function () {
            applySubtitleStyle();
            syncFinalReview();
        });
    }
    if (previewSceneSelect) {
        previewSceneSelect.addEventListener('change', function () {
            wizardState.previewIndex = Number(previewSceneSelect.value || 0);
            renderFramePreview();
        });
    }
    if (previewPrevScene) {
        previewPrevScene.addEventListener('click', function () {
            wizardState.previewIndex = Math.max(0, wizardState.previewIndex - 1);
            renderFramePreview();
        });
    }
    if (previewNextScene) {
        previewNextScene.addEventListener('click', function () {
            wizardState.previewIndex = Math.min(wizardState.scenes.length - 1, wizardState.previewIndex + 1);
            renderFramePreview();
        });
    }
    document.addEventListener('studio:media-updated', function (event) {
        wizardState.scenes = event.detail?.scenes || [];
        renderFramePreview();
        syncFinalReview();
    });
    document.addEventListener('studio:voiceover-summary', function (event) {
        wizardState.selectedVoice = event.detail?.selected || null;
        wizardState.recordedVoiceCost = Number(event.detail?.recordedCost || 0);
        syncFinalReview();
    });
    document.addEventListener('studio:voiceover-selected', function (event) {
        wizardState.selectedVoice = event.detail || null;
        syncFinalReview();
    });
    ['renderNowBtn', 'scheduleRenderBtn'].forEach(function (btnId) {
        var btn = document.getElementById(btnId);
        if (btn) {
            btn.addEventListener('click', function () {
                var box = document.getElementById('renderActionNotice');
                var msg = 'FFmpeg video rendering and scheduled queue processing will be implemented in Phase 4.1. Your campaign draft, selected voiceover, and approved scene media are saved.';
                if (window.CreativeOps && window.CreativeOps.renderAlert) {
                    window.CreativeOps.renderAlert(box, 'info', msg, 'Phase 4.1 Feature');
                }
            });
        }
    });
    applySubtitleStyle();
    syncFinalReview();

    var scriptProvider = document.getElementById('scriptProvider');
    var scriptModel = document.getElementById('scriptModel');
    var campaign = document.getElementById('campaignObjective');
    var promptTemplate = document.getElementById('promptTemplate');
    var promptInstructions = document.getElementById('promptInstructions');
    function updateChoices(select, matches) {
        if (!select) return;
        Array.from(select.options).slice(1).forEach(function (option) {
            option.disabled = !matches(option.dataset);
            option.hidden = option.disabled;
            if (option.disabled && option.selected) select.value = '';
        });
        if (window.jQuery && window.jQuery(select).data('select2')) {
            window.jQuery(select).trigger('change.select2');
        }
    }
    function updateModels() {
        updateChoices(scriptModel, function (option) {
            return scriptProvider.value === '' || option.provider === scriptProvider.value;
        });
    }
    function showPromptInstructions() {
        var selected = promptTemplate.selectedOptions[0];
        promptInstructions.value = selected && selected.dataset.instructions ? selected.dataset.instructions : '';
        promptInstructions.hidden = promptTemplate.value === '';
    }
    function updateTemplates() {
        updateChoices(promptTemplate, function (option) {
            return campaign.value === option.campaign;
        });
        showPromptInstructions();
    }
    scriptProvider.addEventListener('change', updateModels);
    campaign.addEventListener('change', updateTemplates);
    promptTemplate.addEventListener('change', showPromptInstructions);
    updateModels();
    updateTemplates();

    var voiceVol = document.getElementById('voiceVol');
    var voiceVolVal = document.getElementById('voiceVolVal');
    voiceVol.addEventListener('input', function () { voiceVolVal.textContent = voiceVol.value + '%'; });

    var musicVol = document.getElementById('musicVol');
    var musicVolVal = document.getElementById('musicVolVal');
    musicVol.addEventListener('input', function () { musicVolVal.textContent = musicVol.value + '%'; });

    var approveBtn = document.getElementById('approveScriptBtn');
    var approvalBadge = document.getElementById('scriptApprovalBadge');
    var scriptEditor = document.getElementById('scriptEditor');
    var storyboardList = document.getElementById('storyboardList');
    var sceneTemplate = document.getElementById('storyboardSceneTemplate');
    var addSceneBtn = document.getElementById('addStoryboardSceneBtn');
    var estimatedDuration = document.getElementById('estScriptDuration');
    var generateButton = document.getElementById('generateScriptBtn');
    var regenerateButton = document.getElementById('regenerateScriptBtn');
    var generationForm = document.getElementById('scriptGenerationForm');
    var generationStatus = document.getElementById('generationStatus');
    var generationToken = generationForm.elements.generation_token;
    var objective = document.getElementById('campaignGoal');
    var generating = false;

    function setApproved(approved) {
        approveBtn.setAttribute('aria-pressed', approved ? 'true' : 'false');
        approvalBadge.textContent = approved ? 'Approved' : 'Draft';
        approvalBadge.className = approved ? 'co-badge co-badge-success' : 'co-badge co-badge-neutral';
    }

    function updateScriptEstimate() {
        var script = scriptEditor.value.trim();
        var words = script ? script.split(/\s+/).length : 0;
        estimatedDuration.textContent = Math.ceil(words * 60 / 145) + 's';
        setApproved(false);
    }

    approveBtn.addEventListener('click', function () {
        saveDraft(approveBtn.getAttribute('aria-pressed') !== 'true');
    });
    scriptEditor.addEventListener('input', updateScriptEstimate);
    storyboardList.addEventListener('input', function () { setApproved(false); });

    function addStoryboardScene(scene) {
        var card = sceneTemplate.content.cloneNode(true);
        card.querySelector('[data-scene-title]').textContent = 'Scene ' + (storyboardList.children.length + 1);
        card.querySelectorAll('[data-scene-field]').forEach(function (field) {
            field.value = scene[field.dataset.sceneField] || '';
        });
        storyboardList.appendChild(card);
    }

    addSceneBtn.addEventListener('click', function () {
        addStoryboardScene({});
        setApproved(false);
    });

    function showGenerationStatus(message, style) {
        if (window.CreativeOps && window.CreativeOps.renderAlert) {
            window.CreativeOps.renderAlert(generationStatus, style, message);
            return;
        }
        generationStatus.className = 'alert alert-' + style + ' small';
        generationStatus.textContent = message;
        generationStatus.hidden = false;
    }

    var fields = {
            campaign_name: 'campaignName', campaign_type: 'campaignObjective', campaign_objective: 'campaignGoal',
            target_audience: 'targetAudience', language: 'campaignLanguage', tone: 'campaignTone',
            duration: 'videoDuration', key_message: 'keyMessage', benefits: 'campaignBenefits',
            call_to_action: 'campaignCta', additional_instructions: 'campaignNotes',
            provider_id: 'scriptProvider', model_id: 'scriptModel', template_id: 'promptTemplate'
        };
    var draftId = <?= (int) $draftId ?>;
    var scriptVersion = <?= (int) $versionId ?>;
    var savedDraft = <?= json_encode($loadedDraft, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
    var saveDraftButton = document.getElementById('saveScriptDraft');

    function sceneValues(card) {
        var scene = {};
        card.querySelectorAll('[data-scene-field]').forEach(function (input) {
            scene[input.dataset.sceneField] = input.value;
        });
        if (!Object.keys(scene).length) scene.visual = card.querySelector('input').value;
        return scene;
    }

    function draftContent() {
        var values = {};
        Object.keys(fields).forEach(function (key) { values[key] = document.getElementById(fields[key]).value; });
        var products = document.getElementById('productSelection');
        return {
            fields: values, script: scriptEditor.value,
            scenes: Array.from(storyboardList.children).map(sceneValues),
            products: products ? Array.from(products.selectedOptions).map(function (option) { return option.value; }) : []
        };
    }

    function rememberDraft(id, version) {
        draftId = id;
        if (version) scriptVersion = Number(version);
        var url = new URL(window.location.href);
        url.searchParams.set('draft', id);
        url.searchParams.delete('version');
        if (currentStep === 4) url.searchParams.set('step', '4');
        history.replaceState(null, '', url);
    }

    async function saveDraft(approved, manualText) {
        saveDraftButton.disabled = true;
        approveBtn.disabled = true;
        try {
            var content = draftContent();
            if (manualText !== undefined) content.script = manualText;
            var form = new FormData(generationForm);
            form.set('title', campaignName.value);
            form.set('draft_id', draftId || '');
            form.set('approved', approved ? '1' : '0');
            form.set('content', JSON.stringify(content));
            var response = await fetch(<?= json_encode(app_url('videos/save_script.php')) ?>, {method:'POST', body:form});
            var result = await response.json();
            if (!response.ok || !result.id) throw new Error(result.error || 'Could not save the draft.');
            rememberDraft(result.id, result.version_id);
            savedDraft = content;
            if (manualText !== undefined) {
                scriptEditor.value = manualText;
                updateScriptEstimate();
            }
            setApproved(approved);
            showGenerationStatus(approved ? 'Approved version saved.' : 'Draft saved to Script History.', 'success');
            document.dispatchEvent(new CustomEvent('studio:script-saved', {detail: result}));
            return result;
        } catch (error) {
            showGenerationStatus('Could not save this draft. Check your session and script.', 'danger');
            return null;
        } finally {
            saveDraftButton.disabled = false;
            approveBtn.disabled = false;
        }
    }

    if (savedDraft) {
        Object.keys(fields).forEach(function (key) {
            if (typeof savedDraft.fields[key] === 'string') document.getElementById(fields[key]).value = savedDraft.fields[key];
        });
        updateModels();
        updateTemplates();
        var savedProducts = document.getElementById('productSelection');
        if (savedProducts && Array.isArray(savedDraft.products)) {
            Array.from(savedProducts.options).forEach(function (option) { option.selected = savedDraft.products.includes(option.value); });
        }
        scriptEditor.value = savedDraft.script;
        storyboardList.textContent = '';
        savedDraft.scenes.forEach(addStoryboardScene);
        [campaignName, campaignCta, videoDuration].forEach(function (field) { field.dispatchEvent(new Event('input')); });
        updateScriptEstimate();
        setApproved(Boolean(savedDraft.approved));
        goToStep(2);
    }
    var requestedStep = Number(new URLSearchParams(window.location.search).get('step'));
    if (requestedStep === 3 || requestedStep === 4) goToStep(requestedStep);
    initStudioVoiceover({
        choices: <?= json_encode($voices, JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE) ?>,
        history: <?= json_encode($voiceHistory, JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE) ?>,
        languages: <?= json_encode(sarvam_languages(), JSON_HEX_TAG) ?>,
        defaultVoice: <?= (int) ($defaults['default_tts_voice'] ?? 0) ?>,
        version: <?= (int) $versionId ?>,
        getDraftId: function () { return draftId; },
        rememberDraft: rememberDraft,
        saveDraft: saveDraft,
        draftContent: draftContent,
        scriptEditor: scriptEditor,
        duration: videoDuration,
        campaignName: campaignName,
        csrf: new FormData(generationForm).get('csrf_token')
    });

    initSceneMedia({
        plan: <?= json_encode($savedMediaPlan, JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE) ?>,
        providers: <?= json_encode($stockChoices, JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE) ?>,
        voice: <?= json_encode(array_values(array_filter($voiceHistory, static fn ($clip) => (bool) $clip['selected']))[0] ?? null, JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE) ?>,
        preference: <?= json_encode($defaults['media_source'], JSON_HEX_TAG) ?>,
        repeat: <?= json_encode($defaults['media_repeat'], JSON_HEX_TAG) ?>,
        getDraftId: function () { return draftId; },
        getVersion: function () { return scriptVersion; },
        rememberDraft: rememberDraft,
        getContent: draftContent,
        getSavedContent: function () { return savedDraft; },
        duration: videoDuration,
        aspect: document.getElementById('aspectRatio'),
        campaignName: campaignName,
        csrf: new FormData(generationForm).get('csrf_token')
    });

    saveDraftButton.addEventListener('click', function () { saveDraft(false); });
    storyboardList.addEventListener('click', function (event) {
        var button = event.target.closest('[data-regenerate-scene]');
        if (button) generateScript(button.closest('.bg-light'));
    });

    async function generateScript(sceneCard) {
        if (generating) return;
        if (!scriptProvider.value || !scriptModel.value) {
            showGenerationStatus('Choose an AI provider and model before generating.', 'warning');
            return;
        }
        if (!objective.value.trim()) {
            showGenerationStatus('Enter a campaign objective in Step 1 before generating.', 'warning');
            return;
        }
        var products = document.getElementById('productSelection');
        var selection = products ? Array.from(products.selectedOptions) : [];
        if (selection.length > 5) {
            showGenerationStatus('Choose up to five products in Step 1.', 'warning');
            return;
        }
        var scene = sceneCard ? sceneValues(sceneCard) : null;
        if (sceneCard && !scene.duration_seconds) {
            showGenerationStatus('Enter the scene duration before regenerating.', 'warning');
            return;
        }
        var hasDraft = scriptEditor.value.trim() || Array.from(storyboardList.querySelectorAll('input, textarea')).some(function (field) {
            return field.value.trim();
        });
        var message = 'Send your brief to ' + scriptProvider.selectedOptions[0].textContent.trim()
            + ' to generate a script and storyboard? The provider may charge for this request.';
        if (sceneCard) message = 'Regenerate this scene? The selected provider may charge for the request.';
        if (hasDraft && !sceneCard) message += ' A successful generation replaces the current draft.';
        if (!window.confirm(message)) return;

        var form = new FormData(generationForm);
        Object.keys(fields).forEach(function (name) {
            form.append(name, document.getElementById(fields[name]).value);
        });
        selection.forEach(function (product) { form.append('products[]', product.value); });
        if (sceneCard) {
            form.append('scene_duration', scene.duration_seconds);
            form.append('scene_context', JSON.stringify(scene));
        }
        form.append('confirmed', '1');

        generating = true;
        var reloadRequired = false;
        generateButton.disabled = true;
        regenerateButton.disabled = true;
        showGenerationStatus('Generating the script and storyboard…', 'info');
        try {
            var response = await fetch(generationForm.action, {method: 'POST', body: form, credentials: 'same-origin'});
            if (response.redirected || response.status === 403) {
                reloadRequired = true;
                showGenerationStatus('Your session expired. Reload the wizard and sign in again.', 'warning');
                return;
            }
            var result = await response.json();
            if (result.generation_token) generationToken.value = result.generation_token;
            if (!response.ok) {
                reloadRequired = response.status === 409;
                showGenerationStatus(result.error || 'The provider could not generate this draft.', 'danger');
                return;
            }
            if (sceneCard) {
                sceneCard.querySelectorAll('[data-scene-field]').forEach(function (field) {
                    field.value = result.scenes[0][field.dataset.sceneField];
                });
            } else {
                scriptEditor.value = result.script;
                storyboardList.textContent = '';
                result.scenes.forEach(addStoryboardScene);
            }
            updateScriptEstimate();
            showGenerationStatus(sceneCard ? 'Scene replaced. Review it and save the draft.' : 'Script and storyboard ready. Review and save your draft.', 'success');
        } catch (error) {
            reloadRequired = true;
            showGenerationStatus('The response could not be read. Your draft is still here. Reload before submitting another request.', 'danger');
        } finally {
            generating = false;
            generateButton.disabled = reloadRequired;
            regenerateButton.disabled = reloadRequired;
        }
    }

    generateButton.addEventListener('click', function () { generateScript(null); });
    regenerateButton.addEventListener('click', function () { generateScript(null); });
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
