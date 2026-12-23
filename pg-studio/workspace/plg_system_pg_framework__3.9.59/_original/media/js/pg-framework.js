/**
 * PG Framework - Frontend Runtime JS (~3.1 KB)
 */
(() => {
  'use strict';

  window.addEventListener('load', () => {
    const p = document.getElementById('pg-preloader');
    if (p) {
      p.style.opacity = '0';
      setTimeout(() => p.remove(), 260);
    }
  });

  document.addEventListener('DOMContentLoaded', () => {
    const body = document.body;
    const backBtn = document.getElementById('pg-back-to-top');

    // Blindaje de barras sociales: nunca duplicar ni mantener dentro de componentes externos (.pgd-wrapper / .pgd-card)
    const enforceSocialBarsIntegrity = () => {
      const profileBars = Array.from(document.querySelectorAll('#pg-social-bar, .pg-social-bar'));
      profileBars.forEach((bar, idx) => {
        if (bar.closest('.pgd-wrapper, .pgd-card, .com-pgdownloads') || idx > 0) {
          bar.remove();
        }
      });
      const isArticlePage = Boolean(
        body &&
        body.classList.contains('com_content') &&
        body.classList.contains('view-article')
      );
      const shareBars = Array.from(document.querySelectorAll('#pg-article-share-bar, .pg-article-share-bar'));
      shareBars.forEach((sBar) => {
        if (!isArticlePage || sBar.closest('.pgd-wrapper, .pgd-card, .com-pgdownloads')) {
          sBar.remove();
          return;
        }
        const artRoot = sBar.closest('.com-content-article, .item-page');
        if (!artRoot) {
          sBar.remove();
        }
      });
    };
    enforceSocialBarsIntegrity();

    // Copiar enlace de artículo en botones de compartir
    document.addEventListener('click', (e) => {
      const copyBtn = e.target.closest('.pg-share-btn--copy[data-copy-url]');
      if (!copyBtn) return;
      e.preventDefault();
      const urlToCopy = copyBtn.getAttribute('data-copy-url') || window.location.href;
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(urlToCopy).then(() => {
          copyBtn.classList.add('is-copied');
          setTimeout(() => copyBtn.classList.remove('is-copied'), 1800);
        }).catch(() => {});
      }
    });


    let isScrolledState = false;
    let scrollTicking = false;
    const onScroll = () => {
      if (scrollTicking) return;
      scrollTicking = true;
      window.requestAnimationFrame(() => {
        const y = window.scrollY || document.documentElement.scrollTop || 0;
        if (!isScrolledState && y > 110) {
          isScrolledState = true;
          if (body) body.classList.add('pg-is-scrolled');
        } else if (isScrolledState && y < 24) {
          isScrolledState = false;
          if (body) body.classList.remove('pg-is-scrolled');
        }
        if (backBtn) backBtn.hidden = y <= 320;
        scrollTicking = false;
      });
    };
    window.addEventListener('scroll', onScroll, { passive: true });
    if (backBtn) backBtn.addEventListener('click', () => window.scrollTo({ top: 0, behavior: 'smooth' }));
    onScroll();

    // Offcanvas Tablet / Móvil
    const ocDrawer = document.getElementById('pg-offcanvas-drawer');
    const ocBackdrop = document.getElementById('pg-offcanvas-backdrop');
    const ocOpenBtns = [document.getElementById('pg-offcanvas-open-btn'), document.getElementById('pg-offcanvas-fab-btn')].filter(Boolean);
    const ocCloseBtn = document.getElementById('pg-offcanvas-close-btn');

    const setOffcanvasOpen = (open) => {
      if (!ocDrawer) return;
      ocDrawer.hidden = !open;
      if (ocBackdrop) ocBackdrop.hidden = !open;
      ocOpenBtns.forEach((b) => b.setAttribute('aria-expanded', String(open)));
      if (body) body.style.overflow = open ? 'hidden' : '';
    };

    ocOpenBtns.forEach((b) => b.addEventListener('click', (e) => { e.stopPropagation(); setOffcanvasOpen(true); }));
    if (ocCloseBtn) ocCloseBtn.addEventListener('click', () => setOffcanvasOpen(false));
    if (ocBackdrop) ocBackdrop.addEventListener('click', () => setOffcanvasOpen(false));
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && ocDrawer && !ocDrawer.hidden) setOffcanvasOpen(false);
    });

    // Limpiar clase flex-column de Bootstrap en menús del footer cuando se elige Horizontal
    const syncFooterMenusFlex = () => {
      const ftr = document.getElementById('pg-site-footer');
      if (!ftr) return;
      const isVert = document.body && document.body.classList.contains('pg-footer-menu--vertical');
      ftr.querySelectorAll('ul.mod-menu, ul.nav, ul.menu').forEach((ul) => {
        if (!isVert) {
          ul.classList.remove('flex-column');
          ul.dataset.pgHadFlexCol = '1';
        } else if (ul.dataset.pgHadFlexCol === '1') {
          ul.classList.add('flex-column');
        }
      });
    };
    syncFooterMenusFlex();

    // Eliminar cualquier botón mm-toggler / icon-chevron residual de la plantilla en cabecera
    const cleanHeaderChevrons = () => {
      document.querySelectorAll('header .mm-toggler, header .mod-menu__toggle, header .icon-chevron-down, header .icon-chevron-up, .pg-header-nav-wrap .mm-toggler, .pg-header-nav-wrap .mod-menu__toggle, .pg-header-nav-wrap .icon-chevron-down').forEach((el) => el.remove());
    };
    cleanHeaderChevrons();
    window.addEventListener('load', cleanHeaderChevrons);

    if (ocDrawer) {
      const cleanOcExtraTogglers = () => {
        ocDrawer.querySelectorAll('.pg-offcanvas__nav .mm-toggler, .pg-offcanvas__nav .mod-menu__toggle, .pg-offcanvas__nav .dropdown-toggle-split, .pg-offcanvas__nav button:not(.pg-offcanvas__sub-toggle), .pg-offcanvas__nav li > a > svg, .pg-offcanvas__nav li > a > span, .pg-offcanvas__nav li > a > i, .pg-offcanvas__nav li > span, .pg-offcanvas__nav li > i').forEach((oldEl) => oldEl.remove());
        ocDrawer.querySelectorAll('.pg-offcanvas__nav a, .pg-offcanvas__nav li').forEach((el) => {
          if (el.style && el.style.backgroundImage) el.style.backgroundImage = 'none';
        });
      };
      cleanOcExtraTogglers();
      window.addEventListener('load', cleanOcExtraTogglers);
      if (typeof MutationObserver !== 'undefined') {
        const ocObs = new MutationObserver(() => cleanOcExtraTogglers());
        ocObs.observe(ocDrawer, { childList: true, subtree: true });
      }
      ocDrawer.querySelectorAll('.pg-offcanvas__nav li').forEach((li) => {
        if (li.querySelector(':scope > .pg-offcanvas__sub-toggle')) return;
        const sub = li.querySelector(':scope > ul');
        if (!sub) return;
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'pg-offcanvas__sub-toggle';
        btn.setAttribute('aria-label', 'Desplegar submenú');
        btn.textContent = '+';
        btn.addEventListener('click', (e) => {
          e.preventDefault();
          e.stopPropagation();
          const next = !sub.classList.contains('is-open');
          sub.classList.toggle('is-open', next);
          btn.classList.toggle('is-open', next);
          btn.textContent = next ? '−' : '+';
        });
        li.insertBefore(btn, sub);
      });
    }

    // Lupa de búsqueda desplegable / ancho medio / ancho completo / lightbox
    const searchBtn = document.getElementById('pg-header-search-btn');
    const searchOverlay = document.getElementById('pg-header-search-overlay');
    const searchForm = document.getElementById('pg-header-search-form');
    const searchClose = document.getElementById('pg-header-search-close');
    const closeHeaderSearch = () => {
      if (searchOverlay) searchOverlay.hidden = true;
      if (searchBtn) searchBtn.setAttribute('aria-expanded', 'false');
    };
    if (searchBtn && searchOverlay) {
      searchBtn.addEventListener('click', (e) => {
        e.stopPropagation();
        const next = searchOverlay.hidden;
        searchOverlay.hidden = !next;
        searchBtn.setAttribute('aria-expanded', String(next));
        if (next) {
          const inp = searchOverlay.querySelector('input');
          if (inp) setTimeout(() => inp.focus(), 30);
        }
      });
      searchOverlay.addEventListener('click', (e) => {
        if (e.target === searchOverlay) closeHeaderSearch();
        else e.stopPropagation();
      });
    }
    if (searchClose) {
      searchClose.addEventListener('click', (e) => { e.stopPropagation(); closeHeaderSearch(); });
    }
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') closeHeaderSearch();
    });

    // Cierre de sesión seguro en un único paso (evita error de token CSRF duplicado)
    document.querySelectorAll('.pg-user-logout-form').forEach((lForm) => {
      lForm.addEventListener('submit', (e) => {
        e.preventDefault();
        document.cookie = 'pg_fw_editor_session=; Max-Age=0; path=/';
        const jTok = (window.Joomla && Joomla.getOptions) ? Joomla.getOptions('csrf.token') : '';
        const oldInp = lForm.querySelector('input[type="hidden"][value="1"]');
        const activeTok = jTok || (oldInp ? oldInp.name : '');

        const fd = new FormData();
        fd.append('pg_action', 'logout_user');
        if (activeTok) fd.append(activeTok, '1');
        const paths = (window.Joomla && Joomla.getOptions) ? (Joomla.getOptions('system.paths') || {}) : {};
        const baseRoot = (paths.root || '').replace(/\/+$/, '');
        fetch(baseRoot + '/index.php?option=com_ajax&plugin=pg_framework&group=system&format=json', {
          method: 'POST',
          body: fd,
          credentials: 'same-origin',
          keepalive: true
        }).catch(() => {}).finally(() => {
          const cleanUrl = new URL(window.location.href);
          cleanUrl.searchParams.delete('pg_editor');
          cleanUrl.searchParams.delete('pg_uid');
          cleanUrl.searchParams.delete('pg_exp');
          cleanUrl.searchParams.delete('pg_sig');
          cleanUrl.searchParams.delete('pg_studio_open');
          cleanUrl.searchParams.set('pg_logged_out', String(Date.now()));
          window.location.replace(cleanUrl.toString());
        });
      });
    });

    // Contraste automático del nombre de usuario según el fondo real detrás del avatar
    const syncAutoUserNameContrast = () => {
      if (!body || body.dataset.pgUnameAuto !== '1') return;
      const btn = document.getElementById('pg-user-avatar-btn');
      const startEl = btn ? btn.parentElement : document.querySelector('.pg-header-bar, header.header, header#sp-header, .container-header, header');
      if (!startEl) return;
      let el = startEl;
      let resolvedCol = '';
      while (el && el !== document.documentElement) {
        const st = window.getComputedStyle(el);
        const bg = st.backgroundColor;
        const m = bg && bg.match(/rgba?\((\d+),\s*(\d+),\s*(\d+)(?:,\s*([\d.]+))?\)/);
        if (m && (m[4] === undefined || parseFloat(m[4]) > 0.25)) {
          const lum = (0.299 * Number(m[1]) + 0.587 * Number(m[2]) + 0.114 * Number(m[3])) / 255;
          resolvedCol = lum > 0.62 ? '#1e293b' : '#ffffff';
          break;
        }
        const bi = st.backgroundImage;
        if (bi && bi !== 'none') {
          const gm = bi.match(/rgba?\((\d+),\s*(\d+),\s*(\d+)/);
          if (gm) {
            const lumG = (0.299 * Number(gm[1]) + 0.587 * Number(gm[2]) + 0.114 * Number(gm[3])) / 255;
            resolvedCol = lumG > 0.62 ? '#1e293b' : '#ffffff';
            break;
          }
        }
        el = el.parentElement;
      }
      if (!resolvedCol) resolvedCol = '#1e293b';
      document.documentElement.style.setProperty('--pg-user-name-color', resolvedCol);
      const nameEl = btn ? btn.querySelector('.pg-user-avatar-name') : null;
      if (nameEl) nameEl.style.setProperty('color', resolvedCol, 'important');
      const rtTag = document.getElementById('pg-user-contrast-runtime');
      if (rtTag) rtTag.textContent = `:root{--pg-user-name-color:${resolvedCol} !important;}`;
    };
    syncAutoUserNameContrast();
    window.addEventListener('load', syncAutoUserNameContrast);

    // Lightbox de Login elegante con Blur (cuando el preset de login es 'lightbox')
    const loginLightbox = document.getElementById('pg-login-lightbox');
    const openLoginLightbox = () => {
      if (!loginLightbox) return false;
      loginLightbox.hidden = false;
      document.documentElement.style.overflow = 'hidden';
      const firstIn = loginLightbox.querySelector('input[name="username"]');
      if (firstIn) setTimeout(() => firstIn.focus(), 80);
      return true;
    };
    const closeLoginLightbox = () => {
      if (!loginLightbox) return;
      loginLightbox.hidden = true;
      document.documentElement.style.overflow = '';
    };
    if (loginLightbox) {
      const lbClose = document.getElementById('pg-login-lightbox-close');
      const lbBack = document.getElementById('pg-login-lightbox-backdrop');
      if (lbClose) lbClose.addEventListener('click', closeLoginLightbox);
      if (lbBack) lbBack.addEventListener('click', closeLoginLightbox);
      document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && !loginLightbox.hidden) closeLoginLightbox();
      });
      document.querySelectorAll('.pg-header-user--guest a, .pg-offcanvas__btn-login').forEach((lnk) => {
        lnk.addEventListener('click', (e) => {
          if (openLoginLightbox()) e.preventDefault();
        });
      });
    }

    // Botón mostrar/ocultar contraseña en formularios PG Auth
    document.querySelectorAll('.pg-auth-pass-toggle').forEach((btn) => {
      btn.addEventListener('click', () => {
        const inp = btn.parentElement && btn.parentElement.querySelector('input');
        if (!inp) return;
        inp.type = inp.type === 'password' ? 'text' : 'password';
      });
    });

    // Avatar / iniciales de usuario + subida directa de avatar
    const avatarBtn = document.getElementById('pg-user-avatar-btn');
    const userDrop = document.getElementById('pg-user-dropdown');
    if (avatarBtn) {
      avatarBtn.addEventListener('click', (e) => {
        const isGuestTrigger = avatarBtn.closest('.pg-header-user--guest') !== null;
        if (isGuestTrigger && loginLightbox) {
          e.preventDefault();
          e.stopPropagation();
          openLoginLightbox();
          return;
        }
        if (userDrop) {
          e.stopPropagation();
          const next = userDrop.hidden;
          userDrop.hidden = !next;
          avatarBtn.setAttribute('aria-expanded', String(next));
        }
      });
      if (userDrop) userDrop.addEventListener('click', (e) => e.stopPropagation());
    }

    const bindAvatarUploadInput = (inp) => {
      if (!inp || inp.dataset.pgBound === '1') return;
      inp.dataset.pgBound = '1';
      inp.addEventListener('change', (e) => {
        const file = e.target.files && e.target.files[0];
        if (!file) return;
        const fd = new FormData();
        fd.append('pg_action', 'upload_user_avatar');
        fd.append('pg_avatar_file', file);
        const tok = inp.dataset.token;
        if (tok) fd.append(tok, '1');
        fetch(inp.dataset.ajax || '/index.php?option=com_ajax&plugin=pg_framework&group=system&format=json', {
          method: 'POST', body: fd
        }).then((r) => r.json()).then((payload) => {
          const res = Array.isArray(payload.data) ? payload.data[0] : payload.data;
          if (res && res.success && res.url) {
            if (avatarBtn) {
              const circle = avatarBtn.querySelector('.pg-user-avatar-circle');
              if (circle) {
                circle.innerHTML = `<img src="${res.url}" alt="Avatar" class="pg-user-avatar-img" />`;
              } else {
                avatarBtn.innerHTML = `<img src="${res.url}" alt="Avatar" class="pg-user-avatar-img" />`;
              }
            }
            const heroAv = document.getElementById('pg-profile-hero-avatar');
            if (heroAv) {
              heroAv.innerHTML = `<img src="${res.url}" alt="Avatar" class="pg-profile-hero__avatar-img" id="pg-profile-hero-avatar-img" />`;
            }
          }
        });
      });
    };
    bindAvatarUploadInput(document.getElementById('pg-user-avatar-file'));
    document.querySelectorAll('.js-pg-avatar-upload-input').forEach(bindAvatarUploadInput);

    document.querySelectorAll('.js-pg-cover-upload-input').forEach((cInp) => {
      if (cInp.dataset.pgBound === '1') return;
      cInp.dataset.pgBound = '1';
      cInp.addEventListener('change', (e) => {
        const file = e.target.files && e.target.files[0];
        if (!file) return;
        const fd = new FormData();
        fd.append('pg_action', 'upload_user_cover');
        fd.append('pg_cover_file', file);
        const tok = cInp.dataset.token;
        if (tok) fd.append(tok, '1');
        fetch(cInp.dataset.ajax || '/index.php?option=com_ajax&plugin=pg_framework&group=system&format=json', {
          method: 'POST', body: fd
        }).then((r) => r.json()).then((payload) => {
          const res = Array.isArray(payload.data) ? payload.data[0] : payload.data;
          if (res && res.success && res.url) {
            const covEl = document.getElementById('pg-profile-hero-cover');
            if (covEl) {
              covEl.style.backgroundImage = `url('${res.url}')`;
              covEl.style.backgroundSize = 'cover';
              covEl.style.backgroundPosition = 'center';
            }
          }
        });
      });
    });


    document.addEventListener('click', () => {
      closeHeaderSearch();
      if (userDrop && !userDrop.hidden) userDrop.hidden = true;
    });

    // Abrir submenús haciendo clic en todo el ítem
    document.querySelectorAll('.mod-menu li, .navbar-nav .nav-item, .metismenu li').forEach((li) => {
      const sub = li.querySelector('ul, .dropdown-menu, .mm-collapse');
      const toggle = li.querySelector(':scope > a, :scope > button');
      if (!sub || !toggle) return;
      const href = toggle.getAttribute('href') || '';
      if (href === '#' || href.endsWith('#') || href === '' || toggle.tagName === 'BUTTON') {
        toggle.addEventListener('click', (e) => {
          const arrowBtn = li.querySelector(':scope > .mm-toggler, :scope > .dropdown-toggle, :scope > button[aria-expanded]');
          if (arrowBtn && arrowBtn !== toggle && e.target !== arrowBtn && !arrowBtn.contains(e.target)) {
            e.preventDefault();
            arrowBtn.click();
          }
        });
      }
    });

    const searchInp = document.getElementById('pg-blog-search-input');
    const catSel = document.getElementById('pg-blog-cat-select');
    const blogContainer = document.getElementById('pg-blog-rows-container') || document.getElementById('pg-blog-live-root');

    if (blogContainer && (searchInp || catSel)) {
      const normText = (str) => (str || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/\s+/g, ' ').trim();
      const getBlogCards = () => Array.from(blogContainer.querySelectorAll('.pg-blog-card, .com-content-category-blog__item, .blog-item'));

      const filterBlogCards = () => {
        const cards = getBlogCards();
        const q = searchInp ? normText(searchInp.value) : '';
        const c = catSel ? String(catSel.value || 'all') : 'all';
        let visibleCount = 0;

        cards.forEach((card) => {
          const haystack = normText(card.dataset.search || card.textContent || '');
          const cardCat = String(card.dataset.catId || '');
          const matchesCat = (c === 'all') || (cardCat !== '' && cardCat === c);
          const matchesText = (q === '') || haystack.includes(q);
          const show = matchesCat && matchesText;
          card.hidden = !show;
          card.style.display = show ? '' : 'none';
          if (show) visibleCount++;
        });

        let emptyBox = blogContainer.querySelector('.pg-blog-filter-empty');
        if (visibleCount === 0 && cards.length > 0) {
          if (!emptyBox) {
            emptyBox = document.createElement('p');
            emptyBox.className = 'pg-blog-filter-empty alert alert-info';
            emptyBox.setAttribute('role', 'status');
            blogContainer.appendChild(emptyBox);
          }
          emptyBox.textContent = 'No hay artículos que coincidan con el filtro seleccionado.';
        } else if (emptyBox) {
          emptyBox.remove();
        }
      };

      if (searchInp && !searchInp.dataset.pgBound) {
        searchInp.dataset.pgBound = '1';
        searchInp.addEventListener('input', filterBlogCards);
        searchInp.addEventListener('search', filterBlogCards);
      }
      if (catSel && !catSel.dataset.pgBound) {
        catSel.dataset.pgBound = '1';
        catSel.addEventListener('change', filterBlogCards);
      }
    }

    // Barra de usabilidad de lectura en artículo completo (Tamaño, Peso, Tema Claro/Sepia/Oscuro)
    const readerToolbar = document.getElementById('pg-reader-toolbar');
    const readerScope = document.querySelector('.pg-reader-scope, .com-content-article, .item-page');
    if (readerToolbar && readerScope) {
      readerScope.classList.add('pg-reader-scope');
      const READER_KEY = 'pg_reader_prefs_v1';
      let prefs = { size: 'default', weight: '400', theme: 'light' };
      try {
        const saved = JSON.parse(localStorage.getItem(READER_KEY) || 'null');
        if (saved && typeof saved === 'object') prefs = Object.assign(prefs, saved);
      } catch (e) {}

      const applyReaderPrefs = () => {
        readerScope.dataset.readerSize = prefs.size;
        readerScope.dataset.readerWeight = prefs.weight;
        readerScope.dataset.readerTheme = prefs.theme;
        readerToolbar.querySelectorAll('[data-r-size]').forEach((b) => b.classList.toggle('is-active', b.dataset.rSize === prefs.size));
        readerToolbar.querySelectorAll('[data-r-weight]').forEach((b) => b.classList.toggle('is-active', b.dataset.rWeight === prefs.weight));
        readerToolbar.querySelectorAll('[data-r-theme]').forEach((b) => b.classList.toggle('is-active', b.dataset.rTheme === prefs.theme));
        try { localStorage.setItem(READER_KEY, JSON.stringify(prefs)); } catch (e) {}
      };

      readerToolbar.querySelectorAll('[data-r-size]').forEach((b) => b.addEventListener('click', () => { prefs.size = b.dataset.rSize; applyReaderPrefs(); }));
      readerToolbar.querySelectorAll('[data-r-weight]').forEach((b) => b.addEventListener('click', () => { prefs.weight = b.dataset.rWeight; applyReaderPrefs(); }));
      readerToolbar.querySelectorAll('[data-r-theme]').forEach((b) => b.addEventListener('click', () => { prefs.theme = b.dataset.rTheme; applyReaderPrefs(); }));
      applyReaderPrefs();
    }

    // Panel deslizante lateral (con posición de módulo para tus botones propios + PG Studio)
    const slidingDock = document.getElementById('pg-sliding-dock');
    const slidingHandle = document.getElementById('pg-sliding-handle');
    if (slidingDock && slidingHandle) {
      let touchStartX = 0;
      slidingHandle.addEventListener('click', (e) => {
        e.stopPropagation();
        const next = !slidingDock.classList.contains('is-open');
        slidingDock.classList.toggle('is-open', next);
        slidingHandle.setAttribute('aria-expanded', String(next));
      });
      slidingHandle.addEventListener('touchstart', (e) => {
        if (e.touches && e.touches[0]) touchStartX = e.touches[0].clientX;
      }, { passive: true });
      slidingHandle.addEventListener('touchend', (e) => {
        if (!e.changedTouches || !e.changedTouches[0]) return;
        const dx = e.changedTouches[0].clientX - touchStartX;
        if (Math.abs(dx) > 18) {
          slidingDock.classList.add('is-open');
          slidingHandle.setAttribute('aria-expanded', 'true');
        }
      }, { passive: true });
      slidingDock.addEventListener('click', (e) => e.stopPropagation());
      document.addEventListener('click', () => {
        slidingDock.classList.remove('is-open');
        slidingHandle.setAttribute('aria-expanded', 'false');
      });
      document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
          slidingDock.classList.remove('is-open');
          slidingHandle.setAttribute('aria-expanded', 'false');
        }
      });
    }

    // Índice desplegable automático del artículo (TOC)
    const artContainer = document.querySelector('.com-content-article, .item-page');
    const tocPos = body ? (body.dataset.pgArticleToc || 'off') : 'off';
    if (artContainer && (tocPos === 'top' || tocPos === 'after_first_p')) {
      const artBody = artContainer.querySelector('.com-content-article__body, [itemprop="articleBody"]') || artContainer;
      const headings = Array.from(artBody.querySelectorAll('h2, h3, h4')).filter((h) => !h.closest('.page-header') && h.textContent.trim().length > 1);
      if (headings.length >= 2 && !document.getElementById('pg-article-toc')) {
        const tocTitle = body.dataset.pgTocTitle || 'Índice de contenidos';
        const tocOpen = body.dataset.pgTocOpen === '1';
        const details = document.createElement('details');
        details.id = 'pg-article-toc';
        details.className = 'pg-article-toc';
        if (tocOpen) details.open = true;

        const summary = document.createElement('summary');
        summary.className = 'pg-article-toc__summary';
        summary.textContent = tocTitle;
        details.appendChild(summary);

        const ul = document.createElement('ul');
        ul.className = 'pg-article-toc__list';
        headings.forEach((h, i) => {
          if (!h.id) {
            const slug = h.textContent.trim().toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
            h.id = (slug || 'seccion') + '-' + (i + 1);
          }
          const li = document.createElement('li');
          li.className = 'is-' + h.tagName.toLowerCase();
          const a = document.createElement('a');
          a.href = '#' + h.id;
          a.textContent = h.textContent.trim();
          li.appendChild(a);
          ul.appendChild(li);
        });
        details.appendChild(ul);

        if (tocPos === 'after_first_p') {
          const firstP = artBody.querySelector('p');
          if (firstP && firstP.parentNode) {
            firstP.parentNode.insertBefore(details, firstP.nextSibling);
          } else {
            artBody.prepend(details);
          }
        } else {
          artBody.prepend(details);
        }
      }
    }
  

    // Navegación al filtrar por distintivo (badge) sin anidar etiquetas <a>
    document.addEventListener('click', (e) => {
      const badgeEl = e.target.closest('.js-pg-badge-filter[data-badge-url]');
      if (!badgeEl) return;
      const targetUrl = badgeEl.getAttribute('data-badge-url');
      if (targetUrl && targetUrl !== '#') {
        e.preventDefault();
        e.stopPropagation();
        window.location.href = targetUrl;
      }
    });
    document.addEventListener('keydown', (e) => {
      if (e.key !== 'Enter' && e.key !== ' ') return;
      const badgeEl = e.target.closest('.js-pg-badge-filter[data-badge-url]');
      if (!badgeEl) return;
      const targetUrl = badgeEl.getAttribute('data-badge-url');
      if (targetUrl && targetUrl !== '#') {
        e.preventDefault();
        e.stopPropagation();
        window.location.href = targetUrl;
      }
    });

    // Enlaces externos con subrayado e icono cuadrado con flecha según zona elegida
    const initExternalLinks = () => {
      if (!body || body.dataset.pgExtLinks !== '1') return;
      const scope = body.dataset.pgExtScope || 'article';
      const wantIcon = body.dataset.pgExtIcon !== '0';
      const wantNewTab = body.dataset.pgExtNewtab !== '0';

      let containers = [];
      if (scope === 'article') {
        containers = Array.from(document.querySelectorAll('.com-content-article__body, [itemprop="articleBody"], .com-content-article, .item-page'));
      } else if (scope === 'main') {
        containers = Array.from(document.querySelectorAll('main, #sp-main-body, .site-grid'));
      } else {
        containers = [document.body];
      }
      if (containers.length === 0) return;

      const curHost = window.location.hostname.replace(/^www\./i, '').toLowerCase();
      const iconSvg = '<svg class="pg-ext-link__icon" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>';

      containers.forEach((rootBox) => {
        rootBox.querySelectorAll('a[href]').forEach((a) => {
          if (a.closest('#pg-fw-studio, #pg-site-topbar, .pg-header-bar, header, footer, #pg-site-footer, .pg-social-bar, .pg-contact-bar, .pg-offcanvas')) return;
          if (a.classList.contains('pg-ext-link') || a.classList.contains('pg-article-badge') || a.classList.contains('btn') || a.classList.contains('pg-blog-card__btn')) return;
          if (a.querySelector('img, svg')) return;
          const rawHref = (a.getAttribute('href') || '').trim();
          if (!rawHref || rawHref.startsWith('#') || rawHref.startsWith('mailto:') || rawHref.startsWith('tel:') || rawHref.startsWith('javascript:')) return;
          let parsed;
          try {
            parsed = new URL(rawHref, window.location.origin);
          } catch (e) {
            return;
          }
          if (parsed.protocol !== 'http:' && parsed.protocol !== 'https:') return;
          const linkHost = parsed.hostname.replace(/^www\./i, '').toLowerCase();
          if (!linkHost || linkHost === curHost) return;

          a.classList.add('pg-ext-link');
          if (wantNewTab) {
            a.setAttribute('target', '_blank');
            const relParts = new Set((a.getAttribute('rel') || '').split(/\s+/).filter(Boolean));
            relParts.add('noopener');
            relParts.add('noreferrer');
            a.setAttribute('rel', Array.from(relParts).join(' '));
          }
          if (wantIcon && !a.querySelector('.pg-ext-link__icon')) {
            a.insertAdjacentHTML('beforeend', iconSvg);
          }
        });
      });
    };
    initExternalLinks();

    // Buscador instantáneo en Vista Lista / Documentación (.pg-catlist-wrapper)
    const catlistSearchInp = document.getElementById('pg-catlist-search-input');
    const catlistRoot = document.getElementById('pg-catlist-root');
    if (catlistSearchInp && catlistRoot) {
      const catlistItems = Array.from(catlistRoot.querySelectorAll('.pg-catlist-item'));
      const catlistCounter = document.getElementById('pg-catlist-counter');
      catlistSearchInp.addEventListener('input', () => {
        const q = catlistSearchInp.value.trim().toLowerCase();
        let visibleCount = 0;
        catlistItems.forEach((it) => {
          const hay = (it.dataset.catlistSearch || it.textContent || '').toLowerCase();
          const show = q === '' || hay.includes(q);
          it.hidden = !show;
          if (show) visibleCount++;
        });
        if (catlistCounter) {
          catlistCounter.textContent = `${visibleCount} ${visibleCount === 1 ? 'elemento' : 'elementos'}`;
        }
      });
    }

  });
})();
