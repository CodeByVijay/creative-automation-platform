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
        <div>
            <h2 class="h6 fw-bold mb-0">Step 3 — AI Voiceover</h2>
            <small class="text-muted">Choose a voice, preview the tone, and generate narration audio</small>
        </div>
        <a href="<?= e(app_url('libraries/voices.php')) ?>" class="btn btn-outline-secondary btn-sm">Voice Library</a>
    </div>
    <div class="co-card-body">
        <div class="row g-3">
            <!-- Selected Voiceover Banner -->
            <div class="col-12">
                <div id="selectedVoiceoverSummary" class="alert alert-warning small d-flex align-items-start gap-2 mb-0" role="status">
                    <i class="bi bi-exclamation-triangle-fill flex-shrink-0 mt-1" aria-hidden="true"></i>
                    <div><strong>No voiceover selected.</strong> Generate or select a ready voiceover below before moving to Step 4 and Step 6.</div>
                </div>
            </div>

            <!-- Narration Source & Script -->
            <div class="col-12 col-md-5">
                <label class="form-label small fw-semibold" for="voiceSource">Narration Source</label>
                <select class="form-select" id="voiceSource" data-select2="false">
                    <option value="manual">Manual script</option>
                    <?php if ($scriptChoices): ?><option value="saved">Saved script</option><?php endif; ?>
                </select>
            </div>
            <div class="col-12 col-md-7" id="savedVoiceScriptField" hidden>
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
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-1">
                    <label class="form-label small fw-semibold mb-0" for="voiceText">Voiceover Script</label>
                    <span class="small text-muted" id="voiceCharacterCount" aria-live="polite"></span>
                </div>
                <textarea class="form-control" id="voiceText" rows="4" placeholder="Write or paste the narration to convert into speech..."></textarea>
                <p class="form-text mb-2" id="voiceSourceNote"></p>
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm" id="copyWizardScript">
                        <i class="bi bi-arrow-down-circle me-1"></i>Use Step 2 Text
                    </button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" id="saveManualVoiceScript">
                        <i class="bi bi-bookmark me-1"></i>Save Manual Draft
                    </button>
                </div>
            </div>

            <?php if ($voices): ?>
                <!-- Visual Voice Cards -->
                <div class="col-12">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                        <div>
                            <div class="form-label small fw-semibold mb-0">Select a Voice</div>
                            <div class="text-muted" style="font-size: 0.75rem;">Tap a voice card to choose it, or filter by language and gender</div>
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <select class="form-select form-select-sm" id="voiceLangFilter" data-select2="false" aria-label="Filter by language" style="width: auto; min-width: 120px;"></select>
                            <select class="form-select form-select-sm" id="voiceGenderFilter" data-select2="false" aria-label="Filter by gender" style="width: auto; min-width: 115px;">
                                <option value="">All genders</option>
                                <option value="female">Female</option>
                                <option value="male">Male</option>
                                <option value="neutral">Neutral</option>
                            </select>
                        </div>
                    </div>

                    <div id="voiceCardGrid" class="co-voice-grid mb-2" role="radiogroup" aria-label="Available voices"></div>

                    <!-- Hidden/Advanced Select2 Voice Choice kept synced for JS & accessibility -->
                    <div class="visually-hidden">
                        <label for="voiceChoice">Voice</label>
                        <select class="form-select" id="voiceChoice" data-select2="false"></select>
                    </div>
                </div>

                <!-- Advanced Voice Settings (Collapsed by Default) -->
                <div class="col-12">
                    <details class="border rounded-3 p-3 bg-light">
                        <summary class="co-settings-summary fw-semibold small">
                            <i class="bi bi-sliders me-1"></i>Advanced Voice Settings (Provider, Model, Speed &amp; Prosody)
                        </summary>
                        <div class="row g-3 mt-1">
                            <div class="col-12 col-md-6">
                                <label class="form-label small fw-semibold" for="voiceProvider">TTS Provider</label>
                                <select class="form-select" id="voiceProvider" data-select2="false"></select>
                            </div>
                            <div class="col-12 col-md-6">
                                <label class="form-label small fw-semibold" for="voiceModel">TTS Model</label>
                                <select class="form-select" id="voiceModel" data-select2="false"></select>
                            </div>
                            <div class="col-6 col-sm-3">
                                <label class="form-label small fw-semibold" for="voiceSpeed">Speaking Speed</label>
                                <input class="form-control" type="number" id="voiceSpeed" min="0.5" max="2" step="0.01" value="1">
                                <div class="form-text">0.5–2.0 (1.0 normal)</div>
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
                        </div>
                    </details>
                </div>

                <!-- Generation Cost & Actions -->
                <div class="col-12">
                    <div class="p-3 rounded-3 border bg-light d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <div>
                            <div class="small fw-semibold">Voiceover Generation</div>
                            <p class="small text-muted mb-0" id="voiceCost" aria-live="polite"></p>
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <button type="button" class="btn btn-outline-primary" id="previewVoiceover">
                                <i class="bi bi-volume-up me-1"></i>Preview Voice
                            </button>
                            <button type="button" class="btn btn-primary co-btn-primary" id="generateVoiceover">
                                <i class="bi bi-mic-fill me-1"></i>Generate Voiceover
                            </button>
                        </div>
                    </div>
                </div>
            <?php else: ?>
                <div class="col-12">
                    <div class="alert alert-light border small mb-0">
                        Enable a compatible Text-to-Speech provider in <a href="<?= e(app_url('settings/api_configuration.php')) ?>">API Configuration</a> and add a voice in the <a href="<?= e(app_url('libraries/voices.php')) ?>">Voice Library</a> to generate audio.
                    </div>
                </div>
            <?php endif; ?>

            <div class="col-12" id="voiceoverStatus" role="status" hidden></div>

            <div class="col-12" id="voicePreview" hidden>
                <div class="p-3 rounded-3 border bg-light">
                    <h3 class="h6 mb-2"><i class="bi bi-headphones me-1 text-primary"></i>Voice Preview</h3>
                    <audio controls preload="metadata" class="w-100"></audio>
                </div>
            </div>

            <div class="col-12">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                    <h3 class="h6 fw-bold mb-0">Generated Voiceovers</h3>
                    <button type="button" class="btn btn-outline-secondary btn-sm" id="refreshVoiceHistory" hidden>
                        <i class="bi bi-arrow-clockwise me-1"></i>Refresh History
                    </button>
                </div>
                <div id="voiceHistory"></div>
            </div>
        </div>
    </div>
</section>
