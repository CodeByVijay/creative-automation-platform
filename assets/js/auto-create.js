/**
 * CreativeOps Studio — AI Auto Create UI Controller (v0.3.1)
 * Manages flexible script sources, mandatory script review/approval,
 * provider failure fallback, post-approval revision warnings, and workflow progress.
 */
(function () {
    'use strict';

    window.initAutoCreateStudio = function (cfg) {
        var savedScripts = Array.isArray(cfg.savedScripts) ? cfg.savedScripts : [];
        var modelsData = Array.isArray(cfg.models) ? cfg.models : [];
        var languageLabels = cfg.languageLabels || {};

        var state = {
            source: 'ai',
            stage: 'brief',
            lang: cfg.defaultLang || 'en',
            duration: Number(cfg.defaultDuration) || 35,
            goal: 'product_promotion',
            ratio: cfg.defaultRatio || '9:16',
            selectedSavedVersion: null,
            approved: false,
            reapprovalRequired: false,
            scriptReady: false,
            providerFailed: false,
            generating: false,
            reloadRequired: false,
            versionLabel: 'Working Draft',
            lastSavedApprovedText: ''
        };

        var el = {
            briefCard: document.getElementById('autoBriefCard'),
            campaignName: document.getElementById('autoCampaignName'),
            campaignIdea: document.getElementById('autoCampaignIdea'),
            audience: document.getElementById('autoTargetAudience'),
            customDuration: document.getElementById('autoCustomDuration'),
            tone: document.getElementById('autoTone'),
            cta: document.getElementById('autoCta'),
            notes: document.getElementById('autoNotes'),

            aiProvider: document.getElementById('autoAiProvider'),
            aiModel: document.getElementById('autoAiModel'),
            aiTemplate: document.getElementById('autoAiTemplate'),
            defaultProviderSummary: document.getElementById('autoDefaultProviderSummary'),

            sourceAiPanel: document.getElementById('autoSourceAiPanel'),
            sourceManualPanel: document.getElementById('autoSourceManualPanel'),
            sourceSavedPanel: document.getElementById('autoSourceSavedPanel'),
            manualScript: document.getElementById('autoManualScript'),
            manualCharCount: document.getElementById('autoManualCharCount'),
            manualEstDuration: document.getElementById('autoManualEstDuration'),

            savedSelect: document.getElementById('autoSavedScriptSelect'),
            savedMetaBadges: document.getElementById('autoSavedMetaBadges'),
            savedPreviewWrap: document.getElementById('autoSavedScriptPreviewWrap'),
            savedPreview: document.getElementById('autoSavedScriptPreview'),
            switchManualFromEmpty: document.getElementById('autoSwitchToManualFromEmpty'),

            actionBtn: document.getElementById('aiAutoCreateBtn'),
            actionBtnLabel: document.getElementById('aiAutoCreateBtnLabel'),
            transferBtn: document.getElementById('transferToManualBtn'),
            statusNotice: document.getElementById('aiAutoStatusNotice'),

            fallbackBox: document.getElementById('autoProviderFallbackBox'),
            fallbackTitle: document.getElementById('autoFallbackTitle'),
            fallbackMessage: document.getElementById('autoFallbackMessage'),
            generationDiagnostics: document.getElementById('autoGenerationDiagnostics'),
            fallbackRetryBtn: document.getElementById('autoFallbackRetryBtn'),
            fallbackManualBtn: document.getElementById('autoFallbackManualBtn'),
            fallbackSavedBtn: document.getElementById('autoFallbackSavedBtn'),

            reviewPanel: document.getElementById('autoScriptReviewPanel'),
            reviewApprovalBadge: document.getElementById('reviewApprovalBadge'),
            reviewRevisionWarning: document.getElementById('reviewRevisionWarning'),
            reviewCampaignMeta: document.getElementById('reviewCampaignMeta'),
            reviewSourceMeta: document.getElementById('reviewSourceMeta'),
            reviewProviderMeta: document.getElementById('reviewProviderMeta'),
            reviewVersionMeta: document.getElementById('reviewVersionMeta'),
            reviewCharCount: document.getElementById('reviewCharCount'),
            reviewEstDuration: document.getElementById('reviewEstDuration'),
            reviewTargetDuration: document.getElementById('reviewTargetDuration'),
            reviewEstCostMeta: document.getElementById('reviewEstCostMeta'),
            reviewRecordedCostMeta: document.getElementById('reviewRecordedCostMeta'),
            reviewScriptEditor: document.getElementById('reviewScriptEditor'),
            reviewActionStatus: document.getElementById('reviewActionStatus'),

            reviewEditScriptBtn: document.getElementById('reviewEditScriptBtn'),
            reviewSaveChangesBtn: document.getElementById('reviewSaveChangesBtn'),
            reviewEditBriefBtn: document.getElementById('reviewEditBriefBtn'),
            reviewRegenerateBtn: document.getElementById('reviewRegenerateBtn'),
            reviewApproveBtn: document.getElementById('reviewApproveBtn')
        };

        function formatInr(amount) {
            return '₹' + Number(amount || 0).toLocaleString('en-IN', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 4
            });
        }

        function showAlert(container, tone, message, heading) {
            if (!container) return;
            if (window.CreativeOps && window.CreativeOps.renderAlert) {
                window.CreativeOps.renderAlert(container, tone, message, heading);
                return;
            }
            container.hidden = !message;
            container.textContent = message || '';
        }

        function hasConfiguredAi() {
            return Boolean(el.aiProvider && el.aiProvider.value && el.aiModel && el.aiModel.value);
        }

        function filterAiModels() {
            if (!el.aiProvider || !el.aiModel) return;
            var pid = el.aiProvider.value;
            Array.from(el.aiModel.options).slice(1).forEach(function (opt) {
                var ok = pid === '' || opt.getAttribute('data-provider') === pid;
                opt.disabled = !ok;
                opt.hidden = !ok;
                if (!ok && opt.selected) el.aiModel.value = '';
            });
            if (window.jQuery && window.jQuery(el.aiModel).data('select2')) {
                window.jQuery(el.aiModel).trigger('change.select2');
            }
            syncReviewMetadata();
        }

        function setWorkflowStepStatus(stepNum, statusKey, labelText) {
            var row = document.querySelector('#autoWorkflowList [data-wf-step="' + stepNum + '"]');
            var badge = document.querySelector('#autoWorkflowList [data-wf-badge="' + stepNum + '"]');
            if (!row || !badge) return;
            row.classList.remove('is-completed', 'is-awaiting', 'is-failed');
            badge.className = 'co-status-pill';
            if (statusKey === 'completed') {
                row.classList.add('is-completed');
                badge.classList.add('co-status-completed');
            } else if (statusKey === 'awaiting') {
                row.classList.add('is-awaiting');
                badge.classList.add('co-status-awaiting');
            } else if (statusKey === 'failed') {
                row.classList.add('is-failed');
                badge.classList.add('co-status-failed');
            } else if (statusKey === 'action') {
                row.classList.add('is-awaiting');
                badge.classList.add('co-status-action');
            } else if (statusKey === 'processing') {
                badge.classList.add('co-status-processing');
            } else {
                badge.classList.add('co-status-pending');
            }
            badge.textContent = labelText;
        }

        function syncWorkflowProgress() {
            var hasBrief = Boolean(el.campaignIdea && el.campaignIdea.value.trim());
            var hasScript = Boolean(el.reviewScriptEditor && el.reviewScriptEditor.value.trim());

            setWorkflowStepStatus(1, hasBrief ? 'completed' : 'pending', hasBrief ? 'Completed' : 'Pending');

            if (state.generating) {
                setWorkflowStepStatus(2, 'processing', 'Processing');
            } else if (state.providerFailed && state.source === 'ai') {
                setWorkflowStepStatus(2, 'failed', 'Failed');
            } else if (hasScript) {
                setWorkflowStepStatus(2, 'completed', 'Completed');
            } else {
                setWorkflowStepStatus(2, 'pending', 'Pending');
            }

            if (state.reapprovalRequired) {
                setWorkflowStepStatus(3, 'action', 'Action Required');
            } else if (state.approved) {
                setWorkflowStepStatus(3, 'completed', 'Completed');
            } else {
                setWorkflowStepStatus(3, 'awaiting', 'Awaiting Approval');
            }
        }

        function syncReviewMetadata() {
            var cName = el.campaignName ? el.campaignName.value.trim() : '';
            var cIdea = el.campaignIdea ? el.campaignIdea.value.trim() : '';
            if (el.reviewCampaignMeta) {
                if (cName && cIdea) el.reviewCampaignMeta.textContent = cName + ' — ' + cIdea;
                else el.reviewCampaignMeta.textContent = cName || cIdea || 'Not entered yet';
            }

            var sourceLabels = {
                ai: 'Generate with AI',
                manual: 'My Own Script (Manual)',
                saved: 'Saved Script Library'
            };
            if (el.reviewSourceMeta) {
                el.reviewSourceMeta.textContent = sourceLabels[state.source] || 'Generate with AI';
            }

            if (el.reviewProviderMeta) {
                if (state.source === 'ai') {
                    var pName = el.aiProvider && el.aiProvider.selectedOptions[0] ? el.aiProvider.selectedOptions[0].textContent.trim() : '';
                    var mName = el.aiModel && el.aiModel.selectedOptions[0] ? el.aiModel.selectedOptions[0].textContent.trim() : '';
                    el.reviewProviderMeta.textContent = (el.aiProvider && el.aiProvider.value && el.aiModel && el.aiModel.value)
                        ? (pName + ' · ' + mName)
                        : 'Not configured';
                } else {
                    el.reviewProviderMeta.textContent = 'Not used (' + (state.source === 'manual' ? 'Manual' : 'Saved') + ')';
                }
            }

            if (el.reviewVersionMeta) {
                el.reviewVersionMeta.textContent = state.versionLabel;
            }
            if (el.reviewTargetDuration) {
                el.reviewTargetDuration.textContent = state.duration + 's';
            }

            var scriptText = el.reviewScriptEditor ? el.reviewScriptEditor.value : '';
            if (el.reviewCharCount) el.reviewCharCount.textContent = String(scriptText.length);
            var readTime = cfg.reviewNarration(scriptText, state.lang, state.duration, Boolean(scriptText.trim()));
            if (el.reviewEstDuration) el.reviewEstDuration.textContent = readTime + 's';

            if (el.reviewEstCostMeta) {
                if (state.source === 'ai' && el.aiModel && el.aiModel.value) {
                    var mObj = modelsData.find(function (m) { return String(m.id) === String(el.aiModel.value); });
                    if (mObj && (mObj.input_inr_per_million !== null || mObj.output_inr_per_million !== null)) {
                        el.reviewEstCostMeta.textContent = 'Metered by model rates';
                    } else {
                        el.reviewEstCostMeta.textContent = 'Not configured on model';
                    }
                } else {
                    el.reviewEstCostMeta.textContent = state.source === 'ai' ? 'Not available' : '₹0.00 (No AI script call)';
                }
            }

            if (el.reviewRecordedCostMeta && cfg.getRecordedCost) {
                el.reviewRecordedCostMeta.textContent = formatInr(cfg.getRecordedCost());
            }

            if (el.reviewRegenerateBtn) {
                var canRegen = hasConfiguredAi();
                el.reviewRegenerateBtn.disabled = !canRegen || state.generating || state.reloadRequired;
                el.reviewRegenerateBtn.title = canRegen
                    ? 'Regenerate script using configured AI provider'
                    : 'Configure an active AI script provider and model first';
            }
            if (el.actionBtn) el.actionBtn.disabled = state.generating || (state.source === 'ai' && state.reloadRequired);
            if (el.fallbackRetryBtn) el.fallbackRetryBtn.disabled = state.generating || state.reloadRequired;

            if (el.reviewApprovalBadge) {
                if (state.reapprovalRequired) {
                    el.reviewApprovalBadge.className = 'co-badge co-badge-warning';
                    el.reviewApprovalBadge.textContent = 'Re-approval Required';
                } else if (state.approved) {
                    el.reviewApprovalBadge.className = 'co-badge co-badge-success';
                    el.reviewApprovalBadge.textContent = 'Approved';
                } else {
                    el.reviewApprovalBadge.className = 'co-badge co-badge-warning';
                    el.reviewApprovalBadge.textContent = 'Awaiting Approval';
                }
            }

            if (el.reviewRevisionWarning) {
                el.reviewRevisionWarning.classList.toggle('d-none', !state.reapprovalRequired);
            }

            syncWorkflowProgress();
        }

        function setScriptSource(newSource) {
            state.source = newSource;
            document.querySelectorAll('#autoScriptSourceCards [data-script-source]').forEach(function (card) {
                var active = card.getAttribute('data-script-source') === newSource;
                card.classList.toggle('is-selected', active);
                card.setAttribute('aria-checked', active ? 'true' : 'false');
            });

            if (el.sourceAiPanel) el.sourceAiPanel.classList.toggle('d-none', newSource !== 'ai');
            if (el.sourceManualPanel) el.sourceManualPanel.classList.toggle('d-none', newSource !== 'manual');
            if (el.sourceSavedPanel) el.sourceSavedPanel.classList.toggle('d-none', newSource !== 'saved');

            if (el.actionBtnLabel) {
                el.actionBtnLabel.textContent = newSource === 'ai'
                    ? 'Generate & Review Script'
                    : 'Load into Script Review';
            }
            if (newSource !== 'ai' && el.fallbackBox) {
                el.fallbackBox.classList.add('d-none');
            }
            syncReviewMetadata();
        }

        document.querySelectorAll('#autoScriptSourceCards [data-script-source]').forEach(function (card) {
            card.addEventListener('click', function () {
                setScriptSource(card.getAttribute('data-script-source'));
            });
        });

        /* Duration chips + custom input */
        function setDuration(val, fromInput) {
            var num = parseInt(val, 10);
            var valid = !isNaN(num) && num >= 15 && num <= 90;
            if (el.customDuration) {
                el.customDuration.classList.toggle('is-invalid', !valid);
                if (!fromInput && valid) el.customDuration.value = String(num);
            }
            if (valid) {
                state.duration = num;
            }
            document.querySelectorAll('#autoDurationChips [data-duration-value]').forEach(function (c) {
                c.classList.toggle('is-active', valid && Number(c.getAttribute('data-duration-value')) === num);
            });
            syncReviewMetadata();
        }

        document.querySelectorAll('#autoDurationChips [data-duration-value]').forEach(function (chip) {
            chip.addEventListener('click', function () {
                setDuration(chip.getAttribute('data-duration-value'), false);
            });
        });

        if (el.customDuration) {
            el.customDuration.addEventListener('input', function () {
                setDuration(el.customDuration.value, true);
            });
        }

        /* Campaign brief chips & cards */
        document.querySelectorAll('#autoIdeaChips [data-idea]').forEach(function (chip) {
            chip.addEventListener('click', function () {
                if (el.campaignIdea) {
                    el.campaignIdea.value = chip.getAttribute('data-idea') || '';
                    el.campaignIdea.dispatchEvent(new Event('input'));
                }
                var g = chip.getAttribute('data-goal');
                if (g) {
                    state.goal = g;
                    document.querySelectorAll('#autoGoalCards [data-goal-value]').forEach(function (c) {
                        c.classList.toggle('is-selected', c.getAttribute('data-goal-value') === g);
                    });
                }
                syncReviewMetadata();
            });
        });

        document.querySelectorAll('#autoGoalCards [data-goal-value]').forEach(function (card) {
            card.addEventListener('click', function () {
                state.goal = card.getAttribute('data-goal-value');
                document.querySelectorAll('#autoGoalCards [data-goal-value]').forEach(function (c) {
                    c.classList.toggle('is-selected', c === card);
                });
            });
        });

        document.querySelectorAll('#autoAudienceChips [data-audience]').forEach(function (chip) {
            chip.addEventListener('click', function () {
                if (el.audience) el.audience.value = chip.getAttribute('data-audience') || '';
            });
        });

        document.querySelectorAll('#autoLanguageChips [data-lang-value]').forEach(function (chip) {
            chip.addEventListener('click', function () {
                state.lang = chip.getAttribute('data-lang-value');
                document.querySelectorAll('#autoLanguageChips [data-lang-value]').forEach(function (c) {
                    c.classList.toggle('is-active', c === chip);
                });
                syncReviewMetadata();
            });
        });

        document.querySelectorAll('#autoRatioCards [data-ratio-value]').forEach(function (card) {
            card.addEventListener('click', function () {
                state.ratio = card.getAttribute('data-ratio-value');
                document.querySelectorAll('#autoRatioCards [data-ratio-value]').forEach(function (c) {
                    c.classList.toggle('is-selected', c === card);
                });
            });
        });

        if (el.campaignName) el.campaignName.addEventListener('input', syncReviewMetadata);
        if (el.campaignIdea) el.campaignIdea.addEventListener('input', syncReviewMetadata);
        if (el.aiProvider) el.aiProvider.addEventListener('change', filterAiModels);
        if (el.aiModel) el.aiModel.addEventListener('change', syncReviewMetadata);

        /* Manual script live stats */
        if (el.manualScript) {
            el.manualScript.addEventListener('input', function () {
                var txt = el.manualScript.value;
                if (el.manualCharCount) el.manualCharCount.textContent = String(txt.length);
                if (el.manualEstDuration) el.manualEstDuration.textContent = cfg.estimateNarration(txt, state.lang, state.duration) + 's';
            });
        }

        /* Saved script selection & preview */
        function renderSavedScriptPreview(versionId) {
            var item = savedScripts.find(function (s) { return String(s.version_id) === String(versionId); }) || null;
            state.selectedSavedVersion = item;
            if (!el.savedMetaBadges || !el.savedPreviewWrap || !el.savedPreview) return;

            if (!item) {
                el.savedMetaBadges.classList.add('d-none');
                el.savedPreviewWrap.classList.add('d-none');
                el.savedMetaBadges.replaceChildren();
                el.savedPreview.textContent = '';
                return;
            }

            el.savedMetaBadges.replaceChildren();
            [
                { text: item.title, cls: 'co-badge-indigo' },
                { text: 'v' + item.version_number, cls: 'co-badge-neutral' },
                { text: item.language_label || languageLabels[item.language] || item.language, cls: 'co-badge-neutral' },
                { text: item.approved ? 'Approved' : 'Draft', cls: item.approved ? 'co-badge-success' : 'co-badge-neutral' }
            ].forEach(function (b) {
                var span = document.createElement('span');
                span.className = 'co-badge ' + b.cls;
                span.textContent = b.text;
                el.savedMetaBadges.appendChild(span);
            });
            el.savedMetaBadges.classList.remove('d-none');
            el.savedPreview.textContent = item.script || '(Empty script)';
            el.savedPreviewWrap.classList.remove('d-none');
        }

        if (el.savedSelect) {
            el.savedSelect.addEventListener('change', function () {
                renderSavedScriptPreview(el.savedSelect.value);
            });
            if (window.jQuery) {
                window.jQuery(el.savedSelect).on('change.select2', function () {
                    renderSavedScriptPreview(el.savedSelect.value);
                });
            }
        }
        if (el.switchManualFromEmpty) {
            el.switchManualFromEmpty.addEventListener('click', function () {
                setScriptSource('manual');
                if (el.manualScript) el.manualScript.focus();
            });
        }

        function briefFields() {
            return {
                campaign_name: el.campaignName.value, campaign_objective: el.campaignIdea.value,
                campaign_type: state.goal, target_audience: el.audience.value, language: state.lang,
                duration: el.customDuration.value, aspect_ratio: state.ratio, tone: el.tone.value,
                call_to_action: el.cta.value, additional_instructions: el.notes.value,
                provider_id: el.aiProvider.value, model_id: el.aiModel.value, template_id: el.aiTemplate.value
            };
        }

        function syncBriefToManualFields(includeReviewScript) {
            cfg.applyFields(briefFields());
            if (includeReviewScript) {
                document.getElementById('scriptEditor').value = el.reviewScriptEditor.value;
                cfg.onScriptSyncedToManual(state.approved);
            }
        }

        function restoreDraft(content, approved) {
            var fields = content.fields;
            var workflow = content.workflow || {};
            el.campaignName.value = fields.campaign_name || '';
            el.campaignIdea.value = fields.campaign_objective || '';
            el.campaignIdea.dispatchEvent(new Event('input'));
            el.audience.value = fields.target_audience || '';
            el.tone.value = fields.tone || '';
            el.cta.value = fields.call_to_action || '';
            el.notes.value = fields.additional_instructions || '';
            state.goal = fields.campaign_type || state.goal;
            state.lang = fields.language || state.lang;
            state.ratio = fields.aspect_ratio || state.ratio;
            document.querySelectorAll('#autoGoalCards [data-goal-value]').forEach(card => {
                card.classList.toggle('is-selected', card.dataset.goalValue === state.goal);
            });
            document.querySelectorAll('#autoLanguageChips [data-lang-value]').forEach(chip => {
                chip.classList.toggle('is-active', chip.dataset.langValue === state.lang);
            });
            document.querySelectorAll('#autoRatioCards [data-ratio-value]').forEach(card => {
                card.classList.toggle('is-selected', card.dataset.ratioValue === state.ratio);
            });
            el.customDuration.value = fields.duration ?? state.duration;
            setDuration(el.customDuration.value, true);
            el.aiProvider.value = fields.provider_id || '';
            filterAiModels();
            el.aiModel.value = fields.model_id || '';
            el.aiModel.dispatchEvent(new Event('change'));
            if (window.jQuery) window.jQuery(el.aiProvider).trigger('change.select2');
            el.aiTemplate.value = fields.template_id || '';
            if (window.jQuery) window.jQuery(el.aiTemplate).trigger('change.select2');
            el.manualScript.value = workflow.manual_script || (workflow.source === 'manual' ? content.script : '');
            el.manualScript.dispatchEvent(new Event('input'));
            el.savedSelect.value = workflow.saved_version || '';
            if (window.jQuery) window.jQuery(el.savedSelect).trigger('change.select2');
            renderSavedScriptPreview(el.savedSelect.value);
            el.reviewScriptEditor.value = content.script;
            state.stage = workflow.auto_stage || (content.script.trim() ? 'review' : 'brief');
            state.approved = approved;
            state.lastSavedApprovedText = approved ? content.script : '';
            state.reapprovalRequired = Boolean(workflow.reapproval_required && !approved);
            setScriptSource(workflow.source || 'ai');
        }

        function loadScriptIntoReview(text, versionLabel, markApproved) {
            if (!el.reviewScriptEditor) return;
            el.reviewScriptEditor.value = text || '';
            state.stage = 'review';
            state.versionLabel = versionLabel || 'Working Draft';
            state.approved = Boolean(markApproved);
            state.reapprovalRequired = false;
            state.providerFailed = false;
            if (state.approved) {
                state.lastSavedApprovedText = text || '';
            }
            showAlert(el.statusNotice, '', '');
            showAlert(el.reviewActionStatus, '', '');
            document.getElementById('scriptEditor').value = el.reviewScriptEditor.value;
            cfg.onScriptSyncedToManual(state.approved);
            syncReviewMetadata();
            if (el.reviewPanel) {
                el.reviewPanel.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        }

        /* Main Action Button */
        function handlePrimaryAutoAction() {
            if (state.generating || (state.source === 'ai' && state.reloadRequired)) return;
            showAlert(el.statusNotice, '', '');
            if (el.customDuration && el.customDuration.classList.contains('is-invalid')) {
                el.customDuration.focus();
                return;
            }
            if (!cfg.validateObjective(el.campaignIdea, state.source === 'ai')) {
                el.campaignIdea.focus();
                return;
            }

            if (state.source === 'manual') {
                var mText = el.manualScript ? el.manualScript.value : '';
                if (!mText.trim()) {
                    showAlert(el.statusNotice, 'warning', 'Please enter your script before proceeding to Script Review.', 'Script Required');
                    if (el.manualScript) el.manualScript.focus();
                    return;
                }
                loadScriptIntoReview(mText, 'Manual Script (Working Draft)', false);
                showAlert(el.reviewActionStatus, 'info', 'Your manual script is loaded exactly as written. Review and click Approve & Continue when ready.', 'Ready for Review');
                return;
            }

            if (state.source === 'saved') {
                var item = state.selectedSavedVersion;
                if (!item) {
                    showAlert(el.statusNotice, 'warning', 'Please search and select a saved script version first.', 'Saved Script Required');
                    if (el.savedSelect) el.savedSelect.focus();
                    return;
                }
                if (cfg.onLoadSavedCopy) cfg.onLoadSavedCopy(item);
                loadScriptIntoReview(
                    item.script,
                    'Copied from "' + item.title + '" v' + item.version_number,
                    false
                );
                showAlert(el.reviewActionStatus, 'info', 'Loaded as a new working copy. Editing or approving will not overwrite the original saved version.', 'Ready for Review');
                return;
            }

            /* AI source */
            if (!hasConfiguredAi()) {
                state.providerFailed = true;
                if (el.fallbackTitle) el.fallbackTitle.textContent = 'No Active AI Script Provider Configured';
                if (el.fallbackMessage) el.fallbackMessage.textContent = 'Your campaign brief is preserved. Configure a script provider in API Configuration, or switch to Use My Own Script or Use Saved Script.';
                if (el.generationDiagnostics) el.generationDiagnostics.replaceChildren();
                if (el.fallbackBox) el.fallbackBox.classList.remove('d-none');
                syncWorkflowProgress();
                return;
            }
            syncBriefToManualFields(false);
            if (cfg.triggerAiGenerate) {
                cfg.triggerAiGenerate();
            }
        }

        if (el.actionBtn) el.actionBtn.addEventListener('click', handlePrimaryAutoAction);
        if (el.transferBtn) {
            el.transferBtn.addEventListener('click', function () {
                syncBriefToManualFields(true);
                if (cfg.switchToManual) cfg.switchToManual();
            });
        }

        /* Fallback buttons */
        if (el.fallbackRetryBtn) el.fallbackRetryBtn.addEventListener('click', handlePrimaryAutoAction);
        if (el.fallbackManualBtn) {
            el.fallbackManualBtn.addEventListener('click', function () {
                setScriptSource('manual');
                if (el.manualScript) el.manualScript.focus();
            });
        }
        if (el.fallbackSavedBtn) {
            el.fallbackSavedBtn.addEventListener('click', function () {
                setScriptSource('saved');
                if (el.savedSelect) el.savedSelect.focus();
            });
        }

        /* Review Panel Interactions */
        if (el.reviewScriptEditor) {
            el.reviewScriptEditor.addEventListener('input', function () {
                var currentText = el.reviewScriptEditor.value;
                if (state.approved && currentText !== state.lastSavedApprovedText) {
                    state.approved = false;
                    state.reapprovalRequired = true;
                }
                var mScript = document.getElementById('scriptEditor');
                if (mScript) {
                    mScript.value = currentText;
                    if (cfg.onScriptSyncedToManual) cfg.onScriptSyncedToManual(false);
                }
                syncReviewMetadata();
            });
        }

        if (el.reviewEditScriptBtn) {
            el.reviewEditScriptBtn.addEventListener('click', function () {
                if (el.reviewScriptEditor) el.reviewScriptEditor.focus();
            });
        }
        if (el.reviewEditBriefBtn) {
            el.reviewEditBriefBtn.addEventListener('click', function () {
                state.stage = 'brief';
                if (el.briefCard) el.briefCard.scrollIntoView({ behavior: 'smooth', block: 'start' });
                if (el.campaignIdea) el.campaignIdea.focus();
            });
        }
        if (el.reviewRegenerateBtn) {
            el.reviewRegenerateBtn.addEventListener('click', function () {
                if (!hasConfiguredAi()) return;
                if (!cfg.validateObjective(el.campaignIdea, true)) {
                    el.campaignIdea.focus();
                    return;
                }
                syncBriefToManualFields(false);
                if (cfg.triggerAiGenerate) cfg.triggerAiGenerate();
            });
        }

        async function handleReviewSave(approve) {
            if (state.generating) return;
            if (!cfg.validateObjective(el.campaignIdea, false)) {
                el.campaignIdea.focus();
                return;
            }
            var text = el.reviewScriptEditor ? el.reviewScriptEditor.value : '';
            if (approve && !text.trim()) {
                showAlert(el.reviewActionStatus, 'warning', 'Enter or generate a script before approving.', 'Script Required');
                if (el.reviewScriptEditor) el.reviewScriptEditor.focus();
                return;
            }
            syncBriefToManualFields(true);
            if (!cfg.saveDraft) return;
            if (el.reviewSaveChangesBtn) el.reviewSaveChangesBtn.disabled = true;
            if (el.reviewApproveBtn) el.reviewApproveBtn.disabled = true;
            showAlert(el.reviewActionStatus, 'loading', approve ? 'Saving and approving script...' : 'Saving script draft...');
            var result = await cfg.saveDraft(approve, text);
            if (el.reviewSaveChangesBtn) el.reviewSaveChangesBtn.disabled = false;
            if (el.reviewApproveBtn) el.reviewApproveBtn.disabled = false;
            if (result && result.id) {
                state.approved = Boolean(approve);
                state.reapprovalRequired = false;
                if (approve) state.lastSavedApprovedText = text;
                state.versionLabel = 'Saved Version #' + result.version_id;
                syncReviewMetadata();
                showAlert(
                    el.reviewActionStatus,
                    'success',
                    approve
                        ? 'Script approved and saved! Automated voiceover & media steps are planned for the upcoming backend; click "Continue in Manual Studio" to proceed with Voiceover & Timeline now.'
                        : 'Script changes saved to Script History.',
                    approve ? 'Script Approved' : 'Draft Saved'
                );
            } else {
                showAlert(el.reviewActionStatus, 'danger', 'Could not save the script. Check your campaign fields and session.', 'Save Failed');
            }
        }

        if (el.reviewSaveChangesBtn) {
            el.reviewSaveChangesBtn.addEventListener('click', function () { handleReviewSave(false); });
        }
        if (el.reviewApproveBtn) {
            el.reviewApproveBtn.addEventListener('click', function () { handleReviewSave(true); });
        }

        /* Listen to AI generation outcomes from create.php */
        document.addEventListener('studio:ai-script-started', function () {
            state.generating = true;
            state.providerFailed = false;
            if (el.fallbackBox) el.fallbackBox.classList.add('d-none');
            showAlert(el.statusNotice, 'loading', 'Generating the script and storyboard…');
            syncReviewMetadata();
        });

        document.addEventListener('studio:ai-script-finished', function (event) {
            state.generating = false;
            state.reloadRequired = event.detail.reloadRequired;
            showAlert(el.statusNotice, '', '');
            syncReviewMetadata();
        });

        document.addEventListener('studio:ai-script-generated', function (event) {
            var detail = event.detail || {};
            if (el.fallbackBox) el.fallbackBox.classList.add('d-none');
            loadScriptIntoReview(detail.script || '', 'AI Generated (Unsaved Draft)', false);
            showAlert(el.reviewActionStatus, 'success', 'AI script generated! Review the script below and click Approve & Continue when ready.', 'Script Ready for Review');
        });

        document.addEventListener('studio:ai-script-failed', function (event) {
            var detail = event.detail || {};
            state.providerFailed = true;
            if (el.fallbackTitle) el.fallbackTitle.textContent = detail.title || 'Script Generation Failed';
            if (el.fallbackMessage) {
                el.fallbackMessage.textContent = (detail.error || 'The AI provider could not generate a script.') + ' Your campaign brief and any entered script have been preserved.';
            }
            if (el.generationDiagnostics) {
                el.generationDiagnostics.replaceChildren();
                cfg.showDiagnostics(el.generationDiagnostics, detail.diagnostic);
            }
            if (el.fallbackBox) {
                el.fallbackBox.classList.remove('d-none');
                el.fallbackBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            }
            syncWorkflowProgress();
        });

        filterAiModels();
        syncReviewMetadata();
        return {
            briefFields: briefFields,
            setSource: setScriptSource,
            restore: restoreDraft,
            workflow: () => ({
                source: state.source, auto_stage: state.stage, manual_script: el.manualScript.value,
                saved_version: el.savedSelect.value, reapproval_required: state.reapprovalRequired
            })
        };
    };
})();
