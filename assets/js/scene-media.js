function initSceneMedia(studio) {
    const field = id => document.getElementById(id);
    const panel = field('sceneMediaPanel');
    const list = field('sceneMediaList');
    const picker = field('sceneMediaPicker');
    const modal = bootstrap.Modal.getOrCreateInstance(picker);
    const status = field('mediaPlanStatus');
    const results = field('pickerResults');
    const search = field('sceneMediaQuery');
    const providerField = field('sceneStockProvider');
    const category = field('sceneStockCategory');
    const orientation = field('sceneStockOrientation');
    const moreButton = field('pickerMore');
    const pickerStatus = field('pickerStatus');
    const saveButton = field('saveMediaPlan');
    const batchButton = field('findAllMedia');
    const template = field('mediaSceneTemplate');
    const fileUrl = id => panel.dataset.fileUrl + '?id=' + encodeURIComponent(id);
    const parseId = value => Number(value || 0);
    const stopWords = new Set('a an the of and at with to in for from on is by this that our your their it or be as video scene'.split(' '));
    let plan = studio.plan;
    let voice = studio.voice;
    let scenes = plan ? plan.scenes.map(row => makeScene(row)) : [];
    let savedScenes = plan ? JSON.stringify(scenes) : null;
    let waveformId = 0;
    let ready = false;
    let saving = false;
    let searchRequest = 0;
    let copying = false;
    let pickerShown = false;
    let closeAfterShowing = false;
    let batch = false;
    let tab = 'library';
    let sceneKey = null;
    let currentPage = null;
    const suggestions = new Map();
    const stockRequests = new Map();

    const activeScene = () => scenes.find(row => row.scene_key === sceneKey);
    const sourceLabel = value => ({product: 'Product photo', stock: 'Pixabay stock', upload: 'Uploaded media'})[value] || 'My Media';
    const target = () => Number(studio.duration.value);
    const usedIds = scene => scenes.filter(item => item !== scene).map(item => item.media_id).filter(Boolean);

    async function request(action, values) {
        const data = values instanceof FormData ? values : new URLSearchParams(values);
        data.set('action', action);
        data.set('csrf_token', studio.csrf);
        let response;
        let result;
        try {
            response = await fetch(panel.dataset.actionUrl, {method: 'POST', body: data});
            result = await response.json();
        } catch (error) {
            throw new Error('The media request could not be read. Check your session and the server upload limit.');
        }
        if (!response.ok || result.error) {
            const error = new Error(result.error || 'The media request could not be completed.');
            error.code = result.code;
            throw error;
        }
        return result;
    }

    function notice(message, tone) {
        if (window.CreativeOps?.renderAlert) {
            window.CreativeOps.renderAlert(status, tone, message);
            return;
        }
        status.hidden = !message;
        status.className = 'alert alert-' + tone + ' mb-3';
        status.textContent = message;
    }

    function setPickerStatus(message, tone = 'info', heading = '') {
        if (!message) {
            pickerStatus.hidden = true;
            pickerStatus.replaceChildren();
            return;
        }
        if (window.CreativeOps?.renderAlert) {
            window.CreativeOps.renderAlert(pickerStatus, tone, message, heading);
            return;
        }
        pickerStatus.hidden = false;
        pickerStatus.textContent = message;
    }

    function key() {
        return Array.from(crypto.getRandomValues(new Uint8Array(16)), value => value.toString(16).padStart(2, '0')).join('');
    }

    function activeProducts() {
        const options = field('productSelection')?.options || [];
        return Array.from(options).map(option => ({
            id: option.value, name: option.textContent.trim(), selected: option.selected
        }));
    }

    function suggestedWords(scene, includeProducts = true) {
        const productNames = activeProducts().filter(product => scene.products.includes(product.id)).map(product => product.name);
        const objective = studio.getContent().fields.campaign_objective || '';
        const parts = [scene.keywords, scene.visual, scene.narration, ...(includeProducts ? productNames : []), objective];
        return Array.from(new Set(parts.join(' ').toLowerCase().match(/[\p{L}\p{M}\p{N}]{2,}/gu) || []))
            .filter(word => !stopWords.has(word)).slice(0, 8);
    }

    function displayTime(value) {
        const seconds = Math.max(0, Number(value) || 0);
        return Math.floor(seconds / 60) + ':' + (seconds % 60).toFixed(1).padStart(4, '0');
    }

    function makeScene(source = {}) {
        return Object.assign({
            scene_key: key(), duration: 5, narration: '', subtitle: '', visual: '', keywords: '', products: [],
            media_id: null, fit: 'fit', trim_start: 0, trim_end: null, approved: false
        }, source);
    }

    function initialScenes(useEditor = false) {
        const content = useEditor ? studio.getContent() : studio.getSavedContent() || studio.getContent();
        const storyboard = content.scenes.filter(scene => scene.visual || scene.narration || scene.on_screen_text || scene.duration_seconds);
        const featured = activeProducts().filter(item => item.selected);
        function relatedProducts(text) {
            const normalized = text.toLowerCase();
            const matches = featured.filter(product => normalized.includes(product.name.toLowerCase()));
            const specific = /\b(?:product|packaging|packshot|showcase)\b/.test(normalized);
            return (matches.length || !specific ? matches : featured).slice(0, 5).map(product => product.id);
        }
        if (storyboard.length) {
            return storyboard.slice(0, 24).map(scene => makeScene({
                duration: Number(scene.duration_seconds) || Math.max(0.1, Math.round(target() / storyboard.length * 1000) / 1000),
                narration: scene.narration || '', subtitle: scene.on_screen_text || '', visual: scene.visual || '',
                keywords: scene.keywords || '', products: relatedProducts([scene.narration, scene.visual, scene.keywords].join(' '))
            }));
        }
        const narration = (voice?.narration || content.script || '').trim().slice(0, 8000);
        const sentences = narration.match(/[^.!?।\n]+[.!?।]*/gu) || [];
        const groups = [];
        const count = Math.min(6, Math.max(1, sentences.length, Math.ceil(narration.length / 1000)));
        const span = Math.max(1, Math.ceil(sentences.length / count));
        for (let index = 0; index < sentences.length; index += span) {
            const part = sentences.slice(index, index + span).join(' ').trim();
            groups.push(...(part.match(/[\s\S]{1,1500}/gu) || []));
        }
        if (!groups.length) groups.push(narration.slice(0, 1500));
        const reference = Math.min(90 * groups.length, Math.max(0.1 * groups.length, Number(voice?.duration_seconds || target() || 35)));
        const total = groups.reduce((sum, part) => sum + Math.max(part.length, 1), 0);
        let allocated = 0;
        return groups.map((part, index) => {
            const portion = index === groups.length - 1 ? reference - allocated : reference * Math.max(part.length, 1) / total;
            const duration = Math.min(90, Math.max(0.1, Math.round(portion * 1000) / 1000));
            allocated += duration;
            return makeScene({duration, narration: part, products: relatedProducts(part)});
        });
    }

    function previewElement(kind, url, title, poster) {
        if (!url && !poster) return null;
        if (kind === 'video' && url) {
            const player = document.createElement('video');
            player.controls = true;
            player.playsInline = true;
            player.preload = 'none';
            player.src = url;
            if (poster) player.poster = poster;
            player.className = 'co-library-preview';
            player.setAttribute('aria-label', title);
            return player;
        }
        const img = document.createElement('img');
        img.src = poster || url;
        img.alt = title || 'Media preview';
        img.loading = 'lazy';
        img.referrerPolicy = 'no-referrer';
        img.className = 'co-library-preview';
        img.addEventListener('error', () => {
            const fallback = document.createElement('p');
            fallback.className = 'small text-muted mt-1';
            fallback.textContent = 'Preview unavailable';
            img.replaceWith(fallback);
        }, {once: true});
        return img;
    }

    function orientationWarning(item) {
        const ratio = studio.aspect.value;
        return (ratio === '9:16' && Number(item.width) > Number(item.height))
            ? 'Horizontal footage or photography may need cropping for 9:16.' : '';
    }

    function syncTimeline(editedIndex = null) {
        let start = 0;
        Array.from(list.children).forEach((card, index) => {
            const scene = scenes[index];
            const end = start + (Number(scene.duration) || 0);
            const headingEl = card.querySelector('[data-scene-heading]');
            headingEl.textContent = 'Scene ' + (index + 1) + ' · '
                + displayTime(start) + '–' + displayTime(end) + ' · ' + (Number(scene.duration) || 0) + ' s';

            let stateBadge = card.querySelector('[data-scene-state-badge]');
            if (!stateBadge) {
                stateBadge = document.createElement('span');
                stateBadge.setAttribute('data-scene-state-badge', '1');
                headingEl.insertAdjacentElement('afterend', stateBadge);
            }
            card.classList.remove('border-warning', 'border-success');
            if (!scene.media_id) {
                card.classList.add('border-warning');
                stateBadge.className = 'badge text-bg-warning ms-2';
                stateBadge.textContent = 'Missing media';
            } else if (!Number(scene.approved)) {
                stateBadge.className = 'badge text-bg-secondary ms-2';
                stateBadge.textContent = 'Unapproved';
            } else {
                card.classList.add('border-success');
                stateBadge.className = 'badge text-bg-success ms-2';
                stateBadge.textContent = 'Approved';
            }

            card.querySelector('[data-keyword-suggestion]').textContent =
                suggestedWords(scene).length ? 'Suggested search · ' + suggestedWords(scene).join(' ') : '';
            const warning = card.querySelector('[data-media-warning]');
            const messages = [];
            if (scene.media_id) {
                const crop = orientationWarning(scene);
                if (crop) messages.push(crop);
                if (scene.kind === 'video' && Number(scene.trim_end) - Number(scene.trim_start) + 0.001 < Number(scene.duration)) {
                    messages.push('The selected trim is shorter than this scene.');
                }
                if (scene.active !== undefined && !Number(scene.active)) messages.push('This asset is inactive in My Media.');
                if (studio.repeat !== 'allow' && usedIds(scene).map(Number).includes(Number(scene.media_id))) {
                    messages.push('This asset is also selected for another scene.');
                }
            }
            warning.textContent = messages.join(' ');
            warning.hidden = !messages.length;
            start = end;
        });
        const audio = Number(voice?.duration_seconds || 0);
        field('mediaTimeline').textContent = 'Timeline ' + start.toFixed(2) + ' s · Video target ' + target()
            + ' s' + (audio ? ' · Selected voiceover ' + audio.toFixed(2) + ' s' : ' · Choose a voiceover in Step 3 when ready.');
        const voiceTrackLabel = field('timelineVoiceTrackLabel');
        if (voiceTrackLabel) {
            voiceTrackLabel.textContent = voice && voice.voice_name
                ? voice.voice_name + ' · ' + Number(voice.duration_seconds || 0).toFixed(2) + ' s'
                : 'Select a voiceover in Step 3';
        }
        const canvas = field('timelineVoiceWaveform');
        const voiceId = Number(voice?.id || 0);
        if (!panel.classList.contains('d-none') && voiceId !== waveformId) {
            waveformId = voiceId;
            canvas.hidden = true;
            if (voiceId) {
                const url = new URL(studio.peaksUrl, window.location.href);
                url.searchParams.set('id', voiceId);
                fetch(url).then(response => response.ok ? response.json() : {}).then(result => {
                    if (waveformId !== voiceId || !result.peaks?.length) return;
                    const context = canvas.getContext('2d');
                    const width = canvas.width / result.peaks.length;
                    context.clearRect(0, 0, canvas.width, canvas.height);
                    context.fillStyle = '#4f46e5';
                    result.peaks.forEach((peak, index) => {
                        const height = Math.max(1, peak * canvas.height);
                        context.fillRect(index * width, (canvas.height - height) / 2, width * .65, height);
                    });
                    canvas.hidden = false;
                }).catch(() => {});
            }
        }
        const timelineTrack = field('visualTimelineTrack');
        if (timelineTrack) {
            timelineTrack.replaceChildren();
            if (!scenes.length) {
                const empty = document.createElement('div');
                empty.className = 'small text-muted p-2';
                empty.textContent = 'Add a scene or load your Step 2 storyboard to build the timeline.';
                timelineTrack.append(empty);
            } else {
                let clipStart = 0;
                scenes.forEach((scene, index) => {
                    const dur = Number(scene.duration) || 0;
                    const clip = document.createElement('button');
                    clip.type = 'button';
                    clip.className = 'co-timeline-clip'
                        + (!scene.media_id ? ' is-missing' : (Number(scene.approved) ? ' is-approved' : ''));
                    clip.style.flexGrow = String(Math.max(1, Math.round(dur)));
                    clip.setAttribute('role', 'listitem');
                    const thumb = document.createElement('div');
                    thumb.className = 'co-timeline-thumb';
                    if (scene.media_id) {
                        const el = scene.kind === 'video' ? document.createElement('video') : document.createElement('img');
                        el.src = fileUrl(scene.media_id);
                        if (scene.kind === 'video') { el.muted = true; el.preload = 'metadata'; }
                        else { el.alt = scene.title || ('Scene ' + (index + 1)); el.loading = 'lazy'; }
                        thumb.append(el);
                    } else {
                        thumb.innerHTML = '<i class="bi bi-image"></i>';
                    }
                    const metaRow = document.createElement('div');
                    metaRow.className = 'd-flex align-items-center justify-content-between gap-1';
                    const num = document.createElement('span');
                    num.className = 'fw-bold';
                    num.style.fontSize = '0.72rem';
                    num.textContent = 'S' + (index + 1);
                    const durSpan = document.createElement('span');
                    durSpan.className = 'text-muted';
                    durSpan.style.fontSize = '0.68rem';
                    durSpan.textContent = dur.toFixed(1) + 's';
                    metaRow.append(num, durSpan);
                    const sub = document.createElement('div');
                    sub.className = 'text-truncate text-muted';
                    sub.style.fontSize = '0.68rem';
                    sub.textContent = displayTime(clipStart) + ' · ' + (!scene.media_id ? 'Missing' : (Number(scene.approved) ? 'Approved' : 'Unapproved'));
                    clip.append(thumb, metaRow, sub);
                    clip.addEventListener('click', () => {
                        timelineTrack.querySelectorAll('.co-timeline-clip').forEach(c => c.classList.remove('is-active'));
                        clip.classList.add('is-active');
                        const targetCard = list.children[index];
                        if (targetCard) targetCard.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                        const previewSelect = document.getElementById('previewSceneSelect');
                        if (previewSelect) {
                            previewSelect.value = String(index);
                            previewSelect.dispatchEvent(new Event('change'));
                        }
                    });
                    timelineTrack.append(clip);
                    clipStart += dur;
                });
            }
        }
        const approveAllBtn = field('approveAllAssignedBtn');
        if (approveAllBtn) {
            approveAllBtn.disabled = saving || copying || !scenes.some(s => s.media_id && !Number(s.approved));
        }
        const alerts = [];
        if (scenes.length && (Math.abs(start - target()) > 0.25 || (audio && Math.abs(start - audio) > 0.25))) {
            alerts.push('Review the scene durations against the target and selected audio. Scene timing is an estimate.');
        }
        if (contextChanged()) alerts.push('The campaign’s script version, selected voiceover, target, or frame changed. Review the saved assignments before saving again.');
        field('mediaTimingWarning').textContent = alerts.join(' ');
        field('mediaTimingWarning').hidden = !alerts.length;
        saveButton.disabled = saving || copying;
        batchButton.disabled = batch || copying || saving || !scenes.length;
        document.dispatchEvent(new CustomEvent('studio:media-updated', {
            detail: { scenes: scenes.map(s => ({...s})), totalDuration: start, revision: Number(plan?.revision || 0),
                saved: Boolean(plan && !contextChanged() && !saving && !copying && savedScenes === JSON.stringify(scenes)),
                editedIndex }
        }));
    }

    function contextChanged() {
        return plan && (parseId(plan.script_version_id) !== studio.getVersion() || parseId(plan.voiceover_id) !== parseId(voice?.id)
            || Number(plan.target_seconds) !== target() || plan.aspect_ratio !== studio.aspect.value);
    }

    function renderScenes() {
        list.replaceChildren();
        scenes.forEach((scene, index) => {
            const card = template.content.firstElementChild.cloneNode(true);
            card.dataset.sceneKey = scene.scene_key;
            const hasMedia = Boolean(scene.media_id);
            card.querySelector('[data-scene-action="up"]').disabled = index === 0;
            card.querySelector('[data-scene-action="down"]').disabled = index === scenes.length - 1;
            card.querySelector('[data-scene-action="clear"]').hidden = !hasMedia;
            card.querySelector('[data-scene-approval]').hidden = !hasMedia;
            card.querySelectorAll('[data-trim-field]').forEach(node => { node.hidden = scene.kind !== 'video' || !hasMedia; });
            card.querySelectorAll('[data-scene-edit]').forEach(input => {
                const key = input.dataset.sceneEdit;
                if (key === 'approved') input.checked = Boolean(Number(scene.approved));
                else input.value = scene[key] ?? '';
                const handleSceneEdit = () => {
                    const nextValue = key === 'approved' ? input.checked : input.value;
                    if (scene[key] === nextValue) return;
                    scene[key] = nextValue;
                    if (['visual', 'narration', 'keywords'].includes(key)) suggestions.delete(scene.scene_key);
                    syncTimeline(key === 'fit' ? index : null);
                };
                input.addEventListener('input', handleSceneEdit);
                input.addEventListener('change', handleSceneEdit);
            });
            const productOptions = card.querySelector('[data-product-options]');
            const products = activeProducts().filter(product => product.selected || scene.products.includes(product.id));
            card.querySelector('[data-related-label]').textContent = 'Related Products' + (scene.products.length ? ' · ' + scene.products.length : '');
            if (!products.length) productOptions.textContent = 'Choose featured products in Campaign or browse Product Media.';
            products.forEach(product => {
                const label = document.createElement('label');
                label.className = 'form-check small px-0 mb-0';
                const checkbox = document.createElement('input');
                checkbox.type = 'checkbox';
                checkbox.checked = scene.products.includes(product.id);
                checkbox.addEventListener('change', () => {
                    if (checkbox.checked && scene.products.length === 5) {
                        checkbox.checked = false;
                        notice('Choose up to five related products per scene.', 'warning');
                        return;
                    }
                    suggestions.delete(scene.scene_key);
                    scene.products = checkbox.checked ? [...scene.products, product.id] : scene.products.filter(id => id !== product.id);
                    card.querySelector('[data-related-label]').textContent = 'Related Products · ' + scene.products.length;
                    syncTimeline();
                });
                label.append(checkbox, document.createTextNode(product.name));
                productOptions.append(label);
            });
            const media = card.querySelector('[data-selected-media]');
            const relSummary = card.querySelector('[data-related-summary]');
            if (relSummary) {
                relSummary.textContent = scene.products.length ? scene.products.length + ' linked product(s)' : '';
            }
            if (hasMedia) {
                const title = document.createElement('p');
                title.className = 'small fw-semibold mb-1 text-break';
                title.textContent = scene.title + ' · ' + sourceLabel(scene.source) + ' · ' + scene.width + ' × ' + scene.height
                    + (scene.media_duration ? ' · ' + Number(scene.media_duration).toFixed(2) + ' s' : '');
                const wrapper = document.createElement('div');
                wrapper.className = 'co-media-scene-preview';
                wrapper.append(previewElement(scene.kind, fileUrl(scene.media_id), scene.title));
                media.append(title, wrapper);
            } else {
                media.className = 'p-3 rounded-3 border border-dashed bg-light text-center small text-muted';
                media.innerHTML = '<i class="bi bi-image d-block fs-4 mb-1 opacity-50"></i>No media selected yet. Click <strong>Find Media</strong> to choose.';
            }
            const suggested = suggestions.get(scene.scene_key);
            const message = card.querySelector('[data-scene-status]');
            if (suggested) {
                message.hidden = false;
                message.textContent = suggested.error || (suggested.items.length + ' suggestions in ' + tabLabel(suggested.tab) + '.');
            }
            list.append(card);
        });
        syncTimeline();
    }

    async function savePlan() {
        if (saving || copying || batch) return;
        if (!scenes.length || list.querySelector('input:invalid')) {
            notice('Add at least one scene and check its duration and trim values.', 'warning');
            return;
        }
        const changed = contextChanged();
        if (changed && !window.confirm('Save these scene timings and selections against the current script and voiceover?')) return;
        saving = true;
        syncTimeline();
        try {
            if (!await studio.ensureVersion()) throw new Error('Save the campaign before saving the media plan.');
            const result = await request('save', {
                draft_id: studio.getDraftId() || '', version: studio.getVersion() || '', revision: plan?.revision || 0,
                voiceover_id: voice?.id || '', target: studio.duration.value, aspect: studio.aspect.value,
                review: changed ? '1' : '0', title: studio.campaignName.value,
                draft_content: studio.getDraftId() ? '' : JSON.stringify(studio.getContent()), scenes: JSON.stringify(scenes)
            });
            plan = result.plan;
            savedScenes = JSON.stringify(scenes);
            if (!studio.getDraftId()) studio.rememberDraft(plan.draft_id, plan.script_version_id);
            const url = new URL(window.location.href);
            url.searchParams.set('step', '4');
            window.history.replaceState(null, '', url);
            notice('Media plan saved to this campaign.', 'success');
        } catch (error) {
            notice(error.message, 'danger');
        } finally {
            saving = false;
            syncTimeline();
        }
    }

    const tabLabel = value => ({products: 'Product Media', video: 'Stock Videos', image: 'Stock Images', library: 'My Media'})[value];
    const provider = () => studio.providers.find(row => String(row.id) === providerField.value);

    function firstTab(scene) {
        if (studio.preference === 'catalog' || (studio.preference === 'catalog_and_stock' && scene.products.length)) return 'products';
        if (studio.preference === 'uploads' || !provider()) return 'library';
        return provider().kind;
    }

    function updateFilters() {
        const stock = tab === 'video' || tab === 'image';
        field('stockMediaFilters').hidden = !stock;
        field('pickerLibraryFilter').hidden = tab !== 'library';
        field('pickerUpload').hidden = tab !== 'library';
        field('pickerClear').hidden = !activeScene()?.media_id;
        picker.querySelectorAll('[data-picker-tab]').forEach(button => {
            const active = button.dataset.pickerTab === tab;
            button.classList.toggle('active', active);
            button.setAttribute('aria-pressed', String(active));
        });
    }

    function resetProviderFilters() {
        category.value = provider()?.category || '';
        orientation.value = provider()?.orientation || 'auto';
    }

    function switchTab(next, query) {
        searchRequest++;
        tab = next;
        field('sceneMediaSearch').querySelector('button').disabled = false;
        currentPage = null;
        if (query !== undefined) search.value = query;
        results.replaceChildren();
        pickerStatus.hidden = true;
        pickerStatus.replaceChildren();
        moreButton.hidden = true;
        updateFilters();
        if (next === 'image' || next === 'video') {
            setPickerStatus(provider() ? 'Select Search to find stock media.' : 'Enable a stock provider in API Configuration, or choose Product Media or My Media.');
        }
    }

    function toQuery(scene, includeProducts = false) {
        return suggestedWords(scene, includeProducts).join(' ').slice(0, 100);
    }

    async function lookup(next, scene, q, page = 1) {
        if (next === 'products') {
            const result = await request('products', {q, page, products: JSON.stringify(scene.products)});
            return {...result, tab: next, q, page};
        }
        if (next === 'library') {
            const result = await request('library', {q, page, kind: field('pickerLibraryKind').value, avoid: JSON.stringify(usedIds(scene))});
            return {...result, tab: next, q, page};
        }
        if (!provider()) throw new Error('Enable Pixabay in API Configuration, or choose Product Media or My Media.');
        const aspect = studio.aspect.value;
        const desired = orientation.value === 'auto' ? (({'9:16': 'vertical', '16:9': 'horizontal'})[aspect] || 'all') : orientation.value;
        const filters = {q, page, kind: next, aspect,
            provider_id: providerField.value, category: category.value, orientation: next === 'image' ? desired : 'all'};
        const requestKey = JSON.stringify(filters);
        let pending = stockRequests.get(requestKey);
        if (!pending) {
            pending = request('stock', filters).finally(() => stockRequests.delete(requestKey));
            stockRequests.set(requestKey, pending);
        }
        const result = await pending;
        const tokens = toQuery(scene).split(' ').filter(Boolean);
        const score = item => {
            const label = (item.tags || '').toLowerCase();
            const matches = tokens.filter(word => label.includes(word)).length;
            const shape = Number(item.width) < Number(item.height) ? 'vertical' : 'horizontal';
            const repeat = studio.repeat !== 'allow' && usedIds(scene).map(Number).includes(Number(item.asset_id));
            return matches + (shape === desired ? 9 : 0) - (repeat ? 15 : 0) - (studio.repeat === 'recent' && Number(item.recent) ? 10 : 0);
        };
        return {...result, items: [...result.items].sort((a, b) => score(b) - score(a)), tab: next, q, page, aspect};
    }

    function showResults(page, append = false) {
        currentPage = page;
        if (!append) results.replaceChildren();
        setPickerStatus(page.items.length ? '' : 'No matches on this page. Try another search or media source.', 'info', 'No Results');
        page.items.forEach(item => {
            const source = page.tab;
            const isStock = source === 'image' || source === 'video';
            const isLibrary = source === 'library';
            const kind = isLibrary ? item.kind : (source === 'video' ? 'video' : 'image');
            const title = item.title || item.tags || 'Pixabay ' + kind;
            const card = document.createElement('article');
            card.className = 'border rounded-3 p-2';
            // Stock videos load their media stream only when Preview Video is pressed.
            const preview = isLibrary
                ? previewElement(kind, fileUrl(item.id), title)
                : previewElement('image', item.preview, title);
            if (preview) card.append(preview);
            const label = document.createElement('p');
            label.className = 'small fw-semibold text-break mt-2 mb-1 co-media-title-clamp';
            label.title = title;
            label.textContent = title;
            const meta = document.createElement('p');
            meta.className = 'small mb-1 text-muted text-break';
            meta.textContent = [source === 'products' ? item.product_name + (item.primary ? ' · Primary photo' : '')
                : (isStock ? 'Pixabay stock' : sourceLabel(item.source)),
                item.width ? item.width + ' × ' + item.height + (item.width < item.height ? ' · Vertical' : ' · Horizontal') : '',
                item.duration ? Number(item.duration).toFixed(2) + ' s' : '',
                item.bytes ? (isStock && !item.asset_id ? 'Est. ' : '') + (Number(item.bytes) >= 1048576 ? (Number(item.bytes) / 1048576).toFixed(2) + ' MiB' : Math.max(1, Math.round(Number(item.bytes) / 1024)) + ' KiB') : ''].filter(Boolean).join(' · ');
            card.append(label, meta);
            if (isStock) {
                const credit = document.createElement('a');
                credit.href = item.credit;
                credit.target = '_blank';
                credit.rel = 'noopener noreferrer';
                credit.className = 'btn btn-outline-secondary btn-sm mb-1 me-1 text-break';
                credit.textContent = item.author ? 'Pixabay · ' + item.author : 'View on Pixabay';
                card.append(credit);
                if (source === 'video' && item.clip) {
                    const play = document.createElement('button');
                    play.type = 'button';
                    play.className = 'btn btn-outline-secondary btn-sm mb-1';
                    play.textContent = 'Preview Video';
                    play.addEventListener('click', () => {
                        picker.querySelectorAll('video').forEach(player => player.pause());
                        const player = previewElement('video', item.clip, title, item.preview);
                        if (preview?.isConnected) preview.replaceWith(player);
                        else card.prepend(player);
                        play.remove();
                    });
                    card.append(play);
                }
            }
            const warning = orientationWarning(item);
            if (warning) {
                const note = document.createElement('p');
                note.className = 'small text-warning-emphasis mb-1';
                note.textContent = warning;
                card.append(note);
            }
            const button = document.createElement('button');
            const selected = Boolean(activeScene()?.media_id && [item.asset_id, isLibrary ? item.id : 0].map(Number).includes(Number(activeScene().media_id)));
            button.type = 'button';
            button.dataset.defaultLabel = (isLibrary || item.asset_id) ? 'Select Media' : 'Save & Select';
            applyCardState(card, button, selected);
            button.addEventListener('click', () => chooseItem(item, page, button, card));
            card.append(button);
            results.append(card);
        });
        moreButton.hidden = !page.more;
    }

    async function runSearch(page = 1) {
        const scene = activeScene();
        const submit = field('sceneMediaSearch').querySelector('button');
        if (!scene || copying || submit.disabled) return;
        const requestId = ++searchRequest;
        submit.disabled = true;
        moreButton.hidden = true;
        const requestTab = tab;
        setPickerStatus('Searching media…', 'loading', 'Searching');
        try {
            const result = await lookup(requestTab, scene, search.value, page);
            if (requestId === searchRequest) showResults(result, page > 1);
        } catch (error) {
            if (requestId === searchRequest) {
                setPickerStatus(error.message, 'danger', 'Media Search Failed');
                moreButton.hidden = page === 1 || !currentPage?.more;
            }
        } finally {
            if (requestId === searchRequest) submit.disabled = false;
        }
    }

    function openPicker(scene, find) {
        if (saving || copying) return;
        sceneKey = scene.scene_key;
        closeAfterShowing = false;
        const suggested = find ? suggestions.get(sceneKey) : null;
        const preferred = suggested?.tab || firstTab(scene);
        switchTab(preferred, suggested?.q ?? (preferred === 'products' || preferred === 'library' ? '' : toQuery(scene)));
        modal.show();
        if (suggested?.items) showResults(suggested);
        else if (preferred === 'products' || preferred === 'library') void runSearch();
    }

    function clearMedia(scene) {
        if (!scene?.media_id || saving || copying) return;
        if (Number(scene.approved) && !window.confirm('Remove this approved scene assignment?')) return;
        Object.assign(scene, {media_id: null, approved: false, trim_start: 0, trim_end: null, kind: null, title: '', width: 0, height: 0});
        updateFilters();
        renderScenes();
        setPickerStatus('Selection cleared. Save the media plan to keep this change.', 'info', 'Selection Cleared');
    }

    function applyCardState(card, button, isSelected) {
        if (isSelected) {
            card.classList.add('co-media-card-selected');
            button.className = 'btn btn-success w-100 mt-2 co-media-select-btn';
            button.innerHTML = '<i class="bi bi-check-circle-fill me-1" aria-hidden="true"></i>Selected';
            button.disabled = true;
        } else {
            card.classList.remove('co-media-card-selected');
            button.className = 'btn btn-outline-primary w-100 mt-2 co-media-select-btn';
            button.textContent = button.dataset.defaultLabel || 'Save & Select';
            button.disabled = false;
        }
    }

    function assign(scene, item, product) {
        Object.assign(scene, {media_id: item.id, title: item.title, kind: item.kind, source: item.source,
            width: item.width, height: item.height, media_duration: item.duration, active: item.active,
            trim_start: 0, trim_end: item.duration ? Math.min(Number(item.duration), Number(scene.duration)) : null,
            fit: 'fit', approved: false});
        if (product && !scene.products.includes(product) && scene.products.length < 5) scene.products.push(product);
        renderScenes();
        updateFilters();
        if (pickerShown) modal.hide();
        else closeAfterShowing = true;
    }

    async function chooseItem(item, page, button, card) {
        const scene = activeScene();
        if (!scene || copying || saving) return;
        if (Number(scene.approved) && !window.confirm('Replace the approved media for this scene?')) return;
        copying = true;
        syncTimeline();
        const isDirectSelect = page.tab === 'library' || Boolean(item.asset_id);
        const allButtons = Array.from(results.querySelectorAll('.co-media-select-btn'));
        allButtons.forEach(btn => { btn.disabled = true; });
        button.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>'
            + (isDirectSelect ? 'Selecting...' : 'Downloading...');
        setPickerStatus(isDirectSelect ? 'Selecting media…' : 'Downloading and saving media…', 'loading', isDirectSelect ? 'Selecting Media' : 'Downloading Media');
        try {
            let assignedAsset = item;
            if (page.tab === 'library') {
                assign(scene, item);
            } else if (page.tab === 'products') {
                const data = await request('product_copy', {product_id: item.product, image_id: item.id});
                if (!data?.asset?.id) throw new Error('The selected product image could not be saved.');
                item.asset_id = data.asset.id;
                assignedAsset = data.asset;
                assign(scene, data.asset, item.product);
            } else {
                const data = await request('stock_copy', {cache: page.cache, stock_id: item.id, aspect: page.aspect, rendition: item.rendition});
                if (!data?.asset?.id) throw new Error('The selected stock asset could not be saved.');
                item.asset_id = data.asset.id;
                assignedAsset = data.asset;
                assign(scene, data.asset);
            }
            results.querySelectorAll('article.co-media-card-selected').forEach(prevCard => {
                const prevBtn = prevCard.querySelector('.co-media-select-btn');
                if (prevBtn && prevBtn !== button) applyCardState(prevCard, prevBtn, false);
            });
            button.dataset.defaultLabel = 'Select Media';
            applyCardState(card, button, true);
            const okMsg = 'Media assigned: ' + (assignedAsset.title || 'Selected asset');
            notice(okMsg, 'success');
            if (window.CreativeOps?.toast) window.CreativeOps.toast(okMsg, 'success');
        } catch (error) {
            const errText = error.message || 'Unable to select media. Please try again.';
            setPickerStatus(errText, 'danger', 'Media Selection Failed');
            if (window.CreativeOps?.toast) window.CreativeOps.toast(errText, 'danger');
            allButtons.forEach(btn => {
                const parentCard = btn.closest('article');
                if (parentCard && !parentCard.classList.contains('co-media-card-selected')) {
                    btn.disabled = false;
                }
            });
            applyCardState(card, button, false);
        } finally {
            copying = false;
            syncTimeline();
        }
    }

    async function findAll() {
        if (batch || copying || saving || !scenes.length) return;
        batch = true;
        syncTimeline();
        const limit = Number(provider()?.batch_limit || 24);
        const queue = scenes.filter(scene => !suggestions.has(scene.scene_key)).slice(0, limit);
        if (!queue.length) queue.push(...scenes.slice(0, limit));
        let finished = 0;
        try {
            for (const scene of queue) {
                if (!scenes.includes(scene)) continue;
                notice('Finding media for ' + (finished + 1) + ' of ' + queue.length + ' scenes…', 'info');
                const source = firstTab(scene);
                try {
                    let result = await lookup(source, scene, source === 'products' || source === 'library' ? '' : toQuery(scene));
                    if (!result.items.length && source === 'video') result = await lookup('image', scene, toQuery(scene));
                    if (!result.items.length && source === 'products' && studio.preference === 'catalog_and_stock' && provider()) {
                        result = await lookup(provider().kind, scene, toQuery(scene, false));
                    }
                    if (!result.items.length && source !== 'library') result = await lookup('library', scene, toQuery(scene, true));
                    suggestions.set(scene.scene_key, result);
                } catch (error) {
                    if (error.code === 'application_search_limit' || error.code === 'provider_search_limit') {
                        notice(error.message, 'danger');
                        return;
                    }
                    suggestions.set(scene.scene_key, {tab: source, error: error.message});
                }
                finished++;
            }
            notice('Search checked ' + finished + ' of ' + scenes.length + ' scenes. Open Find Media on a scene to review its results.', 'info');
        } finally {
            batch = false;
            renderScenes();
        }
    }

    list.addEventListener('click', event => {
        const button = event.target.closest('[data-scene-action]');
        if (!button) return;
        const index = scenes.findIndex(scene => scene.scene_key === button.closest('[data-scene-key]').dataset.sceneKey);
        const scene = scenes[index];
        if (!scene || saving) return;
        const action = button.dataset.sceneAction;
        if (action === 'find' || action === 'change') openPicker(scene, action === 'find');
        else if (action === 'clear') clearMedia(scene);
        else if (action === 'delete') {
            if (copying || batch) return;
            if (scene.media_id && !window.confirm('Remove this scene and its assignment from the plan?')) return;
            scenes.splice(index, 1);
            suggestions.delete(scene.scene_key);
            renderScenes();
        } else {
            const next = action === 'up' ? index - 1 : index + 1;
            if (scenes[next]) [scenes[index], scenes[next]] = [scenes[next], scenes[index]];
            renderScenes();
        }
    });

    field('addMediaScene').addEventListener('click', () => {
        if (saving || copying || scenes.length >= 24) {
            if (scenes.length >= 24) notice('A campaign can have up to 24 media scenes.', 'warning');
            return;
        }
        scenes.push(makeScene());
        renderScenes();
    });
    field('loadMediaStoryboard').addEventListener('click', () => {
        if (saving || copying || batch) return;
        if (scenes.length && !window.confirm('Replace the current media scenes with the Step 2 storyboard or an editable starting timeline?')) return;
        scenes = initialScenes(true);
        suggestions.clear();
        renderScenes();
        notice('Starting timeline loaded. Review scene timings and save the media plan.', 'info');
    });
    picker.querySelectorAll('[data-picker-tab]').forEach(button => button.addEventListener('click', () => {
        const next = button.dataset.pickerTab;
        const scene = activeScene();
        if (copying || next === tab || !scene) return;
        const local = next === 'products' || next === 'library';
        switchTab(next, local ? '' : toQuery(scene));
        if (local) void runSearch();
    }));
    field('sceneMediaSearch').addEventListener('submit', event => {
        event.preventDefault();
        void runSearch();
    });
    field('pickerUploadForm').addEventListener('submit', async event => {
        event.preventDefault();
        const scene = activeScene();
        if (!scene || copying || saving) return;
        if (Number(scene.approved) && !window.confirm('Replace the approved media for this scene?')) return;
        copying = true;
        syncTimeline();
        pickerStatus.textContent = 'Uploading selected file…';
        try {
            const data = await request('upload', new FormData(event.target));
            assign(scene, data.asset);
            event.target.reset();
        } catch (error) {
            pickerStatus.textContent = error.message;
        } finally {
            copying = false;
            syncTimeline();
        }
    });
    providerField.addEventListener('change', resetProviderFilters);
    moreButton.addEventListener('click', () => { if (currentPage?.more) void runSearch(currentPage.page + 1); });
    field('pickerClear').addEventListener('click', () => clearMedia(activeScene()));
    picker.addEventListener('shown.bs.modal', () => {
        pickerShown = true;
        if (closeAfterShowing) modal.hide();
    });
    picker.addEventListener('hidden.bs.modal', () => {
        pickerShown = false;
        closeAfterShowing = false;
        picker.querySelectorAll('video').forEach(player => player.pause());
        list.querySelector('[data-scene-key="' + sceneKey + '"] [data-scene-action="change"]')?.focus();
    });
    saveButton.addEventListener('click', savePlan);
    batchButton.addEventListener('click', findAll);
    const approveAllBtn = field('approveAllAssignedBtn');
    if (approveAllBtn) {
        approveAllBtn.addEventListener('click', () => {
            let count = 0;
            scenes.forEach(s => {
                if (s.media_id && !Number(s.approved)) {
                    s.approved = true;
                    count++;
                }
            });
            if (count > 0) {
                renderScenes();
                notice('Marked ' + count + ' assigned scene(s) as approved. Save the media plan to persist.', 'success');
            }
        });
    }
    studio.duration.addEventListener('input', syncTimeline);
    studio.aspect.addEventListener('change', syncTimeline);
    document.addEventListener('studio:script-saved', syncTimeline);
    document.addEventListener('studio:new-copy', () => {
        plan = null;
        voice = null;
        scenes = [];
        savedScenes = null;
        ready = false;
        list.replaceChildren();
        syncTimeline();
    });
    document.addEventListener('studio:voiceover-selected', event => {
        voice = event.detail;
        syncTimeline();
    });
    function openStep() {
        if (panel.classList.contains('d-none')) return;
        if (!ready) {
            scenes = plan ? plan.scenes.map(row => makeScene(row)) : initialScenes();
            ready = true;
        }
        renderScenes();
    }
    resetProviderFilters();
    new MutationObserver(openStep).observe(panel, {attributes: true, attributeFilter: ['class']});
    if (panel.classList.contains('d-none')) syncTimeline();
    else openStep();
}
