<?php
require_once __DIR__ . '/../includes/marketing_prompt.php';
$admin = require_admin();
$db = main_database();
$types = campaign_types();
$recommendedPrompt = recommended_marketing_prompt();
$defaultPromptError = false;
$id = $_SERVER['REQUEST_METHOD'] === 'POST' ? 0 : record_id();
$error = '';
$template = ['name' => '', 'campaign_type' => 'customer_acquisition', 'instructions' => '', 'active' => 1];
$query = $db->prepare("SELECT name, campaign_type, instructions, active FROM prompt_templates WHERE id=? AND campaign_type<>'default_marketing'");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $id = record_id();
    try {
        $action = post_value('action');
        if ($action === 'save_default') {
            $instructions = setting_text('default_instructions', 'Default marketing instructions', 12000);
            $db->beginTransaction();
            // The setting's primary key serializes the first save as well as subsequent edits.
            $db->prepare("INSERT INTO app_settings (setting_key, setting_value) VALUES ('marketing_prompt_template_id', '')
                ON DUPLICATE KEY UPDATE setting_key=setting_key")->execute();
            $current = marketing_prompt_template($db, app_settings($db), true);
            if (!$current) {
                $db->prepare("INSERT INTO prompt_templates (name, campaign_type, instructions)
                    VALUES ('Default Marketing Prompt', 'default_marketing', ?)")->execute([$instructions]);
                $defaultId = (int) $db->lastInsertId();
                $db->prepare("UPDATE app_settings SET setting_value=? WHERE setting_key='marketing_prompt_template_id'")
                    ->execute([$defaultId]);
                audit_change($db, (int) $admin['id'], 'created', 'prompt_template', $defaultId, ['instructions']);
            } elseif ($current['instructions'] !== $instructions) {
                $db->prepare('UPDATE prompt_templates SET instructions=? WHERE id=?')->execute([$instructions, $current['id']]);
                audit_change($db, (int) $admin['id'], 'updated', 'prompt_template', (int) $current['id'], ['instructions']);
            }
            $db->commit();
            flash_success('Default marketing prompt saved.');
            redirect_to('settings/prompt_templates.php#defaultMarketingPrompt');
        }
        if ($action === 'enable' || $action === 'disable') {
            $db->beginTransaction();
            $lock = $db->prepare("SELECT active FROM prompt_templates WHERE id=? AND campaign_type<>'default_marketing' FOR UPDATE");
            $lock->execute([$id]);
            $current = $lock->fetch(PDO::FETCH_ASSOC);
            if (!$current) {
                throw new InvalidArgumentException('Template could not be found.');
            }
            $nextActive = $action === 'enable' ? 1 : 0;
            if ((int) $current['active'] !== $nextActive) {
                $db->prepare('UPDATE prompt_templates SET active = ? WHERE id = ?')->execute([$nextActive, $id]);
                audit_change($db, (int) $admin['id'], $nextActive ? 'enabled' : 'disabled', 'prompt_template', $id, ['active']);
            }
            $db->commit();
            flash_success('Prompt template ' . ($nextActive ? 'enabled' : 'disabled') . '.');
            redirect_to('settings/prompt_templates.php');
        }

        $values = [
            'name' => setting_text('name', 'Template name', 120),
            'campaign_type' => setting_choice('campaign_type', 'campaign type', $types),
            'instructions' => setting_text('instructions', 'Instructions', 12000),
            'active' => checked_setting('active'),
        ];
        $db->beginTransaction();
        if ($id) {
            $lock = $db->prepare("SELECT name, campaign_type, instructions, active FROM prompt_templates WHERE id=? AND campaign_type<>'default_marketing' FOR UPDATE");
            $lock->execute([$id]);
            $previous = $lock->fetch(PDO::FETCH_ASSOC);
            if (!$previous) {
                throw new InvalidArgumentException('Template could not be found.');
            }
            $changed = changed_fields($previous, $values);
            if ($changed) {
                $save = $db->prepare('UPDATE prompt_templates SET name = ?, campaign_type = ?, instructions = ?, active = ? WHERE id = ?');
                $save->execute(array_merge(array_values($values), [$id]));
            }
            $savedId = $id;
        } else {
            $save = $db->prepare('INSERT INTO prompt_templates (name, campaign_type, instructions, active) VALUES (?, ?, ?, ?)');
            $save->execute(array_values($values));
            $savedId = (int) $db->lastInsertId();
            $changed = array_keys($values);
        }
        if ($changed) {
            audit_change($db, (int) $admin['id'], $id ? 'updated' : 'created', 'prompt_template', $savedId, $changed);
        }
        $db->commit();
        flash_success('Prompt template saved.');
        redirect_to('settings/prompt_templates.php');
    } catch (Throwable $exception) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        $error = settings_error($exception);
        $defaultPromptError = $action === 'save_default';
    }
}
if ($id) {
    $query->execute([$id]);
    $template = $query->fetch(PDO::FETCH_ASSOC);
    if (!$template) {
        http_response_code(404);
        exit('Template not found.');
    }
}
if ($error !== '' && post_value('action') === '') {
    $template['name'] = post_value('name');
    $template['instructions'] = post_value('instructions');
    $submittedType = post_value('campaign_type');
    if (isset($types[$submittedType])) {
        $template['campaign_type'] = $submittedType;
    }
    $template['active'] = checked_setting('active');
}
$requestedType = $_GET['type'] ?? '';
$filterType = is_string($requestedType) && isset($types[$requestedType]) ? $requestedType : '';
if ($filterType !== '') {
    $list = $db->prepare('SELECT id, name, campaign_type, active FROM prompt_templates WHERE campaign_type = ? ORDER BY name, id');
    $list->execute([$filterType]);
} else {
    $list = $db->prepare("SELECT id, name, campaign_type, active FROM prompt_templates WHERE campaign_type<>'default_marketing' ORDER BY name, id");
    $list->execute();
}
$templates = $list->fetchAll(PDO::FETCH_ASSOC);
$defaultInstructions = $defaultPromptError ? post_value('default_instructions')
    : (marketing_prompt_template($db, app_settings($db))['instructions'] ?? $recommendedPrompt);
