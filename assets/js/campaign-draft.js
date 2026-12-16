(function () {
    'use strict';

    window.initCampaignDraft = function (cfg) {
        const status = document.getElementById('campaignSaveStatus');
        const saveButton = document.getElementById('saveCampaignDraft');
        const copyButton = document.getElementById('saveCampaignCopy');
        let key = cfg.key;
        let revision = cfg.revision;
        let historical = cfg.historical;
        let blocked = false;
        let timer;
        let inFlight;
        let attempt;
        let saved;
        let observed;
        const storageKey = () => 'creativeops:' + cfg.admin + ':' + window.location.pathname + ':' + key;
        const writeId = () => crypto.randomUUID().replaceAll('-', '');

        function message(label, detail) {
            status.textContent = detail ? label + ' · ' + detail : label;
            status.classList.toggle('text-danger', label === 'Save Failed');
        }

        function journal(content) {
            try {
                if (content) {
                    localStorage.setItem(storageKey(), JSON.stringify({content, revision, sent: attempt?.id}));
                } else {
                    localStorage.removeItem(storageKey());
                }
            } catch {
                // Server saves still work when local storage is unavailable.
            }
        }

        function updateUrl() {
            const url = new URL(location.href);
            url.searchParams.set('work', key);
            if (cfg.getId()) url.searchParams.set('draft', cfg.getId());
            else url.searchParams.delete('draft');
            if (!historical) url.searchParams.delete('version');
            url.searchParams.delete('step');
            if (url.href !== location.href) history.replaceState(null, '', url);
        }

        function change() {
            const content = cfg.capture();
            const serialized = JSON.stringify(content);
            if (serialized === observed) return;
            observed = serialized;
            if (!blocked && !inFlight && serialized === saved) {
                clearTimeout(timer);
                journal(null);
                message(cfg.getId() ? 'All Changes Saved' : 'Unsaved Changes');
                return;
            }
            updateUrl();
            journal(content);
            if (blocked || inFlight) return;
            message('Unsaved Changes');
            clearTimeout(timer);
            timer = setTimeout(() => save('working'), 700);
        }

        function newCampaign() {
            const previousKey = storageKey();
            key = writeId();
            revision = 0;
            attempt = null;
            historical = false;
            blocked = false;
            copyButton.hidden = true;
            cfg.newCampaign();
            updateUrl();
            journal(cfg.capture());
            try { localStorage.removeItem(previousKey); } catch {}
        }

        async function submit(request) {
            const form = new FormData();
            form.set('csrf_token', cfg.csrf);
            form.set('draft_id', cfg.getId() || '');
            form.set('client_key', key);
            form.set('working_revision', revision);
            form.set('write_id', request.id);
            form.set('working_only', request.kind === 'working' ? '1' : '0');
            form.set('approved', request.kind === 'approve' ? '1' : '0');
            form.set('title', request.content.fields.campaign_name);
            form.set('content', JSON.stringify(request.content));
            const controller = new AbortController();
            const deadline = setTimeout(() => controller.abort(), 15000);
            let response;
            try {
                response = await fetch(cfg.endpoint, {method: 'POST', body: form, cache: 'no-store', signal: controller.signal});
            } finally {
                clearTimeout(deadline);
            }
            if (response.redirected || response.status === 403) {
                throw new Error('Open this draft again and sign in to recover your changes.');
            }
            const result = await response.json();
            if (response.status === 409) {
                blocked = true;
                copyButton.hidden = false;
            }
            if (!response.ok || !result.id) {
                if (response.status === 422) attempt = null;
                throw new Error(result.error || 'Try saving again.');
            }
            revision = result.working_revision;
            cfg.accept(result, request.content, request.kind);
            saved = JSON.stringify(request.content);
            attempt = null;
            updateUrl();
            return result;
        }

        async function save(kind, text) {
            clearTimeout(timer);
            while (inFlight) await inFlight;
            if (blocked) return null;
            if (historical) newCampaign();
            const content = cfg.capture();
            if (text !== undefined) content.script = text;
            if (!attempt && kind === 'working' && cfg.getId() && JSON.stringify(content) === saved) {
                message('All Changes Saved');
                return {id: cfg.getId()};
            }
            const run = async () => {
                saveButton.disabled = true;
                message('Saving');
                try {
                    if (attempt) await submit(attempt);
                    attempt = {id: writeId(), content, kind};
                    updateUrl();
                    journal(content);
                    const result = await submit(attempt);
                    const latest = cfg.capture();
                    observed = JSON.stringify(latest);
                    if (observed === saved) {
                        journal(null);
                        message('All Changes Saved');
                    } else {
                        journal(latest);
                        message('Unsaved Changes');
                        clearTimeout(timer);
                        timer = setTimeout(() => save('working'), 700);
                    }
                    return result;
                } catch (error) {
                    journal(cfg.capture());
                    message('Save Failed', error.name === 'AbortError' ? 'The save timed out. Try Save Draft again.' : error.message);
                    return null;
                } finally {
                    saveButton.disabled = false;
                }
            };
            // Serialize explicit saves and debounced saves through the same request.
            const current = run();
            inFlight = current;
            const result = await current;
            if (inFlight === current) inFlight = null;
            return result;
        }

        saved = observed = JSON.stringify(cfg.capture());
        message(cfg.getId() ? 'All Changes Saved' : 'Unsaved Changes');
        let recovery;
        try { recovery = JSON.parse(localStorage.getItem(storageKey())); } catch {}
        if (recovery?.content) {
            cfg.restore(recovery.content);
            blocked = recovery.revision !== revision && (!recovery.sent || recovery.sent !== cfg.lastWrite);
            if (JSON.stringify(cfg.capture()) === saved) {
                blocked = false;
                cfg.restore(recovery.content, true);
                journal(null);
            } else if (blocked) {
                copyButton.hidden = false;
                message('Save Failed', 'A newer version exists. Save your recovered changes as a new campaign.');
            } else {
                change();
            }
        }

        saveButton.addEventListener('click', () => save('working'));
        copyButton.addEventListener('click', () => {
            newCampaign();
            save('working');
        });
        return {change, save};
    };
})();
