(function () {
  /* ==========================================================================
     UTILIDADES COMUNES
     ========================================================================== */
  function slugify(text, usedIds) {
    var base = text
      .toString()
      .normalize('NFD')
      .replace(/[\u0300-\u036f]/g, '')
      .toLowerCase()
      .replace(/[^a-z0-9\s-]/g, '')
      .trim()
      .replace(/\s+/g, '-')
      .replace(/-+/g, '-');

    if (!base) base = 'seccion';
    var candidate = 'pg-toc-' + base;
    var counter = 2;
    while (usedIds[candidate] || document.getElementById(candidate)) {
      candidate = 'pg-toc-' + base + '-' + counter;
      counter++;
    }
    usedIds[candidate] = true;
    return candidate;
  }

  function findContentRoot(customSelector) {
    if (customSelector) {
      try {
        var customEl = document.querySelector(customSelector);
        if (customEl) return customEl;
      } catch (e) {}
    }

    var candidates = [
      '.pg-doc-content',
      '[itemprop="articleBody"]',
      '.com-content-article__body',
      '.article-details',
      '.sp-page-builder',
      'article',
      'main'
    ];

    for (var i = 0; i < candidates.length; i++) {
      var el = document.querySelector(candidates[i]);
      if (el && el.querySelector('h2')) {
        return el;
      }
    }
    return document.body;
  }

  function findTrackContainer(wrap) {
    var parent = wrap.parentElement;
    while (parent && parent !== document.body) {
      var rect = parent.getBoundingClientRect();
      if (rect.height > wrap.offsetHeight + 160) {
        return parent;
      }
      parent = parent.parentElement;
    }
    return document.querySelector('.pg-doc-layout') || document.querySelector('main') || document.body;
  }

  function getReaderToolbarOffset() {
    var toolbar = document.querySelector('.pg-reader-toolbar');
    if (!toolbar) return 0;
    var style = window.getComputedStyle(toolbar);
    if (style.display === 'none' || style.visibility === 'hidden') return 0;
    var rect = toolbar.getBoundingClientRect();
    if (rect.height > 0 && rect.top >= 0 && rect.top < 140) {
      return Math.round(rect.height);
    }
    return 0;
  }

  /* ==========================================================================
     1. INICIALIZACIÓN DE INSTANCIAS DINÁMICAS DEL MÓDULO (.pg-toc-wrap)
     ========================================================================== */
  function initTocInstance(wrap) {
    if (!wrap || wrap.dataset.pgFloatingInit) return;
    wrap.dataset.pgFloatingInit = 'mod_pg_floating_toc';

    var rawConfig = wrap.getAttribute('data-pg-toc-config');
    if (!rawConfig) return;

    var cfg;
    try {
      cfg = JSON.parse(rawConfig);
    } catch (e) {
      return;
    }

    var box = wrap.querySelector('.pg-toc-box');
    var navList = wrap.querySelector('.pg-toc-nav');
    var searchInput = wrap.querySelector('.pg-toc-search');
    var emptySearch = wrap.querySelector('.pg-toc-empty-search');
    var toggleBtn = wrap.querySelector('.pg-toc-accordion-toggle');

    if (!box || !navList) return;

    /* Detección automática de encabezados H2 y H3 (excluyendo #pg-article-toc y .pg-reader-toolbar) */
    var root = findContentRoot(cfg.contentSelector);
    var selector = cfg.headingLevels === 'h2_only' ? 'h2' : 'h2, h3';
    var allHeadings = Array.prototype.slice.call(root.querySelectorAll(selector));

    var validHeadings = allHeadings.filter(function (h) {
      if (wrap.contains(h)) return false;
      if (h.closest('header, footer, nav, .pg-toc-wrap, .moduletable_menu, #pg-article-toc, .pg-reader-toolbar')) return false;
      return h.textContent.trim().length > 0;
    });

    if (!validHeadings.length) {
      wrap.classList.add('is-empty-toc');
      return;
    }

    var usedIds = {};
    var tree = [];
    var currentH2 = null;

    validHeadings.forEach(function (el) {
      var tag = el.tagName.toLowerCase();
      if (!el.id) {
        el.id = slugify(el.textContent, usedIds);
      } else {
        usedIds[el.id] = true;
      }

      var itemData = {
        id: el.id,
        text: el.textContent.trim(),
        el: el,
        children: []
      };

      if (tag === 'h2' || !currentH2) {
        currentH2 = itemData;
        tree.push(itemData);
      } else {
        currentH2.children.push(itemData);
      }
    });

    navList.innerHTML = '';
    var navItems = [];
    var subLinks = [];
    var subAnchors = [];

    tree.forEach(function (h2Item, idx) {
      var li = document.createElement('li');
      li.className = 'pg-toc-nav-item' + (idx === 0 ? ' is-active' : '');

      var a = document.createElement('a');
      a.className = 'pg-toc-nav-link';
      a.href = '#' + h2Item.id;
      a.textContent = (cfg.autoNumbering ? (idx + 1) + '. ' : '') + h2Item.text;
      li.appendChild(a);

      if (h2Item.children.length > 0) {
        var subUl = document.createElement('ul');
        subUl.className = 'pg-toc-subnav';

        h2Item.children.forEach(function (h3Item, subIdx) {
          var subLi = document.createElement('li');
          var subA = document.createElement('a');
          subA.className = 'pg-toc-subnav-link';
          subA.href = '#' + h3Item.id;
          subA.textContent = (cfg.autoNumbering ? (idx + 1) + '.' + (subIdx + 1) + ' ' : '') + h3Item.text;

          subLi.appendChild(subA);
          subUl.appendChild(subLi);
          subLinks.push(subA);
          subAnchors.push(h3Item.el);
        });

        li.appendChild(subUl);
      }

      navList.appendChild(li);
      navItems.push({ li: li, data: h2Item });
    });

    if (cfg.displayMode === 'accordion' || cfg.submenuBehavior === 'always_open') {
      wrap.classList.add('pg-toc-submenus-open');
    }

    if (cfg.displayMode === 'accordion' && toggleBtn) {
      toggleBtn.addEventListener('click', function () {
        var expanded = wrap.classList.contains('is-expanded');
        wrap.classList.toggle('is-expanded', !expanded);
        wrap.classList.toggle('is-collapsed', expanded);
        toggleBtn.setAttribute('aria-expanded', expanded ? 'false' : 'true');
      });
    }

    var trackContainer = findTrackContainer(wrap);
    var isManualScrolling = false;

    function syncSidebarFollow() {
      if (cfg.displayMode !== 'sidebar' || cfg.scrollBehavior !== 'follow') {
        box.style.transform = '';
        return;
      }
      if (window.innerWidth <= 991) {
        box.style.transform = '';
        return;
      }

      var effectiveTopGap = cfg.topGap + getReaderToolbarOffset();
      var wrapRect = wrap.getBoundingClientRect();
      var trackRect = trackContainer.getBoundingClientRect();
      var availableHeight = Math.max(0, trackRect.bottom - wrapRect.top - box.offsetHeight);
      var offset = wrapRect.top < effectiveTopGap ? Math.min(availableHeight, effectiveTopGap - wrapRect.top) : 0;

      box.style.transform = 'translate3d(0, ' + Math.round(offset) + 'px, 0)';
    }

    function setActiveSection(id) {
      navItems.forEach(function (entry) {
        entry.li.classList.toggle('is-active', entry.data.id === id);
      });
      syncSidebarFollow();
    }

    function setActiveSublink(subId) {
      subLinks.forEach(function (sLink) {
        sLink.classList.toggle('is-active', subId !== null && sLink.getAttribute('href') === '#' + subId);
      });
    }

    Array.prototype.forEach.call(navList.querySelectorAll('a[href^="#"]'), function (anchor) {
      anchor.addEventListener('click', function (e) {
        var href = this.getAttribute('href');
        var target = document.getElementById(href.slice(1));
        if (!target) return;

        e.preventDefault();
        isManualScrolling = true;

        var parentLi = this.closest('.pg-toc-nav-item');
        if (parentLi) {
          var parentLink = parentLi.querySelector('.pg-toc-nav-link');
          if (parentLink) {
            setActiveSection(parentLink.getAttribute('href').slice(1));
          }
        }

        if (this.classList.contains('pg-toc-subnav-link')) {
          setActiveSublink(target.id);
        } else {
          setActiveSublink(null);
        }

        var effectiveOffset = cfg.scrollOffset + getReaderToolbarOffset();
        var targetTop = window.pageYOffset + target.getBoundingClientRect().top - effectiveOffset;
        window.scrollTo({
          top: Math.max(0, Math.round(targetTop)),
          behavior: 'smooth'
        });

        history.replaceState(null, '', href);

        setTimeout(function () {
          isManualScrolling = false;
          syncSidebarFollow();
        }, 650);
      });
    });

    function handleScroll() {
      syncSidebarFollow();
      if (isManualScrolling) return;

      var triggerLine = cfg.scrollOffset + getReaderToolbarOffset() + 35;
      var activeId = null;

      navItems.forEach(function (entry) {
        if (entry.li.classList.contains('is-hidden')) return;
        if (entry.data.el.getBoundingClientRect().top <= triggerLine) {
          activeId = entry.data.id;
        }
      });

      if (!activeId && navItems.length) {
        for (var i = 0; i < navItems.length; i++) {
          if (!navItems[i].li.classList.contains('is-hidden')) {
            activeId = navItems[i].data.id;
            break;
          }
        }
      }

      if (activeId) setActiveSection(activeId);

      var activeSubId = null;
      subAnchors.forEach(function (subEl) {
        if (subEl.getBoundingClientRect().top <= triggerLine + 25) {
          activeSubId = subEl.id;
        }
      });

      setActiveSublink(activeSubId);
    }

    window.addEventListener('scroll', handleScroll, { passive: true });
    window.addEventListener('resize', handleScroll);

    if (searchInput) {
      searchInput.addEventListener('input', function () {
        var q = this.value.trim().toLowerCase();
        var visibleCount = 0;

        wrap.classList.toggle('is-searching', q.length > 0);

        navItems.forEach(function (entry) {
          var parentText = entry.data.text.toLowerCase();
          var parentMatches = !q || parentText.indexOf(q) !== -1;
          var anyChildMatches = false;

          var childLis = Array.prototype.slice.call(entry.li.querySelectorAll('ul.pg-toc-subnav > li'));
          childLis.forEach(function (cLi) {
            var cText = cLi.textContent.toLowerCase();
            var cMatch = !q || parentMatches || cText.indexOf(q) !== -1;
            cLi.classList.toggle('is-hidden', !cMatch);
            if (!q || cText.indexOf(q) !== -1) {
              anyChildMatches = true;
            }
          });

          var showParent = parentMatches || anyChildMatches;
          entry.li.classList.toggle('is-hidden', !showParent);
          if (showParent) visibleCount++;
        });

        if (emptySearch) {
          emptySearch.classList.toggle('is-visible', visibleCount === 0);
        }

        handleScroll();
      });
    }

    handleScroll();
  }

  /* ==========================================================================
     2. DETECCIÓN AUTOMÁTICA DE DOCUMENTACIÓN ESTÁTICA (.pg-doc-layout .pg-doc-sidebar)
     ========================================================================== */
  function initStaticDocLayout(layout) {
    if (!layout) return;
    var sidebar = layout.querySelector('.pg-doc-sidebar');
    if (!sidebar) return;

    /* Guarda anti-colisión: evita conflicto o parpadeo si pg_framework u otro script ya lo inicializó */
    if (sidebar.dataset.pgFloatingInit) return;
    sidebar.dataset.pgFloatingInit = 'mod_pg_floating_toc';

    var bridgeEl = document.querySelector('.pg-toc-doc-bridge[data-pg-doc-bridge-config]');
    var bridgeCfg = {};
    if (bridgeEl) {
      try {
        bridgeCfg = JSON.parse(bridgeEl.getAttribute('data-pg-doc-bridge-config')) || {};
      } catch (e) {}
    }

    var sidebarCol = layout.querySelector('.pg-doc-sidebar-col') || sidebar.parentElement;
    var searchInput = sidebar.querySelector('.pg-doc-search');
    var sections = Array.prototype.slice.call(layout.querySelectorAll('.pg-doc-section'));
    var navItems = Array.prototype.slice.call(sidebar.querySelectorAll('.pg-doc-nav-item'));
    var subTargets = Array.prototype.slice.call(layout.querySelectorAll('.pg-doc-subanchor'));
    var subLinks = Array.prototype.slice.call(sidebar.querySelectorAll('.pg-doc-subnav-link'));
    var noResults = layout.querySelector('.pg-doc-no-results');

    var baseScrollOffset = typeof bridgeCfg.scrollOffset === 'number' ? bridgeCfg.scrollOffset : 115;
    var baseTopGap = typeof bridgeCfg.topGap === 'number' ? bridgeCfg.topGap : 100;
    var isManualScrolling = false;

    if (noResults) {
      noResults.classList.remove('is-visible');
    }

    function updateSubmenusVisibility(isSearching) {
      navItems.forEach(function (item) {
        var sub = item.querySelector('.pg-doc-subnav');
        if (!sub) return;
        var show = isSearching || item.classList.contains('is-active');
        sub.style.setProperty('display', show ? 'flex' : 'none', 'important');
        sub.style.setProperty('flex-direction', 'column', 'important');
        sub.style.setProperty('list-style', 'none', 'important');

        Array.prototype.forEach.call(sub.querySelectorAll('li'), function (li) {
          li.style.setProperty('display', 'block', 'important');
          li.style.setProperty('width', '100%', 'important');
        });
      });
    }

    function syncSidebarFollow() {
      if (window.innerWidth <= 991) {
        sidebar.style.transform = '';
        return;
      }

      var effectiveTopGap = baseTopGap + getReaderToolbarOffset();
      var colRect = sidebarCol.getBoundingClientRect();
      var maxOffset = Math.max(0, layout.offsetHeight - sidebar.offsetHeight);
      var offset = colRect.top < effectiveTopGap ? Math.min(maxOffset, effectiveTopGap - colRect.top) : 0;

      sidebar.style.transform = 'translate3d(0, ' + Math.round(offset) + 'px, 0)';
    }

    function setActiveSection(id) {
      navItems.forEach(function (item) {
        var link = item.querySelector('.pg-doc-nav-link');
        item.classList.toggle('is-active', !!link && link.getAttribute('href') === '#' + id);
      });
      var isSearching = !!(searchInput && searchInput.value.trim().length > 0);
      updateSubmenusVisibility(isSearching);
      syncSidebarFollow();
    }

    function setActiveSublink(subId) {
      subLinks.forEach(function (sLink) {
        sLink.classList.toggle('is-active', subId !== null && sLink.getAttribute('href') === '#' + subId);
      });
    }

    Array.prototype.forEach.call(sidebar.querySelectorAll('a[href^="#pg-doc-"]'), function (anchor) {
      anchor.addEventListener('click', function (e) {
        var href = this.getAttribute('href');
        var target = document.getElementById(href.slice(1));
        if (!target) return;

        e.preventDefault();
        isManualScrolling = true;

        var parentSection = target.classList.contains('pg-doc-section') ? target : target.closest('.pg-doc-section');
        if (parentSection) {
          setActiveSection(parentSection.id);
        }

        if (this.classList.contains('pg-doc-subnav-link')) {
          setActiveSublink(target.id);
        } else {
          setActiveSublink(null);
        }

        var effectiveOffset = baseScrollOffset + getReaderToolbarOffset();
        var targetTop = window.pageYOffset + target.getBoundingClientRect().top - effectiveOffset;
        window.scrollTo({
          top: Math.max(0, Math.round(targetTop)),
          behavior: 'smooth'
        });

        history.replaceState(null, '', href);

        setTimeout(function () {
          isManualScrolling = false;
          syncSidebarFollow();
        }, 650);
      });
    });

    function handleScroll() {
      syncSidebarFollow();
      if (isManualScrolling) return;

      var triggerLine = baseScrollOffset + getReaderToolbarOffset() + 35;
      var activeId = null;

      sections.forEach(function (sec) {
        if (sec.classList.contains('is-hidden')) return;
        if (sec.getBoundingClientRect().top <= triggerLine) {
          activeId = sec.id;
        }
      });

      if (!activeId && sections.length) {
        for (var i = 0; i < sections.length; i++) {
          if (!sections[i].classList.contains('is-hidden')) {
            activeId = sections[i].id;
            break;
          }
        }
      }

      if (activeId) setActiveSection(activeId);

      var activeSubId = null;
      subTargets.forEach(function (sub) {
        if (sub.getBoundingClientRect().top <= triggerLine + 20) {
          activeSubId = sub.id;
        }
      });

      setActiveSublink(activeSubId);
    }

    window.addEventListener('scroll', handleScroll, { passive: true });
    window.addEventListener('resize', handleScroll);

    if (searchInput) {
      searchInput.addEventListener('input', function () {
        var q = this.value.trim().toLowerCase();
        var visibleCount = 0;

        layout.classList.toggle('is-searching', q.length > 0);

        sections.forEach(function (sec) {
          var text = sec.textContent.toLowerCase();
          var match = !q || text.indexOf(q) !== -1;
          sec.classList.toggle('is-hidden', !match);

          var navLink = sidebar.querySelector('.pg-doc-nav-link[href="#' + sec.id + '"]');
          if (navLink && navLink.parentElement) {
            navLink.parentElement.classList.toggle('is-hidden', !match);
          }

          if (match) visibleCount++;
        });

        if (noResults) {
          noResults.classList.toggle('is-visible', visibleCount === 0);
        }

        handleScroll();
      });
    }

    handleScroll();
  }

  function bootAll() {
    var dynamicModules = document.querySelectorAll('.pg-toc-wrap[data-pg-toc-config]');
    Array.prototype.forEach.call(dynamicModules, initTocInstance);

    var staticDocLayouts = document.querySelectorAll('.pg-doc-layout');
    Array.prototype.forEach.call(staticDocLayouts, initStaticDocLayout);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bootAll);
  } else {
    bootAll();
  }
})();
