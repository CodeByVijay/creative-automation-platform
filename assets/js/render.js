'use strict';

const activeRenderStatuses = new Set(['scheduled', 'queued', 'preparing', 'rendering', 'finalizing']);

async function requestRender(endpoint, form) {
    const response = await fetch(endpoint, form ? {method: 'POST', body: form} : undefined);
    const result = await response.json().catch(() => ({}));
    if (!response.ok || result.error) {
        const error = new Error(result.error || 'The request could not be completed. Check your session and try again.');
        error.step = result.step;
        throw error;
    }
    return result;
}

function renderStatusText(job) {
    const label = job.status.charAt(0).toUpperCase() + job.status.slice(1);
    return job.stage && job.stage !== label ? label + ' · ' + job.stage : label;
}

function initCampaignRender(studio) {
    const element = id => document.getElementById(id);
    const form = element('renderReviewForm');
    const dialog = element('renderReviewModal');
    const modal = bootstrap.Modal.getOrCreateInstance(dialog);
    const mode = form.elements.mode;
    const date = form.elements.scheduled;
    const approval = form.elements.approved;
    const errorBox = element('renderModalError');
    const summary = element('renderVerifiedSummary');
    const output = element('campaignRenderOutput');
    const save = element('saveRenderPreferences');
    const submit = element('renderSubmit');
    const brandNotice = element('renderBrandNotice');
    const idMap = {
        subtitle: 'subtitleStyle', transition: 'videoTransition', cta: 'ctaText', website: 'ctaWebsite', business: 'renderBusiness',
        music_id: 'bgMusicSelect', logo_id: 'renderLogo', logo_position: 'renderLogoPosition', logo_size: 'renderLogoSize',
        cta_position: 'renderCtaPosition', brand_seconds: 'renderBrandSeconds', sub_source: 'renderSubtitleSource', motion: 'renderImageMotion',
        voice_volume: 'voiceVol', music_volume: 'musicVol', branding: 'renderBrandVisible', website_visible: 'renderWebsiteVisible', qr: 'renderQr'
    };
    const preferenceData = () => new URLSearchParams(Object.entries(idMap).map(([key, id]) => {
        const field = element(id);
        return [key, field.type === 'checkbox' ? (field.checked ? '1' : '0') : field.value];
    }));
    let savedBrand = preferenceData().toString();
    let hasPreferences = studio.hasPreferences;
    let timeline = {revision: 0, saved: false};
    let review = '';
    let key = '';
    let job = null;
    let poll;
    let requestSequence = 0;
    const alert = (box, error, heading) => {
        window.CreativeOps.renderAlert(box, 'danger', error.message, heading);
        if (error.step && error.step < 6) {
            const go = document.createElement('button');
            go.type = 'button';
            go.className = 'btn btn-outline-primary btn-sm mt-2';
            go.textContent = 'Go to Step ' + error.step;
            go.addEventListener('click', () => { modal.hide(); studio.go(error.step); });
            box.querySelector('.flex-grow-1')?.append(go);
        } else if (error.step === 6 && /settings|ffmpeg|ffprobe|storage/i.test(error.message)) {
            const link = document.createElement('a');
            link.href = studio.settings;
            link.className = 'btn btn-outline-primary btn-sm mt-2';
            link.textContent = 'Open Render Settings';
            box.querySelector('.flex-grow-1')?.append(link);
        }
    };
    const state = () => studio.updated(job, savedBrand === preferenceData().toString());
    const data = (action, fields = new URLSearchParams()) => {
        fields.set('action', action);
        fields.set('draft_id', studio.getDraft());
        fields.set('csrf_token', studio.csrf);
        return fields;
    };

    function showJob(current) {
        const sameJob = job?.id === current?.id && job?.status === current?.status;
        job = current;
        state();
        if (!current) {
            output.hidden = true;
            return;
        }
        output.hidden = false;
        if (sameJob && current.playback && output.querySelector('video')) return;
        const title = document.createElement('strong');
        title.textContent = renderStatusText(current);
        const info = document.createElement('div');
        info.className = 'text-muted';
        const attemptsText = current.max_attempts ? current.attempts + '/' + current.max_attempts : String(current.attempts);
        info.textContent = 'Eligible ' + current.scheduled + ' · Attempts ' + attemptsText;
        output.replaceChildren(title, info);
        if (current.progress !== null) {
            const progress = document.createElement('progress');
            progress.max = 100;
            progress.value = Number(current.progress);
            progress.className = 'w-100 mt-2';
            progress.setAttribute('aria-label', 'Render progress');
            output.append(progress, document.createTextNode(current.progress + '%'));
        }
        if (current.error_message) {
            const box = document.createElement('div');
            box.className = 'text-danger my-2';
            box.textContent = current.error_message;
            output.append(box);
        }
        if (current.status === 'failed') {
            const actions = document.createElement('div');
            actions.className = 'd-flex flex-wrap gap-2 mt-2';
            const canRetry = current.max_attempts && Number(current.attempts) < Number(current.max_attempts);
            const canRecover = current.max_attempts && Number(current.attempts) >= Number(current.max_attempts) && Number(current.attempts) < 10;
            if (canRetry || canRecover) {
                const retryBtn = document.createElement('button');
                retryBtn.type = 'button';
                retryBtn.className = canRetry ? 'btn btn-outline-primary btn-sm' : 'btn btn-outline-warning btn-sm';
                retryBtn.textContent = canRetry ? 'Retry Same Video' : 'Recover & Retry';
                retryBtn.addEventListener('click', async () => {
                    if (canRecover && !window.confirm('Recover and retry this failed job using its saved snapshot, narration, and media? No paid APIs will be called.')) return;
                    retryBtn.disabled = true;
                    try {
                        const params = data(canRetry ? 'retry' : 'recover');
                        params.set('job_id', current.id);
                        const result = await requestRender(studio.endpoint, params);
                        showJob(result.job);
                        window.CreativeOps.renderAlert(element('renderActionNotice'), 'success',
                            canRetry ? 'The same video was queued for retry.' : 'Recovery retry queued using the saved snapshot.',
                            canRetry ? 'Retry Queued' : 'Recovery Queued');
                        void refresh();
                    } catch (error) {
                        window.CreativeOps.renderAlert(element('renderActionNotice'), 'danger', error.message, 'Retry Failed');
                        retryBtn.disabled = false;
                    }
                });
                actions.append(retryBtn);
            }
            if (current.diagnostic_url) {
                const diagLink = document.createElement('a');
                diagLink.href = current.diagnostic_url;
                diagLink.className = 'btn btn-outline-secondary btn-sm';
                diagLink.textContent = 'Failure Details';
                actions.append(diagLink);
            }
            if (actions.children.length) output.append(actions);
        }
        if (current.playback) {
            const video = document.createElement('video');
            video.controls = true;
            video.preload = 'none';
            video.className = 'co-render-player d-block mt-3';
            video.src = current.playback;
            if (current.thumbnail) video.poster = current.thumbnail;
            const download = document.createElement('a');
            download.href = current.download;
            download.className = 'btn btn-outline-primary mt-3';
            download.textContent = 'Download MP4';
            output.append(video, download);
        }
    }

    async function refresh() {
        clearTimeout(poll);
        if (document.hidden || !studio.getDraft()) return;
        const sequence = ++requestSequence;
        try {
            const url = new URL(studio.endpoint, window.location.href);
            url.searchParams.set('draft', studio.getDraft());
            const result = await requestRender(url);
            if (sequence !== requestSequence) return;
            showJob(result.job);
        } catch (error) {
            if (sequence !== requestSequence) return;
            if (job && activeRenderStatuses.has(job.status)) {
                window.CreativeOps.renderAlert(element('renderActionNotice'), 'warning', error.message, 'Status could not refresh');
            }
        }
        if (job && activeRenderStatuses.has(job.status)) poll = setTimeout(refresh, job.status === 'scheduled' ? 20000 : 8000);
    }

    function invalidate() {
        review = '';
        summary.hidden = true;
        approval.checked = false;
        approval.required = false;
        element('renderApproveLabel').hidden = true;
        submit.textContent = 'Check Saved Campaign';
        const custom = mode.value === 'custom';
        element('renderDateGroup').hidden = !custom;
        date.required = custom;
    }

    element('renderNowBtn').addEventListener('click', () => open('now'));
    element('scheduleRenderBtn').addEventListener('click', () => open('overnight'));

    function open(value) {
        key = Array.from(crypto.getRandomValues(new Uint8Array(16)), byte => byte.toString(16).padStart(2, '0')).join('');
        mode.value = value;
        errorBox.hidden = true;
        invalidate();
        modal.show();
    }

    [mode, date, form.elements.timing].forEach(field => field.addEventListener('input', invalidate));
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (submit.disabled) return;
        errorBox.hidden = true;
        submit.disabled = true;
        const processing = document.createElement('span');
        processing.className = 'spinner-border spinner-border-sm me-2';
        processing.setAttribute('aria-hidden', 'true');
        submit.prepend(processing);
        try {
            if (!studio.getDraft()) throw Object.assign(new Error('Save the campaign and approve its script first.'), {step: 2});
            if (!studio.approved()) throw Object.assign(new Error('Review and approve the latest script and brief.'), {step: 2});
            if (!timeline.saved) throw Object.assign(new Error('Review and save the current scene selections and timing.'), {step: 4});
            if (savedBrand !== preferenceData().toString()) throw Object.assign(new Error('Save your current branding and audio choices before rendering.'), {step: 5});
            const payload = data(review ? 'submit' : 'review', new URLSearchParams(new FormData(form)));
            payload.set('request_key', key);
            payload.set('version', studio.getVersion());
            payload.set('revision', timeline.revision);
            payload.set('fingerprint', review);
            const result = await requestRender(studio.endpoint, payload);
            if (!review) {
                review = result.fingerprint;
                summary.textContent = result.width + ' × ' + result.height + ' · ' + result.fps + ' FPS · ' + result.scenes
                    + ' scenes · ' + result.duration.toFixed(2) + 's video · ' + result.narration.toFixed(2)
                    + 's narration. ' + result.scheduled + '.';
                summary.hidden = false;
                element('renderApproveLabel').hidden = false;
                approval.required = true;
                submit.textContent = 'Approve and Queue Video';
                approval.focus();
            } else {
                requestSequence++;
                showJob(result.job);
                modal.hide();
                window.CreativeOps.renderAlert(element('renderActionNotice'), 'success',
                    result.job.status === 'scheduled' ? 'Your video is scheduled for ' + result.job.scheduled + '.' : 'Your video is in the render queue.',
                    'Render Accepted');
                void refresh();
            }
        } catch (error) {
            invalidate();
            alert(errorBox, error, 'Render review needs attention');
        } finally {
            processing.remove();
            submit.disabled = false;
        }
    });

    save.addEventListener('click', async () => {
        save.disabled = true;
        try {
            if (!studio.getDraft()) throw new Error('Save a campaign script before saving branding.');
            const invalid = Object.values(idMap).map(element).find(field => !field.checkValidity());
            if (invalid) {
                const details = invalid.closest('details');
                if (details) details.open = true;
                invalid.reportValidity();
                return;
            }
            const values = preferenceData();
            const baseline = values.toString();
            await requestRender(studio.endpoint, data('save', values));
            savedBrand = baseline;
            hasPreferences = true;
            state();
            window.CreativeOps.renderAlert(brandNotice, 'success', 'These preferences will be used for the next video.', 'Branding and Audio Saved');
        } catch (error) {
            alert(brandNotice, error, 'Branding could not be saved');
        } finally {
            save.disabled = false;
        }
    });
    Object.values(idMap).map(element).forEach(field => ['input', 'change'].forEach(type => field.addEventListener(type, state)));
    document.addEventListener('studio:media-updated', event => {
        timeline = event.detail;
        invalidate();
    });
    document.addEventListener('studio:script-saved', () => {
        if (!hasPreferences && savedBrand === preferenceData().toString()) {
            element('ctaText').value = studio.getCampaignCTA();
            savedBrand = preferenceData().toString();
            element('ctaText').dispatchEvent(new Event('input'));
        }
        invalidate();
        void refresh();
    });
    document.addEventListener('studio:new-copy', () => {
        requestSequence++;
        clearTimeout(poll);
        if (hasPreferences) savedBrand = '';
        showJob(null);
    });
    document.addEventListener('visibilitychange', () => { if (!document.hidden) void refresh(); });
    void refresh();
}

