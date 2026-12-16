<?php
require_once __DIR__ . '/../includes/script_generation.php';
require_once __DIR__ . '/../includes/voiceover.php';
require_once __DIR__ . '/../includes/render_jobs.php';
$draftId = filter_input(INPUT_GET, 'draft', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$versionId = filter_input(INPUT_GET, 'version', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$historicalView = (bool) $versionId;
$workKey = draft_client_key($_GET['work'] ?? '');
$admin = require_admin(array_filter(['draft' => $draftId, 'work' => $workKey, 'version' => $versionId]));
$db = main_database();
$loadedDraft = $savedVersion = null;
$workingRevision = 0;
$lastWrite = '';
$approvalFields = array_flip(['campaign_name', 'campaign_objective', 'duration', 'aspect_ratio', 'language']);
if ($draftId || $workKey) {
    $query = $db->prepare('SELECT d.id, d.working_revision, d.working_content, v.id AS version_id, v.content
        FROM script_drafts d LEFT JOIN script_versions v ON v.id = (
            SELECT id FROM script_versions WHERE draft_id=d.id AND (? IS NULL OR id=?) ORDER BY id DESC LIMIT 1
        ) WHERE d.admin_id=? AND ' . ($draftId ? 'd.id=?' : 'd.client_key=?'));
    $query->execute([$versionId ?: null, $versionId ?: null, $admin['id'], $draftId ?: $workKey]);
    $loaded = $query->fetch(PDO::FETCH_ASSOC);
    if (($draftId && !$loaded) || ($versionId && empty($loaded['version_id']))) {
        http_response_code(404);
        exit('Draft not found.');
    }
    if ($loaded) {
        $draftId = (int) $loaded['id'];
        $savedVersion = json_decode($loaded['content'] ?? 'null', true);
        $working = !$versionId ? json_decode($loaded['working_content'] ?? 'null', true) : null;
        $loadedDraft = $working ?? $savedVersion;
        $loadedDraft['approved'] = !empty($savedVersion['approved'])
            && ($loadedDraft['script'] ?? '') === $savedVersion['script']
            && ($loadedDraft['scenes'] ?? []) == ($savedVersion['scenes'] ?? [])
            && ($loadedDraft['products'] ?? []) == ($savedVersion['products'] ?? [])
            && array_intersect_key($loadedDraft['fields'] ?? [], $approvalFields)
                == array_intersect_key($savedVersion['fields'] ?? [], $approvalFields);
        $lastWrite = $working['_write'] ?? '';
        $workingRevision = (int) $loaded['working_revision'];
        $versionId = (int) $loaded['version_id'];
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
$renderPrefs = render_preferences($db, $draftId ?: null, $defaults, $brand, $loadedDraft['fields'] ?? [], (int) $admin['id']);
$preferenceQuery = $db->prepare('SELECT 1 FROM campaign_render_preferences WHERE draft_id=?');
$preferenceQuery->execute([$draftId ?: null]);
$hasRenderPreferences = (bool) $preferenceQuery->fetchColumn();
$musicQuery = $db->prepare('SELECT id,title FROM render_music WHERE admin_id=? ORDER BY title,id');
$musicQuery->execute([$admin['id']]);
$musicTracks = $musicQuery->fetchAll(PDO::FETCH_ASSOC);
$logoQuery = $db->prepare("SELECT id,title FROM media_assets WHERE admin_id=? AND kind='image' AND active=1 ORDER BY title,id");
$logoQuery->execute([$admin['id']]);
$renderLogos = $logoQuery->fetchAll(PDO::FETCH_ASSOC);
$previewLogoUrl = $renderPrefs['logo_id'] ? app_url('libraries/media_file.php?id=' . $renderPrefs['logo_id']) : '';

$duration = max(15, min(90, (int) ($defaults['video_duration'] ?? 35)));
$typicalMin = max(15, min(90, (int) ($defaults['typical_min'] ?? 30)));
$typicalMax = max(15, min(90, (int) ($defaults['typical_max'] ?? 40)));
$durationPresets = array_values(array_unique(array_merge([15, 30, 35, 45, 60], [$duration])));
sort($durationPresets);
$ratio = $defaults['aspect_ratio'];
$sizes = ['9:16' => '1080×1920', '1:1' => '1080×1080', '16:9' => '1920×1080'];
$sizes[$ratio] = $defaults['video_width'] . '×' . $defaults['video_height'];
$providerQuery = $db->prepare("SELECT id, name, service_type FROM api_providers WHERE active = 1
    AND (service_type <> 'script' OR chat_protocol = 'openai_chat') ORDER BY name");
$providerQuery->execute();
$providers = $providerQuery->fetchAll(PDO::FETCH_ASSOC);
$modelQuery = $db->prepare("SELECT m.id, m.name, m.provider_id, m.input_inr_per_million, m.output_inr_per_million
    FROM ai_models m JOIN api_providers p ON p.id = m.provider_id
    WHERE m.active = 1 AND p.active = 1 AND p.service_type = 'script' AND p.chat_protocol = 'openai_chat' ORDER BY m.name");
$modelQuery->execute();
$models = $modelQuery->fetchAll(PDO::FETCH_ASSOC);
$promptQuery = $db->prepare("SELECT id, name, campaign_type, instructions FROM prompt_templates
    WHERE active=1 AND campaign_type<>'default_marketing' ORDER BY name, id");
$promptQuery->execute();
$templates = $promptQuery->fetchAll(PDO::FETCH_ASSOC);
$voices = voiceover_choices($db);
$defaultVoice = script_default_voice($voices, (int) ($defaults['default_tts_voice'] ?? 0));
$narrationProfiles = script_narration_profiles($defaultVoice);
$voiceHistory = $draftId ? voiceover_history($db, (int) $admin['id'], (int) $draftId) : [];
$scriptQuery = $db->prepare('SELECT v.id, v.draft_id, d.title, d.approved, v.content, v.created_at
    FROM script_versions v
    JOIN script_drafts d ON d.id = v.draft_id
    WHERE d.admin_id = ?
    ORDER BY d.updated_at DESC, d.id DESC, v.id DESC');
$scriptQuery->execute([$admin['id']]);
$scriptChoices = $scriptQuery->fetchAll(PDO::FETCH_ASSOC);

$languageLabels = campaign_languages();
$draftVersionTotals = [];
foreach ($scriptChoices as $row) {
    $did = (int) $row['draft_id'];
    $draftVersionTotals[$did] = ($draftVersionTotals[$did] ?? 0) + 1;
}
$draftVersionSeen = [];
$savedScriptsData = [];
foreach ($scriptChoices as $row) {
    $did = (int) $row['draft_id'];
    $seen = $draftVersionSeen[$did] ?? 0;
    $versionNum = $draftVersionTotals[$did] - $seen;
    $draftVersionSeen[$did] = $seen + 1;
    $decoded = json_decode((string) $row['content'], true);
    $fieldsData = is_array($decoded['fields'] ?? null) ? $decoded['fields'] : [];
    $langCode = (string) ($fieldsData['language'] ?? 'en');
    $savedScriptsData[] = [
        'version_id' => (int) $row['id'],
        'draft_id' => $did,
        'title' => (string) $row['title'],
        'approved' => (bool) ($decoded['approved'] ?? $row['approved']),
        'version_number' => $versionNum,
        'created_at' => (string) $row['created_at'],
        'language' => $langCode,
        'language_label' => $languageLabels[$langCode] ?? strtoupper($langCode),
        'script' => (string) ($decoded['script'] ?? ''),
        'duration' => (string) ($fieldsData['duration'] ?? $duration),
        'campaign_objective' => (string) ($fieldsData['campaign_objective'] ?? ''),
        'campaign_type' => (string) ($fieldsData['campaign_type'] ?? 'product_promotion'),
        'target_audience' => (string) ($fieldsData['target_audience'] ?? ''),
        'tone' => (string) ($fieldsData['tone'] ?? ''),
        'call_to_action' => (string) ($fieldsData['call_to_action'] ?? ''),
        'provider_id' => (string) ($fieldsData['provider_id'] ?? ''),
        'model_id' => (string) ($fieldsData['model_id'] ?? ''),
        'products' => is_array($decoded['products'] ?? null) ? $decoded['products'] : [],
        'scenes' => is_array($decoded['scenes'] ?? null) ? $decoded['scenes'] : [],
    ];
}
$products = [];
$source = product_source($db);
if (!empty($source['active'])) {
    try {
        $products = product_catalog($source);
    } catch (Throwable $error) {
        error_log('CreativeOps product catalog unavailable in video studio.');
    }
}

$requestedMode = $_GET['mode'] ?? '';
$requestedStepGet = filter_input(INPUT_GET, 'step', FILTER_VALIDATE_INT);
$initialMode = ($requestedStepGet || $requestedMode === 'manual' || $historicalView) ? 'manual'
    : ($loadedDraft['workflow']['mode'] ?? ($draftId ? 'manual' : 'auto'));

$goalIcons = [
    'customer_acquisition' => 'bi-person-plus',
    'partner_recruitment' => 'bi-people',
    'product_promotion' => 'bi-bag-heart',
    'brand_awareness' => 'bi-megaphone',
    'problem_solution' => 'bi-lightbulb',
    'festival_campaign' => 'bi-stars',
    'custom' => 'bi-sliders',
];

$defaultScriptProviderId = 0;
$defaultScriptProviderName = '';
$defaultScriptModelId = 0;
$defaultScriptModelName = '';
foreach ($providers as $p) {
    if ($p['service_type'] === 'script') {
        $defaultScriptProviderId = (int) $p['id'];
        $defaultScriptProviderName = $p['name'];
        break;
    }
}
if ($defaultScriptProviderId > 0) {
    foreach ($models as $m) {
        if ((int) $m['provider_id'] === $defaultScriptProviderId) {
            $defaultScriptModelId = (int) $m['id'];
            $defaultScriptModelName = $m['name'];
            break;
        }
    }
}
$defaultVoiceName = $defaultVoice['name'] ?? $voices[0]['name'] ?? '';

$pageTitle = 'Create AI Video';
$pageSubtitle = 'Choose AI Auto Create or build step-by-step in Manual Studio';
$activePage = 'videos_create';
include __DIR__ . '/../includes/header.php';
?>

<!-- Creation Mode Selector -->
<section class="co-card mb-3" id="creationModeBar">
    <div class="co-card-body py-3">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
            <div>
                <h2 class="h6 fw-bold mb-0">How would you like to create your video?</h2>
                <small class="text-muted">Switch between guided AI Auto Create and full Manual Studio anytime</small>
            </div>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
            <button type="button" id="saveCampaignDraft" class="btn btn-outline-primary"><i class="bi bi-save me-1"></i>Save Draft</button>
            <span id="campaignSaveStatus" class="small" role="status">Unsaved Changes</span>
            <button type="button" id="saveCampaignCopy" class="btn btn-outline-secondary" hidden>Save as New Campaign</button>
        </div>
        <div class="co-mode-grid" role="tablist" aria-label="Video creation mode">
            <button type="button" class="co-mode-card <?= $initialMode === 'auto' ? 'is-selected' : '' ?>" id="modeAutoBtn" data-mode="auto" role="tab" aria-selected="<?= $initialMode === 'auto' ? 'true' : 'false' ?>">
                <div class="d-flex align-items-center justify-content-between gap-2 w-100">
                    <div class="d-flex align-items-center gap-2">
                        <span class="co-mode-icon co-icon-indigo"><i class="bi bi-stars"></i></span>
                        <div>
                            <div class="fw-bold small">AI Auto Create</div>
                            <div class="text-muted" style="font-size: 0.74rem;">Simple 1-screen campaign brief</div>
                        </div>
                    </div>
                    <span class="co-badge co-badge-indigo">Recommended</span>
                </div>
                <p class="small text-muted mb-0">Share your idea, audience, and optional products. Designed for automated script, voiceover, and smart media assembly.</p>
            </button>

            <button type="button" class="co-mode-card <?= $initialMode === 'manual' ? 'is-selected' : '' ?>" id="modeManualBtn" data-mode="manual" role="tab" aria-selected="<?= $initialMode === 'manual' ? 'true' : 'false' ?>">
                <div class="d-flex align-items-center justify-content-between gap-2 w-100">
                    <div class="d-flex align-items-center gap-2">
                        <span class="co-mode-icon co-icon-sky"><i class="bi bi-sliders2"></i></span>
                        <div>
                            <div class="fw-bold small">Manual Studio</div>
                            <div class="text-muted" style="font-size: 0.74rem;">6-step creative workspace</div>
                        </div>
                    </div>
                    <span class="co-badge co-badge-neutral">Full Control</span>
                </div>
                <p class="small text-muted mb-0">Write or generate scripts, pick voices, edit the scene timeline, customize branding, and review before rendering.</p>
            </button>
        </div>
    </div>
</section>

<!-- ========================================================================
     MODE 1: AI AUTO CREATE (Flexible Script Sources & Mandatory Review)
     ======================================================================== -->
<section id="aiAutoCreatePanel" class="<?= $initialMode === 'auto' ? '' : 'd-none' ?>">
    <div class="row g-3 align-items-start">
        <div class="col-12 col-xl-8 d-flex flex-column gap-3">
            <!-- STAGE 1: Campaign Brief & Flexible Script Source -->
            <div class="co-card" id="autoBriefCard">
                <div class="co-card-header flex-wrap gap-2">
                    <div>
                        <h3 class="h6 fw-bold mb-0"><i class="bi bi-stars text-primary me-1"></i>Campaign Brief &amp; Script Source</h3>
                        <small class="text-muted">Describe your video, pick a script source, then review &amp; approve before spending credits</small>
                    </div>
                    <span class="co-badge co-badge-indigo">Step 1–2 of 9</span>
                </div>
                <div class="co-card-body d-flex flex-column gap-3">
                    <div class="row g-2">
                        <div class="col-12 col-md-5">
                            <label for="autoCampaignName" class="form-label small fw-semibold">Campaign Name <span class="text-muted fw-normal">(Optional)</span></label>
                            <input type="text" class="form-control" id="autoCampaignName" maxlength="120" placeholder="e.g., Fresh Harvest Weekend">
                        </div>
                        <div class="col-12 col-md-7">
                            <label for="autoCampaignIdea" class="form-label small fw-semibold">Campaign Idea / Objective *</label>
                            <textarea class="form-control" id="autoCampaignIdea" rows="3" data-objective-limit="<?= CAMPAIGN_OBJECTIVE_LIMIT ?>"
                                aria-describedby="autoCampaignIdeaCount autoCampaignIdeaError" placeholder="e.g., Weekend fresh harvest offer with doorstep delivery"></textarea>
                            <div class="invalid-feedback" id="autoCampaignIdeaError"></div>
                            <div class="form-text text-end" id="autoCampaignIdeaCount">0 / <?= CAMPAIGN_OBJECTIVE_LIMIT ?> characters</div>
                        </div>
                    </div>
                    <div>
                        <span class="small text-muted d-block mb-1">Need inspiration? Tap a suggested idea:</span>
                        <div class="co-chip-list" id="autoIdeaChips">
                            <button type="button" class="co-chip-btn" data-idea="Weekend special offer on fresh bestsellers with fast delivery" data-goal="product_promotion">Weekend Product Offer</button>
                            <button type="button" class="co-chip-btn" data-idea="Welcome new customers with a first-order discount" data-goal="customer_acquisition">First-Order Welcome</button>
                            <button type="button" class="co-chip-btn" data-idea="How our product solves everyday shopping hassle in minutes" data-goal="problem_solution">Problem &amp; Solution</button>
                            <button type="button" class="co-chip-btn" data-idea="Festive celebration bundle for families and gifting" data-goal="festival">Festive Bundle</button>
                        </div>
                    </div>

                    <!-- Campaign Goal Cards -->
                    <div>
                        <label class="form-label small fw-semibold">Campaign Goal</label>
                        <div class="co-goal-grid" id="autoGoalCards">
                            <?php foreach (campaign_types() as $key => $label): ?>
                                <button type="button" class="co-choice-card <?= $key === 'product_promotion' ? 'is-selected' : '' ?>" data-goal-value="<?= e($key) ?>">
                                    <i class="bi <?= e($goalIcons[$key] ?? 'bi-stars') ?> text-primary"></i>
                                    <span class="small fw-semibold"><?= e($label) ?></span>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Target Audience -->
                    <div>
                        <label for="autoTargetAudience" class="form-label small fw-semibold">Target Audience</label>
                        <input type="text" class="form-control mb-2" id="autoTargetAudience" maxlength="200" placeholder="e.g., Urban families, busy professionals">
                        <div class="co-chip-list" id="autoAudienceChips">
                            <button type="button" class="co-chip-btn" data-audience="Urban families &amp; home cooks">Urban families</button>
                            <button type="button" class="co-chip-btn" data-audience="Busy working professionals">Working professionals</button>
                            <button type="button" class="co-chip-btn" data-audience="Young online shoppers">Online shoppers</button>
                            <button type="button" class="co-chip-btn" data-audience="Local retail &amp; business owners">Local businesses</button>
                        </div>
                    </div>

                    <!-- Language & Dynamic Duration -->
                    <div class="row g-3">
                        <div class="col-12 col-md-6">
                            <label class="form-label small fw-semibold">Language</label>
                            <div class="co-chip-list" id="autoLanguageChips">
                                <?php $firstLang = true; foreach (campaign_languages() as $key => $label): ?>
                                    <button type="button" class="co-chip-btn <?= $firstLang ? 'is-active' : '' ?>" data-lang-value="<?= e($key) ?>"><?= e($label) ?></button>
                                <?php $firstLang = false; endforeach; ?>
                            </div>
                        </div>
                        <div class="col-12 col-md-6">
                            <label for="autoCustomDuration" class="form-label small fw-semibold">Video Duration <span class="text-muted fw-normal">(15–90s)</span></label>
                            <div class="co-chip-list mb-2" id="autoDurationChips">
                                <?php foreach ($durationPresets as $secOption): ?>
                                    <button type="button" class="co-chip-btn <?= $duration === $secOption ? 'is-active' : '' ?>" data-duration-value="<?= $secOption ?>"><?= $secOption ?>s</button>
                                <?php endforeach; ?>
                            </div>
                            <div class="input-group input-group-sm">
                                <span class="input-group-text bg-white">Custom</span>
                                <input type="number" class="form-control" id="autoCustomDuration" min="15" max="90" step="1" value="<?= $duration ?>" aria-label="Custom video duration in seconds">
                                <span class="input-group-text bg-white">sec</span>
                            </div>
                            <div class="invalid-feedback" id="autoDurationError">Enter a duration between 15 and 90 seconds.</div>
                            <div class="form-text">Saved default: <strong><?= $duration ?>s</strong> &middot; Recommended range: <?= $typicalMin ?>–<?= $typicalMax ?>s.</div>
                        </div>
                    </div>

                    <!-- Aspect Ratio Visual Cards -->
                    <div>
                        <label class="form-label small fw-semibold">Video Format (Aspect Ratio)</label>
                        <div class="co-ratio-grid" id="autoRatioCards">
                            <?php foreach (aspect_ratios() as $key => $label):
                                $boxStyle = $key === '9:16' ? 'width:16px;height:26px;' : ($key === '1:1' ? 'width:22px;height:22px;' : 'width:28px;height:16px;');
                            ?>
                                <button type="button" class="co-choice-card <?= $ratio === $key ? 'is-selected' : '' ?>" data-ratio-value="<?= e($key) ?>">
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="co-ratio-box" style="<?= $boxStyle ?>"></span>
                                        <div>
                                            <div class="small fw-bold"><?= e($key) ?></div>
                                            <div class="text-muted" style="font-size: 0.72rem;"><?= e($label) ?></div>
                                        </div>
                                    </div>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Optional Featured Products -->
                    <?php if ($products): ?>
                    <div>
                        <label for="autoProductSearch" class="form-label small fw-semibold">Featured Products <span class="text-muted fw-normal">(Optional · up to 5)</span></label>
                        <div id="autoSelectedProductChips" class="d-flex flex-wrap gap-2 mb-2"></div>
                        <div class="input-group input-group-sm mb-2">
                            <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                            <input type="search" class="form-control" id="autoProductSearch" placeholder="Search products by name...">
                        </div>
                        <div class="co-product-picker-dropdown" id="autoProductList">
                            <?php foreach ($products as $product):
                                $pImg = (string) ($product['image'] ?? '');
                            ?>
                                <button type="button" class="co-product-pick-row" data-pick-product-id="<?= e((string) $product['id']) ?>" data-pick-name="<?= e((string) $product['name']) ?>" data-pick-image="<?= e($pImg) ?>">
                                    <?php if ($pImg !== ''): ?>
                                        <img src="<?= e($pImg) ?>" alt="" class="co-product-pick-thumb" loading="lazy" referrerpolicy="no-referrer">
                                    <?php else: ?>
                                        <span class="co-product-pick-thumb d-inline-flex align-items-center justify-content-center text-muted"><i class="bi bi-box-seam"></i></span>
                                    <?php endif; ?>
                                    <span class="small fw-medium text-truncate flex-grow-1"><?= e((string) $product['name']) ?></span>
                                    <i class="bi bi-plus-circle text-primary flex-shrink-0" data-pick-icon></i>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- FLEXIBLE SCRIPT SOURCE SELECTOR -->
                    <div class="border-top pt-3">
                        <label class="form-label small fw-semibold d-block mb-1">Script Source *</label>
                        <p class="small text-muted mb-2">Choose how to prepare your script. Your campaign details are always preserved when switching sources.</p>
                        <div class="co-script-source-grid mb-3" id="autoScriptSourceCards" role="radiogroup" aria-label="Script source">
                            <button type="button" class="co-source-card is-selected" data-script-source="ai" role="radio" aria-checked="true">
                                <div class="d-flex align-items-center justify-content-between gap-2 w-100">
                                    <span class="fw-bold small"><i class="bi bi-magic text-primary me-1"></i>Generate with AI</span>
                                    <span class="co-badge co-badge-indigo">Recommended</span>
                                </div>
                                <span class="text-muted" style="font-size: 0.74rem;">Create a tailored script from your brief using your configured AI provider.</span>
                            </button>

                            <button type="button" class="co-source-card" data-script-source="manual" role="radio" aria-checked="false">
                                <div class="d-flex align-items-center justify-content-between gap-2 w-100">
                                    <span class="fw-bold small"><i class="bi bi-pencil-square text-primary me-1"></i>Use My Own Script</span>
                                    <span class="co-badge co-badge-neutral">Zero AI Cost</span>
                                </div>
                                <span class="text-muted" style="font-size: 0.74rem;">Paste or write your script in Hindi, English, or Hinglish without AI rewriting.</span>
                            </button>

                            <button type="button" class="co-source-card" data-script-source="saved" role="radio" aria-checked="false">
                                <div class="d-flex align-items-center justify-content-between gap-2 w-100">
                                    <span class="fw-bold small"><i class="bi bi-journal-bookmark text-primary me-1"></i>Use Saved Script</span>
                                    <span class="co-badge co-badge-neutral"><?= count($savedScriptsData) ?> Versions</span>
                                </div>
                                <span class="text-muted" style="font-size: 0.74rem;">Pick from your Script Library and edit as a new copy without overwriting.</span>
                            </button>
                        </div>

                        <!-- Source Panel 1: Generate with AI -->
                        <div id="autoSourceAiPanel" class="p-3 rounded-3 border bg-light">
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                                <div class="small">
                                    <span class="text-muted">Default AI Setup:</span>
                                    <?php if ($defaultScriptProviderId && $defaultScriptModelId): ?>
                                        <strong class="text-dark" id="autoDefaultProviderSummary"><?= e($defaultScriptProviderName . ' · ' . $defaultScriptModelName) ?></strong>
                                    <?php else: ?>
                                        <strong class="text-warning-emphasis" id="autoDefaultProviderSummary">No active script provider/model configured</strong>
                                    <?php endif; ?>
                                </div>
                                <a href="<?= e(app_url('settings/api_configuration.php')) ?>" class="small text-decoration-none fw-semibold">Configure Providers</a>
                            </div>
                            <?php if (!$defaultScriptProviderId || !$defaultScriptModelId): ?>
                                <div class="alert alert-warning small d-flex align-items-start gap-2 mb-2">
                                    <i class="bi bi-exclamation-triangle-fill flex-shrink-0 mt-1" aria-hidden="true"></i>
                                    <div>
                                        <strong>AI script provider unavailable.</strong> Configure an active script provider and model in API Configuration, or switch to <strong>Use My Own Script</strong> or <strong>Use Saved Script</strong> above.
                                    </div>
                                </div>
                            <?php endif; ?>
                            <details class="mt-2" id="autoAiAdvancedDetails">
                                <summary class="co-settings-summary small fw-semibold text-secondary">
                                    <i class="bi bi-sliders me-1"></i>Advanced AI Provider &amp; Prompt Settings
                                </summary>
                                <div class="row g-2 mt-2">
                                    <div class="col-12 col-md-4">
                                        <label for="autoAiProvider" class="form-label small fw-semibold mb-1">AI Provider</label>
                                        <select class="form-select form-select-sm" id="autoAiProvider">
                                            <option value="">Select provider</option>
                                            <?php foreach ($providers as $provider): ?>
                                                <?php if ($provider['service_type'] === 'script'): ?>
                                                    <option value="<?= (int) $provider['id'] ?>"<?= selected_option($defaultScriptProviderId, $provider['id']) ?>><?= e($provider['name']) ?></option>
                                                <?php endif; ?>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-12 col-md-4">
                                        <label for="autoAiModel" class="form-label small fw-semibold mb-1">AI Model</label>
                                        <select class="form-select form-select-sm" id="autoAiModel">
                                            <option value="">Select model</option>
                                            <?php foreach ($models as $model): ?>
                                                <option value="<?= (int) $model['id'] ?>" data-provider="<?= (int) $model['provider_id'] ?>"<?= selected_option($defaultScriptModelId, $model['id']) ?>><?= e($model['name']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-12 col-md-4">
                                        <label for="autoAiTemplate" class="form-label small fw-semibold mb-1">Prompt Template</label>
                                        <select class="form-select form-select-sm" id="autoAiTemplate">
                                            <option value="">Use default marketing prompt</option>
                                            <?php foreach ($templates as $template): ?>
                                                <option value="<?= (int) $template['id'] ?>" data-campaign="<?= e($template['campaign_type']) ?>"><?= e($template['name']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                            </details>
                        </div>

                        <!-- Source Panel 2: Use My Own Script -->
                        <div id="autoSourceManualPanel" class="p-3 rounded-3 border bg-light d-none">
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                                <label for="autoManualScript" class="form-label small fw-semibold mb-0">Your Script (Hindi, English, Hinglish, or configured language) *</label>
                                <div class="d-flex align-items-center gap-2 small">
                                    <span class="co-badge co-badge-neutral"><span id="autoManualCharCount">0</span> chars</span>
                                    <span class="co-badge co-badge-neutral">Est. <strong id="autoManualEstDuration" class="ms-1">0s</strong></span>
                                </div>
                            </div>
                            <textarea class="form-control mb-2" id="autoManualScript" rows="6" maxlength="8000" placeholder="Write or paste your narration script here... Your exact wording will be preserved without automatic AI rewriting."></textarea>
                            <div class="small text-muted d-flex align-items-start gap-2">
                                <i class="bi bi-info-circle-fill text-primary flex-shrink-0 mt-1" aria-hidden="true"></i>
                                <span>Your script is preserved exactly as entered. Remaining video creation steps (voiceover, scene planning, media, branding, and rendering) work without requiring an AI script generation API.</span>
                            </div>
                        </div>

                        <!-- Source Panel 3: Use Saved Script -->
                        <div id="autoSourceSavedPanel" class="p-3 rounded-3 border bg-light d-none">
                            <?php if ($savedScriptsData): ?>
                                <label for="autoSavedScriptSelect" class="form-label small fw-semibold">Search &amp; Select Saved Script Version *</label>
                                <select class="form-select mb-2" id="autoSavedScriptSelect" data-select2="true">
                                    <option value="">Search by campaign name, language, or version...</option>
                                    <?php foreach ($savedScriptsData as $item): ?>
                                        <option value="<?= (int) $item['version_id'] ?>">
                                            <?= e($item['title'] . ' · v' . $item['version_number'] . ' (' . $item['language_label'] . ') · ' . ($item['approved'] ? 'Approved' : 'Draft')) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <div id="autoSavedMetaBadges" class="d-flex flex-wrap gap-2 mb-2 d-none"></div>
                                <div id="autoSavedScriptPreviewWrap" class="d-none">
                                    <div class="small fw-semibold text-muted mb-1">Script Preview <span class="fw-normal">(Editing in the next stage creates a new version without overwriting this saved copy)</span></div>
                                    <div id="autoSavedScriptPreview" class="p-2 px-3 rounded border bg-white small" style="max-height: 150px; overflow-y: auto; white-space: pre-wrap;"></div>
                                </div>
                            <?php else: ?>
                                <div class="small text-muted d-flex align-items-center justify-content-between gap-2 flex-wrap">
                                    <span>No saved scripts found in your Script Library yet.</span>
                                    <button type="button" class="btn btn-outline-primary btn-sm" id="autoSwitchToManualFromEmpty">Write My Own Script</button>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Advanced Preferences (Collapsed by default) -->
                    <details class="border rounded-3 p-3 bg-light">
                        <summary class="co-settings-summary small fw-semibold">
                            <i class="bi bi-sliders me-1"></i>Advanced Preferences (Optional Tone, Call to Action &amp; Instructions)
                        </summary>
                        <div class="row g-2 mt-1">
                            <div class="col-12 col-md-6">
                                <label for="autoTone" class="form-label small fw-semibold">Tone</label>
                                <input type="text" class="form-control form-control-sm" id="autoTone" maxlength="100" placeholder="e.g., Warm and conversational">
                            </div>
                            <div class="col-12 col-md-6">
                                <label for="autoCta" class="form-label small fw-semibold">Call to Action</label>
                                <input type="text" class="form-control form-control-sm" id="autoCta" maxlength="100" value="<?= e($brand['cta']) ?>" placeholder="e.g., Shop Now">
                            </div>
                            <div class="col-12">
                                <label for="autoNotes" class="form-label small fw-semibold">Additional Instructions</label>
                                <textarea class="form-control form-control-sm" id="autoNotes" rows="2" maxlength="2000" placeholder="Any seasonal offer, key benefits, or opening hook notes..."></textarea>
                            </div>
                        </div>
                    </details>

                    <!-- Action Bar -->
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pt-2 border-top">
                        <button type="button" class="btn btn-primary co-btn-primary" id="aiAutoCreateBtn">
                            <i class="bi bi-stars me-1"></i><span id="aiAutoCreateBtnLabel">Generate &amp; Review Script</span>
                        </button>
                        <button type="button" class="btn btn-outline-secondary" id="transferToManualBtn">
                            Continue in Manual Studio <i class="bi bi-arrow-right ms-1"></i>
                        </button>
                    </div>

                    <div id="aiAutoStatusNotice" hidden></div>

                    <!-- AI Provider Failure & Manual Fallback Panel -->
                    <div id="autoProviderFallbackBox" class="alert alert-danger small mb-0 d-none">
                        <div class="d-flex align-items-start gap-2 mb-2">
                            <i class="bi bi-x-circle-fill fs-6 flex-shrink-0 mt-1" aria-hidden="true"></i>
                            <div class="flex-grow-1 text-break" role="alert">
                                <div class="fw-bold" id="autoFallbackTitle">AI Script Provider Unavailable</div>
                                <div id="autoFallbackMessage">Your campaign brief and any entered script have been preserved.</div>
                                <div id="autoGenerationDiagnostics"></div>
                            </div>
                        </div>
                        <div class="d-flex flex-wrap gap-2 mb-2">
                            <button type="button" class="btn btn-danger btn-sm" id="autoFallbackRetryBtn">
                                <i class="bi bi-arrow-clockwise me-1"></i>Retry AI Generation
                            </button>
                            <button type="button" class="btn btn-outline-dark btn-sm" id="autoFallbackManualBtn">
                                <i class="bi bi-pencil-square me-1"></i>Use My Own Script
                            </button>
                            <button type="button" class="btn btn-outline-dark btn-sm" id="autoFallbackSavedBtn">
                                <i class="bi bi-journal-bookmark me-1"></i>Use Saved Script
                            </button>
                        </div>
                        <div class="text-muted border-top pt-2" style="font-size: 0.74rem;">
                            <i class="bi bi-cpu me-1"></i><strong>Future Fallback:</strong> Local rule-based scene planning for manual &amp; saved scripts (no AI script API required) is planned for the upcoming automation backend. You can continue now in Manual Studio without losing your brief.
                        </div>
                    </div>
                </div>
            </div>

            <!-- STAGE 2: Mandatory Script Review & Approval -->
            <div class="co-card" id="autoScriptReviewPanel">
                <div class="co-card-header flex-wrap gap-2">
                    <div>
                        <h3 class="h6 fw-bold mb-0"><i class="bi bi-shield-check text-primary me-1"></i>Script Review &amp; Approval <span class="text-muted fw-normal">(Mandatory Gate)</span></h3>
                        <small class="text-muted">Every script must be reviewed and approved before paid voiceover or media steps</small>
                    </div>
                    <span class="co-badge co-badge-warning" id="reviewApprovalBadge">Awaiting Approval</span>
                </div>
                <div class="co-card-body d-flex flex-column gap-3">
                    <!-- Post-Approval Revision Warning -->
                    <div id="reviewRevisionWarning" class="alert alert-warning small d-flex align-items-start gap-2 mb-0 d-none" role="alert">
                        <i class="bi bi-exclamation-triangle-fill flex-shrink-0 mt-1" aria-hidden="true"></i>
                        <div>
                            <strong>Script edited after approval — Re-approval Required.</strong>
                            <div>Review and approve your updated script before continuing. Downstream assets that may require regeneration once automation is enabled:</div>
                            <ul class="mb-1 ps-3 mt-1">
                                <li>Voiceover audio</li>
                                <li>Scene timing &amp; subtitles</li>
                                <li>Smart media planning</li>
                            </ul>
                            <span class="text-muted">Existing saved script versions and generated assets are preserved; no paid API calls are triggered automatically.</span>
                        </div>
                    </div>

                    <!-- Review Metadata Grid -->
                    <div class="co-review-meta-grid">
                        <div class="co-review-meta-item">
                            <div class="co-review-meta-label">Campaign &amp; Objective</div>
                            <div class="co-review-meta-val" id="reviewCampaignMeta">Not entered yet</div>
                        </div>
                        <div class="co-review-meta-item">
                            <div class="co-review-meta-label">Script Source</div>
                            <div class="co-review-meta-val" id="reviewSourceMeta">Generate with AI</div>
                        </div>
                        <div class="co-review-meta-item">
                            <div class="co-review-meta-label">AI Provider &amp; Model</div>
                            <div class="co-review-meta-val" id="reviewProviderMeta"><?= e(($defaultScriptProviderName && $defaultScriptModelName) ? ($defaultScriptProviderName . ' · ' . $defaultScriptModelName) : 'Not configured') ?></div>
                        </div>
                        <div class="co-review-meta-item">
                            <div class="co-review-meta-label">Script Version</div>
                            <div class="co-review-meta-val" id="reviewVersionMeta">Working Draft</div>
                        </div>
                        <div class="co-review-meta-item">
                            <div class="co-review-meta-label">Characters &amp; Est. Duration</div>
                            <div class="co-review-meta-val"><span id="reviewCharCount">0</span> chars &middot; <span id="reviewEstDuration">0s</span></div>
                        </div>
                        <div class="co-review-meta-item">
                            <div class="co-review-meta-label">Target Duration</div>
                            <div class="co-review-meta-val" id="reviewTargetDuration"><?= $duration ?>s</div>
                        </div>
                        <div class="co-review-meta-item">
                            <div class="co-review-meta-label">Estimated API Cost</div>
                            <div class="co-review-meta-val" id="reviewEstCostMeta">Not available</div>
                        </div>
                        <div class="co-review-meta-item">
                            <div class="co-review-meta-label">Recorded API Cost</div>
                            <div class="co-review-meta-val" id="reviewRecordedCostMeta">&#8377;0.00</div>
                        </div>
                    </div>

                    <!-- Full Readable & Editable Script -->
                    <div>
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-1">
                            <label for="reviewScriptEditor" class="form-label small fw-semibold mb-0">Full Script for Approval</label>
                            <span class="small text-muted" id="reviewCopyHint">Edits here sync to Manual Studio without overwriting saved library versions.</span>
                        </div>
                        <textarea class="form-control" id="reviewScriptEditor" rows="6" maxlength="8000" aria-describedby="autoNarrationTarget" placeholder="Generate a script with AI, write your own script, or select a saved script above to review and approve it here..."></textarea>
                        <div class="form-text" id="autoNarrationTarget"></div>
                        <div class="mt-2"><div id="autoScriptQuality" hidden></div></div>
                    </div>

                    <!-- Future Quick Script Improvement Options -->
                    <div class="p-3 rounded-3 border bg-light">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                            <span class="small fw-semibold"><i class="bi bi-magic me-1 text-primary"></i>Quick Script Improvement Options</span>
                            <span class="co-badge co-badge-neutral">Planned AI Feature</span>
                        </div>
                        <div class="co-chip-list mb-2" id="reviewQuickImproveChips">
                            <?php foreach ([
                                'More Engaging', 'Stronger Opening Hook', 'Shorter Script', 'More Emotional',
                                'More Professional', 'More Conversational', 'Better Call to Action', 'Simplify Language'
                            ] as $improveLabel): ?>
                                <button type="button" class="co-chip-btn is-future" disabled title="AI-assisted rewriting will be enabled in the upcoming automation backend"><?= e($improveLabel) ?></button>
                            <?php endforeach; ?>
                        </div>
                        <div class="input-group input-group-sm">
                            <input type="text" class="form-control" id="reviewCustomRewritePrompt" maxlength="300" placeholder="Optional custom rewriting instruction (available in upcoming AI automation backend)..." disabled>
                            <button type="button" class="btn btn-outline-secondary" disabled>Apply (Planned)</button>
                        </div>
                    </div>

                    <div id="reviewActionStatus" hidden></div>

                    <!-- Review Action Buttons -->
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pt-2 border-top">
                        <div class="d-flex flex-wrap gap-2">
                            <button type="button" class="btn btn-outline-secondary btn-sm" id="reviewEditScriptBtn">
                                <i class="bi bi-pencil me-1"></i>Edit Script
                            </button>
                            <button type="button" class="btn btn-outline-primary btn-sm" id="reviewSaveChangesBtn">
                                <i class="bi bi-save me-1"></i>Save Changes
                            </button>
                            <button type="button" class="btn btn-outline-secondary btn-sm" id="reviewEditBriefBtn">
                                <i class="bi bi-arrow-up me-1"></i>Edit Campaign Brief
                            </button>
                            <a href="<?= e(app_url('libraries/scripts.php')) ?>" class="btn btn-outline-secondary btn-sm" id="reviewVersionsLink">
                                <i class="bi bi-clock-history me-1"></i>View Previous Versions
                            </a>
                            <button type="button" class="btn btn-outline-secondary btn-sm" id="reviewRegenerateBtn"
                                <?= ($defaultScriptProviderId && $defaultScriptModelId) ? '' : 'disabled title="Configure an active AI script provider and model first"' ?>>
                                <i class="bi bi-arrow-clockwise me-1"></i>Regenerate Script
                            </button>
                        </div>
                        <button type="button" class="btn btn-success btn-sm fw-semibold" id="reviewApproveBtn">
                            <i class="bi bi-check2-circle me-1"></i>Approve &amp; Continue
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Sidebar: 9-Step Workflow Progress & Saved Brand Defaults -->
        <div class="col-12 col-xl-4 d-flex flex-column gap-3">
            <!-- 9-Step AI Auto Create Workflow Progress -->
            <div class="co-card" id="autoWorkflowProgress">
                <div class="co-card-header">
                    <div>
                        <h3 class="h6 fw-bold mb-0">Auto Create Workflow</h3>
                        <small class="text-muted">Human approval required at Steps 3 &amp; 8</small>
                    </div>
                </div>
                <div class="co-card-body">
                    <div class="co-workflow-list" id="autoWorkflowList">
                        <div class="co-workflow-step" data-wf-step="1">
                            <div class="d-flex align-items-center gap-2 min-width-0">
                                <span class="co-workflow-num">1</span>
                                <span class="fw-semibold text-truncate">Campaign Brief</span>
                            </div>
                            <span class="co-status-pill co-status-pending" data-wf-badge="1">Pending</span>
                        </div>
                        <div class="co-workflow-step" data-wf-step="2">
                            <div class="d-flex align-items-center gap-2 min-width-0">
                                <span class="co-workflow-num">2</span>
                                <span class="fw-semibold text-truncate">Script Source Ready</span>
                            </div>
                            <span class="co-status-pill co-status-pending" data-wf-badge="2">Pending</span>
                        </div>
                        <div class="co-workflow-step is-human-gate is-awaiting" data-wf-step="3">
                            <div class="d-flex align-items-center gap-2 min-width-0">
                                <span class="co-workflow-num">3</span>
                                <div class="min-width-0">
                                    <div class="fw-semibold text-truncate">Review &amp; Approve Script</div>
                                    <div class="text-muted" style="font-size:0.68rem;">Mandatory Human Approval</div>
                                </div>
                            </div>
                            <span class="co-status-pill co-status-awaiting" data-wf-badge="3">Awaiting Approval</span>
                        </div>
                        <div class="co-workflow-step" data-wf-step="4">
                            <div class="d-flex align-items-center gap-2 min-width-0">
                                <span class="co-workflow-num">4</span>
                                <span class="text-truncate">Automatic Voiceover</span>
                            </div>
                            <span class="co-status-pill co-status-pending" data-wf-badge="4">Pending</span>
                        </div>
                        <div class="co-workflow-step" data-wf-step="5">
                            <div class="d-flex align-items-center gap-2 min-width-0">
                                <span class="co-workflow-num">5</span>
                                <span class="text-truncate">Automatic Scene Planning</span>
                            </div>
                            <span class="co-status-pill co-status-pending" data-wf-badge="5">Pending</span>
                        </div>
                        <div class="co-workflow-step" data-wf-step="6">
                            <div class="d-flex align-items-center gap-2 min-width-0">
                                <span class="co-workflow-num">6</span>
                                <span class="text-truncate">Smart Media Selection</span>
                            </div>
                            <span class="co-status-pill co-status-pending" data-wf-badge="6">Pending</span>
                        </div>
                        <div class="co-workflow-step" data-wf-step="7">
                            <div class="d-flex align-items-center gap-2 min-width-0">
                                <span class="co-workflow-num">7</span>
                                <span class="text-truncate">Branding &amp; Timeline</span>
                            </div>
                            <span class="co-status-pill co-status-pending" data-wf-badge="7">Pending</span>
                        </div>
                        <div class="co-workflow-step is-human-gate" data-wf-step="8">
                            <div class="d-flex align-items-center gap-2 min-width-0">
                                <span class="co-workflow-num">8</span>
                                <div class="min-width-0">
                                    <div class="fw-semibold text-truncate">Final Video Review</div>
                                    <div class="text-muted" style="font-size:0.68rem;">Mandatory Human Approval</div>
                                </div>
                            </div>
                            <span class="co-status-pill co-status-pending" data-wf-badge="8">Pending</span>
                        </div>
                        <div class="co-workflow-step" data-wf-step="9">
                            <div class="d-flex align-items-center gap-2 min-width-0">
                                <span class="co-workflow-num">9</span>
                                <span class="text-truncate">Render &amp; Download MP4</span>
                            </div>
                            <span class="co-status-pill co-status-pending" data-wf-badge="9">Pending</span>
                        </div>
                    </div>
                    <div class="small text-muted mt-2 pt-2 border-top">
                        Once your script is approved, choose <strong>Continue in Manual Studio</strong> to select narration and media, review the video and render an MP4.
                    </div>
                </div>
            </div>

            <!-- Saved Brand & Default Providers -->
            <div class="co-card">
                <div class="co-card-header">
                    <h3 class="h6 fw-bold mb-0">Saved Brand &amp; Defaults</h3>
                    <a href="<?= e(app_url('settings/brand.php')) ?>" class="small text-decoration-none fw-semibold">Edit</a>
                </div>
                <div class="co-card-body small d-flex flex-column gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <?php if (!empty($brand['logo_url'])): ?>
                            <img src="<?= e($brand['logo_url']) ?>" alt="Brand Logo" style="max-height:28px;max-width:80px;object-fit:contain;" referrerpolicy="no-referrer">
                        <?php endif; ?>
                        <span class="fw-bold"><?= e($brand['business_name'] ?: 'No Business Name Set') ?></span>
                    </div>
                    <div class="d-flex align-items-center gap-2 text-muted">
                        <span>Brand Colors:</span>
                        <span class="d-inline-block rounded-circle border" style="width:14px;height:14px;background:<?= e($brand['primary_color'] ?: '#1E3A8A') ?>;"></span>
                        <span class="d-inline-block rounded-circle border" style="width:14px;height:14px;background:<?= e($brand['secondary_color'] ?: '#4F46E5') ?>;"></span>
                        <span>&middot; CTA: <strong><?= e($brand['cta'] ?: 'Not set') ?></strong></span>
                    </div>
                    <div class="border-top pt-2 mt-1 d-flex flex-column gap-1 text-muted">
                        <div>Default Duration: <strong class="text-dark"><?= $duration ?>s (<?= $typicalMin ?>–<?= $typicalMax ?>s)</strong></div>
                        <div>Script Provider: <strong class="text-dark"><?= e($defaultScriptProviderName ?: 'Not configured') ?></strong></div>
                        <div>Default Model: <strong class="text-dark"><?= e($defaultScriptModelName ?: 'Not configured') ?></strong></div>
                        <div>Default Voice: <strong class="text-dark"><?= e($defaultVoiceName ?: 'Not configured') ?></strong></div>
                        <div>Stock Media: <strong class="text-dark"><?= e($stockChoices ? $stockChoices[0]['name'] : 'Not configured') ?></strong></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ========================================================================
     MODE 2: MANUAL STUDIO (6-Step Workspace)
     ======================================================================== -->
<div id="manualStudioWorkspace" class="<?= $initialMode === 'manual' ? '' : 'd-none' ?>">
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
                <span class="co-step-num">4</span><span>Timeline</span>
            </button>
            <button type="button" class="co-step-pill" data-step="5" role="tab" aria-selected="false">
                <span class="co-step-num">5</span><span>Branding</span>
            </button>
            <button type="button" class="co-step-pill" data-step="6" role="tab" aria-selected="false">
                <span class="co-step-num">6</span><span>Review</span>
            </button>
        </div>
    </div>
</div>

<div class="row g-3 align-items-start">
    <!-- Persistent Desktop Preview / Expandable Mobile Preview -->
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
                                <img id="renderPreviewLogo" <?= $previewLogoUrl ? 'src="' . e($previewLogoUrl) . '"' : 'hidden' ?> alt="Brand logo" class="co-preview-logo">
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
                    <h2 class="h6 fw-bold mb-0">Step 1 — Campaign Brief</h2>
                    <small class="text-muted">Set your campaign goal, audience, format, and featured products</small>
                </div>
                <span class="co-badge co-badge-indigo" id="step1FormatBadge"><?= e(aspect_ratios()[$ratio]) ?></span>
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
                    <div class="col-12">
                        <label for="campaignName" class="form-label small fw-semibold">Campaign Name *</label>
                        <input type="text" class="form-control" id="campaignName" maxlength="120" placeholder="e.g., Fresh Harvest Weekend Offer">
                    </div>

                    <div class="col-12">
                        <label for="campaignGoal" class="form-label small fw-semibold">Campaign Idea / Objective *</label>
                        <textarea class="form-control" id="campaignGoal" rows="3" data-objective-limit="<?= CAMPAIGN_OBJECTIVE_LIMIT ?>" required
                            aria-describedby="campaignGoalCount campaignGoalError" placeholder="e.g., Encourage new shoppers to place their first order"></textarea>
                        <div class="invalid-feedback" id="campaignGoalError"></div>
                        <div class="form-text text-end" id="campaignGoalCount">0 / <?= CAMPAIGN_OBJECTIVE_LIMIT ?> characters</div>
                    </div>

                    <!-- Visual Campaign Goal Cards (Synced with #campaignObjective) -->
                    <div class="col-12">
                        <label class="form-label small fw-semibold" for="campaignObjective">Campaign Goal Type</label>
                        <div class="co-goal-grid mb-2" id="manualGoalCards">
                            <?php foreach (campaign_types() as $key => $label): ?>
                                <button type="button" class="co-choice-card <?= $key === 'product_promotion' ? 'is-selected' : '' ?>" data-manual-goal="<?= e($key) ?>">
                                    <i class="bi <?= e($goalIcons[$key] ?? 'bi-stars') ?> text-primary"></i>
                                    <span class="small fw-semibold"><?= e($label) ?></span>
                                </button>
                            <?php endforeach; ?>
                        </div>
                        <select class="form-select visually-hidden" id="campaignObjective" data-select2="false" tabindex="-1" aria-hidden="true">
                            <?php foreach (campaign_types() as $key => $label): ?>
                                <option value="<?= e($key) ?>"<?= selected_option('product_promotion', $key) ?>><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Target Audience + Suggestion Chips -->
                    <div class="col-12">
                        <label for="targetAudience" class="form-label small fw-semibold">Target Audience</label>
                        <input type="text" class="form-control mb-2" id="targetAudience" maxlength="200" placeholder="e.g., Urban families, daily shoppers">
                        <div class="co-chip-list" id="manualAudienceChips">
                            <button type="button" class="co-chip-btn" data-manual-audience="Urban families &amp; home cooks">Urban families</button>
                            <button type="button" class="co-chip-btn" data-manual-audience="Busy working professionals">Working professionals</button>
                            <button type="button" class="co-chip-btn" data-manual-audience="Value-conscious online shoppers">Online shoppers</button>
                            <button type="button" class="co-chip-btn" data-manual-audience="Local retail &amp; business owners">Local businesses</button>
                        </div>
                    </div>

                    <!-- Language & Duration -->
                    <div class="col-12 col-md-6">
                        <label for="campaignLanguage" class="form-label small fw-semibold">Language</label>
                        <select class="form-select" id="campaignLanguage" data-select2="false">
                            <?php foreach (campaign_languages() as $key => $label): ?>
                                <option value="<?= e($key) ?>"><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12 col-md-6">
                        <label for="videoDuration" class="form-label small fw-semibold">Duration (sec)</label>
                        <div class="input-group">
                            <input type="number" class="form-control" id="videoDuration" min="15" max="90" step="1" value="<?= $duration ?>" aria-label="Video duration in seconds" aria-describedby="typicalDuration">
                            <span class="input-group-text bg-white small">sec</span>
                        </div>
                        <div class="d-flex flex-wrap gap-1 mt-1" id="manualDurationChips">
                            <?php foreach ($durationPresets as $secOption): ?>
                                <button type="button" class="co-chip-btn <?= $duration === $secOption ? 'is-active' : '' ?>" style="min-height:30px;padding:0.15rem 0.55rem;" data-manual-duration="<?= $secOption ?>"><?= $secOption ?>s</button>
                            <?php endforeach; ?>
                        </div>
                        <div class="form-text" id="typicalDuration">Recommended: <?= $typicalMin ?>–<?= $typicalMax ?> sec (Default: <?= $duration ?>s)</div>
                    </div>

                    <!-- Visual Aspect Ratio Cards (Synced with #aspectRatio) -->
                    <div class="col-12">
                        <label class="form-label small fw-semibold" for="aspectRatio">Aspect Ratio</label>
                        <div class="co-ratio-grid mb-1" id="manualRatioCards">
                            <?php foreach (aspect_ratios() as $key => $label):
                                $boxStyle = $key === '9:16' ? 'width:16px;height:26px;' : ($key === '1:1' ? 'width:22px;height:22px;' : 'width:28px;height:16px;');
                            ?>
                                <button type="button" class="co-choice-card <?= $ratio === $key ? 'is-selected' : '' ?>" data-manual-ratio="<?= e($key) ?>">
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="co-ratio-box" style="<?= $boxStyle ?>"></span>
                                        <div>
                                            <div class="small fw-bold"><?= e($key) ?></div>
                                            <div class="text-muted" style="font-size: 0.72rem;"><?= e($sizes[$key]) ?></div>
                                        </div>
                                    </div>
                                </button>
                            <?php endforeach; ?>
                        </div>
                        <select class="form-select visually-hidden" id="aspectRatio" data-select2="false" tabindex="-1" aria-hidden="true">
                            <?php foreach (aspect_ratios() as $key => $label): ?>
                                <option value="<?= e($key) ?>" data-size="<?= e($sizes[$key]) ?>"<?= selected_option($ratio, $key) ?>><?= e($label . ' (' . $sizes[$key]) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Searchable Product Picker with Thumbnails & Chips (Synced with #productSelection) -->
                    <div class="col-12">
                        <label for="manualProductSearch" class="form-label small fw-semibold">Featured Products <span class="text-muted fw-normal">(Optional · up to 5)</span></label>
                        <?php if ($products): ?>
                            <div id="manualSelectedProductChips" class="d-flex flex-wrap gap-2 mb-2"></div>
                            <div class="input-group input-group-sm mb-2">
                                <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                                <input type="search" class="form-control" id="manualProductSearch" placeholder="Search products by name...">
                            </div>
                            <div class="co-product-picker-dropdown mb-1" id="manualProductList">
                                <?php foreach ($products as $product):
                                    $pImg = (string) ($product['image'] ?? '');
                                ?>
                                    <button type="button" class="co-product-pick-row" data-manual-product-id="<?= e((string) $product['id']) ?>" data-pick-name="<?= e((string) $product['name']) ?>" data-pick-image="<?= e($pImg) ?>">
                                        <?php if ($pImg !== ''): ?>
                                            <img src="<?= e($pImg) ?>" alt="" class="co-product-pick-thumb" loading="lazy" referrerpolicy="no-referrer">
                                        <?php else: ?>
                                            <span class="co-product-pick-thumb d-inline-flex align-items-center justify-content-center text-muted"><i class="bi bi-box-seam"></i></span>
                                        <?php endif; ?>
                                        <span class="small fw-medium text-truncate flex-grow-1"><?= e((string) $product['name']) ?></span>
                                        <i class="bi bi-plus-circle text-primary flex-shrink-0" data-pick-icon></i>
                                    </button>
                                <?php endforeach; ?>
                            </div>
                            <select class="form-select visually-hidden" id="productSelection" data-select2="false" multiple size="3" aria-describedby="productSelectionHelp" tabindex="-1" aria-hidden="true">
                                <?php foreach ($products as $product): ?>
                                    <option value="<?= e((string) $product['id']) ?>"
                                        data-image="<?= e((string) ($product['image'] ?? '')) ?>"
                                        data-media="<?= e(json_encode($product['media'] ?? [], JSON_INVALID_UTF8_SUBSTITUTE)) ?>"><?= e((string) $product['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div id="productSelectionHelp" class="form-text">Selected products appear as chips above and feed into AI script &amp; media suggestions.</div>
                        <?php else: ?>
                            <p class="small mb-0"><a href="<?= e(app_url('libraries/products.php')) ?>">Browse the Product Library</a> or continue without products.</p>
                        <?php endif; ?>
                    </div>

                    <div class="col-12 col-md-6">
                        <label class="form-label small fw-semibold" for="campaignCta">Call to Action (CTA)</label>
                        <input type="text" class="form-control" id="campaignCta" maxlength="100" placeholder="e.g., Shop Now" value="<?= e($renderPrefs['cta']) ?>">
                    </div>

                    <!-- Optional Fields Collapsed by Default -->
                    <div class="col-12">
                        <details class="border rounded-3 p-3 bg-light">
                            <summary class="co-settings-summary small fw-semibold">
                                <i class="bi bi-sliders me-1"></i>Optional Brief Details (Platforms, Tone, Key Message &amp; Instructions)
                            </summary>
                            <div class="row g-3 mt-1">
                                <div class="col-12">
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
                                <div class="col-12 col-md-4">
                                    <label for="campaignTone" class="form-label small fw-semibold">Tone (Optional)</label>
                                    <input type="text" class="form-control" id="campaignTone" maxlength="100" placeholder="e.g., Warm and conversational">
                                </div>
                                <div class="col-12 col-md-4">
                                    <label for="keyMessage" class="form-label small fw-semibold">Key Message (Optional)</label>
                                    <input type="text" class="form-control" id="keyMessage" maxlength="400" placeholder="What should viewers remember?">
                                </div>
                                <div class="col-12 col-md-4">
                                    <label for="campaignBenefits" class="form-label small fw-semibold">Benefits (Optional)</label>
                                    <input type="text" class="form-control" id="campaignBenefits" maxlength="500" placeholder="e.g., Fast delivery and fair price">
                                </div>
                                <div class="col-12">
                                    <label for="campaignNotes" class="form-label small fw-semibold">Additional Instructions (Optional)</label>
                                    <textarea class="form-control" id="campaignNotes" rows="3" maxlength="2000" placeholder="Mention a seasonal offer, preferred opening hook, or other instructions."></textarea>
                                </div>
                            </div>
                        </details>
                    </div>
                </div>
            </div>
        </section>

        <!-- STEP 2: Script & Storyboard -->
        <section class="co-card co-step-panel d-none" data-step-panel="2">
            <div class="co-card-header">
                <div>
                    <h2 class="h6 fw-bold mb-0">Step 2 — Script &amp; Visual Storyboard</h2>
                    <small class="text-muted">Generate an AI script or write manually, then refine each scene</small>
                </div>
                <span class="co-badge co-badge-neutral" id="scriptApprovalBadge">Draft</span>
            </div>
            <div class="co-card-body">
                <form id="scriptGenerationForm" action="<?= e(app_url('videos/generate_script.php')) ?>" method="post" hidden>
                    <?php csrf_field(); ?>
                    <input type="hidden" name="generation_token" value="<?= e($generationToken) ?>">
                </form>

                <!-- AI Generation Bar -->
                <div class="p-3 rounded-3 border bg-light mb-3">
                    <div class="row g-2 align-items-end">
                        <div class="col-12 col-md-4">
                            <label class="form-label small fw-semibold mb-1" for="scriptProvider">AI Provider</label>
                            <select class="form-select form-select-sm" id="scriptProvider">
                                <option value="">Select configured provider</option>
                                <?php foreach ($providers as $provider): ?>
                                    <?php if ($provider['service_type'] === 'script'): ?>
                                        <option value="<?= (int) $provider['id'] ?>"><?= e($provider['name']) ?></option>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12 col-md-5">
                            <label class="form-label small fw-semibold mb-1" for="scriptModel">AI Model</label>
                            <select class="form-select form-select-sm" id="scriptModel">
                                <option value="">Select a model</option>
                                <?php foreach ($models as $model): ?>
                                    <option value="<?= (int) $model['id'] ?>" data-provider="<?= (int) $model['provider_id'] ?>"><?= e($model['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12 col-md-3">
                            <button type="button" class="btn btn-primary co-btn-primary btn-sm w-100" id="generateScriptBtn">
                                <i class="bi bi-magic me-1"></i>Generate Script
                            </button>
                        </div>
                    </div>
                    <p class="form-text mb-0 mt-2">
                        Generation sends your campaign brief to the selected provider and may incur charges.
                        <a href="<?= e(app_url('settings/api_configuration.php')) ?>">Provider settings</a>
                    </p>
                </div>

                <div id="generationStatus" class="alert small" role="status" aria-live="polite" hidden></div>

                <details class="mb-3 border rounded-3 p-2 px-3">
                    <summary class="co-settings-summary small fw-semibold">
                        <i class="bi bi-card-text me-1"></i>Prompt Template (Optional)
                    </summary>
                    <div class="pt-2">
                        <div class="d-flex justify-content-end mb-1">
                            <a class="small" href="<?= e(app_url('settings/prompt_templates.php')) ?>">Manage Templates</a>
                        </div>
                        <select class="form-select form-select-sm" id="promptTemplate">
                            <option value="">Use default marketing prompt</option>
                            <?php foreach ($templates as $template): ?>
                                <option value="<?= (int) $template['id'] ?>" data-campaign="<?= e($template['campaign_type']) ?>"
                                    data-instructions="<?= e($template['instructions']) ?>"><?= e($template['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <textarea id="promptInstructions" class="form-control form-control-sm mt-2" rows="3" aria-label="Template instructions" readonly hidden></textarea>
                    </div>
                </details>

                <div class="mb-3">
                    <div class="d-flex align-items-center justify-content-between mb-1">
                        <label for="scriptEditor" class="form-label small fw-semibold mb-0">Voiceover Script</label>
                        <span class="co-badge co-badge-neutral">Est. Read Time: <strong id="estScriptDuration" class="ms-1">0s</strong></span>
                    </div>
                    <textarea class="form-control" id="scriptEditor" rows="4" maxlength="8000" aria-describedby="manualNarrationTarget" placeholder="Write your marketing script here or click Generate Script above..."></textarea>
                    <div class="form-text" id="manualNarrationTarget"></div>
                    <div class="mt-2"><div id="manualScriptQuality" hidden></div></div>
                </div>

                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3 pb-3 border-bottom">
                    <div class="d-flex flex-wrap gap-2">
                        <button type="button" class="btn btn-primary co-btn-primary btn-sm" id="saveScriptDraft">
                            <i class="bi bi-save me-1"></i>Save Draft
                        </button>
                        <button type="button" class="btn btn-outline-success btn-sm" id="approveScriptBtn" aria-pressed="false">
                            <i class="bi bi-check2-circle me-1"></i>Approve Script
                        </button>
                        <button type="button" class="btn btn-outline-secondary btn-sm" id="regenerateScriptBtn">
                            <i class="bi bi-arrow-clockwise me-1"></i>Regenerate
                        </button>
                        <a href="<?= e(app_url('libraries/scripts.php')) ?>" class="btn btn-outline-secondary btn-sm">Script History</a>
                    </div>
                    <button type="button" class="btn btn-outline-primary btn-sm" id="addStoryboardSceneBtn">
                        <i class="bi bi-plus-lg me-1"></i>Add Scene
                    </button>
                </div>

                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                    <h3 class="small fw-bold text-uppercase text-muted mb-0">Visual Storyboard</h3>
                    <span class="text-muted" style="font-size: 0.72rem;" title="Future AI Creative Director labels: Hook, Problem, Product Introduction, Product Usage, Benefits, Emotional Connection, Call to Action">
                        Purposes: Hook · Problem · Product Intro · Usage · Benefits · Emotional · CTA
                    </span>
                </div>

                <template id="storyboardSceneTemplate">
                    <div class="co-scene-card">
                        <div class="d-flex gap-3 align-items-start">
                            <div class="co-scene-thumb-slot d-none d-sm-flex" data-storyboard-thumb>
                                <i class="bi bi-image fs-5 opacity-50"></i>
                                <span>No media</span>
                            </div>
                            <div class="flex-grow-1 min-width-0">
                                <div class="d-flex flex-wrap align-items-center justify-content-between mb-2 gap-2">
                                    <div class="d-flex flex-wrap align-items-center gap-2">
                                        <h4 class="small fw-bold mb-0" data-scene-title></h4>
                                        <span class="co-badge co-badge-neutral" title="AI Creative Director scene purpose will appear here once backend automation is added">Unassigned</span>
                                    </div>
                                    <button type="button" class="btn btn-outline-secondary btn-sm" data-regenerate-scene>
                                        <i class="bi bi-arrow-clockwise me-1"></i>Regenerate Scene
                                    </button>
                                </div>
                                <div class="row g-2 mb-2">
                                    <label class="col-4 col-sm-3 small fw-semibold">Seconds
                                        <input type="number" min="1" max="90" class="form-control form-control-sm mt-1" data-scene-field="duration_seconds">
                                    </label>
                                    <label class="col-8 col-sm-9 small fw-semibold">Subtitles / On-Screen Text
                                        <input type="text" maxlength="400" class="form-control form-control-sm mt-1" data-scene-field="on_screen_text" placeholder="Short caption in the campaign language">
                                    </label>
                                    <label class="col-12 small fw-semibold">Scene Narration
                                        <textarea rows="2" maxlength="1600" class="form-control form-control-sm mt-1" data-scene-field="narration" placeholder="What the voiceover says in this scene..."></textarea>
                                    </label>
                                </div>
                                <details class="border-top pt-2">
                                    <summary class="co-settings-summary small text-secondary fw-semibold">Visual Direction &amp; Media Keywords</summary>
                                    <div class="row g-2 mt-1">
                                        <label class="col-12 small">Visual Direction
                                            <textarea rows="2" maxlength="1200" class="form-control form-control-sm mt-1" data-scene-field="visual"></textarea>
                                        </label>
                                        <label class="col-12 small">Media Keywords (English)
                                            <input maxlength="255" class="form-control form-control-sm mt-1" data-scene-field="keywords">
                                        </label>
                                    </div>
                                </details>
                            </div>
                        </div>
                    </div>
                </template>
                <div id="storyboardList" class="d-flex flex-column gap-2">
                    <div class="co-scene-card">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="co-badge co-badge-indigo">Scene 1 (Opening)</span>
                            <span class="co-badge co-badge-neutral">Unassigned</span>
                        </div>
                        <input type="text" class="form-control form-control-sm" placeholder="Visual direction &amp; on-screen hook text...">
                    </div>
                    <div class="co-scene-card">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="co-badge co-badge-indigo">Scene 2 (Main Message)</span>
                            <span class="co-badge co-badge-neutral">Unassigned</span>
                        </div>
                        <input type="text" class="form-control form-control-sm" placeholder="Key features, freshness, or customer benefit...">
                    </div>
                    <div class="co-scene-card">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="co-badge co-badge-indigo">Scene 3 (Closing)</span>
                            <span class="co-badge co-badge-neutral">Unassigned</span>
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
                    <small class="text-muted">Saved brand profile, subtitle styling, background music, and transitions</small>
                </div>
                <a href="<?= e(app_url('settings/brand.php')) ?>" class="btn btn-outline-secondary btn-sm">Edit Brand Settings</a>
            </div>
            <div class="co-card-body">
                <!-- Saved Brand Summary Card -->
                <div class="p-3 rounded-3 border bg-light d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                    <div class="d-flex flex-wrap align-items-center gap-3">
                        <?php if (!empty($brand['logo_url'])): ?>
                            <img src="<?= e($brand['logo_url']) ?>" alt="Brand Logo" style="max-height:32px; max-width:96px; object-fit:contain;" referrerpolicy="no-referrer">
                        <?php endif; ?>
                        <div>
                            <div class="fw-bold small"><?= e($brand['business_name'] ?: 'No Business Name Configured') ?></div>
                            <div class="small text-muted d-flex flex-wrap align-items-center gap-2">
                                <span>Colors:</span>
                                <span class="d-inline-block rounded-circle border" style="width:14px;height:14px;background:<?= e($brand['primary_color'] ?: '#1E3A8A') ?>;" title="Primary color"></span>
                                <span class="d-inline-block rounded-circle border" style="width:14px;height:14px;background:<?= e($brand['secondary_color'] ?: '#4F46E5') ?>;" title="Secondary color"></span>
                                <?php if (!empty($brand['website_url'])): ?><span>&middot; <?= e($brand['website_url']) ?></span><?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <span class="co-badge co-badge-indigo">Saved Brand Default</span>
                </div>

                <div class="row g-3">
                    <!-- Visual Subtitle Style Cards (Synced with #subtitleStyle) -->
                    <div class="col-12">
                        <label class="form-label small fw-semibold" for="subtitleStyle">Subtitle Style</label>
                        <div class="co-style-grid mb-1" id="subtitleStyleCards">
                            <?php foreach (subtitle_styles() + ['none' => 'Disabled'] as $key => $label): ?>
                                <button type="button" class="co-choice-card <?= $renderPrefs['subtitle'] === $key ? 'is-selected' : '' ?>" data-subtitle-card="<?= e($key) ?>">
                                    <div class="co-subtitle-sample style-<?= e($key) ?>"><?= $key === 'none' ? 'Off' : 'Sample Text' ?></div>
                                    <span class="small fw-semibold"><?= e($label) ?></span>
                                </button>
                            <?php endforeach; ?>
                        </div>
                        <select class="form-select visually-hidden" id="subtitleStyle" data-select2="false" tabindex="-1" aria-hidden="true">
                            <?php foreach (subtitle_styles() + ['none' => 'Disabled'] as $key => $label): ?>
                                <option value="<?= e($key) ?>"<?= selected_option($renderPrefs['subtitle'], $key) ?>><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Visual Scene Transition Cards (Synced with #videoTransition) -->
                    <div class="col-12">
                        <label class="form-label small fw-semibold" for="videoTransition">Scene Transition</label>
                        <div class="co-ratio-grid mb-1" id="transitionCards">
                            <?php foreach (['crossfade' => ['Smooth Crossfade', 'bi-intersect'], 'cut' => ['Hard Cut', 'bi-scissors'], 'slide' => ['Slide Up', 'bi-arrow-up-square']] as $tKey => [$tLabel, $tIcon]): ?>
                                <button type="button" class="co-choice-card <?= $tKey === $renderPrefs['transition'] ? 'is-selected' : '' ?>" data-transition-card="<?= e($tKey) ?>">
                                    <div class="d-flex align-items-center gap-2">
                                        <i class="bi <?= e($tIcon) ?> text-primary"></i>
                                        <span class="small fw-semibold"><?= e($tLabel) ?></span>
                                    </div>
                                </button>
                            <?php endforeach; ?>
                        </div>
                        <select class="form-select visually-hidden" id="videoTransition" data-select2="false" tabindex="-1" aria-hidden="true">
                            <option value="crossfade"<?= selected_option($renderPrefs['transition'], 'crossfade') ?>>Smooth Crossfade</option>
                            <option value="cut"<?= selected_option($renderPrefs['transition'], 'cut') ?>>Hard Cut</option>
                            <option value="slide"<?= selected_option($renderPrefs['transition'], 'slide') ?>>Slide Up</option>
                        </select>
                    </div>

                    <div class="col-12 col-md-6">
                        <label class="form-label small fw-semibold" for="ctaText">Call to Action (CTA)</label>
                        <input type="text" class="form-control" id="ctaText" maxlength="100" placeholder="e.g., Shop Now" value="<?= e($renderPrefs['cta']) ?>">
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label small fw-semibold" for="ctaWebsite">Website URL Overlay</label>
                        <input type="url" class="form-control" id="ctaWebsite" maxlength="255" value="<?= e($renderPrefs['website']) ?>" placeholder="https://example.com">
                    </div>

                    <div class="col-12 col-md-6">
                        <label class="form-label small fw-semibold" for="brandProfileSelect">Business Brand Profile</label>
                        <select class="form-select" id="brandProfileSelect" data-select2="false">
                            <option value="default"><?= e($brand['business_name'] ?: 'Default Brand Profile') ?></option>
                        </select>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label small fw-semibold" for="bgMusicSelect">Background Music</label>
                        <select class="form-select" id="bgMusicSelect" data-select2="false">
                            <option value="">No background music</option>
                            <?php foreach ($musicTracks as $track): ?>
                                <option value="<?= (int) $track['id'] ?>"<?= selected_option($renderPrefs['music_id'], $track['id']) ?>><?= e($track['title']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <a class="form-text" href="<?= e(app_url('libraries/music.php')) ?>" target="_blank" rel="noopener">Manage licensed music</a>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label small fw-semibold d-flex justify-content-between" for="voiceVol">
                            <span>Voiceover Volume</span><span id="voiceVolVal"><?= (int) $renderPrefs['voice_volume'] ?>%</span>
                        </label>
                        <input type="range" class="form-range" min="1" max="100" value="<?= (int) $renderPrefs['voice_volume'] ?>" id="voiceVol">
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label small fw-semibold d-flex justify-content-between" for="musicVol">
                            <span>Music Volume</span><span id="musicVolVal"><?= (int) $renderPrefs['music_volume'] ?>%</span>
                        </label>
                        <input type="range" class="form-range" min="0" max="100" value="<?= (int) $renderPrefs['music_volume'] ?>" id="musicVol">
                    </div>
                </div>

                <details class="border rounded-3 p-3 mt-3">
                    <summary class="fw-semibold">Overlay and Subtitle Settings</summary>
                    <div class="row g-3 mt-1">
                        <?php settings_input('renderBusiness', 'Business name (Optional)', $renderPrefs['business'], 'text', 'maxlength="120"');
                        settings_select('renderLogo', 'Private logo image (Optional)', $renderPrefs['logo_id'], ['' => 'No logo'] + array_column($renderLogos, 'title', 'id'));
                        settings_select('renderLogoPosition', 'Logo position', $renderPrefs['logo_position'], ['top_left' => 'Top left','top_right' => 'Top right']);
                        settings_input('renderLogoSize', 'Logo size (% of shorter side)', $renderPrefs['logo_size'], 'number', 'min="8" max="25" required', 'Choose 8–25%.');
                        settings_select('renderCtaPosition', 'CTA position', $renderPrefs['cta_position'], ['top' => 'Top','bottom' => 'Bottom']);
                        settings_input('renderBrandSeconds', 'Opening overlay duration (seconds)', $renderPrefs['brand_seconds'], 'number', 'min="0" max="180" required', 'Use 0 to show overlays for the whole video.');
                        settings_select('renderSubtitleSource', 'When scene subtitles are blank', $renderPrefs['sub_source'], ['subtitle' => 'Require saved subtitle text', 'narration' => 'Use scene narration']);
                        settings_select('renderImageMotion', 'Image motion', $renderPrefs['motion'], ['still' => 'Still image', 'zoom' => 'Gentle zoom']); ?>
                        <div class="col-12 form-text">Upload a JPEG, PNG or WebP logo in <a href="<?= e(app_url('libraries/media.php')) ?>" target="_blank" rel="noopener">My Media</a>, then reopen the campaign to select it. QR codes require a configured QR encoder.</div>
                        <?php foreach (['BrandVisible' => ['branding','Show brand overlays'], 'WebsiteVisible' => ['website_visible','Show website text'], 'Qr' => ['qr','Show website QR code']] as $id => [$key, $label]): ?>
                            <label class="col-12 col-sm-6 d-flex align-items-center gap-2 co-render-confirm"><input class="form-check-input" type="checkbox" id="render<?= e($id) ?>"<?= $renderPrefs[$key] ? ' checked' : '' ?>><?= e($label) ?></label>
                        <?php endforeach; ?>
                    </div>
                </details>
                <p class="form-text mt-3">The browser preview shows the chosen scene, subtitle style and basic branding. Review the exported MP4 for motion, audio and overlays.</p>
                <div id="renderBrandNotice" hidden></div>
                <button type="button" class="btn btn-primary co-btn-primary" id="saveRenderPreferences">Save Branding and Audio</button>
            </div>
        </section>

        <!-- STEP 6: Final Review & Render -->
        <section class="co-card co-step-panel d-none" data-step-panel="6">
            <div class="co-card-header flex-wrap gap-2">
                <div>
                    <h2 class="h6 fw-bold mb-0">Step 6 — Final Review &amp; Render</h2>
                    <small class="text-muted">Verify campaign readiness, audio timing, branding, and costs</small>
                </div>
                <span class="co-badge co-badge-warning" id="step6ReadinessBadge">Incomplete</span>
            </div>
            <div class="co-card-body">
                <div class="row g-2 mb-3 small">
                    <div class="col-12 col-md-6">
                        <div class="p-3 rounded-3 bg-light border h-100">
                            <div class="text-muted" style="font-size:0.72rem;">Campaign &amp; Format</div>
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
                            <div class="text-muted" style="font-size:0.72rem;">Branding Readiness</div>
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

                <!-- Dynamic Readiness Checklist with Direct Step Links -->
                <div id="reviewChecklist" class="alert alert-warning small mb-3" role="status"></div>

                <?php include __DIR__ . '/../includes/render_panel.php'; ?>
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
</div><!-- /#manualStudioWorkspace -->

<script defer src="<?= e(asset_url('js/voiceover.js')) ?>"></script>
<script defer src="<?= e(asset_url('js/scene-media.js')) ?>"></script>
<?php include __DIR__ . '/../includes/render_review_modal.php'; ?>
<script defer src="<?= e(asset_url('js/auto-create.js')) ?>"></script>
<script defer src="<?= e(asset_url('js/campaign-draft.js')) ?>"></script>
<script defer src="<?= e(asset_url('js/script-review.js')) ?>"></script>
<script defer src="<?= e(asset_url('js/render.js')) ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var currentStep = 1;
    var totalSteps = 6;
    var stepNames = ['Campaign', 'Script', 'Voiceover', 'Timeline', 'Branding', 'Review'];
    var stepButtons = document.querySelectorAll('#studioStepper .co-step-pill');
    var stepPanels = document.querySelectorAll('.co-step-panel');
    var prevBtn = document.getElementById('prevStepBtn');
    var nextBtn = document.getElementById('nextStepBtn');
    var counterLabel = document.getElementById('stepCounterLabel');
    var mobileProgressLabel = document.getElementById('mobileStepProgressLabel');

    /* Creation Mode Switcher */
    var modeAutoBtn = document.getElementById('modeAutoBtn');
    var modeManualBtn = document.getElementById('modeManualBtn');
    var autoPanel = document.getElementById('aiAutoCreatePanel');
    var manualWorkspace = document.getElementById('manualStudioWorkspace');

    var autoController;
    var draftController;

    function switchCreationMode(mode) {
        if ((mode === 'auto') === !autoPanel.classList.contains('d-none')) return;
        var wasApproved = approveBtn.getAttribute('aria-pressed') === 'true';
        var content = draftContent();
        if (mode === 'manual') {
            applyDraftFields(content.fields);
            if (!scriptEditor.value.trim() && content.workflow.source === 'manual') {
                scriptEditor.value = content.workflow.manual_script;
                refreshScriptQuality();
            }
        } else {
            autoController.restore(content, wasApproved);
        }
        setCreationMode(mode);
        setApproved(wasApproved && matchesApprovedDraft(draftContent()));
        syncFinalReview();
    }

    function setCreationMode(mode) {
        var isAuto = mode === 'auto';
        if (modeAutoBtn) {
            modeAutoBtn.classList.toggle('is-selected', isAuto);
            modeAutoBtn.setAttribute('aria-selected', isAuto ? 'true' : 'false');
        }
        if (modeManualBtn) {
            modeManualBtn.classList.toggle('is-selected', !isAuto);
            modeManualBtn.setAttribute('aria-selected', !isAuto ? 'true' : 'false');
        }
        if (autoPanel) autoPanel.classList.toggle('d-none', !isAuto);
        if (manualWorkspace) manualWorkspace.classList.toggle('d-none', isAuto);
    }

    if (modeAutoBtn) modeAutoBtn.addEventListener('click', function () { switchCreationMode('auto'); });
    if (modeManualBtn) modeManualBtn.addEventListener('click', function () { switchCreationMode('manual'); });

    function goToStep(step) {
        currentStep = Math.max(1, Math.min(totalSteps, step));

        stepButtons.forEach(function (btn) {
            var s = parseInt(btn.getAttribute('data-step'), 10);
            btn.classList.toggle('active', s === currentStep);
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
    var logoSelect = document.getElementById('renderLogo');
    var brandVisible = document.getElementById('renderBrandVisible');
    var previewLogo = document.getElementById('renderPreviewLogo');
    function updatePreviewLogo() {
        previewLogo.hidden = !logoSelect.value || !brandVisible.checked;
        if (logoSelect.value) previewLogo.src = mediaFileEndpoint + '?id=' + encodeURIComponent(logoSelect.value);
        else previewLogo.removeAttribute('src');
    }
    logoSelect.addEventListener('change', updatePreviewLogo);
    brandVisible.addEventListener('change', updatePreviewLogo);
    updatePreviewLogo();
    var brandNameSaved = <?= json_encode($renderPrefs['business'] ?: '', JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE) ?>;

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

    function syncStoryboardThumbnails() {
        var cards = document.querySelectorAll('#storyboardList .co-scene-card');
        cards.forEach(function (card, index) {
            var slot = card.querySelector('[data-storyboard-thumb]');
            if (!slot) return;
            var s = wizardState.scenes[index];
            slot.replaceChildren();
            if (s && s.media_id) {
                var el = s.kind === 'video' ? document.createElement('video') : document.createElement('img');
                el.src = mediaFileEndpoint + '?id=' + encodeURIComponent(s.media_id);
                if (s.kind === 'video') { el.muted = true; el.preload = 'metadata'; }
                else { el.alt = s.title || ('Scene ' + (index + 1)); el.loading = 'lazy'; }
                slot.appendChild(el);
            } else {
                slot.innerHTML = '<i class="bi bi-image fs-5 opacity-50"></i><span>No media</span>';
            }
        });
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
        if (scene && scene.media_id) {
            previewEmptyState.hidden = true;
            var url = mediaFileEndpoint + '?id=' + encodeURIComponent(scene.media_id);
            var fitMode = scene.fit === 'crop' ? 'cover' : 'contain';
            var kind = scene.kind === 'video' ? 'video' : 'image';
            var existing = previewMediaLayer.firstElementChild;
            if (existing && existing.dataset.mediaId === String(scene.media_id) && existing.dataset.kind === kind) {
                existing.style.objectFit = fitMode;
                existing.style.objectPosition = 'center center';
            } else {
                previewMediaLayer.replaceChildren();
                var mediaEl = kind === 'video' ? document.createElement('video') : document.createElement('img');
                mediaEl.dataset.mediaId = String(scene.media_id);
                mediaEl.dataset.kind = kind;
                mediaEl.src = url;
                mediaEl.style.display = 'block';
                mediaEl.style.width = '100%';
                mediaEl.style.height = '100%';
                mediaEl.style.objectFit = fitMode;
                mediaEl.style.objectPosition = 'center center';
                if (kind === 'video') {
                    mediaEl.muted = true;
                    mediaEl.playsInline = true;
                    mediaEl.preload = 'auto';
                    mediaEl.addEventListener('loadeddata', function () {
                        var seekTo = Math.max(0.05, Number(scene.trim_start) || 0);
                        if (mediaEl.duration && seekTo < mediaEl.duration && mediaEl.currentTime < 0.01) {
                            try { mediaEl.currentTime = seekTo; } catch (e) {}
                        }
                    }, { once: true });
                } else {
                    mediaEl.alt = scene.title || 'Scene preview';
                }
                previewMediaLayer.appendChild(mediaEl);
            }
        } else {
            previewMediaLayer.replaceChildren();
            previewEmptyState.hidden = false;
            if (previewSceneCaption) {
                previewSceneCaption.textContent = scene ? 'Scene ' + (idx + 1) + ' has no media selected yet' : 'Select media in Step 4 to preview';
            }
        }

        var subText = scene ? (scene.subtitle || scene.narration || '').trim() : '';
        previewSubtitleBox.textContent = subText || 'Subtitles appear here';
        applySubtitleStyle();
        syncStoryboardThumbnails();
    }

    function syncStepCompletionIndicators(stepDoneMap) {
        stepButtons.forEach(function (btn) {
            var s = parseInt(btn.getAttribute('data-step'), 10);
            btn.classList.toggle('is-done', Boolean(stepDoneMap[s]));
        });
    }

    var renderBrandSaved = <?= json_encode($draftId !== null && $draftId !== false && $draftId > 0) ?>;
    function syncFinalReview() {
        var name = campaignName.value.trim() || 'Untitled Campaign';
        var goalVal = document.getElementById('campaignGoal').value.trim();
        var scriptVal = document.getElementById('scriptEditor').value.trim();
        var sec = Math.max(15, Math.min(90, parseInt(videoDuration.value || videoDuration.defaultValue, 10)));
        var selectedOpt = aspectRatio.selectedOptions[0];
        var size = selectedOpt && selectedOpt.dataset.size ? selectedOpt.dataset.size : '';
        var scenes = wizardState.scenes;
        var approvedCount = scenes.filter(function (s) { return s.media_id && Number(s.approved); }).length;
        var missingMedia = scenes.filter(function (s) { return !s.media_id; }).length;
        var unapprovedCount = scenes.filter(function (s) { return s.media_id && !Number(s.approved); }).length;

        var stepDoneMap = {
            1: Boolean(savedDraft && campaignName.value.trim() === (savedDraft.fields.campaign_name || '').trim()
                && goalVal === (savedDraft.fields.campaign_objective || '').trim() && goalVal),
            2: Boolean(scriptVal && document.getElementById('approveScriptBtn').getAttribute('aria-pressed') === 'true'),
            3: Boolean(wizardState.selectedVoice),
            4: Boolean(scenes.length && missingMedia === 0 && unapprovedCount === 0),
            5: Boolean(renderBrandSaved),
            6: false
        };
        stepDoneMap[4] = stepDoneMap[4] && Boolean(wizardState.planSaved);
        stepDoneMap[6] = Boolean(wizardState.renderSubmitted);
        syncStepCompletionIndicators(stepDoneMap);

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
        if (!campaignName.value.trim()) issues.push({ step: 1, msg: 'Enter a Campaign Name in Step 1.' });
        if (!goalVal) issues.push({ step: 1, msg: 'Enter a Campaign Objective in Step 1.' });
        if (!stepDoneMap[2]) issues.push({ step: 2, msg: 'Review and approve the saved script in Step 2.' });
        if (!wizardState.selectedVoice) issues.push({ step: 3, msg: 'Generate or select a voiceover in Step 3.' });
        if (!scenes.length) issues.push({ step: 4, msg: 'Add at least one scene in Step 4.' });
        if (missingMedia > 0) issues.push({ step: 4, msg: missingMedia + ' scene(s) in Step 4 still have missing media.' });
        if (unapprovedCount > 0) issues.push({ step: 4, msg: unapprovedCount + ' scene(s) in Step 4 are not approved yet.' });

        if (elBadge && elChecklist) {
            if (issues.length) {
                elBadge.className = 'co-badge co-badge-warning';
                elBadge.textContent = 'Incomplete';
                elChecklist.className = 'alert alert-warning small p-0 overflow-hidden mb-3';
                elChecklist.replaceChildren();
                var h = document.createElement('div');
                h.className = 'fw-semibold px-3 py-2 border-bottom';
                h.innerHTML = '<i class="bi bi-exclamation-triangle-fill me-1" aria-hidden="true"></i>Items Needed Before Rendering';
                elChecklist.appendChild(h);
                issues.forEach(function (item) {
                    var row = document.createElement('div');
                    row.className = 'co-checklist-item bg-white bg-opacity-50';
                    var textSpan = document.createElement('span');
                    textSpan.textContent = item.msg;
                    var goBtn = document.createElement('button');
                    goBtn.type = 'button';
                    goBtn.className = 'btn btn-outline-primary btn-sm flex-shrink-0';
                    goBtn.textContent = 'Go to Step ' + item.step;
                    goBtn.addEventListener('click', function () { goToStep(item.step); });
                    row.append(textSpan, goBtn);
                    elChecklist.appendChild(row);
                });
            } else {
                elBadge.className = 'co-badge co-badge-indigo';
                elBadge.textContent = 'Review saved campaign';
                elChecklist.className = 'alert alert-success small d-flex align-items-start gap-2 mb-3';
                elChecklist.innerHTML = '<i class="bi bi-check-circle-fill flex-shrink-0 mt-1" aria-hidden="true"></i><div><strong>Campaign specifications entered.</strong> Check the saved campaign before approving a render.</div>';
            }
        }
    }

    campaignName.addEventListener('input', function () {
        previewTitle.textContent = campaignName.value.trim() || 'Untitled Campaign';
        syncFinalReview();
    });
    document.getElementById('campaignGoal').addEventListener('input', syncFinalReview);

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
        document.querySelectorAll('[data-manual-ratio]').forEach(function (card) {
            card.classList.toggle('is-selected', card.getAttribute('data-manual-ratio') === aspectRatio.value);
        });
        syncFinalReview();
    });

    ctaText.addEventListener('input', function () {
        previewCtaBtn.textContent = ctaText.value.trim() || 'Call to Action';
        syncFinalReview();
    });
    campaignCta.addEventListener('input', function () {
        previewCtaBtn.textContent = ctaText.value.trim() || 'Call to Action';
        syncFinalReview();
    });
    if (subtitleStyleSelect) {
        subtitleStyleSelect.addEventListener('change', function () {
            document.querySelectorAll('[data-subtitle-card]').forEach(function (c) {
                c.classList.toggle('is-selected', c.getAttribute('data-subtitle-card') === subtitleStyleSelect.value);
            });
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
        wizardState.planSaved = Boolean(event.detail?.saved);
        if (typeof event.detail?.editedIndex === 'number' && event.detail.editedIndex >= 0 && event.detail.editedIndex < wizardState.scenes.length) {
            wizardState.previewIndex = event.detail.editedIndex;
        }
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
    /* Visual Step 1 & Step 5 Card Bindings */
    var scriptProvider = document.getElementById('scriptProvider');
    var scriptModel = document.getElementById('scriptModel');
    var campaign = document.getElementById('campaignObjective');
    var promptTemplate = document.getElementById('promptTemplate');
    var promptInstructions = document.getElementById('promptInstructions');

    document.querySelectorAll('[data-manual-goal]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            campaign.value = btn.getAttribute('data-manual-goal');
            campaign.dispatchEvent(new Event('change'));
        });
    });
    campaign.addEventListener('change', function () {
        document.querySelectorAll('[data-manual-goal]').forEach(function (btn) {
            btn.classList.toggle('is-selected', btn.getAttribute('data-manual-goal') === campaign.value);
        });
    });

    document.querySelectorAll('[data-manual-audience]').forEach(function (chip) {
        chip.addEventListener('click', function () {
            document.getElementById('targetAudience').value = chip.getAttribute('data-manual-audience');
        });
    });

    document.querySelectorAll('[data-manual-duration]').forEach(function (chip) {
        chip.addEventListener('click', function () {
            videoDuration.value = chip.getAttribute('data-manual-duration');
            videoDuration.dispatchEvent(new Event('input'));
        });
    });

    document.querySelectorAll('[data-manual-ratio]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            aspectRatio.value = btn.getAttribute('data-manual-ratio');
            aspectRatio.dispatchEvent(new Event('change'));
        });
    });

    document.querySelectorAll('[data-subtitle-card]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (!subtitleStyleSelect) return;
            subtitleStyleSelect.value = btn.getAttribute('data-subtitle-card');
            subtitleStyleSelect.dispatchEvent(new Event('change'));
        });
    });

    var videoTransition = document.getElementById('videoTransition');
    document.querySelectorAll('[data-transition-card]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (!videoTransition) return;
            videoTransition.value = btn.getAttribute('data-transition-card');
            document.querySelectorAll('[data-transition-card]').forEach(function (c) {
                c.classList.toggle('is-selected', c === btn);
            });
        });
    });

    /* Product Picker Sync (Auto & Manual -> #productSelection) */
    var productSelectEl = document.getElementById('productSelection');
    function syncProductPickersUI() {
        if (!productSelectEl) return;
        var selectedIds = Array.from(productSelectEl.selectedOptions).map(function (o) { return o.value; });
        var chipsTargets = [
            document.getElementById('manualSelectedProductChips'),
            document.getElementById('autoSelectedProductChips')
        ];
        chipsTargets.forEach(function (container) {
            if (!container) return;
            container.replaceChildren();
            Array.from(productSelectEl.selectedOptions).forEach(function (opt) {
                var chip = document.createElement('span');
                chip.className = 'co-product-chip';
                var imgUrl = opt.getAttribute('data-image') || '';
                if (imgUrl) {
                    var img = document.createElement('img');
                    img.src = imgUrl;
                    img.alt = '';
                    img.referrerPolicy = 'no-referrer';
                    chip.appendChild(img);
                }
                var txt = document.createElement('span');
                txt.className = 'text-truncate';
                txt.textContent = opt.textContent.trim();
                var rm = document.createElement('button');
                rm.type = 'button';
                rm.className = 'co-product-chip-remove';
                rm.setAttribute('aria-label', 'Remove ' + opt.textContent.trim());
                rm.innerHTML = '<i class="bi bi-x-lg"></i>';
                rm.addEventListener('click', function () {
                    opt.selected = false;
                    syncProductPickersUI();
                });
                chip.append(txt, rm);
                container.appendChild(chip);
            });
        });
        document.querySelectorAll('[data-manual-product-id], [data-pick-product-id]').forEach(function (row) {
            var pid = row.getAttribute('data-manual-product-id') || row.getAttribute('data-pick-product-id');
            var active = selectedIds.indexOf(pid) !== -1;
            row.classList.toggle('is-selected', active);
            var icon = row.querySelector('[data-pick-icon]');
            if (icon) {
                icon.className = active ? 'bi bi-check-circle-fill text-success flex-shrink-0' : 'bi bi-plus-circle text-primary flex-shrink-0';
            }
        });
    }

    function toggleProductSelection(pid) {
        if (!productSelectEl) return;
        var opt = Array.from(productSelectEl.options).find(function (o) { return o.value === pid; });
        if (!opt) return;
        if (!opt.selected && productSelectEl.selectedOptions.length >= 5) {
            if (window.CreativeOps && window.CreativeOps.toast) {
                window.CreativeOps.toast('You can select up to 5 featured products.', 'warning');
            }
            return;
        }
        opt.selected = !opt.selected;
        syncProductPickersUI();
    }

    document.querySelectorAll('[data-manual-product-id], [data-pick-product-id]').forEach(function (row) {
        row.addEventListener('click', function () {
            toggleProductSelection(row.getAttribute('data-manual-product-id') || row.getAttribute('data-pick-product-id'));
        });
    });

    function bindProductSearch(inputId, listId) {
        var inp = document.getElementById(inputId);
        var list = document.getElementById(listId);
        if (!inp || !list) return;
        inp.addEventListener('input', function () {
            var q = inp.value.trim().toLowerCase();
            list.querySelectorAll('.co-product-pick-row').forEach(function (row) {
                var name = (row.getAttribute('data-pick-name') || '').toLowerCase();
                row.hidden = q !== '' && name.indexOf(q) === -1;
            });
        });
    }
    bindProductSearch('manualProductSearch', 'manualProductList');
    bindProductSearch('autoProductSearch', 'autoProductList');

    function validateObjective(field, required) {
        var count = Array.from(field.value).length;
        var limit = Number(field.dataset.objectiveLimit);
        var message = count > limit ? 'Use up to ' + limit + ' characters.'
            : required && !field.value.trim() ? 'Enter a Campaign Idea / Objective.' : '';
        document.getElementById(field.id + 'Count').textContent = count.toLocaleString() + ' / ' + limit.toLocaleString() + ' characters';
        document.getElementById(field.id + 'Error').textContent = message;
        field.setCustomValidity(message);
        field.classList.toggle('is-invalid', Boolean(message));
        field.setAttribute('aria-invalid', message ? 'true' : 'false');
        return !message;
    }

    document.querySelectorAll('[data-objective-limit]').forEach(function (field) {
        field.addEventListener('input', function () { validateObjective(field, false); });
        validateObjective(field, false);
    });

    function showScriptDiagnostics(container, diagnostic) {
        if (!container || !diagnostic) return;
        var details = document.createElement('details');
        details.className = 'mt-2 text-break';
        var summary = document.createElement('summary');
        summary.textContent = 'Technical details';
        var list = document.createElement('ul');
        list.className = 'mb-0 mt-1 ps-3';
        var tokens = diagnostic.tokens || {};
        var unknown = 'Unavailable';
        var rows = [
            ['Operation', diagnostic.operation], ['Failure stage', diagnostic.stage], ['HTTP status', diagnostic.http_status],
            ['Request ID', diagnostic.request_id], ['Finish reason', diagnostic.finish_reason],
            ['Input tokens', tokens.input], ['Output tokens', tokens.output], ['Total tokens', tokens.total]
        ];
        if (diagnostic.curl_code) rows.push(['cURL error code', diagnostic.curl_code]);
        rows.forEach(function (row) {
            var item = document.createElement('li');
            item.textContent = row[0] + ': ' + (row[1] ?? unknown);
            list.appendChild(item);
        });
        (diagnostic.validation_errors || []).forEach(function (error) {
            var item = document.createElement('li');
            item.textContent = error;
            list.appendChild(item);
        });
        details.append(summary, list);
        container.appendChild(details);
    }

    var narrationProfiles = <?= json_encode($narrationProfiles, JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?>;
    var languageLabels = <?= json_encode($languageLabels, JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?>;

    function reviewNarration(mode, text, language, duration, includeScenes) {
        var profile = narrationProfiles[language] || narrationProfiles.en;
        var scenes = includeScenes && storyboardList ? Array.from(storyboardList.children).map(sceneValues) : [];
        var review = window.reviewScriptQuality(text, scenes, profile, languageLabels[language] || languageLabels.en, duration);
        document.getElementById(mode + 'NarrationTarget').textContent = duration > 0
            ? review.words + ' spoken words · Target about ' + review.minimum + '–' + review.maximum + ' for ' + duration + 's'
            : review.words + ' spoken words';
        var notice = document.getElementById(mode + 'ScriptQuality');
        var message = review.warnings.join(' ');
        if (notice.dataset.message !== message) {
            window.CreativeOps.renderAlert(notice, 'warning', message, 'Review Script Quality');
            notice.dataset.message = message;
        }
        return review.seconds;
    }

    /* AI Auto Create Controller */
    if (typeof window.initAutoCreateStudio === 'function') {
        autoController = window.initAutoCreateStudio({
            savedScripts: <?= json_encode($savedScriptsData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?>,
            models: <?= json_encode($models, JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE) ?>,
            languageLabels: languageLabels,
            defaultLang: <?= json_encode(array_key_first(campaign_languages()) ?: 'en') ?>,
            defaultDuration: <?= (int) $duration ?>,
            defaultRatio: <?= json_encode($ratio) ?>,
            getRecordedCost: function () { return wizardState.recordedVoiceCost; },
            applyFields: applyDraftFields,
            saveDraft: function (approve, text) { return saveDraft(approve, text); },
            triggerAiGenerate: function () { return generateScript(null, true); },
            reviewNarration: function (text, language, duration, includeScenes) {
                return reviewNarration('auto', text, language, duration, includeScenes);
            },
            estimateNarration: (text, language, duration) => window.reviewScriptQuality(text, [],
                narrationProfiles[language] || narrationProfiles.en, languageLabels[language] || languageLabels.en, duration).seconds,
            validateObjective: validateObjective,
            showDiagnostics: showScriptDiagnostics,
            switchToManual: function () {
                switchCreationMode('manual');
                goToStep(1);
            },
            onLoadSavedCopy: function (item) {
                storyboardList.textContent = '';
                if (Array.isArray(item.scenes)) item.scenes.forEach(addStoryboardScene);
            },
            onScriptSyncedToManual: function (approvedFlag) {
                updateScriptEstimate();
                setApproved(approvedFlag && matchesApprovedDraft(draftContent()));
                syncFinalReview();
            }
        });
    }

    applySubtitleStyle();
    syncFinalReview();
    syncProductPickersUI();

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
    var campaignLanguage = document.getElementById('campaignLanguage');
    var generating = false;

    function setApproved(approved) {
        var changed = approved !== (approveBtn.getAttribute('aria-pressed') === 'true');
        approveBtn.setAttribute('aria-pressed', approved ? 'true' : 'false');
        approvalBadge.textContent = approved ? 'Approved' : 'Draft';
        approvalBadge.className = approved ? 'co-badge co-badge-success' : 'co-badge co-badge-neutral';
        if (changed) document.dispatchEvent(new Event('studio:script-approval-changed'));
    }

    function refreshScriptQuality() {
        estimatedDuration.textContent = reviewNarration('manual', scriptEditor.value, campaignLanguage.value,
            Number(videoDuration.value), true) + 's';
    }

    function updateScriptEstimate() {
        refreshScriptQuality();
        setApproved(false);
        syncFinalReview();
    }

    approveBtn.addEventListener('click', function () {
        saveDraft(approveBtn.getAttribute('aria-pressed') !== 'true');
    });
    scriptEditor.addEventListener('input', function () {
        if (!manualWorkspace.classList.contains('d-none')) autoController.setSource('manual');
        updateScriptEstimate();
    });
    storyboardList.addEventListener('input', function () { refreshScriptQuality(); setApproved(false); syncFinalReview(); });
    campaignLanguage.addEventListener('change', refreshScriptQuality);
    videoDuration.addEventListener('input', refreshScriptQuality);

    function addStoryboardScene(scene) {
        var card = sceneTemplate.content.cloneNode(true);
        card.querySelector('[data-scene-title]').textContent = 'Scene ' + (storyboardList.children.length + 1);
        card.querySelectorAll('[data-scene-field]').forEach(function (field) {
            field.value = scene[field.dataset.sceneField] || '';
        });
        storyboardList.appendChild(card);
        syncStoryboardThumbnails();
    }

    addSceneBtn.addEventListener('click', function () {
        addStoryboardScene({});
        setApproved(false);
    });

    function showGenerationStatus(message, style, heading, diagnostic) {
        if (window.CreativeOps && window.CreativeOps.renderAlert) {
            window.CreativeOps.renderAlert(generationStatus, style, message, heading);
            showScriptDiagnostics(generationStatus.lastElementChild, diagnostic);
            return;
        }
        generationStatus.className = 'alert alert-' + style + ' small';
        generationStatus.textContent = heading ? heading + '. ' + message : message;
        showScriptDiagnostics(generationStatus, diagnostic);
        generationStatus.hidden = false;
    }

    var fields = {
        campaign_name: 'campaignName', campaign_type: 'campaignObjective', campaign_objective: 'campaignGoal',
        target_audience: 'targetAudience', language: 'campaignLanguage', tone: 'campaignTone',
        duration: 'videoDuration', aspect_ratio: 'aspectRatio', key_message: 'keyMessage', benefits: 'campaignBenefits',
        call_to_action: 'campaignCta', additional_instructions: 'campaignNotes',
        provider_id: 'scriptProvider', model_id: 'scriptModel', template_id: 'promptTemplate'
    };
    var draftId = <?= (int) $draftId ?>;
    var scriptVersion = <?= (int) $versionId ?>;
    var savedDraft = <?= json_encode($savedVersion, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
    var saveDraftButton = document.getElementById('saveScriptDraft');

    function sceneValues(card) {
        var scene = {};
        card.querySelectorAll('[data-scene-field]').forEach(function (input) {
            scene[input.dataset.sceneField] = input.value;
        });
        if (!Object.keys(scene).length) scene.visual = card.querySelector('input')?.value || '';
        return scene;
    }

    function draftContent() {
        var values = {};
        Object.keys(fields).forEach(function (key) { values[key] = document.getElementById(fields[key]).value; });
        var products = document.getElementById('productSelection');
        var mode = autoPanel.classList.contains('d-none') ? 'manual' : 'auto';
        if (mode === 'auto') Object.assign(values, autoController.briefFields());
        return {
            workflow: {...autoController.workflow(), mode: mode, step: currentStep},
            fields: values, script: scriptEditor.value,
            scenes: Array.from(storyboardList.children).map(sceneValues),
            products: products ? Array.from(products.selectedOptions).map(function (option) { return option.value; }) : []
        };
    }

    function matchesApprovedDraft(content) {
        if (!savedDraft?.approved || content.script !== savedDraft.script) return false;
        var keys = <?= json_encode(array_keys($approvalFields)) ?>;
        return keys.every(key => (content.fields[key] || '') === (savedDraft.fields[key] || ''))
            && JSON.stringify(content.products) === JSON.stringify(savedDraft.products || [])
            && content.scenes.length === savedDraft.scenes.length
            && content.scenes.every((scene, index) => Object.keys(scene).every(
                key => String(scene[key] ?? '') === String(savedDraft.scenes[index][key] ?? '')));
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
            if (manualText !== undefined && scriptEditor.value !== manualText) {
                scriptEditor.value = manualText;
                updateScriptEstimate();
            }
            var result = await draftController.save(approved ? 'approve' : 'version', manualText);
            if (result) showGenerationStatus(approved ? 'Approved version saved.' : 'Draft saved to Script History.', 'success');
            return result;
        } finally {
            saveDraftButton.disabled = false;
            approveBtn.disabled = false;
        }
    }

    function applyDraftFields(values) {
        var changed = new Set();
        Object.keys(fields).forEach(function (key) {
            var field = document.getElementById(fields[key]);
            if (typeof values[key] === 'string' && field.value !== values[key]) {
                field.value = values[key];
                changed.add(field);
            }
        });
        campaign.dispatchEvent(new Event('change'));
        updateModels();
        updateTemplates();
        [campaignName, objective, campaignCta, videoDuration].forEach(field => {
            if (changed.has(field)) field.dispatchEvent(new Event('input'));
        });
        if (changed.has(aspectRatio)) aspectRatio.dispatchEvent(new Event('change'));
    }

    function restoreDraft(content, approved) {
        if (!content.fields.aspect_ratio) content.fields.aspect_ratio = <?= json_encode($savedMediaPlan['aspect_ratio'] ?? $ratio) ?>;
        applyDraftFields(content.fields);
        var products = document.getElementById('productSelection');
        if (products && Array.isArray(content.products)) {
            Array.from(products.options).forEach(option => { option.selected = content.products.includes(option.value); });
            syncProductPickersUI();
        }
        scriptEditor.value = content.script;
        storyboardList.textContent = '';
        content.scenes.forEach(addStoryboardScene);
        autoController.restore(content, approved);
        if (!requestedStep && content.workflow?.mode) setCreationMode(content.workflow.mode);
        if (!autoPanel.classList.contains('d-none') && content.workflow?.auto_stage === 'review') {
            document.getElementById('autoScriptReviewPanel').scrollIntoView({block: 'start'});
        }
        goToStep(requestedStep || content.workflow?.step || (content.script.trim() ? 2 : 1));
        refreshScriptQuality();
        setApproved(approved);
        syncFinalReview();
    }

    var requestedStep = <?= ($requestedStepGet >= 1 && $requestedStepGet <= 6) ? (int) $requestedStepGet : 0 ?>;
    var loadedContent = <?= json_encode($loadedDraft, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
    if (loadedContent) restoreDraft(loadedContent, Boolean(loadedContent.approved));
    else if (requestedStep) goToStep(requestedStep);

    draftController = window.initCampaignDraft({
        key: <?= json_encode($workKey ?: bin2hex(random_bytes(16))) ?>,
        admin: <?= (int) $admin['id'] ?>,
        revision: <?= $workingRevision ?>,
        lastWrite: <?= json_encode($lastWrite) ?>,
        historical: <?= json_encode((bool) $historicalView) ?>,
        csrf: new FormData(generationForm).get('csrf_token'),
        endpoint: <?= json_encode(app_url('videos/save_script.php')) ?>,
        capture: draftContent,
        restore: (content, useSavedApproval) => restoreDraft(content, Boolean(useSavedApproval && loadedContent?.approved)),
        getId: () => draftId,
        newCampaign: () => {
            draftId = 0;
            scriptVersion = 0;
            savedDraft = null;
            setApproved(false);
            document.dispatchEvent(new CustomEvent('studio:new-copy'));
        },
        accept: (result, content, kind) => {
            draftId = result.id;
            if (kind === 'working') return;
            scriptVersion = result.version_id;
            savedDraft = {...content, approved: result.approved};
            var current = draftContent();
            setApproved(result.approved && ['fields', 'script', 'scenes', 'products'].every(
                field => JSON.stringify(current[field]) === JSON.stringify(content[field])));
            syncFinalReview();
            document.dispatchEvent(new CustomEvent('studio:script-saved', {detail: result}));
        }
    });
    ['input', 'change', 'click'].forEach(type => document.addEventListener(type, event => {
        if (event.target.closest('#aiAutoCreatePanel, #manualStudioWorkspace, #creationModeBar')
            && !event.target.closest('#saveCampaignDraft, #saveCampaignCopy, #saveScriptDraft, #approveScriptBtn, #reviewApproveBtn, #reviewSaveChangesBtn')) {
            queueMicrotask(draftController.change);
        }
    }));
    if (window.jQuery) window.jQuery('#autoAiProvider, #autoAiModel, #autoAiTemplate, #autoSavedScriptSelect, #scriptProvider, #scriptModel, #promptTemplate')
        .on('change', () => queueMicrotask(draftController.change));
    refreshScriptQuality();
    [campaignName, objective, videoDuration, aspectRatio].forEach(function (field) {
        field.addEventListener('input', function () { setApproved(false); syncFinalReview(); });
        field.addEventListener('change', function () { setApproved(false); syncFinalReview(); });
    });

    initStudioVoiceover({
        choices: <?= json_encode($voices, JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE) ?>,
        history: <?= json_encode($voiceHistory, JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE) ?>,
        languages: <?= json_encode(sarvam_languages(), JSON_HEX_TAG) ?>,
        defaultVoice: <?= (int) ($defaults['default_tts_voice'] ?? 0) ?>,
        version: <?= (int) $versionId ?>,
        getVersion: function () { return scriptVersion; },
        getDraftId: function () { return draftId; },
        isScriptApproved: function () { return approveBtn.getAttribute('aria-pressed') === 'true'; },
        rememberDraft: rememberDraft,
        saveDraft: saveDraft,
        scriptEditor: scriptEditor,
        duration: videoDuration,
        campaignName: campaignName,
        csrf: new FormData(generationForm).get('csrf_token')
    });

    initCampaignRender({
        endpoint: <?= json_encode(app_url('videos/render.php')) ?>,
        settings: <?= json_encode(app_url('settings/render.php')) ?>,
        csrf: new FormData(generationForm).get('csrf_token'),
        getDraft: () => draftId,
        hasPreferences: <?= json_encode($hasRenderPreferences) ?>,
        getCampaignCTA: () => campaignCta.value,
        getVersion: () => scriptVersion,
        approved: () => approveBtn.getAttribute('aria-pressed') === 'true',
        go: goToStep,
        updated: (job, brandSaved) => {
            wizardState.renderSubmitted = Boolean(job);
            renderBrandSaved = brandSaved;
            syncFinalReview();
        }
    });
    initSceneMedia({
        plan: <?= json_encode($savedMediaPlan, JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE) ?>,
        providers: <?= json_encode($stockChoices, JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE) ?>,
        voice: <?= json_encode(array_values(array_filter($voiceHistory, static fn ($clip) => (bool) $clip['selected']))[0] ?? null, JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE) ?>,
        peaksUrl: <?= json_encode(app_url('videos/voiceover_peaks.php')) ?>,
        preference: <?= json_encode($defaults['media_source'], JSON_HEX_TAG) ?>,
        repeat: <?= json_encode($defaults['media_repeat'], JSON_HEX_TAG) ?>,
        getDraftId: function () { return draftId; },
        getVersion: function () { return scriptVersion; },
        rememberDraft: rememberDraft,
        getContent: draftContent,
        getSavedContent: function () { return savedDraft; },
        ensureVersion: () => scriptVersion ? Promise.resolve(true) : saveDraft(false),
        duration: videoDuration,
        aspect: document.getElementById('aspectRatio'),
        campaignName: campaignName,
        csrf: new FormData(generationForm).get('csrf_token')
    });

    saveDraftButton.addEventListener('click', function () { saveDraft(false); });
    storyboardList.addEventListener('click', function (event) {
        var button = event.target.closest('[data-regenerate-scene]');
        if (button) generateScript(button.closest('.co-scene-card'));
    });

    async function generateScript(sceneCard, fromAuto) {
        if (generating) return;
        function reportFailure(result) {
            showGenerationStatus(result.error, 'danger', result.title, result.diagnostic);
            if (fromAuto) document.dispatchEvent(new CustomEvent('studio:ai-script-failed', {detail: result}));
        }
        if (!scriptProvider.value || !scriptModel.value) {
            reportFailure({title: 'AI Provider and Model Required', error: 'Choose an AI provider and model before generating.'});
            return;
        }
        if (!validateObjective(objective, true)) {
            if (!fromAuto) {
                goToStep(1);
                objective.focus();
            }
            return;
        }
        var products = document.getElementById('productSelection');
        var selection = products ? Array.from(products.selectedOptions) : [];
        if (selection.length > 5) {
            reportFailure({title: 'Too Many Products', error: 'Choose up to five products in the campaign brief.'});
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
        showGenerationStatus('Generating the script and storyboard…', 'loading');
        if (fromAuto) document.dispatchEvent(new Event('studio:ai-script-started'));
        try {
            if (!await draftController.save('working')) {
                reportFailure({title: 'Save Draft First', error: 'Save your campaign before sending the generation request.'});
                return;
            }
            var response = await fetch(generationForm.action, {method: 'POST', body: form, credentials: 'same-origin'});
            if (response.redirected || response.status === 403) {
                reloadRequired = true;
                reportFailure({title: 'Session Expired', error: 'Reload the wizard and sign in again.'});
                return;
            }
            var result = await response.json();
            if (result.generation_token) generationToken.value = result.generation_token;
            if (!response.ok) {
                reloadRequired = response.status === 409;
                result.error = result.error || 'The provider could not generate this draft.';
                reportFailure(result);
                return;
            }
            if (sceneCard) {
                sceneCard.querySelectorAll('[data-scene-field]').forEach(function (field) {
                    field.value = result.scenes[0][field.dataset.sceneField];
                });
            } else {
                if (!fromAuto) autoController.setSource('ai');
                scriptEditor.value = result.script;
                storyboardList.textContent = '';
                result.scenes.forEach(addStoryboardScene);
                if (fromAuto) document.dispatchEvent(new CustomEvent('studio:ai-script-generated', {detail: result}));
            }
            updateScriptEstimate();
            draftController.change();
            showGenerationStatus(sceneCard ? 'Scene replaced. Review it and save the draft.' : 'Script and storyboard ready. Review and save your draft.', 'success');
        } catch (error) {
            reloadRequired = true;
            var catchMsg = 'The response could not be read. Your draft is still here. Reload before submitting another request.';
            reportFailure({title: 'Generation Response Unreadable', error: catchMsg});
        } finally {
            generating = false;
            generateButton.disabled = reloadRequired;
            regenerateButton.disabled = reloadRequired;
            if (fromAuto) document.dispatchEvent(new CustomEvent('studio:ai-script-finished', {detail: {reloadRequired: reloadRequired}}));
        }
    }

    generateButton.addEventListener('click', function () { generateScript(null); });
    regenerateButton.addEventListener('click', function () { generateScript(null); });
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
