/**
 * PG Framework - Pestaña PG Blog en Artículos (4 copias en YYYY/MM/DD + Badge de artículo)
 */
document.addEventListener('DOMContentLoaded', () => {
  const getFreshToken = () => {
    if (window.Joomla && Joomla.getOptions && Joomla.getOptions('csrf.token')) {
      return Joomla.getOptions('csrf.token');
    }
    const formEl = document.querySelector('form#item-form, form[name="adminForm"]');
    if (formEl) {
      const tokInp = formEl.querySelector('input[type="hidden"][value="1"][name]');
      if (tokInp && tokInp.name && tokInp.name.length >= 24) return tokInp.name;
    }
    const w = document.getElementById('pg-art-blog-widget') || document.getElementById('pg-art-badge-widget');
    return (w && w.dataset.token) ? w.dataset.token : '';
  };

  const box = document.getElementById('pg-art-blog-widget');
  if (box) {
    const fileInp = document.getElementById('pg-art-blog-file');
    const uploadBtn = document.getElementById('pg-art-blog-upload-btn');
    const clearBtn = document.getElementById('pg-art-blog-clear-btn');
    const statusEl = document.getElementById('pg-art-blog-status');
    const gridEl = document.getElementById('pg-art-blog-grid');
    const hiddenInp = document.getElementById(box.dataset.inputId);
    const rootUrl = box.dataset.rootUrl || '/';
    const ajaxUrl = box.dataset.ajaxUrl || '';

    const renderThumbs = (data) => {
      if (!gridEl) return;
      gridEl.innerHTML = '';
      if (!data || typeof data !== 'object' || !data.small) return;
      const keys = [
        { key: 'small', label: 'Small (Listado)' },
        { key: 'thumbnail', label: 'Thumbnail' },
        { key: 'medium', label: 'Medium' },
        { key: 'large', label: 'Large (Artículo)' }
      ];
      keys.forEach((item) => {
        const rel = data[item.key];
        if (!rel) return;
        const card = document.createElement('div');
        card.className = 'pg-art-blog-thumb';
        const fullSrc = (rel.startsWith('http') || rel.startsWith('/')) ? rel : (rootUrl + rel.replace(/^\/+/, ''));
        const sz = (data.sizes && data.sizes[item.key]) ? ' (' + data.sizes[item.key] + ')' : '';
        card.innerHTML = `<img src="${fullSrc}" alt="${item.label}" /><strong>${item.label}${sz}</strong><small>${rel}</small>`;
        gridEl.appendChild(card);
      });
    };

    try { renderThumbs(JSON.parse(hiddenInp.value || '{}')); } catch (e) {}

    uploadBtn.addEventListener('click', () => {
      const file = fileInp && fileInp.files && fileInp.files[0];
      if (!file) {
        statusEl.textContent = 'Selecciona una imagen primero.';
        statusEl.className = 'pg-art-blog-status is-err';
        return;
      }
      const fd = new FormData();
      fd.append('pg_action', 'upload_article_blog_image');
      fd.append('pg_blog_image_file', file);
      const artIdInp = document.getElementById('jform_id');
      if (artIdInp && artIdInp.value) fd.append('article_id', artIdInp.value);
      const activeToken = getFreshToken();
      if (activeToken) fd.append(activeToken, '1');
      uploadBtn.disabled = true;
      statusEl.textContent = 'Subiendo y generando las 4 copias...';
      statusEl.className = 'pg-art-blog-status';

      fetch(ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(async (r) => {
          const txt = await r.text();
          try { return JSON.parse(txt); } catch (e) { throw new Error(txt.slice(0, 180)); }
        })
        .then((payload) => {
          const res = Array.isArray(payload.data) ? payload.data[0] : payload.data;
          if (res && res.success && res.data) {
            hiddenInp.value = JSON.stringify(res.data);
            renderThumbs(res.data);
            statusEl.textContent = res.message || '4 copias generadas correctamente.';
            statusEl.className = 'pg-art-blog-status';
            fileInp.value = '';
          } else {
            statusEl.textContent = (res && res.message) || 'Error al procesar la imagen.';
            statusEl.className = 'pg-art-blog-status is-err';
          }
        })
        .catch((err) => {
          statusEl.textContent = 'Error al subir la imagen: ' + (err && err.message ? err.message : 'Error de conexión');
          statusEl.className = 'pg-art-blog-status is-err';
        })
        .finally(() => { uploadBtn.disabled = false; });
    });

    clearBtn.addEventListener('click', () => {
      hiddenInp.value = '{}';
      gridEl.innerHTML = '';
      statusEl.textContent = 'Imágenes desvinculadas del artículo (recuerda guardar el artículo).';
      statusEl.className = 'pg-art-blog-status';
    });
  }

  // ==================== DISTINTIVO / BADGE DEL ARTÍCULO EN VISTA BLOG ====================
  const badgeBox = document.getElementById('pg-art-badge-widget');
  if (badgeBox) {
    const bHidden = document.getElementById(badgeBox.dataset.inputId);
    const bAjax = badgeBox.dataset.ajaxUrl || '';
    const bRoot = badgeBox.dataset.rootUrl || '/';

    const BADGE_ICONS = {
      none: '',
      'star': '<svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>',
      'star-outline': '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>',
      'flame': '<svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2c.5 3.5-1.5 5.5-3 7.5-1.2 1.6-2 3.2-2 5 0 3.3 2.7 6 6 6s6-2.7 6-6c0-4.4-3.3-8.1-7-12.5zm0 16c-1.7 0-3-1.3-3-3 0-1.1.6-2.1 1.5-3 .4 1.1 1.3 1.8 2.5 1.8.8 0 1.5-.3 2-.8.3.6.5 1.3.5 2 0 1.7-1.6 3-3.5 3z"/></svg>',
      'bolt': '<svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>',
      'sparkles': '<svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2l2.2 5.8L20 10l-5.8 2.2L12 18l-2.2-5.8L4 10l5.8-2.2L12 2zm7 13l1.1 2.9L23 19l-2.9 1.1L19 23l-1.1-2.9L15 19l2.9-1.1L19 15z"/></svg>',
      'crown': '<svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M2 18h20v2H2v-2zm2-2L2 6l5.5 4.5L12 4l4.5 6.5L22 6l-2 10H4z"/></svg>',
      'gem': '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><polygon points="6 3 18 3 22 9 12 21 2 9 6 3"/><line x1="2" y1="9" x2="22" y2="9"/></svg>',
      'award': '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" aria-hidden="true"><circle cx="12" cy="8" r="6"/><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"/></svg>',
      'trophy': '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M6 9H4.5a2.5 2.5 0 0 1 0-5H6"/><path d="M18 9h1.5a2.5 2.5 0 0 0 0-5H18"/><path d="M4 22h16"/><path d="M10 14.66V17c0 .55-.47.98-.97 1.21C7.85 18.75 7 20.24 7 22"/><path d="M14 14.66V17c0 .55.47.98.97 1.21C16.15 18.75 17 20.24 17 22"/><path d="M18 2H6v7a6 6 0 0 0 12 0V2Z"/></svg>',
      'tag': '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" aria-hidden="true"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/></svg>',
      'percent': '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><line x1="19" y1="5" x2="5" y2="19"/><circle cx="6.5" cy="6.5" r="2.5"/><circle cx="17.5" cy="17.5" r="2.5"/></svg>',
      'gift': '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><polyline points="20 12 20 22 4 22 4 12"/><rect x="2" y="7" width="20" height="5"/><line x1="12" y1="22" x2="12" y2="7"/><path d="M12 7H7.5a2.5 2.5 0 0 1 0-5C11 2 12 7 12 7z"/><path d="M12 7h4.5a2.5 2.5 0 0 0 0-5C13 2 12 7 12 7z"/></svg>',
      'check': '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>',
      'shield-check': '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><polyline points="9 12 11 14 15 10"/></svg>',
      'rocket': '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M4.5 16.5c-1.5 1.26-2 5-2 5s3.74-.5 5-2c.71-.84.7-2.13-.09-2.91a2.18 2.18 0 0 0-2.91-.09z"/><path d="m12 15-3-3a22 22 0 0 1 2-3.95A12.88 12.88 0 0 1 22 2c0 2.72-.78 7.5-6 11a22.35 22.35 0 0 1-4 2z"/></svg>',
      'trending-up': '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/></svg>',
      'megaphone': '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="m3 11 18-5v12L3 13v-2z"/><path d="M11.6 16.8a3 3 0 1 1-5.8-1.6"/></svg>',
      'bell': '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>',
      'clock': '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>',
      'calendar': '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>',
      'pin': '<svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M16 3H8v2h1v5l-2 2v2h4v7l1 1 1-1v-7h4v-2l-2-2V5h1V3z"/></svg>',
      'bookmark': '<svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"/></svg>',
      'heart': '<svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>',
      'thumbs-up': '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M14 9V5a3 3 0 0 0-3-3l-4 9v11h11.28a2 2 0 0 0 2-1.7l1.38-9a2 2 0 0 0-2-2.3zM7 22H4a2 2 0 0 1-2-2v-7a2 2 0 0 1 2-2h3"/></svg>',
      'eye': '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>',
      'video': '<svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><polygon points="5 3 19 12 5 21 5 3"/></svg>',
      'camera': '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg>',
      'mic': '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M12 1a3 3 0 0 0-3 3v8a3 3 0 0 0 6 0V4a3 3 0 0 0-3-3z"/><path d="M19 10v2a7 7 0 0 1-14 0v-2"/><line x1="12" y1="19" x2="12" y2="23"/></svg>',
      'book': '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" aria-hidden="true"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>',
      'file-text': '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>',
      'code': '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><polyline points="16 18 22 12 16 6"/><polyline points="8 6 2 12 8 18"/></svg>',
      'download': '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>',
      'lock': '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>',
      'lightbulb': '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M9 18h6"/><path d="M10 22h4"/><path d="M15.09 14c.18-.98.65-1.74 1.41-2.5A4.65 4.65 0 0 0 18 8 6 6 0 0 0 6 8c0 1 .23 2.23 1.5 3.5A4.61 4.61 0 0 1 8.91 14"/></svg>',
      'compass': '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polygon points="16.24 7.76 14.12 14.12 7.76 16.24 9.88 9.88 16.24 7.76"/></svg>',
      'info': '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>',
    };

    let state = {
      enable: 0,
      text: 'Destacado',
      icon: 'star',
      customIcon: '',
      position: 'top-left',
      shape: 'pill',
      bgMode: 'solid',
      bg: '#43658B',
      bg2: '#1e293b',
      textColor: '#ffffff',
      borderColor: '#ffffff',
      borderWidth: 0,
      fontSize: 11,
      fontWeight: 700,
      transform: 'uppercase',
      shadow: 'sm',
      padY: 4,
      padX: 10,
      offset: 12
    };
    try {
      const parsed = JSON.parse(bHidden.value || '{}');
      if (parsed && typeof parsed === 'object') {
        Object.keys(parsed).forEach((k) => {
          if (parsed[k] !== undefined && parsed[k] !== null && parsed[k] !== '') {
            state[k] = parsed[k];
          }
        });
      }
    } catch (e) {}

    const elEn = document.getElementById('pg-badge-enable');
    const elTxt = document.getElementById('pg-badge-text');
    const elIcon = document.getElementById('pg-badge-icon');
    const elCustomWrap = document.getElementById('pg-badge-custom-icon-wrap');
    const elPos = document.getElementById('pg-badge-pos');
    const elShape = document.getElementById('pg-badge-shape');
    const elBgMode = document.getElementById('pg-badge-bg-mode');
    const elBg = document.getElementById('pg-badge-bg');
    const elBg2 = document.getElementById('pg-badge-bg2');
    const elBg2Wrap = document.getElementById('pg-badge-bg2-wrap');
    const elTxtCol = document.getElementById('pg-badge-text-col');
    const elBcCol = document.getElementById('pg-badge-border-col');
    const elBw = document.getElementById('pg-badge-border-w');
    const elSize = document.getElementById('pg-badge-size');
    const elWeight = document.getElementById('pg-badge-weight');
    const elTrans = document.getElementById('pg-badge-transform');
    const elShadow = document.getElementById('pg-badge-shadow');
    const elPadY = document.getElementById('pg-badge-pad-y');
    const elPadX = document.getElementById('pg-badge-pad-x');
    const elOffset = document.getElementById('pg-badge-offset');

    elEn.checked = Number(state.enable) === 1;
    elTxt.value = state.text || '';
    elIcon.value = (state.icon && state.icon !== '') ? state.icon : (state.customIcon ? 'custom' : 'star');
    elPos.value = state.position || 'top-left';
    elShape.value = state.shape || 'pill';
    elBgMode.value = state.bgMode || 'solid';
    elBg.value = state.bg || '#43658B';
    elBg2.value = state.bg2 || '#1e293b';
    elTxtCol.value = state.textColor || '#ffffff';
    elBcCol.value = state.borderColor || '#ffffff';
    elBw.value = state.borderWidth ?? 0;
    elSize.value = state.fontSize ?? 11;
    elWeight.value = String(state.fontWeight ?? 700);
    elTrans.value = state.transform || 'uppercase';
    elShadow.value = state.shadow || 'sm';
    elPadY.value = state.padY ?? 4;
    elPadX.value = state.padX ?? 10;
    elOffset.value = state.offset ?? 12;

    const renderBadgePreview = () => {
      state.enable = elEn.checked ? 1 : 0;
      state.text = elTxt.value;
      state.icon = elIcon.value;
      state.position = elPos.value;
      state.shape = elShape.value;
      state.bgMode = elBgMode.value;
      state.bg = elBg.value;
      state.bg2 = elBg2.value;
      state.textColor = elTxtCol.value;
      state.borderColor = elBcCol.value;
      state.borderWidth = Number(elBw.value || 0);
      state.fontSize = Number(elSize.value || 11);
      state.fontWeight = Number(elWeight.value || 700);
      state.transform = elTrans.value;
      state.shadow = elShadow.value;
      state.padY = Number(elPadY.value || 4);
      state.padX = Number(elPadX.value || 10);
      state.offset = Number(elOffset.value || 12);

      if (elCustomWrap) elCustomWrap.hidden = state.icon !== 'custom';
      if (elBg2Wrap) elBg2Wrap.style.opacity = state.bgMode === 'gradient' ? '1' : '.45';
      const selNameEl = document.getElementById('pg-badge-icon-selected-name');
      badgeBox.querySelectorAll('.pg-badge-icon-btn').forEach((b) => {
        const isAct = b.dataset.iconVal === state.icon;
        b.classList.toggle('is-active', isAct);
        if (isAct && selNameEl) selNameEl.textContent = b.getAttribute('title') || state.icon;
      });
      bHidden.value = JSON.stringify(state);

      const mockMedia = document.getElementById('pg-badge-mock-media');
      const mockBody = document.getElementById('pg-badge-mock-body');
      const mockTitle = document.getElementById('pg-badge-mock-title');
      badgeBox.querySelectorAll('.pg-article-badge').forEach((oldB) => oldB.remove());

      const badgeEl = document.createElement('span');
      badgeEl.className = `pg-article-badge pg-badge-pos--${state.position} pg-badge-shape--${state.shape} pg-badge-shadow--${state.shadow}`;
      badgeEl.style.setProperty('--pg-badge-offset', `${state.offset}px`);
      if (state.bgMode === 'gradient') {
        badgeEl.style.backgroundImage = `linear-gradient(135deg, ${state.bg}, ${state.bg2})`;
      } else {
        badgeEl.style.backgroundColor = state.bg;
      }
      badgeEl.style.color = state.textColor;
      if (state.borderWidth > 0) badgeEl.style.border = `${state.borderWidth}px solid ${state.borderColor}`;
      badgeEl.style.fontSize = `${state.fontSize}px`;
      badgeEl.style.fontWeight = String(state.fontWeight);
      badgeEl.style.textTransform = state.transform;
      badgeEl.style.padding = `${state.padY}px ${state.padX}px`;
      if (!state.enable) badgeEl.style.opacity = '0.45';

      let iconMarkup = '';
      if (state.icon === 'custom' && state.customIcon) {
        const src = (state.customIcon.startsWith('http') || state.customIcon.startsWith('/')) ? state.customIcon : (bRoot + state.customIcon.replace(/^\/+/, ''));
        iconMarkup = `<span class="pg-article-badge__icon"><img src="${src}" alt="" width="13" height="13" /></span>`;
      } else if (BADGE_ICONS[state.icon]) {
        iconMarkup = `<span class="pg-article-badge__icon">${BADGE_ICONS[state.icon]}</span>`;
      }
      const txtMarkup = state.text ? `<span class="pg-article-badge__text">${state.text.replace(/</g, '&lt;')}</span>` : '';
      badgeEl.innerHTML = iconMarkup + txtMarkup;

      if (['top-left', 'top-right', 'bottom-left', 'bottom-right'].includes(state.position)) {
        mockMedia.appendChild(badgeEl);
      } else if (state.position === 'above-title') {
        mockBody.insertBefore(badgeEl, mockTitle);
      } else if (state.position === 'inline-title') {
        mockTitle.appendChild(document.createTextNode(' '));
        mockTitle.appendChild(badgeEl);
      } else {
        mockTitle.after(badgeEl);
      }
    };

    badgeBox.querySelectorAll('.pg-badge-icon-btn').forEach((btn) => {
      btn.addEventListener('click', () => {
        if (elIcon) elIcon.value = btn.dataset.iconVal || 'none';
        renderBadgePreview();
      });
    });

    [elEn, elTxt, elIcon, elPos, elShape, elBgMode, elBg, elBg2, elTxtCol, elBcCol, elBw, elSize, elWeight, elTrans, elShadow, elPadY, elPadX, elOffset].forEach((ctrl) => {
      if (!ctrl) return;
      ctrl.addEventListener('input', renderBadgePreview);
      ctrl.addEventListener('change', renderBadgePreview);
    });

    const formEl = badgeBox.closest('form');
    if (formEl) {
      formEl.addEventListener('submit', () => renderBadgePreview(), true);
    }

    const bIconUpBtn = document.getElementById('pg-badge-icon-upload-btn');
    const bIconFile = document.getElementById('pg-badge-icon-file');
    const bIconStat = document.getElementById('pg-badge-icon-status');
    if (bIconUpBtn && bIconFile) {
      bIconUpBtn.addEventListener('click', () => {
        const f = bIconFile.files && bIconFile.files[0];
        if (!f) return;
        const fd = new FormData();
        fd.append('pg_action', 'upload_media');
        fd.append('pg_target_folder', 'images/pg_framework/badges');
        fd.append('pg_media_file', f);
        const tok = getFreshToken();
        if (tok) fd.append(tok, '1');
        bIconUpBtn.disabled = true;
        if (bIconStat) bIconStat.textContent = 'Subiendo...';
        fetch(bAjax, { method: 'POST', body: fd, credentials: 'same-origin' })
          .then((r) => r.json())
          .then((payload) => {
            const res = Array.isArray(payload.data) ? payload.data[0] : payload.data;
            if (res && res.success && res.path) {
              state.customIcon = res.path;
              elEn.checked = true;
              renderBadgePreview();
              if (bIconStat) bIconStat.textContent = '✓ Icono subido';
            }
          })
          .finally(() => { bIconUpBtn.disabled = false; bIconFile.value = ''; });
      });
    }

    renderBadgePreview();
  }
});