$pageTitle = 'Prompt Templates';
$pageSubtitle = 'Reusable script and storyboard instructions by campaign category';
$activePage = 'set_prompts';
include __DIR__ . '/../includes/header.php';
settings_alert($error);
?>
<div class="co-card mb-4" id="defaultMarketingPrompt">
    <div class="co-card-header flex-wrap gap-2">
        <h2 class="h6 fw-bold mb-0">Default Marketing Prompt</h2>
        <button type="button" class="btn btn-outline-secondary btn-sm" id="resetDefaultMarketingPrompt">Reset to Recommended Defaults</button>
    </div>
    <div class="co-card-body">
        <form method="post" action="<?= e(app_url('settings/prompt_templates.php#defaultMarketingPrompt')) ?>">
            <?php csrf_field(); ?>
            <input type="hidden" name="action" value="save_default">
            <input type="hidden" name="id" value="0">
            <label for="defaultMarketingInstructions" class="form-label small fw-semibold">Marketing Instructions *</label>
            <textarea class="form-control<?= $defaultPromptError ? ' is-invalid' : '' ?>" id="defaultMarketingInstructions"
                name="default_instructions" required maxlength="12000" rows="10" aria-describedby="defaultMarketingHelp<?= $defaultPromptError ? ' defaultMarketingError' : '' ?>"><?= e($defaultInstructions) ?></textarea>
            <?php if ($defaultPromptError): ?>
                <div class="invalid-feedback" id="defaultMarketingError"><?= e($error) ?></div>
            <?php endif; ?>
            <div class="form-text" id="defaultMarketingHelp">These instructions apply to every AI script. Campaign templates add guidance for a specific ad. Use up to 12,000 characters. Studio fills in {{language}}, {{writing_system}}, {{duration}}, {{minimum_words}} and {{maximum_words}} when they appear here.</div>
            <button type="submit" class="btn btn-primary co-btn-primary mt-3"><i class="bi bi-check2 me-1"></i>Save Default Prompt</button>
        </form>
    </div>
