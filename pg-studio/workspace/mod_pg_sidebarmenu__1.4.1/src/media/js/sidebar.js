/* PG Sidebar Menu v1.3.0 - Vanilla JS Controller (Paco Guio) */
(function () {
    'use strict';

    function initSidebar(root) {
        var raw = root.getAttribute('data-pg-sidebar-config');
        if (!raw) return;

        var cfg;
        try {
            cfg = JSON.parse(raw);
        } catch (e) {
            return;
        }

        if (cfg.vars) {
            Object.keys(cfg.vars).forEach(function (k) {
                document.documentElement.style.setProperty(k, cfg.vars[k]);
            });
        }

        // Hide template header when requested (for PG Framework / main menu mode)
        if (cfg.hideTemplateHeader && cfg.templateHeaderSelector && cfg.templateHeaderSelector.trim() !== '') {
            try {
                document.querySelectorAll(cfg.templateHeaderSelector).forEach(function (el) {
                    if (!root.contains(el)) {
                        el.style.setProperty('display', 'none', 'important');
                    }
                });
            } catch (err) {}
        }

        // Hide redundant main menu if selector is configured
        if (cfg.hideMenuSelector && cfg.hideMenuSelector.trim() !== '') {
            try {
                document.querySelectorAll(cfg.hideMenuSelector).forEach(function (el) {
                    if (!root.contains(el)) {
                        el.style.setProperty('display', 'none', 'important');
                    }
                });
            } catch (err) {
                // Invalid CSS selector safeguard
            }
        }

        var header   = root.querySelector('.pg-tb-header');
        var sidebar  = document.getElementById('pg-sidebar-wrapper-' + cfg.id);
        var backdrop = root.querySelector('[data-pg-backdrop="' + cfg.id + '"]');

        // Portal fixed elements to <body> so template overflow/transform never clips or hides them
        if (header && header.parentNode !== document.body) {
            document.body.appendChild(header);
        }
        if (backdrop && backdrop.parentNode !== document.body) {
            document.body.appendChild(backdrop);
        }
        if (sidebar && sidebar.parentNode !== document.body) {
            document.body.appendChild(sidebar);
        }

        var collapseBtn = sidebar ? sidebar.querySelector('[data-pg-collapse-toggle="' + cfg.id + '"]') : null;
        var mobileBtn   = header ? header.querySelector('[data-pg-mobile-toggle="' + cfg.id + '"]') : null;

        if (!sidebar) return;

        var storageKey  = 'pg_sb_collapsed_' + cfg.id;
        var isCollapsed = !!cfg.startCollapsed;

        if (cfg.rememberState && window.localStorage) {
            var saved = window.localStorage.getItem(storageKey);
            if (saved === '1') isCollapsed = true;
            if (saved === '0') isCollapsed = false;
        }

        function applyBodyClasses() {
            if (cfg.showToolbar) {
                document.body.classList.add('pg-sb-has-toolbar');
            }
            if (cfg.pushBody) {
                document.body.classList.add(cfg.side === 'right' ? 'pg-sb-push-right' : 'pg-sb-push-left');
                document.body.classList.toggle('pg-sb-is-collapsed', isCollapsed);
            }
        }

        function setCollapsed(state) {
            isCollapsed = !!state;
            sidebar.classList.toggle('is-collapsed', isCollapsed);
            if (collapseBtn) {
                collapseBtn.setAttribute('aria-expanded', isCollapsed ? 'false' : 'true');
            }
            if (cfg.rememberState && window.localStorage) {
                window.localStorage.setItem(storageKey, isCollapsed ? '1' : '0');
            }
            applyBodyClasses();
        }

        function setMobileOpen(open) {
            sidebar.classList.toggle('is-mobile-open', open);
            if (backdrop) backdrop.classList.toggle('is-visible', open);
            if (mobileBtn) mobileBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
        }

        setCollapsed(isCollapsed);

        if (collapseBtn) {
            collapseBtn.addEventListener('click', function () {
                setCollapsed(!isCollapsed);
            });
        }

        if (mobileBtn) {
            mobileBtn.addEventListener('click', function () {
                setMobileOpen(!sidebar.classList.contains('is-mobile-open'));
            });
        }

        if (backdrop) {
            backdrop.addEventListener('click', function () {
                setMobileOpen(false);
            });
        }

        var parentLinks = sidebar.querySelectorAll('.pg-sb-parent > .pg-sb-row > a.pg-sb-has-arrow');
        parentLinks.forEach(function (link) {
            link.addEventListener('click', function (ev) {
                var li = link.closest('.pg-sb-item');
                if (!li) return;
                var submenu = li.querySelector(':scope > .pg-sb-collapse');
                if (!submenu) return;

                if (isCollapsed && window.innerWidth >= (cfg.mobileBp || 992)) {
                    setCollapsed(false);
                }

                ev.preventDefault();
                var willOpen = !li.classList.contains('is-open');

                if (cfg.accordion && willOpen) {
                    var siblings = li.parentElement.querySelectorAll(':scope > .pg-sb-parent.is-open');
                    siblings.forEach(function (sib) {
                        if (sib !== li) {
                            sib.classList.remove('is-open');
                            var sibLink = sib.querySelector(':scope > .pg-sb-row > a.pg-sb-has-arrow');
                            var sibSub  = sib.querySelector(':scope > .pg-sb-collapse');
                            if (sibLink) sibLink.setAttribute('aria-expanded', 'false');
                            if (sibSub) sibSub.classList.remove('is-show');
                        }
                    });
                }

                li.classList.toggle('is-open', willOpen);
                link.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
                submenu.classList.toggle('is-show', willOpen);
            });
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            document.querySelectorAll('[data-pg-sidebar-config]').forEach(initSidebar);
        });
    } else {
        document.querySelectorAll('[data-pg-sidebar-config]').forEach(initSidebar);
    }
})();
