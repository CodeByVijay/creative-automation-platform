<?php
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}
?>
<section class="co-card co-step-panel d-none" data-step-panel="3" id="voiceoverPanel"
    data-action-url="<?= e(app_url('videos/voiceover.php')) ?>"
    data-audio-url="<?= e(app_url('videos/voiceover_audio.php')) ?>"
    data-wizard-url="<?= e(app_url('videos/create.php')) ?>">
    <div class="co-card-header flex-wrap gap-2">
        <h2 class="h6 fw-bold mb-0">Step 3 — AI Voiceover</h2>
        <a href="<?= e(app_url('libraries/voices.php')) ?>" class="btn btn-outline-secondary">Voice Library</a>
    </div>
    <div class="co-card-body">
        <div class="row g-3">
            <div class="col-12 col-md-6">
                <label class="form-label small fw-semibold" for="voiceSource">Narration Source</label>
                <select class="form-select" id="voiceSource" data-select2="false">
                    <option value="manual">Manual script</option>
                    <?php if ($scriptChoices): ?><option value="saved">Saved script</option><?php endif; ?>
                </select>
            </div>
            <div class="col-12 col-md-6" id="savedVoiceScriptField" hidden>
                <label class="form-label small fw-semibold" for="savedVoiceScript">Saved Script Version</label>
                <div class="d-flex flex-wrap gap-2">
                    <div class="flex-fill" style="min-width: 0">
                        <select class="form-select" id="savedVoiceScript" data-select2="true">
                            <?php foreach ($scriptChoices as $script): ?>
                            <option value="<?= (int) $script['id'] ?>" data-draft="<?= (int) $script['draft_id'] ?>"<?= selected_option($versionId, $script['id']) ?>>
                                <?= e($script['title'] . ' · Version #' . $script['id']) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="button" class="btn btn-outline-secondary" id="loadVoiceScript">Load</button>
                </div>
            </div>
            <div class="col-12">
                <label class="form-label small fw-semibold" for="voiceText">Voiceover Text</label>
                <textarea class="form-control" id="voiceText" rows="5"></textarea>
                <div class="d-flex flex-wrap justify-content-between gap-1">
                    <p class="form-text mb-1" id="voiceSourceNote"></p>
                    <p class="form-text mb-1" id="voiceCharacterCount" aria-live="polite"></p>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-outline-secondary" id="copyWizardScript">Use Step 2 Text</button>
                    <button type="button" class="btn btn-outline-secondary" id="saveManualVoiceScript">Save Manual Draft</button>
                </div>
            </div>
            <?php if ($voices): ?>
                <?php foreach (['voiceProvider' => 'Provider', 'voiceModel' => 'Model', 'voiceLangFilter' => 'Language'] as $id => $label): ?>
                <div class="col-12 col-md-4">
                    <label class="form-label small fw-semibold" for="<?= e($id) ?>"><?= e($label) ?></label>
                    <select class="form-select" id="<?= e($id) ?>" data-select2="false"></select>
                </div>
                <?php endforeach; ?>
                <div class="col-12 col-sm-4">
                    <label class="form-label small fw-semibold" for="voiceGenderFilter">Gender</label>
                    <select class="form-select" id="voiceGenderFilter" data-select2="false">
                        <option value="">All genders</option>
                        <option value="female">Female</option>
                        <option value="male">Male</option>
                        <option value="neutral">Neutral</option>
                    </select>
                </div>
                <div class="col-12 col-sm-8">
                    <label class="form-label small fw-semibold" for="voiceChoice">Voice</label>
                    <select class="form-select" id="voiceChoice" data-select2="true"></select>
                </div>
                <div class="col-6 col-sm-3">
                    <label class="form-label small fw-semibold" for="voiceSpeed">Speaking Speed</label>
                    <input class="form-control" type="number" id="voiceSpeed" min="0.5" max="2" step="0.01" value="1">
                </div>
                <div class="col-6 col-sm-3" id="voicePitchField" hidden>
                    <label class="form-label small fw-semibold" for="voicePitch">Pitch</label>
                    <input class="form-control" type="number" id="voicePitch" step="0.01" placeholder="Default">
                </div>
                <div class="col-6 col-sm-3" id="voiceTemperatureField" hidden>
                    <label class="form-label small fw-semibold" for="voiceTemperature">Temperature</label>
                    <input class="form-control" type="number" id="voiceTemperature" step="0.01" placeholder="Default">
                </div>
                <div class="col-6 col-sm-3" id="voiceLoudnessField">
                    <label class="form-label small fw-semibold" for="voiceLoudness">Loudness</label>
                    <input class="form-control" type="number" id="voiceLoudness" min="0.1" max="2.5" step="0.01" placeholder="Default">
                </div>
                <div class="col-12">
                    <p class="small mb-2" id="voiceCost" aria-live="polite"></p>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="button" class="btn btn-primary co-btn-primary" id="generateVoiceover">Generate Voiceover</button>
                        <button type="button" class="btn btn-outline-primary" id="previewVoiceover">Preview Voice</button>
                    </div>
                </div>
            <?php else: ?>
                <div class="col-12"><p class="alert alert-light border mb-0">Enable a compatible Text-to-Speech provider and add a voice in the Voice Library to generate audio.</p></div>
            <?php endif; ?>
            <div class="col-12">
                <div id="selectedVoiceoverSummary" class="alert alert-warning small d-flex align-items-start gap-2 mb-0" role="status">
                    <i class="bi bi-exclamation-triangle-fill flex-shrink-0 mt-1" aria-hidden="true"></i>
                    <div><strong>No voiceover selected.</strong> Generate or select a ready voiceover below before moving to Step 4 and Step 6.</div>
                </div>
            </div>
            <div class="col-12" id="voiceoverStatus" role="status" hidden></div>
            <div class="col-12" id="voicePreview" hidden>
                <h3 class="h6 mb-2">Voice Preview</h3>
                <audio controls preload="metadata" class="w-100"></audio>
            </div>
            <div class="col-12">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                    <h3 class="h6 mb-0">Voiceover History</h3>
                    <button type="button" class="btn btn-outline-secondary" id="refreshVoiceHistory" hidden>Refresh History</button>
                </div>
                <div id="voiceHistory"></div>
            </div>
        </div>
    </div>
</section>