</div>
<div class="row g-4">
    <div class="col-12 col-lg-6">
        <div class="co-card">
            <div class="co-card-header flex-wrap gap-2">
                <h2 class="h6 fw-bold mb-0">Saved Templates (<?= count($templates) ?>)</h2>
                <div class="d-flex flex-wrap gap-2">
                    <form method="get" class="d-flex gap-1">
                        <select name="type" class="form-select form-select-sm" onchange="this.form.submit()" aria-label="Filter by campaign category">
                            <option value="">All Categories</option>
                            <?php foreach ($types as $key => $label): ?>
                                <option value="<?= e($key) ?>"<?= selected_option($filterType, $key) ?>><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </form>
                    <a class="btn btn-sm btn-outline-secondary" href="<?= e(app_url('settings/prompt_templates.php#templateForm')) ?>">New</a>
                </div>
            </div>
            <div class="co-card-body">
                <?php if (!$templates): ?>
                    <?php render_empty_state('bi-file-earmark-text', 'No prompt templates found', 'Create a reusable template for AI script and storyboard generation.'); ?>
                <?php endif; ?>
                <?php foreach ($templates as $row): ?>
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 py-2 border-bottom">
                        <div class="text-break">
                            <div class="fw-semibold"><?= e($row['name']) ?></div>
                            <div class="small text-muted"><?= e($types[$row['campaign_type']]) ?></div>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <span class="co-badge <?= $row['active'] ? 'co-badge-success' : 'co-badge-neutral' ?>"><?= $row['active'] ? 'Active' : 'Inactive' ?></span>
                            <form method="post" class="m-0">
                                <?php csrf_field(); ?>
                                <input type="hidden" name="action" value="<?= $row['active'] ? 'disable' : 'enable' ?>">
                                <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-outline-secondary"><?= $row['active'] ? 'Disable' : 'Enable' ?></button>
                            </form>
                            <a class="btn btn-sm btn-outline-secondary" href="<?= e(app_url('settings/prompt_templates.php?edit=' . $row['id'] . '#templateForm')) ?>">Edit</a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <div class="col-12 col-lg-6" id="templateForm">
        <div class="co-card">
            <div class="co-card-header">
                <h2 class="h6 fw-bold mb-0"><?= $id ? 'Edit Template' : 'New Template' ?></h2>
                <?php if ($id): ?>
                    <a href="<?= e(app_url('settings/prompt_templates.php')) ?>" class="btn btn-sm btn-outline-secondary">Cancel</a>
                <?php endif; ?>
            </div>
            <div class="co-card-body">
                <form class="row g-3" method="post">
                    <?php csrf_field(); ?>
                    <input type="hidden" name="id" value="<?= $id ?>">
                    <div class="col-12 p-3 rounded-3 bg-light border">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-1">
                            <label class="form-label small fw-semibold mb-0" for="templatePreset">Quick-Start Template Preset (Optional)</label>
                            <button type="button" class="btn btn-outline-secondary btn-sm" id="resetTemplatePresetBtn">Reset to Sample</button>
                        </div>
                        <select class="form-select" id="templatePreset" data-select2="false">
                            <option value="">-- Choose a preset to prefill sample instructions --</option>
                            <option value="product_promotion">Product Promotion (Hook -> Benefits -> Offer -> CTA)</option>
                            <option value="brand_awareness">Brand Awareness (Story -> Trust -> Brand Values -> CTA)</option>
                            <option value="problem_solution">Problem &amp; Solution (Pain Point -> Product Fix -> CTA)</option>
                            <option value="festival">Festival Campaign (Festive Greeting -> Featured Products -> CTA)</option>
                        </select>
                        <div class="form-text">Fills editable instructions using Studio placeholders without overwriting saved templates.</div>
                    </div>
                    <?php
                    settings_input('name', 'Template Name *', $template['name'], 'text', 'maxlength="120" required placeholder="e.g., 35s Fresh Produce Reel"');
                    settings_select('campaign_type', 'Campaign Category *', $template['campaign_type'], $types);
                    ?>
                    <div class="col-12">
                        <label class="form-label small fw-semibold" for="instructions">Script &amp; Storyboard Instructions *</label>
                        <textarea class="form-control" id="instructions" name="instructions" rows="8" maxlength="12000" required placeholder="Define hook style, scene pacing (Hook -> Product -> CTA), tone, and structured storyboard output rules..."><?= e($template['instructions']) ?></textarea>
                        <div class="form-text">Add guidance for this campaign alongside the default marketing prompt. Studio fills in placeholders with the selected campaign details.</div>
                        <details class="mt-2">
                            <summary class="co-settings-summary small fw-semibold">Available Placeholders</summary>
                            <dl class="small mb-0">
                                <?php foreach (script_placeholders() as $placeholder => $description): ?>
                                    <dt><code>{{<?= e($placeholder) ?>}}</code></dt>
                                    <dd><?= e($description) ?></dd>
                                <?php endforeach; ?>
                            </dl>
                        </details>
                    </div>
                    <?php settings_active((bool) $template['active'], 'Enable Template'); ?>
                    <div class="col-12 d-flex flex-wrap gap-2">
                        <button type="submit" class="btn btn-primary co-btn-primary"><i class="bi bi-check2 me-1"></i>Save Template</button>
                        <?php if ($id): ?>
                            <a href="<?= e(app_url('settings/prompt_templates.php')) ?>" class="btn btn-outline-secondary">Cancel</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var defaultInstructions = document.getElementById('defaultMarketingInstructions');
    if (defaultInstructions.classList.contains('is-invalid')) defaultInstructions.focus();
    document.getElementById('resetDefaultMarketingPrompt').addEventListener('click', function () {
        if (confirm('Fill in the recommended marketing prompt? Your saved prompt changes when you click Save Default Prompt.')) {
            defaultInstructions.value = <?= json_encode($recommendedPrompt, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        }
    });
    var presetSelect = document.getElementById('templatePreset');
    var resetBtn = document.getElementById('resetTemplatePresetBtn');
    var samples = {
        product_promotion: {
            name: 'Product Promotion — {{duration}}s Reel',
            campaign_type: 'product_promotion',
            instructions: 'Create a {{duration}}-second {{language}} marketing video for {{business_name}} targeting {{target_audience}}.\nHighlight these products: {{products}}.\nKey benefits: {{benefits}}.\nStructure: 3s attention hook, 2-3 product highlight scenes, and close with "{{call_to_action}}".'
        },
        brand_awareness: {
            name: 'Brand Story — {{duration}}s',
            campaign_type: 'brand_awareness',
            instructions: 'Write a warm {{duration}}-second {{language}} brand story for {{business_name}}.\nGoal: {{campaign_objective}} for {{target_audience}}.\nWeave in {{benefits}} naturally and end with "{{call_to_action}}".'
        },
        problem_solution: {
            name: 'Problem & Solution — {{duration}}s',
            campaign_type: 'problem_solution',
            instructions: 'Open with a relatable everyday problem faced by {{target_audience}}.\nIntroduce {{products}} from {{business_name}} as the simple solution.\nKeep it {{duration}} seconds in {{language}}, emphasizing {{benefits}}, and finish with "{{call_to_action}}".'
        },
        festival: {
            name: 'Festival Special — {{duration}}s',
            campaign_type: 'festival',
            instructions: 'Create an upbeat {{duration}}-second {{language}} festive campaign for {{business_name}}.\nFeature {{products}} and {{benefits}} for {{target_audience}}.\nEnd with a clear "{{call_to_action}}".'
        }
    };
    function applySample() {
        var s = samples[presetSelect.value];
        if (!s) return;
        if (!document.getElementById('name').value) document.getElementById('name').value = s.name;
        document.getElementById('campaign_type').value = s.campaign_type;
        document.getElementById('instructions').value = s.instructions;
    }
    if (presetSelect) presetSelect.addEventListener('change', applySample);
    if (resetBtn) {
        resetBtn.addEventListener('click', function () {
            var key = presetSelect.value || 'product_promotion';
            if (confirm('Replace the instructions box with the sample template? Click Save Template to persist.')) {
                presetSelect.value = key;
                document.getElementById('campaign_type').value = samples[key].campaign_type;
                document.getElementById('instructions').value = samples[key].instructions;
            }
        });
    }
});
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>
