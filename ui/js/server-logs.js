// Server Logs viewer behaviour ported from Dwemer-Dashboard ed079e1 distro_debugger.php.
(function () {
    const page = document.querySelector('[data-server-logs]');
    if (!page) {
        return;
    }

    const TIMEZONE_KEY = 'lorkhan_server_logs_timezone';
    const LEVELS = ['error', 'warn', 'info', 'debug', 'trace'];
    const grid = page.querySelector('[data-log-grid]');
    const launcherOrigin = page.dataset.launcherOrigin || '';
    const diagnosticsFrame = document.querySelector('iframe[name="diagnosticsDownloadFrame"]');
    let useLocalTime = false;
    let diagnosticsButton = null;
    let diagnosticsTimeout = null;

    try {
        useLocalTime = localStorage.getItem(TIMEZONE_KEY) === 'local';
    } catch (error) {
        // Storage can be unavailable in embedded or private contexts; default to UTC.
    }

    function clearDiagnosticsLoading() {
        if (diagnosticsButton) {
            diagnosticsButton.removeAttribute('aria-busy');
            diagnosticsButton.removeAttribute('aria-disabled');
        }
        if (diagnosticsTimeout !== null) {
            window.clearTimeout(diagnosticsTimeout);
        }
        diagnosticsButton = null;
        diagnosticsTimeout = null;
    }

    page.querySelectorAll('.diagnostics-button').forEach((button) => {
        button.addEventListener('click', (event) => {
            if (button.getAttribute('aria-busy') === 'true') {
                event.preventDefault();
                return;
            }
            clearDiagnosticsLoading();
            diagnosticsButton = button;
            button.setAttribute('aria-busy', 'true');
            button.setAttribute('aria-disabled', 'true');
            diagnosticsTimeout = window.setTimeout(clearDiagnosticsLoading, 120000);
        });
    });

    window.addEventListener('message', (event) => {
        const type = event.data && event.data.type;
        if (event.origin !== launcherOrigin || !diagnosticsFrame || event.source !== diagnosticsFrame.contentWindow
            || (type !== 'dwemerdistro-diagnostics-ready' && type !== 'dwemerdistro-diagnostics-error')) {
            return;
        }
        clearDiagnosticsLoading();
    });

    function formatUtc(date) {
        const pad = (value) => String(value).padStart(2, '0');
        return date.getUTCFullYear() + '-' + pad(date.getUTCMonth() + 1) + '-' + pad(date.getUTCDate()) + ' '
            + pad(date.getUTCHours()) + ':' + pad(date.getUTCMinutes()) + ':' + pad(date.getUTCSeconds()) + ' UTC';
    }

    function convertTimestampElements(scope) {
        scope.querySelectorAll('.timestamp[data-utc], .time-value[data-utc]').forEach((element) => {
            const date = new Date(element.getAttribute('data-utc') || '');
            if (!Number.isNaN(date.getTime())) {
                element.textContent = useLocalTime ? date.toLocaleString() + ' Local' : formatUtc(date);
            }
        });
    }

    function updateTimezoneToggleText() {
        page.querySelectorAll('.tab-timezone-button span').forEach((label) => {
            label.textContent = useLocalTime ? 'Timezone: Local' : 'Timezone: UTC';
        });
    }

    function applySearchToContainer(container, query) {
        const q = query.trim().toLowerCase();
        container.querySelectorAll('.log-entry').forEach((row) => {
            row.style.display = !q || (row.textContent || '').toLowerCase().includes(q) ? '' : 'none';
        });
    }

    function updateLevelCounts(containerId) {
        const container = document.getElementById(containerId + '_container');
        if (!container) {
            return;
        }
        LEVELS.forEach((level) => {
            const count = document.getElementById(containerId + '_' + level + '_count');
            if (count) {
                count.textContent = String(container.querySelectorAll('.log-entry[data-level="' + level + '"]').length);
            }
        });
    }

    function applyLevelFilters(containerId) {
        const container = document.getElementById(containerId + '_container');
        if (!container) {
            return;
        }
        const queryInput = page.querySelector('.search-input[data-target="' + containerId + '_container"]');
        const query = queryInput ? (queryInput.value || '').trim().toLowerCase() : '';
        const levelEnabled = {};
        page.querySelectorAll('.level-filter[data-container="' + containerId + '"]').forEach((checkbox) => {
            levelEnabled[checkbox.dataset.level] = checkbox.checked;
        });
        container.querySelectorAll('.log-entry').forEach((entry) => {
            const level = entry.dataset.level || '';
            const levelPass = !level || !!levelEnabled[level];
            const searchPass = !query || (entry.textContent || '').toLowerCase().includes(query);
            entry.style.display = levelPass && searchPass ? '' : 'none';
        });
    }

    async function copyText(value) {
        if (value === '') {
            return false;
        }
        try {
            if (navigator.clipboard && window.isSecureContext) {
                await navigator.clipboard.writeText(value);
                return true;
            }
        } catch (error) {
            // Fall back to a temporary selection below.
        }
        try {
            const textarea = document.createElement('textarea');
            textarea.value = value;
            textarea.setAttribute('readonly', 'readonly');
            textarea.style.position = 'fixed';
            textarea.style.top = '-9999px';
            textarea.style.left = '-9999px';
            document.body.appendChild(textarea);
            textarea.select();
            textarea.setSelectionRange(0, value.length);
            const copied = document.execCommand('copy');
            document.body.removeChild(textarea);
            return copied;
        } catch (error) {
            return false;
        }
    }

    function initializeLogControls(root) {
        root.querySelectorAll('.search-input').forEach((input) => {
            input.addEventListener('input', () => applyLevelFilters((input.dataset.target || '').replace('_container', '')));
        });
        root.querySelectorAll('.modal-search-input').forEach((input) => {
            input.addEventListener('input', () => {
                const target = document.getElementById(input.dataset.target || '');
                if (target) {
                    applySearchToContainer(target, input.value || '');
                }
            });
        });
        root.querySelectorAll('.level-filter').forEach((checkbox) => {
            checkbox.addEventListener('change', () => applyLevelFilters(checkbox.dataset.container || ''));
        });
        root.querySelectorAll('.filter-btn[data-container]').forEach((button) => {
            button.addEventListener('click', () => {
                const containerId = button.dataset.container || '';
                page.querySelectorAll('.level-filter[data-container="' + containerId + '"]').forEach((checkbox) => {
                    checkbox.checked = button.dataset.action === 'all';
                });
                applyLevelFilters(containerId);
            });
        });
        root.querySelectorAll('.llm-section-btn').forEach((button) => {
            button.addEventListener('click', () => {
                const container = document.getElementById(button.dataset.target || '');
                if (container) {
                    container.querySelectorAll('details.llm-collapsible').forEach((entry) => {
                        entry.open = button.dataset.detailsAction === 'open';
                    });
                }
            });
        });
        root.querySelectorAll('.log-container[data-level-filter="1"]').forEach((container) => {
            const containerId = container.id.replace('_container', '');
            updateLevelCounts(containerId);
            applyLevelFilters(containerId);
        });
        root.querySelectorAll('.expand-button').forEach((button) => {
            button.addEventListener('click', () => {
                const source = document.getElementById(button.dataset.source || '');
                const modal = document.getElementById(button.dataset.modal || '');
                const modalContent = modal ? document.getElementById(modal.id + '_content') : null;
                if (!source || !modal || !modalContent) {
                    return;
                }
                modalContent.innerHTML = '<div class="log-container">' + source.innerHTML + '</div>';
                modal.classList.add('open');
                convertTimestampElements(modal);
                const search = modal.querySelector('.modal-search-input');
                if (search) {
                    search.value = '';
                    search.focus();
                }
            });
        });
        convertTimestampElements(root);
    }

    // Fetch the log cards after the shell renders so the Control Panel tab opens immediately.
    async function loadLogPanel() {
        grid.setAttribute('aria-busy', 'true');
        grid.innerHTML = '<div class="info-message" role="status">Loading logs...</div>';
        try {
            const response = await fetch(page.dataset.logPanelUrl || '', {
                credentials: 'same-origin',
                headers: { Accept: 'text/html' },
            });
            if (!response.ok) {
                throw new Error('HTTP ' + String(response.status));
            }
            grid.innerHTML = await response.text();
            initializeLogControls(grid);
        } catch (error) {
            grid.innerHTML = '<div class="error-message" role="alert">Could not load logs. <button class="filter-btn lazy-panel-retry" type="button">Retry</button></div>';
            const retry = grid.querySelector('.lazy-panel-retry');
            if (retry) {
                retry.addEventListener('click', loadLogPanel);
            }
        } finally {
            grid.removeAttribute('aria-busy');
        }
    }

    function downloadVisibleLogs() {
        const chunks = [];
        grid.querySelectorAll('.log-section').forEach((section) => {
            const title = section.querySelector('.section-header h2');
            chunks.push('==== ' + (title ? title.textContent.trim() : 'Log') + ' ====');
            section.querySelectorAll('.log-entry').forEach((row) => {
                if (window.getComputedStyle(row).display === 'none') {
                    return;
                }
                const line = String(row.textContent || '').replace(/\r?\n$/, '');
                if (line !== '') {
                    chunks.push(line);
                }
            });
            chunks.push('');
        });
        const now = new Date();
        const stamp = [now.getUTCFullYear(), now.getUTCMonth() + 1, now.getUTCDate(), now.getUTCHours(), now.getUTCMinutes(), now.getUTCSeconds()]
            .map((value, index) => (index === 0 ? String(value) : String(value).padStart(2, '0'))).join('');
        const link = document.createElement('a');
        link.href = URL.createObjectURL(new Blob([chunks.join('\n')], { type: 'text/plain;charset=utf-8' }));
        link.download = 'lorkhan_logs_' + stamp + '.txt';
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
        URL.revokeObjectURL(link.href);
    }

    function closeToolbarMenu(menu, returnFocus) {
        if (!menu.classList.contains('open')) {
            return;
        }
        const toggle = menu.querySelector('.toolbar-menu-toggle');
        menu.classList.remove('open');
        menu.querySelector('.toolbar-menu-panel').hidden = true;
        toggle.setAttribute('aria-expanded', 'false');
        if (returnFocus) {
            toggle.focus();
        }
    }

    function openToolbarMenu(menu) {
        const panel = menu.querySelector('.toolbar-menu-panel');
        menu.classList.add('open');
        panel.hidden = false;
        menu.querySelector('.toolbar-menu-toggle').setAttribute('aria-expanded', 'true');
        const firstItem = panel.querySelector('.toolbar-menu-item');
        if (firstItem) {
            firstItem.focus();
        }
    }

    page.querySelectorAll('[data-toolbar-menu]').forEach((menu) => {
        const toggle = menu.querySelector('.toolbar-menu-toggle');
        const panel = menu.querySelector('.toolbar-menu-panel');
        toggle.addEventListener('click', () => {
            if (menu.classList.contains('open')) {
                closeToolbarMenu(menu, false);
            } else {
                openToolbarMenu(menu);
            }
        });
        toggle.addEventListener('keydown', (event) => {
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                openToolbarMenu(menu);
            }
        });
        panel.addEventListener('keydown', (event) => {
            const items = Array.from(panel.querySelectorAll('.toolbar-menu-item'));
            const current = items.indexOf(document.activeElement);
            const moves = { ArrowDown: current + 1, ArrowUp: current - 1, Home: 0, End: items.length - 1 };
            if (event.key in moves) {
                event.preventDefault();
                items[(moves[event.key] + items.length) % items.length].focus();
            } else if (event.key === 'Tab') {
                closeToolbarMenu(menu, false);
            }
        });
        panel.addEventListener('click', (event) => {
            if (event.target.closest('.toolbar-menu-item')) {
                closeToolbarMenu(menu, true);
            }
        });
    });

    document.addEventListener('click', async (event) => {
        const target = event.target instanceof Element ? event.target : null;
        if (!target) {
            return;
        }
        const openMenu = page.querySelector('[data-toolbar-menu].open');
        if (openMenu && !openMenu.contains(target)) {
            closeToolbarMenu(openMenu, false);
        }
        if (target.classList.contains('log-modal')) {
            target.classList.remove('open');
            return;
        }
        const closeButton = target.closest('.close-modal');
        if (closeButton) {
            const modal = document.getElementById(closeButton.dataset.closeModal || '');
            if (modal) {
                modal.classList.remove('open');
            }
            return;
        }
        const copyButton = target.closest('.copy-llm-btn');
        const block = copyButton ? copyButton.closest('.llm-block') : null;
        if (!block) {
            return;
        }
        event.preventDefault();
        event.stopPropagation();
        const content = Array.from(block.querySelectorAll('.llm-copy-content'))
            .map((node) => String(node.textContent || '')).join('\n').replace(/\s+$/, '');
        const copied = await copyText(content);
        copyButton.classList.remove('copied', 'failed');
        copyButton.classList.add(copied ? 'copied' : 'failed');
        copyButton.setAttribute('title', copied ? 'Copied' : 'Copy failed');
        window.setTimeout(() => {
            copyButton.classList.remove('copied', 'failed');
            copyButton.setAttribute('title', 'Copy to clipboard');
        }, 1200);
    });

    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') {
            return;
        }
        document.querySelectorAll('.log-modal.open').forEach((modal) => modal.classList.remove('open'));
        const openMenu = page.querySelector('[data-toolbar-menu].open');
        if (openMenu) {
            closeToolbarMenu(openMenu, true);
        }
    });

    page.querySelectorAll('.tab-refresh-button').forEach((button) => {
        button.addEventListener('click', () => window.location.reload());
    });
    page.querySelectorAll('.tab-download-button').forEach((button) => {
        button.addEventListener('click', downloadVisibleLogs);
    });
    page.querySelectorAll('.tab-timezone-button').forEach((button) => {
        button.addEventListener('click', () => {
            useLocalTime = !useLocalTime;
            try {
                localStorage.setItem(TIMEZONE_KEY, useLocalTime ? 'local' : 'utc');
            } catch (error) {
                // Keep the in-page choice when storage is unavailable.
            }
            updateTimezoneToggleText();
            convertTimestampElements(document);
        });
    });

    updateTimezoneToggleText();
    loadLogPanel();
}());
