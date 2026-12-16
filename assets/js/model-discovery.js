$(function () {
    function requestModels(url, provider, token, refresh) {
        return $.ajax({
            url: url,
            method: 'POST',
            dataType: 'json',
            data: {id: provider, csrf_token: token, refresh: refresh ? '1' : '0'}
        });
    }

    function discoveryError(response) {
        if (response.status === 403 || response.status === 200) {
            return 'Reload the page to renew your session.';
        }
        return response.responseJSON?.error || 'Studio could not retrieve the model list. Try again.';
    }

    const testForm = $('#testProvider');
    testForm.on('submit', function (event) {
        event.preventDefault();
        const button = testForm.find('button');
        const status = $('#connectionStatus');
        const result = $('#connectionResult');
        const view = $('#viewAvailableModels');
        button.prop('disabled', true);
        result.removeClass('alert-danger alert-success alert-warning').addClass('alert-info').prop('hidden', false);
        status.html('<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>Checking the saved model endpoint…');
        view.prop('hidden', true);
        requestModels(testForm.attr('action'), testForm.find('[name=id]').val(), testForm.find('[name=csrf_token]').val(), true)
            .done(function (response) {
                const count = response.models.length;
                result.removeClass('alert-info').addClass('alert-success');
                status.html('<i class="bi bi-check-circle-fill me-1" aria-hidden="true"></i><strong>Connected:</strong> ' + count + (count === 1 ? ' model available.' : ' models available.'));
                view.prop('hidden', false);
            })
            .fail(function (response) {
                const unsupported = response.responseJSON?.unsupported;
                result.removeClass('alert-info').addClass(unsupported ? 'alert-warning' : 'alert-danger');
                const icon = unsupported ? 'bi-exclamation-triangle-fill' : 'bi-x-circle-fill';
                const heading = unsupported ? 'Connection not verified: ' : 'Connection failed: ';
                status.empty().append($('<i>', {class: 'bi ' + icon + ' me-1', 'aria-hidden': 'true'}), $('<strong>').text(heading), document.createTextNode(discoveryError(response)));
            })
            .always(function () {
                button.prop('disabled', false);
            });
    });

    const discovery = $('#modelDiscovery');
    if (!discovery.length) {
        return;
    }
    const form = $('#modelForm');
    const provider = $('#provider_id');
    const token = form.find('[name=csrf_token]').val();
    const identity = $('#modelIdentity');
    const modelCode = $('#model_code');
    const modelName = $('#name');
    const picker = $('#availableModels');
    const search = $('#modelSearch');
    const status = $('#discoveryStatus');
    const options = $('#modelOptions');
    const fetchButton = $('#fetchModels');
    const restored = JSON.parse(discovery.attr('data-selected'));
    let catalog = new Map();
    let selection = new Set();
    let request;
    let manualCode = modelCode.val();
    let manualName = modelName.val();

    function updateSelection() {
        const multiple = selection.size > 1;
        identity.prop({hidden: multiple, disabled: multiple});
        $('#sharedModelSettings').prop('hidden', !multiple);
        $('#modelAction').val(multiple ? 'import' : 'save');
        $('#selectedModels').val(JSON.stringify([...selection]));
        $('#modelSelectionCount').text(selection.size ? '(' + selection.size + ' selected)' : '');
        $('#saveModel span').text(multiple ? 'Import ' + selection.size + ' Models' : 'Save Model');
        if (selection.size === 1) {
            const model = catalog.get(selection.values().next().value);
            modelCode.val(model.id);
            modelName.val(model.name);
        } else if (!selection.size) {
            modelCode.val(manualCode);
            modelName.val(manualName);
        }
    }

    function filterModels() {
        const query = search.val().trim().toLowerCase();
        let visible = 0;
        for (const model of catalog.values()) {
            const matches = model.searchText.includes(query);
            model.row.hidden = !matches;
            visible += Number(matches);
        }
        $('#emptyModelSearch').prop('hidden', visible > 0);
    }

    function loadModels(refresh, selectedIds) {
        if (request) {
            request.abort();
        }
        picker.prop({hidden: true, open: false});
        options.empty();
        search.val('');
        catalog = new Map();
        selection = new Set();
        updateSelection();
        discovery.prop('hidden', !provider.val());
        if (!provider.val()) {
            return;
        }
        fetchButton.prop('disabled', true);
        status.attr('class', 'form-text text-info mt-0').html('<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>Fetching models…');
        request = requestModels(discovery.attr('data-url'), provider.val(), token, refresh)
            .done(function (response) {
                const fragment = document.createDocumentFragment();
                for (const model of response.models) {
                    const row = document.createElement('div');
                    const label = $('<label>', {class: 'd-flex align-items-center gap-2 py-2 border-bottom co-settings-summary'});
                    const checkbox = $('<input>', {class: 'form-check-input flex-shrink-0 mt-0', type: 'checkbox', value: model.id});
                    const modelText = $('<span>', {class: 'text-break small'}).text(model.name).appendTo(label);
                    if (model.name !== model.id) {
                        $('<span>', {class: 'd-block text-muted'}).text(model.id).appendTo(modelText);
                    }
                    if (model.configured) {
                        checkbox.prop('disabled', true);
                        $('<span>', {class: 'd-block text-muted'}).text('Already configured').appendTo(modelText);
                    } else if (selectedIds.includes(model.id)) {
                        checkbox.prop('checked', true);
                        selection.add(model.id);
                    }
                    label.prepend(checkbox).appendTo(row);
                    catalog.set(model.id, {...model, row: row, searchText: (model.name + ' ' + model.id).toLowerCase()});
                    fragment.append(row);
                }
                options.append(fragment);
                const count = catalog.size;
                picker.prop({hidden: count === 0, open: count > 0});
                if (count) {
                    status.attr('class', 'form-text text-success mt-0').html('<i class="bi bi-check-circle-fill me-1" aria-hidden="true"></i>' + count + (count === 1 ? ' model available.' : ' models available.'));
                } else {
                    status.attr('class', 'form-text text-warning-emphasis mt-0').html('<i class="bi bi-exclamation-triangle-fill me-1" aria-hidden="true"></i>The provider returned an empty model list.');
                }
                filterModels();
            })
            .fail(function (response, reason) {
                if (reason !== 'abort') {
                    status.attr('class', 'alert alert-danger small py-2 px-3 mt-2 mb-0 d-flex align-items-center gap-2').empty()
                        .append($('<i>', {class: 'bi bi-x-circle-fill flex-shrink-0', 'aria-hidden': 'true'}), $('<span>').text(discoveryError(response)));
                }
            })
            .always(function () {
                fetchButton.prop('disabled', false);
                updateSelection();
            });
    }

    identity.on('input', 'input', function () {
        if (!selection.size) {
            manualCode = modelCode.val();
            manualName = modelName.val();
        }
    });
    options.on('change', 'input', function () {
        if (this.checked) {
            selection.add(this.value);
        } else {
            selection.delete(this.value);
        }
        updateSelection();
    });
    search.on('input', filterModels);
    search.on('keydown', function (event) {
        if (event.key === 'Enter') {
            event.preventDefault();
        }
    });
    provider.on('change', function () {
        manualCode = '';
        manualName = '';
        loadModels(false, []);
    });
    fetchButton.on('click', function () {
        loadModels(true, [...selection]);
    });
    loadModels(false, restored);
});
