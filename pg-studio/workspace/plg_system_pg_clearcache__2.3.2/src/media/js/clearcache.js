/**
 * @package     Joomla.Plugin
 * @subpackage  System.PgClearCache
 * @author      Paco Guio
 * @copyright   Copyright (C) 2026 Paco Guio. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

document.addEventListener('DOMContentLoaded', () => {
    const config = Joomla.getOptions('plg_system_pg_clearcache');
    if (!config || !config.ajaxUrl) {
        return;
    }

    const STORAGE_POS_KEY = 'pg_clearcache_front_pos_v1';

    const syncIconSvg = `
        <svg class="pg-clearcache-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M21 12a9 9 0 0 0-9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/>
            <path d="M3 3v5h5"/>
            <path d="M3 12a9 9 0 0 0 9 9 9.75 9.75 0 0 0 6.74-2.74L21 16"/>
            <path d="M16 16h5v5"/>
        </svg>`;

    const dragIconSvg = `
        <svg class="pg-clearcache-drag-icon" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
            <circle cx="9" cy="6" r="1.7"/><circle cx="15" cy="6" r="1.7"/>
            <circle cx="9" cy="12" r="1.7"/><circle cx="15" cy="12" r="1.7"/>
            <circle cx="9" cy="18" r="1.7"/><circle cx="15" cy="18" r="1.7"/>
        </svg>`;

    const createButton = (isBackend) => {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = isBackend ? 'pg-clearcache-btn' : 'pg-clearcache-front-btn';
        btn.title = config.shortcut ? `${config.labelButton} (Alt + C)` : config.labelButton;
        btn.setAttribute('aria-label', config.labelButton);
        btn.innerHTML = `${syncIconSvg}<span class="pg-clearcache-label">${config.labelButton}</span>`;
        btn.addEventListener('click', () => triggerClearCache(btn));
        return btn;
    };

    const showFrontendToast = (message, isError = false) => {
        let toast = document.querySelector('.pg-clearcache-toast');
        if (!toast) {
            toast = document.createElement('div');
            toast.className = 'pg-clearcache-toast';
            toast.setAttribute('role', 'status');
            document.body.appendChild(toast);
        }
        toast.classList.toggle('is-error', isError);
        toast.textContent = message;
        requestAnimationFrame(() => toast.classList.add('is-visible'));
        setTimeout(() => toast.classList.remove('is-visible'), 3000);
    };

    const triggerClearCache = async (btn) => {
        if (btn.disabled) {
            return;
        }

        const labelEl = btn.querySelector('.pg-clearcache-label');
        const originalText = labelEl ? labelEl.textContent : config.labelButton;

        btn.disabled = true;
        btn.classList.add('is-loading');
        if (labelEl) {
            labelEl.textContent = config.labelCleaning;
        }

        try {
            const response = await fetch(config.ajaxUrl, {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            });

            const payload = await response.json();

            if (!response.ok || payload.success === false) {
                throw new Error(payload.message || config.msgError);
            }

            if (labelEl) {
                labelEl.textContent = config.labelDone;
            }
            const successMsg = config.scope === 'frontend' ? config.msgSuccessFront : config.msgSuccess;

            if (config.scope === 'backend' && typeof Joomla.renderMessages === 'function') {
                Joomla.renderMessages({ success: [successMsg] });
            } else {
                showFrontendToast(successMsg, false);
            }
        } catch (error) {
            if (config.scope === 'backend' && typeof Joomla.renderMessages === 'function') {
                Joomla.renderMessages({ error: [error.message || config.msgError] });
            } else {
                showFrontendToast(error.message || config.msgError, true);
            }
        } finally {
            setTimeout(() => {
                btn.disabled = false;
                btn.classList.remove('is-loading');
                if (labelEl) {
                    labelEl.textContent = originalText;
                }
            }, 900);
        }
    };

    const applyCustomCoordinates = (wrapper, x, y) => {
        const maxX = Math.max(8, window.innerWidth - wrapper.offsetWidth - 8);
        const maxY = Math.max(8, window.innerHeight - wrapper.offsetHeight - 8);
        const clampedX = Math.min(Math.max(8, x), maxX);
        const clampedY = Math.min(Math.max(8, y), maxY);

        wrapper.style.left = `${clampedX}px`;
        wrapper.style.top = `${clampedY}px`;
        wrapper.style.right = 'auto';
        wrapper.style.bottom = 'auto';
        wrapper.style.transform = 'none';
    };

    const enableDragging = (wrapper, handle) => {
        let isDragging = false;
        let startPointerX = 0;
        let startPointerY = 0;
        let startLeft = 0;
        let startTop = 0;

        const onPointerDown = (e) => {
            if (e.button !== undefined && e.button !== 0) {
                return;
            }
            isDragging = true;
            wrapper.classList.add('is-dragging');
            const rect = wrapper.getBoundingClientRect();
            startPointerX = e.clientX;
            startPointerY = e.clientY;
            startLeft = rect.left;
            startTop = rect.top;
            handle.setPointerCapture(e.pointerId);
            e.preventDefault();
        };

        const onPointerMove = (e) => {
            if (!isDragging) {
                return;
            }
            const nextX = startLeft + (e.clientX - startPointerX);
            const nextY = startTop + (e.clientY - startPointerY);
            applyCustomCoordinates(wrapper, nextX, nextY);
        };

        const onPointerUp = (e) => {
            if (!isDragging) {
                return;
            }
            isDragging = false;
            wrapper.classList.remove('is-dragging');
            if (handle.hasPointerCapture(e.pointerId)) {
                handle.releasePointerCapture(e.pointerId);
            }
            const rect = wrapper.getBoundingClientRect();
            try {
                localStorage.setItem(STORAGE_POS_KEY, JSON.stringify({
                    x: Math.round(rect.left),
                    y: Math.round(rect.top)
                }));
            } catch (err) {
                // Ignorar si localStorage está bloqueado
            }
        };

        handle.addEventListener('pointerdown', onPointerDown);
        handle.addEventListener('pointermove', onPointerMove);
        handle.addEventListener('pointerup', onPointerUp);
        handle.addEventListener('pointercancel', onPointerUp);

        handle.addEventListener('dblclick', () => {
            try {
                localStorage.removeItem(STORAGE_POS_KEY);
            } catch (err) {}
            wrapper.style.left = '';
            wrapper.style.top = '';
            wrapper.style.right = '';
            wrapper.style.bottom = '';
            wrapper.style.transform = '';
        });
    };

    let activeBtn = null;

    if (config.scope === 'backend') {
        const headerEl = document.getElementById('header');
        const headerItems = (headerEl && headerEl.querySelector('.header-items'))
            || document.querySelector('#header .header-items')
            || document.querySelector('.header-items')
            || document.querySelector('.header-controls');

        if (headerItems) {
            const wrapper = document.createElement('div');
            wrapper.className = 'header-item';
            const btn = createButton(true);
            activeBtn = btn;
            wrapper.appendChild(btn);
            headerItems.prepend(wrapper);

            // Detección inteligente de espacio en cabecera Atum (homogéneo con pg_guard)
            const updateCompactState = () => {
                const header = document.getElementById('header');
                const titleEl = header ? header.querySelector('.header-title') : null;
                if (!header || !headerItems || !btn) {
                    return;
                }

                btn.classList.remove('is-compact');
                if (window.innerWidth <= 1520) {
                    btn.classList.add('is-compact');
                    return;
                }

                const itemsRect = headerItems.getBoundingClientRect();
                const titleRect = titleEl ? titleEl.getBoundingClientRect() : null;
                const collidesWithTitle = titleRect && titleRect.width > 0 && (itemsRect.left - titleRect.right) < 24;
                const overflowsHeader = headerItems.scrollWidth > headerItems.clientWidth + 2;

                if (collidesWithTitle || overflowsHeader) {
                    btn.classList.add('is-compact');
                }
            };

            updateCompactState();
            window.addEventListener('resize', updateCompactState, { passive: true });
            if (window.ResizeObserver) {
                const ro = new ResizeObserver(updateCompactState);
                ro.observe(headerItems);
                if (headerEl) {
                    ro.observe(headerEl);
                }
            }
        }
    } else {
        const wrapper = document.createElement('div');
        wrapper.className = `pg-clearcache-front-wrap pg-cc-pos-${config.position || 'bottom-right'}`;

        const offsetX = Number.isFinite(Number(config.offsetX)) ? Number(config.offsetX) : 20;
        const offsetY = Number.isFinite(Number(config.offsetY)) ? Number(config.offsetY) : 20;
        wrapper.style.setProperty('--pg-cc-offset-x', `${offsetX}px`);
        wrapper.style.setProperty('--pg-cc-offset-y', `${offsetY}px`);

        if (config.devices === 'desktop-tablet') {
            wrapper.classList.add('pg-cc-hide-mobile');
        } else if (config.devices === 'desktop') {
            wrapper.classList.add('pg-cc-hide-mobile', 'pg-cc-hide-tablet');
        }

        if (config.mobileCompact) {
            wrapper.classList.add('pg-cc-mobile-compact');
        }

        activeBtn = createButton(false);
        wrapper.appendChild(activeBtn);

        if (config.draggable) {
            wrapper.classList.add('is-draggable');
            const handle = document.createElement('span');
            handle.className = 'pg-clearcache-drag-handle';
            handle.title = config.labelDragHint || '';
            handle.setAttribute('aria-label', config.labelDragHint || 'Mover botón');
            handle.innerHTML = dragIconSvg;
            wrapper.appendChild(handle);
            enableDragging(wrapper, handle);
        }

        document.body.appendChild(wrapper);

        if (config.draggable) {
            try {
                const savedPos = JSON.parse(localStorage.getItem(STORAGE_POS_KEY) || 'null');
                if (savedPos && typeof savedPos.x === 'number' && typeof savedPos.y === 'number') {
                    applyCustomCoordinates(wrapper, savedPos.x, savedPos.y);
                    window.addEventListener('resize', () => {
                        const current = JSON.parse(localStorage.getItem(STORAGE_POS_KEY) || 'null');
                        if (current) {
                            applyCustomCoordinates(wrapper, current.x, current.y);
                        }
                    });
                }
            } catch (err) {}
        }
    }

    if (config.shortcut && activeBtn) {
        document.addEventListener('keydown', (e) => {
            if (e.altKey && !e.ctrlKey && !e.metaKey && e.key.toLowerCase() === 'c') {
                e.preventDefault();
                triggerClearCache(activeBtn);
            }
        });
    }
});
