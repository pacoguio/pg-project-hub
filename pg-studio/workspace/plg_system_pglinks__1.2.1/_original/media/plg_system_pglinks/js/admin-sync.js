(() => {
    'use strict';

    document.addEventListener('DOMContentLoaded', () => {
        const syncBtn = document.querySelector('.pg-links-sync-btn');
        const exportBtn = document.querySelector('.pg-links-export-btn');
        const statusBox = document.querySelector('.pg-links-sync-status');
        const exportPanel = document.querySelector('.pg-links-export-panel');
        const exportTextarea = document.querySelector('.pg-links-export-code');

        if (syncBtn) {
            const syncUrl = syncBtn.getAttribute('data-pglinks-sync-url');
            const syncingText = syncBtn.getAttribute('data-pglinks-syncing-text') || 'Sincronizando...';
            const defaultText = syncBtn.getAttribute('data-pglinks-default-text') || 'Sincronizar ahora';

            syncBtn.addEventListener('click', async () => {
                if (!syncUrl || syncBtn.disabled) {
                    return;
                }

                syncBtn.disabled = true;
                syncBtn.textContent = syncingText;

                try {
                    const response = await fetch(syncUrl, {
                        method: 'POST',
                        headers: { 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin'
                    });

                    const payload = await response.json();
                    const result = Array.isArray(payload.data) ? payload.data[0] : payload.data;

                    if (statusBox) {
                        statusBox.classList.remove('is-empty', 'is-ready', 'is-error');
                        if (result && result.success) {
                            statusBox.classList.add('is-ready');
                            statusBox.textContent = `${result.message} (${result.updated_at})`;
                        } else {
                            statusBox.classList.add('is-error');
                            statusBox.textContent = (result && result.message) || payload.message || 'Error de sincronización.';
                        }
                    }
                } catch (error) {
                    if (statusBox) {
                        statusBox.classList.remove('is-empty', 'is-ready');
                        statusBox.classList.add('is-error');
                        statusBox.textContent = error.message || 'Error de red al sincronizar.';
                    }
                } finally {
                    syncBtn.disabled = false;
                    syncBtn.innerHTML = `<span class="icon-refresh" aria-hidden="true"></span> ${defaultText}`;
                }
            });
        }

        if (exportBtn && exportPanel && exportTextarea) {
            const exportUrl = exportBtn.getAttribute('data-pglinks-export-url');

            exportBtn.addEventListener('click', async () => {
                if (!exportUrl || exportBtn.disabled) {
                    return;
                }

                exportBtn.disabled = true;

                try {
                    const response = await fetch(exportUrl, {
                        method: 'POST',
                        headers: { 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin'
                    });

                    const payload = await response.json();
                    const result = Array.isArray(payload.data) ? payload.data[0] : payload.data;

                    if (result && result.success && result.json) {
                        exportTextarea.value = result.json;
                        exportPanel.classList.remove('is-hidden');
                        exportTextarea.focus();
                        exportTextarea.select();
                    }
                } finally {
                    exportBtn.disabled = false;
                }
            });
        }

        // Auditoría HTTP (200 / 404 / Vacíos) y reparación en 1 clic
        const auditToolbar = document.querySelector('.pg-links-audit-toolbar');
        const auditBtn = document.querySelector('.pg-links-audit-btn');
        const auditSummary = document.querySelector('.pg-links-audit-summary');

        if (auditToolbar && auditBtn) {
            const checkUrl = auditToolbar.getAttribute('data-check-url');
            const repairUrl = auditToolbar.getAttribute('data-repair-url');
            const rows = Array.from(document.querySelectorAll('.pg-links-inventory-row'));

            auditBtn.addEventListener('click', async () => {
                if (!checkUrl || auditBtn.disabled) {
                    return;
                }

                const auditingText = auditBtn.getAttribute('data-auditing-text') || 'Comprobando...';
                const defaultText = auditBtn.getAttribute('data-default-text') || 'Comprobar URLs';

                auditBtn.disabled = true;
                auditBtn.textContent = auditingText;

                let okCount = 0;
                let brokenCount = 0;
                let emptyCount = 0;

                for (const row of rows) {
                    const url = (row.getAttribute('data-url') || '').trim();
                    const badge = row.querySelector('.pg-links-health-badge');
                    const repairBtn = row.querySelector('.pg-links-repair-btn');

                    if (!url) {
                        emptyCount += 1;
                        if (repairBtn) {
                            repairBtn.classList.remove('is-hidden');
                        }
                        continue;
                    }

                    try {
                        const endpoint = `${checkUrl}&url=${encodeURIComponent(url)}`;
                        const res = await fetch(endpoint, {
                            method: 'POST',
                            headers: { 'X-Requested-With': 'XMLHttpRequest' },
                            credentials: 'same-origin'
                        });
                        const payload = await res.json();
                        const result = Array.isArray(payload.data) ? payload.data[0] : payload.data;

                        if (badge && result) {
                            badge.classList.remove('is-pending', 'is-ok', 'is-broken', 'is-empty');
                            badge.textContent = result.message;

                            if (result.status === 'ok') {
                                okCount += 1;
                                badge.classList.add('is-ok');
                                if (repairBtn) {
                                    repairBtn.classList.add('is-hidden');
                                }
                            } else {
                                brokenCount += 1;
                                badge.classList.add('is-broken');
                                if (repairBtn) {
                                    repairBtn.classList.remove('is-hidden');
                                }
                            }
                        }
                    } catch (e) {
                        brokenCount += 1;
                    }
                }

                if (auditSummary) {
                    auditSummary.classList.remove('is-ok', 'is-warn');
                    auditSummary.classList.add(brokenCount > 0 ? 'is-warn' : 'is-ok');
                    auditSummary.textContent = `OK: ${okCount} | 404 / Error: ${brokenCount} | Vacías: ${emptyCount}`;
                }

                auditBtn.disabled = false;
                auditBtn.innerHTML = `<span class="icon-search" aria-hidden="true"></span> ${defaultText}`;
            });

            document.addEventListener('click', async (event) => {
                const btn = event.target.closest('.pg-links-repair-btn');
                if (!btn || !repairUrl || btn.disabled) {
                    return;
                }

                const row = btn.closest('.pg-links-inventory-row');
                if (!row) {
                    return;
                }

                const element = row.getAttribute('data-element') || '';
                const fieldKey = row.getAttribute('data-field-key') || '';
                const brokenUrl = row.getAttribute('data-url') || '';
                const fallbackTarget = row.getAttribute('data-fallback-target') || 'https://pacoguio.com';
                const repairedText = btn.getAttribute('data-repaired-text') || 'Reparada';

                btn.disabled = true;

                try {
                    const params = new URLSearchParams({
                        element,
                        field_key: fieldKey,
                        broken_url: brokenUrl,
                        target_url: fallbackTarget
                    });

                    const res = await fetch(`${repairUrl}&${params.toString()}`, {
                        method: 'POST',
                        headers: { 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin'
                    });

                    const payload = await res.json();
                    const result = Array.isArray(payload.data) ? payload.data[0] : payload.data;

                    if (result && result.success && result.repaired_url) {
                        row.setAttribute('data-url', result.repaired_url);

                        const urlContainer = row.querySelector('.pg-links-row-url');
                        if (urlContainer) {
                            const anchor = document.createElement('a');
                            anchor.href = result.repaired_url;
                            anchor.target = '_blank';
                            anchor.rel = 'noopener noreferrer';
                            anchor.className = 'pg-links-url-anchor';
                            anchor.setAttribute('data-pglinks-ignore', '1');
                            anchor.textContent = result.repaired_url;
                            urlContainer.replaceChildren(anchor);
                        }

                        const badge = row.querySelector('.pg-links-health-badge');
                        if (badge) {
                            badge.classList.remove('is-broken', 'is-empty', 'is-pending');
                            badge.classList.add('is-ok');
                            badge.textContent = repairedText;
                        }

                        btn.classList.add('is-hidden');

                        if (auditSummary) {
                            auditSummary.classList.remove('is-warn');
                            auditSummary.classList.add('is-ok');
                            auditSummary.textContent = result.message;
                        }
                    } else if (auditSummary) {
                        auditSummary.classList.add('is-warn');
                        auditSummary.textContent = (result && result.message) || 'No se pudo reparar la URL.';
                    }
                } finally {
                    btn.disabled = false;
                }
            });
        }
    });
})();