function initRenderQueue(root) {
    const endpoint = root.dataset.endpoint;
    const rows = Array.from(root.querySelectorAll('[data-render-job]'));
    const status = root.querySelector('[data-queue-notice]');
    const modalElement = document.getElementById('queueScheduleModal');
    const modal = bootstrap.Modal.getOrCreateInstance(modalElement);
    const form = modalElement.querySelector('form');
    const scheduleError = modalElement.querySelector('[data-queue-error]');
    let selected = null;
    let timer;
    const noticeKey = 'creativeops-render-queue-notice';
    const notice = sessionStorage.getItem(noticeKey);
    if (notice) {
        sessionStorage.removeItem(noticeKey);
        window.CreativeOps.renderAlert(status, 'success', notice, 'Queue Updated');
    }
    async function perform(action, row, params = new URLSearchParams()) {
        params.set('action', action);
        params.set('draft_id', row.dataset.draft);
        params.set('job_id', row.dataset.renderJob);
        params.set('csrf_token', root.dataset.csrf);
        return requestRender(endpoint, params);
    }
    root.addEventListener('click', async event => {
        const button = event.target.closest('[data-job-action]');
        if (!button || button.disabled) return;
        const action = button.dataset.jobAction;
        const row = button.closest('[data-render-job]');
        if (action === 'reschedule') {
            selected = row;
            form.reset();
            scheduleError.hidden = true;
            form.elements.mode.dispatchEvent(new Event('change'));
            modal.show();
            return;
        }
        if (action === 'cancel' && !window.confirm('Cancel this render job?')) return;
        if (action === 'recover' && !window.confirm('Recover and retry this failed job using its saved snapshot, narration, and media? No paid APIs will be called.')) return;
        button.disabled = true;
        try {
            await perform(action, row);
            const msg = action === 'cancel' ? 'Job cancelled.' : (action === 'recover' ? 'Recovery retry queued using the saved snapshot.' : 'The same video was queued for retry.');
            sessionStorage.setItem('creativeops-render-queue-notice', msg);
            window.location.reload();
        } catch (error) {
            window.CreativeOps.renderAlert(status, 'danger', error.message, 'Queue Action Failed');
            button.disabled = false;
        }
    });
    form.elements.mode.addEventListener('change', () => {
        const custom = form.elements.mode.value === 'custom';
        form.elements.scheduled.required = custom;
        form.elements.scheduled.closest('div').hidden = !custom;
    });
    form.addEventListener('submit', async event => {
        event.preventDefault();
        const button = form.querySelector('button[type="submit"]');
        button.disabled = true;
        try {
            const result = await perform('reschedule', selected, new URLSearchParams(new FormData(form)));
            sessionStorage.setItem('creativeops-render-queue-notice', 'Schedule saved for ' + result.job.scheduled + '.');
            window.location.reload();
        } catch (error) {
            window.CreativeOps.renderAlert(scheduleError, 'danger', error.message, 'Job Could Not Be Rescheduled');
            button.disabled = false;
        }
    });
    async function refresh() {
        clearTimeout(timer);
        if (document.hidden || modalElement.classList.contains('show')) return;
        const active = rows.filter(row => activeRenderStatuses.has(row.dataset.state));
        if (!active.length) return;
        try {
            const url = new URL(endpoint, window.location.href);
            url.searchParams.set('queue', active.slice(0, 50).map(row => row.dataset.renderJob).join(','));
            const result = await requestRender(url);
            for (const job of result.jobs) {
                const row = active.find(item => Number(item.dataset.renderJob) === Number(job.id));
                if (row.dataset.state !== job.status) {
                    window.location.reload();
                    return;
                }
                row.querySelector('[data-render-stage]').textContent = renderStatusText(job);
                row.querySelector('[data-render-progress]').textContent = job.progress === null ? '' : job.progress + '%';
            }
        } catch (error) {
            window.CreativeOps.renderAlert(status, 'warning', error.message, 'Queue Status Could Not Refresh');
        }
        timer = setTimeout(refresh, 12000);
    }
    modalElement.addEventListener('hidden.bs.modal', refresh);
    document.addEventListener('visibilitychange', refresh);
    timer = setTimeout(refresh, 10000);
}

document.addEventListener('DOMContentLoaded', () => {
    const root = document.getElementById('renderQueue');
    if (root) initRenderQueue(root);
});
