/**
 * CreativeOps Studio — Shared Frontend Interactions
 * Lightweight jQuery + Bootstrap 5 helpers.
 */
(function ($) {
    'use strict';

    window.CreativeOps = {
        /**
         * Show a clean Bootstrap toast notification.
         * @param {string} message
         * @param {'info'|'success'|'warning'|'danger'} type
         */
        toast: function (message, type) {
            var container = document.getElementById('coToastContainer');
            if (!container || typeof bootstrap === 'undefined') {
                return;
            }
            var iconMap = {
                info: 'bi-info-circle-fill text-primary',
                success: 'bi-check-circle-fill text-success',
                warning: 'bi-exclamation-triangle-fill text-warning',
                danger: 'bi-x-circle-fill text-danger'
            };
            var iconClass = iconMap[type] || iconMap.info;

            var toastEl = document.createElement('div');
            toastEl.className = 'toast align-items-center border-0 shadow-sm bg-white';
            toastEl.setAttribute('role', 'status');
            toastEl.setAttribute('aria-live', 'polite');
            toastEl.setAttribute('aria-atomic', 'true');

            toastEl.innerHTML =
                '<div class="d-flex align-items-center p-2">' +
                '  <i class="bi ' + iconClass + ' fs-5 ms-2 me-2"></i>' +
                '  <div class="toast-body py-1 px-1 small fw-medium text-dark"></div>' +
                '  <button type="button" class="btn-close me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>' +
                '</div>';

            toastEl.querySelector('.toast-body').textContent = message;
            container.appendChild(toastEl);

            var bsToast = new bootstrap.Toast(toastEl, { delay: 3500 });
            toastEl.addEventListener('hidden.bs.toast', function () {
                toastEl.remove();
            });
            bsToast.show();
        },

        /**
         * Render a consistent Bootstrap 5 alert with icon, heading, and safe text.
         * @param {HTMLElement|null} el
         * @param {'danger'|'warning'|'success'|'info'|'loading'|''} tone
         * @param {string} message
         * @param {string} [heading]
         */
        renderAlert: function (el, tone, message, heading) {
            if (!el) {
                return;
            }
            if (!message) {
                el.hidden = true;
                el.replaceChildren();
                return;
            }
            var map = {
                danger: { cls: 'alert-danger', icon: 'bi-x-circle-fill', title: 'Error' },
                warning: { cls: 'alert-warning', icon: 'bi-exclamation-triangle-fill', title: 'Warning' },
                success: { cls: 'alert-success', icon: 'bi-check-circle-fill', title: 'Success' },
                info: { cls: 'alert-info', icon: 'bi-info-circle-fill', title: 'Information' },
                loading: { cls: 'alert-info', icon: '', title: 'Processing' }
            };
            var cfg = map[tone] || map.info;
            el.hidden = false;
            el.className = 'alert ' + cfg.cls + ' small d-flex align-items-start gap-2 mb-3';
            el.setAttribute('role', tone === 'danger' || tone === 'warning' ? 'alert' : 'status');
            el.replaceChildren();

            if (tone === 'loading') {
                var spin = document.createElement('span');
                spin.className = 'spinner-border spinner-border-sm flex-shrink-0 mt-1';
                spin.setAttribute('aria-hidden', 'true');
                el.appendChild(spin);
            } else {
                var icon = document.createElement('i');
                icon.className = 'bi ' + cfg.icon + ' fs-6 flex-shrink-0';
                icon.setAttribute('aria-hidden', 'true');
                el.appendChild(icon);
            }

            var body = document.createElement('div');
            body.className = 'flex-grow-1 text-break';
            var titleEl = document.createElement('div');
            titleEl.className = 'fw-semibold';
            titleEl.textContent = heading || cfg.title;
            var msgEl = document.createElement('div');
            msgEl.textContent = message;
            body.appendChild(titleEl);
            body.appendChild(msgEl);
            el.appendChild(body);

            if (tone === 'danger' || tone === 'warning') {
                el.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
            }
        },

        /**
         * Initialize Select2 on eligible select controls within a container.
         * Skips simple <=2 option selects unless explicitly opted in via data-select2="true".
         */
        initSelect2: function (container) {
            if (typeof jQuery === 'undefined' || typeof jQuery.fn.select2 === 'undefined') {
                return;
            }
            var $root = container ? jQuery(container) : jQuery(document);
            $root.find('select').each(function () {
                var el = this;
                var $el = jQuery(el);
                if ($el.hasClass('no-select2') || $el.attr('data-select2') === 'false' || $el.data('select2')) {
                    return;
                }
                var optCount = el.options ? el.options.length : 0;
                var forceOptIn = $el.attr('data-select2') === 'true' || el.multiple;
                if (!forceOptIn && optCount <= 2) {
                    return;
                }

                var $modal = $el.closest('.modal');
                var firstOpt = el.options && el.options.length ? el.options[0] : null;
                var hasEmptyFirst = firstOpt && firstOpt.value === '';
                var allowClear = !el.multiple && !el.required && hasEmptyFirst && $el.attr('data-allow-clear') !== 'false';
                if ($el.attr('data-allow-clear') === 'true' && hasEmptyFirst) {
                    allowClear = true;
                }

                var opts = {
                    width: '100%',
                    allowClear: allowClear,
                    placeholder: hasEmptyFirst ? firstOpt.text : ($el.attr('data-placeholder') || ''),
                    minimumResultsForSearch: el.multiple || optCount >= 6 ? 0 : 8,
                    templateResult: function (data) {
                        if (data.element && data.element.disabled && data.element.hidden) {
                            return null;
                        }
                        return data.text;
                    }
                };
                if ($modal.length) {
                    opts.dropdownParent = $modal;
                }

                $el.select2(opts);
                if (allowClear && !el.multiple) {
                    $el.next('.select2-container').find('.select2-selection--single').addClass('co-select2-clearable');
                }
            });
        }
    };

    $(function () {
        window.CreativeOps.initSelect2(document);
        var $shell = $('#coShell');
        var $toggleBtn = $('#coSidebarToggle');
        var storageKey = 'co_sidebar_collapsed';
        var tooltipInstances = [];

        function syncCollapsedTooltips() {
            tooltipInstances.forEach(function (t) { t.dispose(); });
            tooltipInstances = [];
            if ($shell.hasClass('is-sidebar-collapsed') && typeof bootstrap !== 'undefined') {
                document.querySelectorAll('#coSidebar [data-co-tooltip]').forEach(function (el) {
                    el.setAttribute('data-bs-title', el.getAttribute('data-co-tooltip'));
                    tooltipInstances.push(new bootstrap.Tooltip(el, {
                        placement: 'right',
                        trigger: 'hover focus'
                    }));
                });
            }
        }

        if ($shell.length) {
            try {
                if (localStorage.getItem(storageKey) === '1') {
                    $shell.addClass('is-sidebar-collapsed');
                }
            } catch (e) {
                // Ignore storage errors
            }
            syncCollapsedTooltips();

            $toggleBtn.on('click', function () {
                $shell.toggleClass('is-sidebar-collapsed');
                try {
                    localStorage.setItem(storageKey, $shell.hasClass('is-sidebar-collapsed') ? '1' : '0');
                } catch (e) {
                    // Ignore storage errors
                }
                syncCollapsedTooltips();
            });
        }

        // Unavailable service action handler (clean, non-technical messaging)
        $(document).on('click', '[data-unavailable-action]', function (e) {
            e.preventDefault();
            var label = $(this).data('unavailable-action') || 'This action';
            window.CreativeOps.toast(label + ' is not available yet.', 'info');
        });

        // Scroll server-rendered error alert into view on load.
        var serverErr = document.querySelector('[data-co-alert="error"]');
        if (serverErr) {
            serverErr.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        }

        // Inline field validation feedback below invalid controls and open collapsed <details>.
        document.addEventListener('invalid', function (event) {
            var target = event.target;
            if (!target || !target.classList) {
                return;
            }
            var details = target.closest('details');
            if (details) {
                details.open = true;
            }
            target.classList.add('is-invalid');
            var parent = target.parentElement;
            if (parent) {
                var fb = parent.querySelector('.invalid-feedback[data-co-inline]');
                if (!fb) {
                    fb = document.createElement('div');
                    fb.className = 'invalid-feedback';
                    fb.setAttribute('data-co-inline', '1');
                    parent.appendChild(fb);
                }
                fb.textContent = target.validationMessage || 'Please enter a valid value.';
            }
        }, true);

        $(document).on('input change', '.is-invalid', function () {
            if (this.checkValidity()) {
                this.classList.remove('is-invalid');
                var fb = this.parentElement ? this.parentElement.querySelector('.invalid-feedback[data-co-inline]') : null;
                if (fb) {
                    fb.remove();
                }
            }
        });
    });
})(jQuery);
