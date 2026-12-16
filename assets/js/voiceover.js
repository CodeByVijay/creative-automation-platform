function initStudioVoiceover(studio) {
    const field = id => document.getElementById(id);
    const panel = field('voiceoverPanel');
    const text = field('voiceText');
    const source = field('voiceSource');
    const savedScript = field('savedVoiceScript');
    const provider = field('voiceProvider');
    const model = field('voiceModel');
    const language = field('voiceLangFilter');
    const gender = field('voiceGenderFilter');
    const choice = field('voiceChoice');
    const speed = field('voiceSpeed');
    const pitch = field('voicePitch');
    const temperature = field('voiceTemperature');
    const loudness = field('voiceLoudness');
    const generate = field('generateVoiceover');
    const preview = field('previewVoiceover');
    const manualSave = field('saveManualVoiceScript');
    const history = field('voiceHistory');
    const refreshButton = field('refreshVoiceHistory');
    let records = studio.history;
    let version = studio.version;
    let busy = false;
    let amountKnown = false;
    let previousChoice = '';
    let openedWorkspace = false;

    const normalize = input => input.replace(/\r\n?/g, '\n').replace(/^[ \n\r\t\v\0]+|[ \n\r\t\v\0]+$/g, '');
    const count = input => Array.from(normalize(input)).length;
    const money = amount => '₹' + Number(amount).toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 8});
    const activeVoice = () => choice && studio.choices.find(voice => String(voice.id) === choice.value);
    const canGenerateVoiceover = () => studio.getVersion() && studio.isScriptApproved()
        && normalize(text.value) === normalize(studio.scriptEditor.value);
    const audioUrl = id => panel.dataset.audioUrl + '?id=' + encodeURIComponent(id);

    function status(message, tone) {
        const node = field('voiceoverStatus');
        node.hidden = !message;
        node.className = 'col-12';
        node.replaceChildren();
        if (message) {
            const notice = document.createElement('div');
            node.append(notice);
            if (window.CreativeOps?.renderAlert) {
                window.CreativeOps.renderAlert(notice, tone, message);
            } else {
                notice.className = 'alert alert-' + tone + ' mb-0';
                notice.textContent = message;
            }
        }
    }

    function setOptions(select, pairs, placeholder) {
        const previous = select.value;
        select.replaceChildren();
        if (placeholder) select.add(new Option(placeholder, ''));
        new Map(pairs).forEach((name, id) => select.add(new Option(name, String(id))));
        if (Array.from(select.options).some(option => option.value === previous)) select.value = previous;
    }

    function pickVoice(voice) {
        if (!voice) return;
        provider.value = voice.provider_id;
        gender.value = '';
        updateVoices(voice);
    }

    function renderVoiceCards(matching) {
        const grid = field('voiceCardGrid');
        if (!grid) return;
        grid.replaceChildren();
        if (!matching.length) {
            const empty = document.createElement('div');
            empty.className = 'small text-muted p-2 border rounded-3 bg-light';
            empty.textContent = 'No voices match the current language or gender filter.';
            grid.append(empty);
            return;
        }
        matching.forEach(voice => {
            const isSelected = String(voice.id) === String(choice.value);
            const card = document.createElement('button');
            card.type = 'button';
            card.className = 'co-voice-card' + (isSelected ? ' is-selected' : '');
            card.setAttribute('role', 'radio');
            card.setAttribute('aria-checked', isSelected ? 'true' : 'false');
            const top = document.createElement('div');
            top.className = 'd-flex align-items-center justify-content-between gap-2 w-100';
            const name = document.createElement('span');
            name.className = 'fw-semibold small text-truncate';
            name.textContent = voice.name;
            const icon = document.createElement('i');
            icon.className = isSelected ? 'bi bi-check-circle-fill text-primary flex-shrink-0' : 'bi bi-mic text-muted flex-shrink-0';
            top.append(name, icon);

            const meta = document.createElement('div');
            meta.className = 'd-flex flex-wrap gap-1 align-items-center';
            const langBadge = document.createElement('span');
            langBadge.className = 'co-badge co-badge-neutral';
            langBadge.textContent = studio.languages[voice.language] || voice.language;
            const genderBadge = document.createElement('span');
            genderBadge.className = 'co-badge co-badge-indigo text-capitalize';
            genderBadge.textContent = voice.gender || 'neutral';
            meta.append(langBadge, genderBadge);
            if (voice.price !== null) {
                const priceSpan = document.createElement('span');
                priceSpan.className = 'text-muted ms-auto';
                priceSpan.style.fontSize = '0.7rem';
                priceSpan.textContent = money(voice.price) + '/1K';
                meta.append(priceSpan);
            }
            card.append(top, meta);
            card.addEventListener('click', () => {
                choice.value = String(voice.id);
                renderVoiceCards(matching);
                updateControls();
            });
            grid.append(card);
        });
    }

    function updateVoices(target) {
        const available = studio.choices.filter(voice => String(voice.provider_id) === provider.value);
        setOptions(model, available.map(voice => [voice.model_code, voice.model_code]));
        if (target) model.value = target.model_code;
        const byModel = available.filter(voice => voice.model_code === model.value);
        setOptions(language, byModel.map(voice => [voice.language, studio.languages[voice.language] || voice.language]));
        if (target) language.value = target.language;
        const matching = byModel.filter(voice => voice.language === language.value && (!gender.value || voice.gender === gender.value));
        setOptions(choice, matching.map(voice => [voice.id, voice.name]), matching.length ? '' : 'No matching voices');
        if (target) choice.value = target.id;
        if (!choice.value && matching.length) choice.value = String(matching[0].id);
        if (window.jQuery && window.jQuery(choice).data('select2')) window.jQuery(choice).trigger('change.select2');
        renderVoiceCards(matching);
        updateControls();
    }

    function updateControls() {
        const voice = activeVoice();
        if (voice && previousChoice !== choice.value) {
            speed.value = voice.speed || '1';
            loudness.value = voice.loudness ?? '';
            for (const [input, min, max] of [
                [pitch, voice.pitch_min, voice.pitch_max],
                [temperature, voice.temperature_min, voice.temperature_max]
            ]) {
                input.value = '';
                input.parentElement.hidden = min === null || max === null;
                if (min !== null && max !== null) {
                    input.min = min;
                    input.max = max;
                }
            }
        } else if (!voice && choice) {
            pitch.parentElement.hidden = true;
            temperature.parentElement.hidden = true;
        }
        previousChoice = choice ? choice.value : '';
        updateEstimate();
    }

    function updateEstimate() {
        const voice = activeVoice();
        const characters = count(text.value);
        field('voiceCharacterCount').textContent = characters + (voice ? ' / ' + voice.max_chars : '') + ' characters';
        manualSave.disabled = busy || characters === 0;
        refreshButton.disabled = busy;
        field('voiceSourceNote').textContent = canGenerateVoiceover()
            ? 'Using approved script version #' + studio.getVersion() + '.'
            : 'Review and approve your narration in Step 2 before generating a voiceover. Save any narration edits as a draft first.';
        if (!choice) return;
        const previewCount = voice ? count(voice.preview_sample) : 0;
        amountKnown = Boolean(voice && voice.price !== null);
        if (amountKnown) {
            field('voiceCost').textContent = 'Estimated voiceover ' + money(characters * voice.price / 1000)
                + ' · Preview ' + money(previewCount * voice.price / 1000);
        } else {
            field('voiceCost').textContent = voice ? 'Add character pricing in the Voice Library before generating.' : '';
        }
        generate.disabled = busy || !amountKnown || characters === 0 || characters > voice.max_chars || !canGenerateVoiceover();
        preview.disabled = busy || !amountKnown || previewCount === 0 || previewCount > voice.max_chars;
    }

    function updateSource() {
        field('savedVoiceScriptField').hidden = source.value !== 'saved';
        manualSave.hidden = source.value === 'saved';
        updateEstimate();
    }

    function useManual() {
        source.value = 'manual';
        version = 0;
        updateSource();
    }

    function form(action) {
        return new URLSearchParams({action, csrf_token: studio.csrf, draft_id: studio.getDraftId() || ''});
    }

    async function request(data) {
        const response = await fetch(panel.dataset.actionUrl, {method: 'POST', body: data});
        const result = await response.json();
        if (data.get('action') === 'generate' && result.draft_id && !studio.getDraftId()) {
            studio.rememberDraft(result.draft_id, result.script_version_id);
            if (result.script_version_id) addSavedChoice({id: result.draft_id, version_id: result.script_version_id});
        }
        if (!response.ok || result.error) throw new Error(result.error || 'The request could not be completed.');
        return result;
    }

    async function refreshHistory() {
        if (studio.getDraftId()) records = (await request(form('history'))).history;
        renderHistory();
    }

    function historyButton(label, onClick) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn btn-outline-secondary';
        button.textContent = label;
        button.addEventListener('click', onClick);
        return button;
    }

    function renderHistory() {
        history.replaceChildren();
        refreshButton.hidden = !records.some(row => row.status === 'pending');
        const selected = records.find(row => Number(row.selected));
        const note = field('selectedVoiceoverNote');
        note.hidden = !selected;
        note.textContent = selected ? 'Selected voiceover · ' + selected.voice_name + ' · ' + Number(selected.duration_seconds).toFixed(2) + ' s' : '';
        if (!records.length) {
            const empty = document.createElement('div');
            empty.className = 'p-3 border rounded-3 bg-light small text-muted';
            empty.textContent = 'No voiceovers generated yet for this campaign. Choose a voice above and click Generate Voiceover.';
            history.append(empty);
            return;
        }
        records.forEach(row => {
            const isSelected = Boolean(Number(row.selected));
            const item = document.createElement('article');
            item.className = 'border rounded-3 p-3 mb-2 ' + (isSelected ? 'border-success bg-light' : 'bg-white');
            const header = document.createElement('div');
            header.className = 'd-flex flex-wrap align-items-center justify-content-between gap-2 mb-1';
            const title = document.createElement('h4');
            title.className = 'h6 text-break mb-0';
            title.textContent = row.voice_name + ' · ' + row.model_code;
            header.append(title);
            if (isSelected) {
                const badge = document.createElement('span');
                badge.className = 'co-badge co-badge-success';
                badge.innerHTML = '<i class="bi bi-check-circle-fill" aria-hidden="true"></i>Selected';
                header.append(badge);
            }
            const details = document.createElement('p');
            details.className = 'small text-muted mb-2';
            const timestamp = new Date(row.created_at.replace(' ', 'T') + 'Z');
            const costLabel = {estimated: 'Calculated cost', uncertain: 'Billing uncertain · reserved', failed: 'Recorded cost', reserved: 'Reserved'}[row.usage_status];
            details.textContent = timestamp.toLocaleString() + ' · ' + row.character_count + ' characters · '
                + (row.script_version_id ? 'Script version #' + row.script_version_id + ' · ' : 'Manual text · ')
                + costLabel + ' ' + money(row.cost_inr);
            item.append(header, details);
            if (row.status === 'ready') {
                const audio = document.createElement('audio');
                audio.className = 'w-100 mb-2';
                audio.controls = true;
                audio.preload = 'none';
                audio.src = audioUrl(row.id);
                const duration = document.createElement('p');
                duration.className = 'small fw-medium mb-2';
                duration.textContent = 'Actual ' + Number(row.duration_seconds).toFixed(2) + ' s · Target at generation ' + row.target_seconds + ' s'
                    + ' · ' + row.audio_format.toUpperCase() + ' · ' + Math.max(1, Math.round(row.audio_bytes / 1024)) + ' KB';
                const warning = document.createElement('p');
                warning.className = 'small text-warning-emphasis mb-2';
                warning.dataset.actualDuration = row.duration_seconds;
                const buttons = document.createElement('div');
                buttons.className = 'd-flex flex-wrap gap-2';
                if (!isSelected) {
                    const selectBtn = historyButton('Select Voiceover', () => selectVoiceover(row.id));
                    selectBtn.className = 'btn btn-primary btn-sm co-btn-primary';
                    buttons.append(selectBtn);
                }
                if (choice) {
                    const regenBtn = historyButton('Regenerate', () => prepareRegeneration(row));
                    regenBtn.className = 'btn btn-outline-secondary btn-sm';
                    buttons.append(regenBtn);
                }
                const download = document.createElement('a');
                download.href = audioUrl(row.id) + '&download=1';
                download.className = 'btn btn-outline-secondary btn-sm';
                download.textContent = 'Download';
                buttons.append(download);
                item.append(duration, warning, audio, buttons);
            } else {
                const label = document.createElement('p');
                label.className = 'small mb-0';
                label.textContent = row.status === 'pending' ? 'Request pending' : 'Generation failed';
                item.append(label);
            }
            history.append(item);
        });
        showDurationWarnings();
        const summaryEl = field('selectedVoiceoverSummary');
        const selectedClip = records.find(row => Number(row.selected) && row.status === 'ready') || null;
        if (summaryEl) {
            if (selectedClip) {
                summaryEl.className = 'alert alert-success small d-flex align-items-start gap-2 mb-0';
                summaryEl.replaceChildren();
                const icon = document.createElement('i');
                icon.className = 'bi bi-check-circle-fill flex-shrink-0 mt-1';
                icon.setAttribute('aria-hidden', 'true');
                const body = document.createElement('div');
                const strong = document.createElement('strong');
                strong.textContent = 'Selected Voiceover: ';
                body.append(
                    strong,
                    document.createTextNode(
                        selectedClip.voice_name + ' · ' + Number(selectedClip.duration_seconds).toFixed(2) + ' s'
                        + ' · Recorded cost ' + money(selectedClip.cost_inr)
                    )
                );
                summaryEl.append(icon, body);
            } else {
                summaryEl.className = 'alert alert-warning small d-flex align-items-start gap-2 mb-0';
                summaryEl.replaceChildren();
                const icon = document.createElement('i');
                icon.className = 'bi bi-exclamation-triangle-fill flex-shrink-0 mt-1';
                icon.setAttribute('aria-hidden', 'true');
                const body = document.createElement('div');
                const strong = document.createElement('strong');
                strong.textContent = 'No voiceover selected. ';
                body.append(strong, document.createTextNode('Generate or select a ready voiceover below before moving to Step 4 and Step 6.'));
                summaryEl.append(icon, body);
            }
        }
        const recordedVoiceCost = records.reduce((sum, row) => sum + (row.usage_status === 'failed' ? 0 : Number(row.cost_inr || 0)), 0);
        document.dispatchEvent(new CustomEvent('studio:voiceover-summary', {
            detail: { selected: selectedClip, recordedCost: recordedVoiceCost, recordsCount: records.length }
        }));
    }

    function showDurationWarnings() {
        const target = Number(studio.duration.value);
        history.querySelectorAll('[data-actual-duration]').forEach(node => {
            const difference = Number(node.dataset.actualDuration) - target;
            node.hidden = !target || Math.abs(difference) <= Math.max(3, target * 0.15);
            node.textContent = 'This audio is ' + Math.abs(difference).toFixed(1) + ' s ' + (difference < 0 ? 'shorter' : 'longer')
                + ' than the current ' + target + ' s target. Edit the text or speed and regenerate.';
        });
    }

    function prepareRegeneration(row) {
        if (busy) return;
        text.value = row.narration;
        version = Number(row.script_version_id || 0);
        source.value = version ? 'saved' : 'manual';
        if (version && savedScript.querySelector('option[value="' + version + '"]')) {
            savedScript.value = version;
            if (window.jQuery) window.jQuery(savedScript).trigger('change.select2');
        }
        const voice = studio.choices.find(option => String(option.id) === String(row.voice_id));
        if (voice) {
            pickVoice(voice);
            const parameters = JSON.parse(row.parameters);
            speed.value = parameters.pace;
            loudness.value = parameters.loudness ?? '';
            if (!pitch.parentElement.hidden) pitch.value = parameters.pitch ?? '';
            if (!temperature.parentElement.hidden) temperature.value = parameters.temperature ?? '';
        }
        updateSource();
        status(voice ? 'Previous narration loaded. Review the settings and choose Generate Voiceover.'
            : 'Previous narration loaded. Choose an available voice before generating.', 'info');
        text.focus();
    }

    async function selectVoiceover(id) {
        if (busy) return;
        busy = true;
        updateEstimate();
        try {
            const data = form('select');
            data.set('voiceover_id', id);
            records = (await request(data)).history;
            renderHistory();
            document.dispatchEvent(new CustomEvent('studio:voiceover-selected', {
                detail: records.find(row => Number(row.selected)) || null
            }));
            status('Voiceover selected for this campaign.', 'success');
        } catch (error) {
            status(error.message, 'danger');
        } finally {
            busy = false;
            updateEstimate();
        }
    }

    async function generateAudio(kind) {
        if (busy || !activeVoice()) return;
        if (kind === 'voiceover' && !canGenerateVoiceover()) return;
        for (const input of [speed, pitch, temperature, loudness, studio.duration]) {
            if (!input.parentElement.hidden && !input.checkValidity()) {
                status('Review the speaking controls and choose a target duration from 15 to 90 seconds.', 'warning');
                return;
            }
        }
        busy = true;
        updateEstimate();
        const voiceName = activeVoice().name;
        let submitted = false;
        try {
            const data = form('quote');
            data.set('kind', kind);
            data.set('voice_id', choice.value);
            if (kind === 'voiceover') data.set('script_version_id', studio.getVersion());
            data.set('duration', studio.duration.value);
            data.set('text', text.value);
            data.set('pace', speed.value);
            data.set('loudness', loudness.value);
            if (!pitch.parentElement.hidden) data.set('pitch', pitch.value);
            if (!temperature.parentElement.hidden) data.set('temperature', temperature.value);
            const quote = await request(data);
            const label = kind === 'preview' ? 'Preview' : 'Generate';
            if (!window.confirm(label + ' ' + quote.characters + ' characters with ' + voiceName
                + '? Estimated cost ' + money(quote.cost) + '.')) return;
            data.set('action', 'generate');
            data.set('token', quote.token);
            submitted = true;
            status('Generating audio…', 'info');
            const result = await request(data);
            if (kind === 'preview') {
                const container = field('voicePreview');
                container.hidden = false;
                container.querySelector('audio').src = audioUrl(result.id);
            }
            status(kind === 'preview' ? 'Preview ready.' : 'Voiceover ready. Play it or select it from the campaign history.', 'success');
        } catch (error) {
            status(error instanceof SyntaxError || error instanceof TypeError
                ? 'The response could not be read. Check history before requesting another clip.' : error.message, 'danger');
        } finally {
            if (submitted && kind === 'voiceover') {
                try {
                    await refreshHistory();
                } catch (error) {
                    status('Reload this campaign to check the voiceover history.', 'warning');
                }
            }
            busy = false;
            updateEstimate();
        }
    }

    if (version) {
        source.value = 'saved';
        text.value = studio.scriptEditor.value;
    }
    source.addEventListener('change', () => {
        if (source.value === 'manual') useManual();
        else updateSource();
    });
    field('loadVoiceScript').addEventListener('click', () => {
        const option = savedScript.selectedOptions[0];
        if (!option) return;
        const url = new URL(panel.dataset.wizardUrl, window.location.href);
        url.search = new URLSearchParams({draft: option.dataset.draft, version: option.value, step: 3});
        window.location.assign(url);
    });
    field('copyWizardScript').addEventListener('click', () => {
        if (busy) return;
        text.value = studio.scriptEditor.value;
        useManual();
        text.focus();
    });
    manualSave.addEventListener('click', async () => {
        if (busy) return;
        busy = true;
        updateEstimate();
        const saved = await studio.saveDraft(false, text.value);
        status(saved ? 'Manual script saved to Script History.' : 'The manual script could not be saved.', saved ? 'success' : 'danger');
        busy = false;
        updateEstimate();
    });
    function addSavedChoice(saved) {
        if (!source.querySelector('option[value="saved"]')) source.add(new Option('Saved script', 'saved'));
        const option = new Option((studio.campaignName.value || 'Untitled campaign') + ' · Version #' + saved.version_id, saved.version_id);
        option.dataset.draft = saved.id;
        savedScript.prepend(option);
        savedScript.value = saved.version_id;
        if (window.jQuery) window.jQuery(savedScript).trigger('change.select2');
    }
    document.addEventListener('studio:new-copy', () => {
        records = [];
        useManual();
        renderHistory();
    });
    document.addEventListener('studio:script-saved', event => {
        addSavedChoice(event.detail);
        if (event.detail.approved) {
            version = Number(event.detail.version_id);
            source.value = 'saved';
            text.value = studio.scriptEditor.value;
            updateSource();
            updateEstimate();
        }
    });
    document.addEventListener('studio:script-approval-changed', updateEstimate);
    text.addEventListener('input', updateEstimate);
    studio.duration.addEventListener('input', showDurationWarnings);
    refreshButton.addEventListener('click', async () => {
        if (busy) return;
        busy = true;
        updateEstimate();
        try {
            await refreshHistory();
        } catch (error) {
            status('The campaign history could not be refreshed.', 'danger');
        } finally {
            busy = false;
            updateEstimate();
        }
    });
    new MutationObserver(() => {
        if (openedWorkspace || panel.classList.contains('d-none')) return;
        openedWorkspace = true;
        if (!text.value && studio.scriptEditor.value) {
            text.value = studio.scriptEditor.value;
            updateEstimate();
        }
    }).observe(panel, {attributes: true, attributeFilter: ['class']});
    if (choice) {
        setOptions(provider, studio.choices.map(voice => [voice.provider_id, voice.provider_name]));
        const defaultVoice = studio.choices.find(voice => Number(voice.id) === studio.defaultVoice);
        if (defaultVoice) pickVoice(defaultVoice);
        else updateVoices();
        for (const select of [provider, model, language, gender]) select.addEventListener('change', () => updateVoices());
        if (window.jQuery) window.jQuery(choice).on('change', updateControls);
        else choice.addEventListener('change', updateControls);
        generate.addEventListener('click', () => generateAudio('voiceover'));
        preview.addEventListener('click', () => generateAudio('preview'));
    }
    updateSource();
    renderHistory();
}
