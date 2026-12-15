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
        }
    };

    $(function () {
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
    });
})(jQuery);
