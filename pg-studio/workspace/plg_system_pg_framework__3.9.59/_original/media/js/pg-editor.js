/**
 * PG Framework - Studio Flotante Profesional (v1.4.0)
 * Autor: Paco Guio (https://pacoguio.com)
 */
(function(initPgEditor) {
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initPgEditor);
  } else {
    initPgEditor();
  }
})(() => {
  const studio = document.getElementById('pg-fw-studio');
  const topbar = document.getElementById('pg-fw-topbar');
  const dock = document.getElementById('pg-fw-dock');
  const dragHandle = document.getElementById('pg-fw-drag-handle');
  const drawer = document.getElementById('pg-fw-drawer');
  const drawerTitle = document.getElementById('pg-drawer-title');
  const saveBtn = document.getElementById('pg-editor-save');
  const statusEl = document.getElementById('pg-editor-status');
  const form = document.getElementById('pg-editor-form');
  const root = document.documentElement;

  const gv = (id, fallback = '') => {
    const el = document.getElementById(id);
    return el ? el.value : fallback;
  };
  const gc = (id) => {
    const el = document.getElementById(id);
    return Boolean(el && el.checked);
  };

  if (!studio || !dock || !drawer) return;
  if (studio.dataset.pgBound === '1') return;
  studio.dataset.pgBound = '1';

  let opts = (window.Joomla && Joomla.getOptions) ? (Joomla.getOptions('plg_system_pg_framework.editor') || {}) : {};
  if (!opts || !opts.params) {
    const optEl = document.getElementById('pg-editor-options');
    if (optEl && optEl.textContent) {
      try { opts = JSON.parse(optEl.textContent); } catch (e) {}
    }
  }
  const params = opts.params || {};
  const rootUrl = opts.rootUrl || '/';
  const positions = Array.isArray(opts.positions) ? opts.positions : ['banner', 'top-a', 'sidebar-right', 'footer'];
  const siteModules = Array.isArray(opts.siteModules) ? opts.siteModules : [];

  const resolveRootEndpoint = () => {
    const base = (rootUrl || '/').replace(/\/+$/, '');
    let relPath = window.location.pathname || '/';
    if (base && relPath.startsWith(base)) {
      relPath = relPath.slice(base.length) || '/';
    }
    const langMatch = relPath.match(/^\/(?:index\.php\/)?([a-z]{2}(?:-[A-Z]{2})?)(?:\/|$)/);
    const langPrefix = langMatch ? ('/' + langMatch[1]) : '';
    return window.location.origin + base + langPrefix + '/index.php?option=com_ajax&plugin=pg_framework&group=system&format=json';
  };

  const postAjax = (formData) => {
    if (opts.token) formData.append(opts.token, '1');
    return fetch(resolveRootEndpoint(), {
      method: 'POST', body: formData, credentials: 'same-origin'
    }).then((r) => r.json()).then((payload) => (Array.isArray(payload.data) ? payload.data[0] : payload.data));
  };

  // ==================== 1. POSICIONAMIENTO INTELIGENTE DEL DRAWER ====================
  const fitDrawerToViewport = () => {
    if (drawer.hidden) return;
    const topLimit = (topbar && !topbar.hidden) ? 54 : 12;
    const bottomMargin = 12;
    const maxAvailH = Math.max(240, window.innerHeight - topLimit - bottomMargin);
    drawer.style.maxHeight = maxAvailH + 'px';

    const dockRect = dock.getBoundingClientRect();
    const drawerW = drawer.classList.contains('is-wide') ? 690 : 420;
    const spaceRight = window.innerWidth - dockRect.right;

    if (spaceRight >= Math.min(drawerW + 20, 440)) {
      drawer.style.left = (dockRect.right + 10) + 'px';
      drawer.style.right = 'auto';
    } else {
      drawer.style.left = Math.max(12, dockRect.left - drawerW - 10) + 'px';
      drawer.style.right = 'auto';
    }

    const actualH = drawer.offsetHeight || maxAvailH;
    const maxAllowedTop = Math.max(topLimit, window.innerHeight - bottomMargin - actualH);
    drawer.style.top = Math.max(topLimit, Math.min(dockRect.top, maxAllowedTop)) + 'px';
  };

  // ==================== 2. DICCIONARIO ES / EN ====================
  const I18N = {
    'es-ES': {
      nav_basic: 'Básico', nav_presets: 'Estilos', nav_layout: 'Estructura', nav_navigation: 'Menús',
      nav_typography: 'Fuentes', nav_blog: 'Blog', nav_updates: 'Licencia', nav_code: 'Código', nav_users: 'Usuarios', nav_pages404: '404', nav_advanced: 'Avanzado',
      btn_undo: 'Deshacer', btn_redo: 'Rehacer', btn_reset: 'Restaurar', save_btn: 'Guardar',
      acc_logo: 'Logotipo', acc_header: 'Cabecera y Disposición Logo / Menú', acc_body: 'Cuerpo', acc_footer: 'Pie de Página (Footer)',
      acc_social: 'Redes Sociales (Con Icono Propio / Clubes)', acc_contact: 'Información de Contacto', acc_coming_soon: 'Próximamente (Soporta HTML)',
      acc_error_page: 'Página de Error 404 (Soporta HTML)', acc_menus: 'Gestor de Menús', acc_local_fonts: 'Gestor de Fuentes Locales',
      acc_blog_mode: 'Motor y Diseño del Blog', acc_blog_builder: 'Filas, Columnas y Módulos del Blog',
      acc_blog_cards: 'Estilo Global de Tarjetas de Artículo', acc_blog_sizes: 'Tamaños de las 4 Copias de Imagen',
      acc_comments: 'Comentarios', acc_compression: 'Compresión y Rendimiento', acc_pwa: 'PWA Automática', acc_imp_exp: 'Importar y Exportar',
      lbl_logo_type: 'Tipo de Logotipo', opt_image: 'Imagen', opt_text: 'Texto',
      lbl_logo_normal: 'Logo Normal', lbl_logo_mobile: 'Logo Móvil', lbl_favicon: 'Favicon',
      lbl_cs_logo: 'Logo Coming Soon', lbl_cs_bg: 'Imagen Fondo', lbl_err_img: 'Imagen 404', lbl_pwa_icon: 'Icono App (512x512)',
      no_image: 'Sin imagen', btn_pick_image: 'Elegir / Subir', btn_clear: 'Quitar',
      lbl_logo_text: 'Texto del Logotipo', lbl_show_slogan: 'Mostrar eslogan junto al logo', lbl_slogan: 'Eslogan',
      lbl_logo_height: 'Altura del Logo (px)', lbl_header_height: 'Altura de Cabecera (px)',
      lbl_sticky_header: 'Cabecera fija (Sticky)', lbl_preloader: 'Activar Preloader',
      lbl_boxed: 'Diseño en caja (Boxed)', lbl_container_width: 'Ancho máximo contenedor (px)',
      lbl_show_copy: 'Mostrar Copyright', lbl_mod_pos: 'Posición del Módulo',
      lbl_copy_text: 'Texto Copyright ({year})', lbl_back_to_top: 'Botón volver arriba',
      lbl_show_social: 'Mostrar redes sociales', btn_add_social: '+ Añadir red / icono personalizado',
      lbl_show_contact: 'Mostrar datos de contacto', lbl_phone: 'Teléfono', lbl_mobile: 'Móvil', lbl_hours: 'Horario',
      lbl_cs_enable: 'Activar modo Próximamente', lbl_title: 'Título',
      lbl_bg_color: 'Color de fondo', lbl_custom_style: 'Personalizar colores y Hover por áreas',
      col_primary: 'Primario', col_secondary: 'Secundario', col_bg: 'Fondo Página', col_surface: 'Superficies',
      col_text: 'Texto Base', col_heading: 'Títulos', col_hdr_bg: 'Fondo Cabecera', col_hdr_txt: 'Texto Cabecera',
      col_ftr_bg: 'Fondo Footer', col_ftr_txt: 'Texto Footer', btn_add_row: '+ Añadir Nueva Sección / Fila',
      lbl_active_menu: 'Menú activo', btn_open_joomla: 'Abrir en Joomla', ph_new_menu: 'Nuevo enlace...', btn_add: '+ Añadir',
      lbl_font_name: 'Nombre de fuente', btn_upload_font: 'Subir e Instalar Fuente', btn_sync_fonts: 'Sincronizar fuentes',
      lbl_blog_mode: '¿Quién controla el diseño del Blog?', opt_blog_tpl: 'Plantilla activa (Por defecto)',
      opt_blog_cst: 'Diseño personalizado PG Blog Builder', lbl_blog_search: 'Mostrar buscador', lbl_blog_cats: 'Selector categorías',
      btn_add_blog_row: '+ Fila Artículos', btn_add_blog_mod: '+ Fila Módulos / Banners',
      col_card_bg: 'Fondo Tarjeta', col_card_bc: 'Color Borde', lbl_border_w: 'Grosor Borde (px)',
      lbl_radius: 'Radio Bordes (px)', lbl_padding: 'Padding Interno (px)', lbl_gap: 'Separación Columnas (px)',
      lbl_crop_q: 'Calidad recorte (50-100)', lbl_comm_engine: 'Sistema de Comentarios', lbl_comm_ext: 'Extensión detectada',
      upd_title: 'Actualizaciones oficiales Paco Guio', upd_desc: 'PG Framework recibe actualizaciones directas desde pacoguio.com.',
      lbl_upd_email: 'Correo de soporte', lbl_upd_key: 'Clave de licencia', lbl_vars: 'Variables rápidas:',
      warn_compression: 'Aviso: La compresión CSS/JS viene desactivada por defecto para facilitar la depuración en desarrollo. Actívala solo en producción.',
      lbl_minify_css: 'Comprimir CSS compilado', lbl_compress_js: 'Comprimir JavaScript', lbl_adapter: 'Adaptador de Plantilla',
      lbl_pwa_enable: 'Activar PWA automática', lbl_pwa_name: 'Nombre App', lbl_pwa_short: 'Nombre corto',
      btn_export: 'Exportar configuración (.json)', btn_import: 'Importar configuración (.json)',
      modal_media_title: 'Gestor Visual de Imágenes', btn_upload_new: 'Subir imagen nueva',
      modal_icons_title: 'Seleccionar Icono Social'
    },
    'en-GB': {
      nav_basic: 'Basic', nav_presets: 'Presets', nav_layout: 'Layout', nav_navigation: 'Menus',
      nav_typography: 'Fonts', nav_blog: 'Blog', nav_updates: 'License', nav_code: 'Code', nav_users: 'Users', nav_pages404: '404', nav_advanced: 'Advanced',
      btn_undo: 'Undo', btn_redo: 'Redo', btn_reset: 'Reset', save_btn: 'Save',
      acc_logo: 'Logo', acc_header: 'Header & Logo / Menu Presets', acc_body: 'Body', acc_footer: 'Footer',
      acc_social: 'Social Networks (Custom / Club Icons)', acc_contact: 'Contact Info', acc_coming_soon: 'Coming Soon (HTML)',
      acc_error_page: 'Error Page 404 (HTML)', acc_menus: 'Menu Manager', acc_local_fonts: 'Local Fonts Manager',
      acc_blog_mode: 'Blog Engine & Layout Mode', acc_blog_builder: 'Blog Rows, Columns & Modules',
      acc_blog_cards: 'Global Article Card Styling', acc_blog_sizes: '4 Image Copy Sizes',
      acc_comments: 'Comments', acc_compression: 'Compression & Performance', acc_pwa: 'Automatic PWA', acc_imp_exp: 'Import & Export',
      lbl_logo_type: 'Logo Type', opt_image: 'Image', opt_text: 'Text',
      lbl_logo_normal: 'Desktop Logo', lbl_logo_mobile: 'Mobile Logo', lbl_favicon: 'Favicon',
      lbl_cs_logo: 'Coming Soon Logo', lbl_cs_bg: 'Background Image', lbl_err_img: '404 Image', lbl_pwa_icon: 'App Icon (512x512)',
      no_image: 'No image', btn_pick_image: 'Pick / Upload', btn_clear: 'Clear',
      lbl_logo_text: 'Logo Text', lbl_show_slogan: 'Show slogan', lbl_slogan: 'Slogan',
      lbl_logo_height: 'Logo Height (px)', lbl_header_height: 'Header Height (px)',
      lbl_sticky_header: 'Sticky Header', lbl_preloader: 'Enable Preloader',
      lbl_boxed: 'Boxed Layout', lbl_container_width: 'Max Container Width (px)',
      lbl_show_copy: 'Show Copyright', lbl_mod_pos: 'Module Position',
      lbl_copy_text: 'Copyright Text ({year})', lbl_back_to_top: 'Back to top button',
      lbl_show_social: 'Show social networks', btn_add_social: '+ Add custom network / icon',
      lbl_show_contact: 'Show contact info', lbl_phone: 'Phone', lbl_mobile: 'Mobile', lbl_hours: 'Opening hours',
      lbl_cs_enable: 'Enable Coming Soon', lbl_title: 'Title',
      lbl_bg_color: 'Background color', lbl_custom_style: 'Customize area & Hover colors',
      col_primary: 'Primary', col_secondary: 'Secondary', col_bg: 'Page Bg', col_surface: 'Surface',
      col_text: 'Body Text', col_heading: 'Headings', col_hdr_bg: 'Header Bg', col_hdr_txt: 'Header Text',
      col_ftr_bg: 'Footer Bg', col_ftr_txt: 'Footer Text', btn_add_row: '+ Add New Section / Row',
      lbl_active_menu: 'Active Menu', btn_open_joomla: 'Open in Joomla', ph_new_menu: 'New menu link...', btn_add: '+ Add',
      lbl_font_name: 'Font name', btn_upload_font: 'Upload & Install Font', btn_sync_fonts: 'Sync local fonts',
      lbl_blog_mode: 'Who controls the Blog layout?', opt_blog_tpl: 'Active Template (Default)',
      opt_blog_cst: 'Custom PG Blog Builder Layout', lbl_blog_search: 'Show search bar', lbl_blog_cats: 'Category filter',
      btn_add_blog_row: '+ Articles Row', btn_add_blog_mod: '+ Modules / Banners Row',
      col_card_bg: 'Card Bg', col_card_bc: 'Border Color', lbl_border_w: 'Border Width (px)',
      lbl_radius: 'Border Radius (px)', lbl_padding: 'Inner Padding (px)', lbl_gap: 'Column Gap (px)',
      lbl_crop_q: 'Crop quality (50-100)', lbl_comm_engine: 'Comments Engine', lbl_comm_ext: 'Detected extension',
      upd_title: 'Official Paco Guio Updates', upd_desc: 'PG Framework receives direct updates from pacoguio.com.',
      lbl_upd_email: 'Support email', lbl_upd_key: 'License key', lbl_vars: 'Quick variables:',
      warn_compression: 'Notice: CSS/JS compression is disabled by default for easier debugging. Enable it in production.',
      lbl_minify_css: 'Minify compiled CSS', lbl_compress_js: 'Compress JavaScript', lbl_adapter: 'Template Adapter',
      lbl_pwa_enable: 'Enable Automatic PWA', lbl_pwa_name: 'App Name', lbl_pwa_short: 'Short Name',
      btn_export: 'Export config (.json)', btn_import: 'Import config (.json)',
      modal_media_title: 'Visual Image Manager', btn_upload_new: 'Upload new image',
      modal_icons_title: 'Choose Social Icon'
    }
  };

  const langSel = document.getElementById('pg-lang-selector');
  let currentLang = params.editor_language || 'es-ES';
  const applyTranslations = () => {
    const dict = I18N[currentLang] || I18N['es-ES'];
    studio.querySelectorAll('[data-i18n]').forEach((el) => { if (dict[el.dataset.i18n]) el.textContent = dict[el.dataset.i18n]; 
  // ==================== BLOQUES RÁPIDOS SIN CÓDIGO EN EL ESTUDIO ====================
  const addWidgetBtn = document.getElementById('pg-add-custom-widget-btn');
  const widgetTitleInp = document.getElementById('pg-custom-widget-title');
  const widgetUrlInp = document.getElementById('pg-custom-widget-url');
  const widgetListEl = document.getElementById('pg-custom-widgets-list');
  const WIDGET_KEY = 'pg_studio_custom_widgets_v1';
  if (addWidgetBtn && widgetTitleInp && widgetListEl) {
    const loadWidgets = () => {
      try { return JSON.parse(localStorage.getItem(WIDGET_KEY) || '[]'); } catch (e) { return []; }
    };
    const saveWidgets = (list) => {
      try { localStorage.setItem(WIDGET_KEY, JSON.stringify(list)); } catch (e) {}
    };
    const modeSel = document.getElementById('pg-custom-widget-mode');
    const isSafeUrl = (u) => /^(https?:\/\/|index\.php\?|\/)/i.test((u || '').trim());
    const renderWidgets = () => {
      const list = loadWidgets();
      widgetListEl.innerHTML = '';
      list.forEach((item, idx) => {
        const row = document.createElement('div');
        row.className = 'pg-field-row';
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'pg-btn-primary-soft';
        btn.textContent = item.title;
        btn.addEventListener('click', async () => {
          if (!isSafeUrl(item.url)) return;
          const mode = item.mode || 'ajax';
          if (mode === 'tab') {
            window.open(item.url, '_blank', 'noopener,noreferrer');
            return;
          }
          if (mode === 'same') {
            window.location.href = item.url;
            return;
          }
          btn.disabled = true;
          try {
            const resp = await fetch(item.url, { credentials: 'same-origin' });
            const statusEl = document.getElementById('pg-editor-status');
            if (statusEl) statusEl.textContent = resp.ok ? `${item.title}: OK` : `${item.title}: HTTP ${resp.status}`;
          } catch (err) {
            const statusEl = document.getElementById('pg-editor-status');
            if (statusEl) statusEl.textContent = `${item.title}: error de red`;
          } finally {
            btn.disabled = false;
          }
        });
        const del = document.createElement('button');
        del.type = 'button';
        del.textContent = '✕';
        del.setAttribute('aria-label', 'Eliminar bloque');
        del.addEventListener('click', () => {
          const next = loadWidgets().filter((_, i) => i !== idx);
          saveWidgets(next);
          renderWidgets();
        });
        row.append(btn, del);
        widgetListEl.appendChild(row);
      });
    };
    addWidgetBtn.addEventListener('click', () => {
      const title = widgetTitleInp.value.trim();
      if (!title) return;
      const url = widgetUrlInp ? widgetUrlInp.value.trim() : '';
      const mode = modeSel ? modeSel.value : 'ajax';
      if (!isSafeUrl(url)) return;
      const next = loadWidgets();
      next.push({ title, url, mode });
      saveWidgets(next);
      widgetTitleInp.value = '';
      if (widgetUrlInp) widgetUrlInp.value = '';
      renderWidgets();
    });
    renderWidgets();
  }
});
    studio.querySelectorAll('[data-i18n-ph]').forEach((el) => { if (dict[el.dataset.i18nPh]) el.placeholder = dict[el.dataset.i18nPh]; });
    const acD = dock.querySelector('.pg-dock__item.is-active span');
    if (acD) drawerTitle.textContent = acD.textContent;
  };
  if (langSel) {
    langSel.value = currentLang;
    langSel.addEventListener('change', () => { currentLang = langSel.value; document.getElementById('pg-editor-lang-val').value = currentLang; applyTranslations(); });
  }
  applyTranslations();

  const reopenPill = document.getElementById('pg-topbar-reopen');
  document.getElementById('pg-topbar-hide').addEventListener('click', () => {
    document.cookie = 'pg_fw_editor_session=; Max-Age=0; path=/';
    const fd = new FormData();
    fd.append('pg_action', 'logout_editor');
    postAjax(fd).finally(() => {
      const cleanUrl = new URL(window.location.href);
      cleanUrl.searchParams.delete('pg_editor');
      cleanUrl.searchParams.delete('pg_exp');
      cleanUrl.searchParams.delete('pg_sig');
      cleanUrl.searchParams.delete('pg_studio_open');
      window.location.href = cleanUrl.toString();
    });
  });
  reopenPill.addEventListener('click', () => {
    topbar.hidden = false;
    document.body.classList.remove('pg-topbar-hidden');
    reopenPill.hidden = true;
    fitDrawerToViewport();
  });

  // ==================== 3. VISTA RESPONSIVA REAL ====================
  const deviceStage = document.getElementById('pg-device-stage');
  const deviceShell = document.getElementById('pg-device-shell');
  const deviceIframeHost = document.getElementById('pg-device-iframe-host');
  let deviceIframe = document.getElementById('pg-device-iframe');
  if (!deviceIframe && deviceIframeHost) {
    deviceIframe = document.createElement('iframe');
    deviceIframe.id = 'pg-device-iframe';
    deviceIframe.title = 'Vista previa responsiva real';
    deviceIframeHost.appendChild(deviceIframe);
  }
  const deviceLabel = document.getElementById('pg-device-label');
  const rotateBtn = document.getElementById('pg-vp-rotate');
  let currentViewport = 'desktop';
  let isLandscape = false;

  const updateDeviceFrame = () => {
    if (currentViewport === 'desktop') {
      deviceStage.hidden = true;
      rotateBtn.hidden = true;
      document.body.style.overflow = '';
      return;
    }
    rotateBtn.hidden = false;
    deviceStage.hidden = false;
    document.body.style.overflow = 'hidden';
    let w = currentViewport === 'tablet' ? 768 : 390;
    let h = currentViewport === 'tablet' ? 920 : 780;
    if (isLandscape) [w, h] = [h, w];
    deviceShell.style.width = (w + 24) + 'px';
    deviceShell.style.height = (h + 44) + 'px';
    deviceLabel.textContent = (currentViewport === 'tablet' ? 'Tablet' : 'Móvil') + ` · ${w} × ${h} px`;
    const url = new URL(window.location.href);
    url.searchParams.set('pg_device_frame', '1');
    if (deviceIframe.src !== url.toString()) {
      deviceIframe.src = url.toString();
    }
  };

  topbar.querySelectorAll('.pg-vp-btn').forEach((btn) => {
    btn.addEventListener('click', () => {
      topbar.querySelectorAll('.pg-vp-btn').forEach((b) => b.classList.remove('is-active'));
      btn.classList.add('is-active');
      currentViewport = btn.dataset.vp || 'desktop';
      isLandscape = false;
      updateDeviceFrame();
    });
  });

  if (rotateBtn) {
    rotateBtn.addEventListener('click', () => { isLandscape = !isLandscape; updateDeviceFrame(); });
  }

  // ==================== 4. DOCK DRAG & DROP + DRAWER ====================
  const POS_KEY = 'pg_fw_dock_position_v140';
  try {
    const savedPos = JSON.parse(localStorage.getItem(POS_KEY) || 'null');
    if (savedPos && typeof savedPos.left === 'number' && typeof savedPos.top === 'number') {
      dock.style.left = Math.max(8, Math.min(savedPos.left, window.innerWidth - 96)) + 'px';
      dock.style.top = Math.max(52, Math.min(savedPos.top, window.innerHeight - 220)) + 'px';
    }
  } catch (e) {}

  let isDragging = false, offsetX = 0, offsetY = 0;
  dragHandle.addEventListener('pointerdown', (e) => {
    isDragging = true;
    const rect = dock.getBoundingClientRect();
    offsetX = e.clientX - rect.left;
    offsetY = e.clientY - rect.top;
    dragHandle.setPointerCapture(e.pointerId);
  });
  dragHandle.addEventListener('pointermove', (e) => {
    if (!isDragging) return;
    dock.style.left = Math.max(8, Math.min(e.clientX - offsetX, window.innerWidth - 96)) + 'px';
    dock.style.top = Math.max(52, Math.min(e.clientY - offsetY, window.innerHeight - 180)) + 'px';
    fitDrawerToViewport();
  });
  dragHandle.addEventListener('pointerup', (e) => {
    if (!isDragging) return;
    isDragging = false;
    dragHandle.releasePointerCapture(e.pointerId);
    localStorage.setItem(POS_KEY, JSON.stringify({ left: dock.getBoundingClientRect().left, top: dock.getBoundingClientRect().top }));
  });

  const dockButtons = dock.querySelectorAll('.pg-dock__item');
  const panes = drawer.querySelectorAll('.pg-pane');

  const closeStudioDrawer = () => {
    drawer.hidden = true;
    drawer.style.setProperty('display', 'none', 'important');
    drawer.classList.remove('is-wide');
    studio.dataset.openSection = '';
    dockButtons.forEach((b) => {
      b.classList.remove('is-active');
      b.setAttribute('aria-expanded', 'false');
    });
  };

  const toggleStudioSection = (btn) => {
    if (!btn) return;
    const sectionKey = btn.dataset.section;
    if (!sectionKey) return;
    const isSameOpen = studio.dataset.openSection === sectionKey && !drawer.hidden && drawer.style.display !== 'none';
    if (isSameOpen) {
      closeStudioDrawer();
      return;
    }
    studio.dataset.openSection = sectionKey;
    const labelSpan = btn.querySelector('span');
    if (labelSpan && drawerTitle) {
      drawerTitle.textContent = labelSpan.textContent;
    }
    dockButtons.forEach((b) => { const on = b === btn; b.classList.toggle('is-active', on); b.setAttribute('aria-expanded', on ? 'true' : 'false'); });
    panes.forEach((p) => {
      const match = p.dataset.pane === sectionKey;
      p.hidden = !match;
      p.style.display = match ? 'block' : 'none';
    });
    drawer.querySelectorAll('details.pg-acc').forEach((d) => { d.open = false; });
    const activePane = drawer.querySelector(`.pg-pane[data-pane="${sectionKey}"]`);
    if (activePane) {
      const accs = activePane.querySelectorAll('details.pg-acc');
      if (accs.length === 1 || sectionKey === 'pages404' || sectionKey === 'users' || sectionKey === 'navigation') accs.forEach((a) => { a.open = true; });
    }
    drawer.classList.toggle('is-wide', sectionKey === 'customcode' || sectionKey === 'layout' || sectionKey === 'blog');
    drawer.hidden = false;
    drawer.style.setProperty('display', 'flex', 'important');
    requestAnimationFrame(fitDrawerToViewport);
  };

  dock.addEventListener('click', (e) => {
    const btn = e.target.closest('.pg-dock__item');
    if (!btn) return;
    e.preventDefault();
    e.stopPropagation();
    const sec = btn.dataset.section || '';
    const isVisible = !drawer.hidden && window.getComputedStyle(drawer).display !== 'none';
    if (studio.dataset.openSection === sec && isVisible) {
      closeStudioDrawer();
      return;
    }
    toggleStudioSection(btn);
  });

  drawer.addEventListener('toggle', () => requestAnimationFrame(fitDrawerToViewport), true);
  window.addEventListener('resize', fitDrawerToViewport);
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && !drawer.hidden && drawer.style.display !== 'none') {
      closeStudioDrawer();
    }
  });

  document.addEventListener('click', (e) => {
    const closeBtn = e.target.closest('#pg-drawer-close, .pg-drawer__close');
    if (closeBtn && drawer.contains(closeBtn)) {
      e.preventDefault();
      e.stopPropagation();
      closeStudioDrawer();
    }
  });

  // ==================== 5. EXPLORADOR VISUAL DE IMÁGENES + SELECCIÓN DIRECTA DE RUTA ====================
  const syncMediaPreview = (inputId) => {
    const inp = document.getElementById(inputId);
    const prev = document.getElementById(inputId + '-preview');
    if (!inp || !prev) return;
    const val = (inp.value || '').trim();
    if (val !== '') {
      prev.src = (val.startsWith('http') || val.startsWith('/')) ? val : (rootUrl + val.replace(/^\/+/, ''));
      prev.classList.add('is-visible');
    } else {
      prev.removeAttribute('src');
      prev.classList.remove('is-visible');
    }
  };

  const mediaModal = document.getElementById('pg-media-modal');
  const mediaGallery = document.getElementById('pg-media-gallery');
  const folderFilter = document.getElementById('pg-media-folder-filter');
  const manualPathInp = document.getElementById('pg-media-manual-path');
  const manualApplyBtn = document.getElementById('pg-media-manual-apply');
  let activeMediaInputId = '';
  let cachedMediaImages = [];

  const applySelectedMediaPath = (relPath) => {
    const cleanPath = (relPath || '').trim().replace(/^\/+/, '');
    if (!cleanPath || !activeMediaInputId) return;
    const targetInp = document.getElementById(activeMediaInputId);
    if (targetInp) {
      targetInp.value = cleanPath;
      syncMediaPreview(activeMediaInputId);
      applyLivePreview();
      pushHistory();
    }
    mediaModal.hidden = true;
  };

  if (manualApplyBtn && manualPathInp) {
    manualApplyBtn.addEventListener('click', () => applySelectedMediaPath(manualPathInp.value));
  }

  const renderMediaGallery = (images) => {
    if (!mediaGallery) return;
    cachedMediaImages = images;
    if (folderFilter) {
      const prevFolder = folderFilter.value || 'all';
      const folders = Array.from(new Set(images.map((img) => img.folder || 'images'))).sort();
      folderFilter.innerHTML = '<option value="all">Todas las carpetas (' + images.length + ')</option>'
        + folders.map((f) => `<option value="${f}" ${f === prevFolder ? 'selected' : ''}>${f}</option>`).join('');
    }
    const selectedFolder = folderFilter ? folderFilter.value : 'all';
    const filtered = selectedFolder === 'all' ? images : images.filter((img) => img.folder === selectedFolder);

    mediaGallery.innerHTML = '';
    filtered.forEach((img) => {
      const card = document.createElement('button');
      card.type = 'button';
      card.className = 'pg-media-card';
      card.innerHTML = `<img src="${img.url}" alt="${img.name}" loading="lazy" /><span>${img.name}</span>`;
      card.addEventListener('click', () => applySelectedMediaPath(img.path));
      mediaGallery.appendChild(card);
    });
  };

  if (folderFilter) folderFilter.addEventListener('change', () => renderMediaGallery(cachedMediaImages));

  studio.querySelectorAll('[data-open-media]').forEach((btn) => {
    btn.addEventListener('click', () => {
      activeMediaInputId = btn.dataset.openMedia;
      const curInp = document.getElementById(activeMediaInputId);
      if (manualPathInp) manualPathInp.value = curInp ? curInp.value : '';
      mediaModal.hidden = false;
      const fd = new FormData();
      fd.append('pg_action', 'list_media');
      postAjax(fd).then((res) => { if (res && res.images) renderMediaGallery(res.images); });
    });
  });

  studio.querySelectorAll('[data-clear-media]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const targetId = btn.dataset.clearMedia;
      const inp = document.getElementById(targetId);
      if (inp) { inp.value = ''; syncMediaPreview(targetId); applyLivePreview(); pushHistory(); }
    });
  });

  const mediaUploadBtn = document.getElementById('pg-media-upload-btn');
  const mediaUploadStatus = document.getElementById('pg-media-upload-status');
  if (mediaUploadBtn) {
    mediaUploadBtn.addEventListener('click', () => {
      const fInp = document.getElementById('pg-media-upload-input');
      const file = fInp && fInp.files && fInp.files[0];
      if (!file) {
        if (mediaUploadStatus) { mediaUploadStatus.style.color = '#dc2626'; mediaUploadStatus.textContent = 'Selecciona un archivo de imagen primero.'; }
        return;
      }
      const targetFolder = (folderFilter && folderFilter.value && folderFilter.value !== 'all')
        ? folderFilter.value : 'images/pg_framework';
      const fd = new FormData();
      fd.append('pg_action', 'upload_media');
      fd.append('pg_target_folder', targetFolder);
      fd.append('pg_media_file', file);
      mediaUploadBtn.disabled = true;
      if (mediaUploadStatus) { mediaUploadStatus.style.color = '#43658B'; mediaUploadStatus.textContent = 'Subiendo imagen...'; }
      postAjax(fd).then((res) => {
        if (res && res.success) {
          if (mediaUploadStatus) { mediaUploadStatus.style.color = '#15803d'; mediaUploadStatus.textContent = 'Imagen subida y seleccionada.'; }
          if (res.images) renderMediaGallery(res.images);
          if (res.path) applySelectedMediaPath(res.path);
        } else {
          if (mediaUploadStatus) { mediaUploadStatus.style.color = '#dc2626'; mediaUploadStatus.textContent = (res && res.message) || 'No se pudo subir la imagen.'; }
        }
      }).catch(() => {
        if (mediaUploadStatus) { mediaUploadStatus.style.color = '#dc2626'; mediaUploadStatus.textContent = 'Error de conexión al subir la imagen.'; }
      }).finally(() => { mediaUploadBtn.disabled = false; fInp.value = ''; });
    });
  }
  document.getElementById('pg-media-modal-close').addEventListener('click', () => { mediaModal.hidden = true; });

  // ==================== 6. REDES SOCIALES CON ICONO PROPIO SUBIBLE ====================
  const SOCIAL_ICONS_CATALOG = {
    whatsapp: { label: 'WhatsApp', svg: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>' },
    telegram: { label: 'Telegram', svg: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>' },
    tiktok: { label: 'TikTok', svg: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 12a4 4 0 1 0 4 4V4a5 5 0 0 0 5 5"/></svg>' },
    twitch: { label: 'Twitch', svg: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 2H3v16h5v4l4-4h5l4-4V2zm-10 9V7m5 4V7"/></svg>' },
    discord: { label: 'Discord', svg: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="5" width="18" height="14" rx="4"/><circle cx="9" cy="12" r="1"/><circle cx="15" cy="12" r="1"/></svg>' },
    github: { label: 'GitHub', svg: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 19c-5 1.5-5-2.5-7-3m14 6v-3.87a3.37 3.37 0 0 0-.94-2.61c3.14-.35 6.44-1.54 6.44-7A5.44 5.44 0 0 0 20 4.77 5.07 5.07 0 0 0 19.91 1S18.73.65 16 2.48a13.38 13.38 0 0 0-7 0C6.27.65 5.09 1 5.09 1A5.07 5.07 0 0 0 5 4.77a5.44 5.44 0 0 0-1.5 3.78c0 5.42 3.3 6.61 6.44 7A3.37 3.37 0 0 0 9 18.13V22"/></svg>' },
    globe: { label: 'Web / Club', svg: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>' },
    mail: { label: 'Email', svg: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="4" width="20" height="16" rx="2"/><polyline points="22,6 12,13 2,6"/></svg>' },
    phone: { label: 'Teléfono', svg: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>' }
  };

  const iconModal = document.getElementById('pg-social-icon-modal');
  const iconGrid = document.getElementById('pg-social-icon-grid');
  let activeSocialIdx = -1;
  let customSocials = [];
  try { customSocials = JSON.parse(params.social_custom_json || '[]'); } catch (e) {}
  if (!Array.isArray(customSocials)) customSocials = [];

  if (iconGrid) {
    Object.entries(SOCIAL_ICONS_CATALOG).forEach(([key, item]) => {
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'pg-icon-choice';
      btn.innerHTML = `${item.svg}<span>${item.label}</span>`;
      btn.addEventListener('click', () => {
        if (activeSocialIdx >= 0 && customSocials[activeSocialIdx]) {
          customSocials[activeSocialIdx].icon = key;
          customSocials[activeSocialIdx].customImage = '';
          if (!customSocials[activeSocialIdx].name) customSocials[activeSocialIdx].name = item.label;
          renderCustomSocials();
          pushHistory();
        }
        iconModal.hidden = true;
      });
      iconGrid.appendChild(btn);
    });
  }
  document.getElementById('pg-social-modal-close').addEventListener('click', () => { iconModal.hidden = true; });

  const customSocialList = document.getElementById('pg-social-custom-list');
  const customSocialJson = document.getElementById('pg-social-custom-json');

  const renderCustomSocials = () => {
    if (!customSocialList) return;
    customSocialList.innerHTML = '';
    customSocials.forEach((item, i) => {
      const iconInfo = SOCIAL_ICONS_CATALOG[item.icon] || SOCIAL_ICONS_CATALOG.globe;
      const imgPreview = item.customImage
        ? `<img src="${item.customImage.startsWith('http') || item.customImage.startsWith('/') ? item.customImage : (rootUrl + item.customImage.replace(/^\/+/, ''))}" alt="" width="18" height="18" style="object-fit:contain" />`
        : iconInfo.svg;
      const box = document.createElement('div');
      box.className = 'pg-row-card';
      box.innerHTML = `
        <div class="pg-row-card__top">
          <div style="display:flex;gap:4px;flex-wrap:wrap">
            <button type="button" class="pg-btn-secondary" data-pick-icon="${i}">${imgPreview} <span>Icono</span></button>
            <label class="pg-btn-secondary" style="cursor:pointer">Subir Icono <input type="file" accept="image/*" data-upload-soc-icon="${i}" hidden /></label>
          </div>
          <button type="button" class="pg-icon-mini" data-del-social="${i}">✕</button>
        </div>
        <div class="pg-field-row">
          <div class="pg-field"><label>Nombre (ej: Club / Peña)</label><input type="text" data-cs-name="${i}" value="${item.name || ''}" /></div>
          <div class="pg-field"><label>URL</label><input type="text" data-cs-url="${i}" value="${item.url || ''}" /></div>
        </div>`;
      customSocialList.appendChild(box);
    });
    if (customSocialJson) customSocialJson.value = JSON.stringify(customSocials);

    customSocialList.querySelectorAll('[data-pick-icon]').forEach((b) => {
      b.addEventListener('click', () => { activeSocialIdx = Number(b.dataset.pickIcon); iconModal.hidden = false; });
    });
    customSocialList.querySelectorAll('[data-upload-soc-icon]').forEach((fi) => {
      fi.addEventListener('change', (e) => {
        const file = e.target.files && e.target.files[0];
        const idx = Number(fi.dataset.uploadSocIcon);
        if (!file) return;
        const fd = new FormData();
        fd.append('pg_action', 'upload_media');
        fd.append('pg_target_folder', 'images/pg_framework/social');
        fd.append('pg_media_file', file);
        postAjax(fd).then((res) => {
          if (res && res.success && res.path) {
            customSocials[idx].customImage = res.path;
            renderCustomSocials();
            pushHistory();
          }
        });
      });
    });
    customSocialList.querySelectorAll('[data-del-social]').forEach((b) => {
      b.addEventListener('click', () => { customSocials.splice(Number(b.dataset.delSocial), 1); renderCustomSocials(); pushHistory(); fitDrawerToViewport(); });
    });
    customSocialList.querySelectorAll('[data-cs-name]').forEach((el) => {
      el.addEventListener('input', () => { customSocials[Number(el.dataset.csName)].name = el.value; customSocialJson.value = JSON.stringify(customSocials); });
    });
    customSocialList.querySelectorAll('[data-cs-url]').forEach((el) => {
      el.addEventListener('input', () => { customSocials[Number(el.dataset.csUrl)].url = el.value; customSocialJson.value = JSON.stringify(customSocials); });
    });
  };
  renderCustomSocials();

  document.getElementById('pg-add-custom-social').addEventListener('click', () => {
    customSocials.push({ name: '', icon: 'globe', customImage: '', url: '' });
    renderCustomSocials();
    pushHistory();
    fitDrawerToViewport();
  });

  // ==================== 7. CARGAR VALORES INICIALES ====================
  const setF = (id, val, fallback) => {
    const el = document.getElementById(id);
    if (!el) return;
    if (el.type === 'checkbox') el.checked = String(val !== undefined && val !== null ? val : fallback) === '1';
    else el.value = (val !== undefined && val !== null && val !== '') ? val : fallback;
  };

  const loadAllFromParams = (pObj) => {
    setF('pg-logo-type', pObj.logo_type, 'image');
    setF('pg-logo-image', pObj.logo_image, '');
    setF('pg-logo-mobile', pObj.logo_mobile, '');
    setF('pg-logo-text', pObj.logo_text, '');
    setF('pg-logo-underline', pObj.logo_text_underline, '0');
    setF('pg-logo-show-slogan', pObj.logo_show_slogan, '0');
    setF('pg-logo-slogan', pObj.logo_slogan, '');
    setF('pg-logo-text-font-on', pObj.logo_text_font_enable, '0');
    setF('pg-font-logo-text', pObj.font_stack_logo_text, 'inherit-body');
    setF('pg-logo-text-size', pObj.logo_text_size, '22');
    setF('pg-logo-text-weight', pObj.logo_text_weight, '700');
    setF('pg-logo-text-color', pObj.logo_text_color, '#ffffff');
    setF('pg-header-search-style', pObj.header_search_style, 'popover');
    setF('pg-header-search-theme', pObj.header_search_theme, 'light');
    setF('pg-header-search-stroke', pObj.header_search_stroke, '2.4');
    setF('pg-header-search-color', pObj.header_search_color, '#ffffff');
    setF('pg-topbar-enable', pObj.topbar_enable, '0');
    setF('pg-topbar-left-text', pObj.topbar_left_text, '');
    setF('pg-topbar-left-pos', pObj.topbar_left_pos, '');
    setF('pg-topbar-right-pos', pObj.topbar_right_pos, '');
    document.querySelectorAll('[name="params[topbar_bg_color]"]').forEach((el) => { el.value = pObj.topbar_bg_color || '#1e293b'; });
    setF('pg-topbar-txt', pObj.topbar_text_color, '#f8fafc');
    setF('pg-topbar-link', pObj.topbar_link_color, '#93c5fd');
    setF('pg-topbar-link-hover', pObj.topbar_link_hover, '#ffffff');
    try {
      const sMap = typeof pObj.social_links_json === 'string' ? JSON.parse(pObj.social_links_json || '{}') : (pObj.social_links_json || {});
      if (sMap && typeof sMap === 'object') {
        Object.entries(sMap).forEach(([k, v]) => {
          const inp = document.querySelector(`[data-social="${k}"]`);
          if (inp) inp.value = v || '';
        });
      }
    } catch (eSoc) {}
    setF('pg-footer-enable', pObj.footer_enable, '0');
    setF('pg-footer-slot-1', pObj.footer_slot_1_pos, 'footer-1');
    setF('pg-footer-slot-2', pObj.footer_slot_2_pos, 'footer-2');
    setF('pg-google-fonts-custom', pObj.google_fonts_custom, '');

    setF('pg-slogan-font-on', pObj.slogan_font_enable, '0');
    setF('pg-font-slogan', pObj.font_stack_slogan, 'inherit-body');
    setF('pg-slogan-size', pObj.slogan_font_size, '13');
    setF('pg-slogan-weight', pObj.slogan_font_weight, '400');
    setF('pg-slogan-style', pObj.slogan_style, 'normal');
    setF('pg-slogan-transform', pObj.slogan_transform, 'none');
    setF('pg-slogan-color', pObj.slogan_color, '#e2e8f0');

    setF('pg-logo-height', pObj.logo_height, '44');
    setF('pg-header-preset', pObj.header_preset, 'standard');
    setF('pg-header-edge', pObj.header_edge_to_edge, '0');
    setF('pg-header-height', pObj.header_height, '80');
    setF('pg-sticky-header', pObj.sticky_header, '0');
    setF('pg-header-search', pObj.header_search_enable, '0');
    setF('pg-header-search-color', pObj.header_search_color, '#ffffff');
    setF('pg-header-search-stroke', pObj.header_search_stroke, '2.4');
    setF('pg-footer-enable', pObj.footer_enable, '0');
    setF('pg-footer-height', pObj.footer_height, '120');
    setF('pg-footer-menu-layout', pObj.footer_menu_layout, 'horizontal');
    setF('pg-footer-pad-y', pObj.footer_pad_y, '24');
    setF('pg-footer-pad-x', pObj.footer_pad_x, '16');
    setF('pg-ftr-slot-1', pObj.footer_slot_1_pos, '');
    setF('pg-ftr-slot-2', pObj.footer_slot_2_pos, '');
    setF('pg-hdr-guest-login-on', pObj.header_guest_login_enable, '1');
    setF('pg-hdr-login-display', pObj.header_login_display, 'icon');
    setF('pg-hdr-login-icon', pObj.header_login_icon, 'user');
    setF('pg-hdr-login-txt', pObj.header_btn_login_text, 'Acceso');
    setF('pg-hdr-login-url', pObj.header_btn_login_url, '');
    setF('pg-hdr-login-drop', pObj.header_login_show_dropdown, '1');
    setF('pg-hdr-login-btnstyle', pObj.header_login_btn_style, 'solid');
    setF('pg-hdr-login-bg', pObj.header_login_bg, '#ffffff');
    setF('pg-hdr-login-txtcol', pObj.header_login_text_color, '#1e293b');
    setF('pg-hdr-login-bc', pObj.header_login_border_color, '#cbd5e1');
    setF('pg-hdr-login-bghov', pObj.header_login_bg_hover, '#eef3f8');
    setF('pg-hdr-login-txthov', pObj.header_login_text_hover, '#0f172a');
    setF('pg-hdr-login-rad', pObj.header_login_radius, '8');
    setF('pg-hdr-login-px', pObj.header_login_pad_x, '14');
    setF('pg-hdr-login-sz', pObj.header_login_font_size, '14');
    setF('pg-hdr-login-w', pObj.header_login_font_weight, '600');
    setF('pg-hdr-slot-1', pObj.header_slot_1_pos, '');
    setF('pg-hdr-slot-2', pObj.header_slot_2_pos, '');
    setF('pg-sb-tb-left', pObj.sidebar_topbar_left_pos, 'breadcrumbs');
    setF('pg-sb-tb-right', pObj.sidebar_topbar_right_pos, '');

    setF('pg-user-menu-on', pObj.header_user_menu_enable, '1');
    setF('pg-user-show-name', pObj.header_user_show_name, '1');
    setF('pg-user-show-prof', pObj.header_user_show_profile, '1');
    setF('pg-user-prof-txt', pObj.header_user_profile_text, 'Mi Perfil');
    setF('pg-user-prof-url', pObj.header_user_profile_url, '');
    setF('pg-user-show-edit', pObj.header_user_show_edit_profile, '1');
    setF('pg-user-edit-txt', pObj.header_user_edit_profile_text, 'Editar perfil');
    setF('pg-user-show-logout', pObj.header_user_show_logout, '1');
    setF('pg-user-logout-txt', pObj.header_user_logout_text, 'Cerrar sesión');
    setF('pg-user-show-avup', pObj.header_user_show_avatar_upload, '1');
    setF('pg-avatar-random', pObj.header_user_avatar_random, '1');
    setF('pg-user-menu-type', pObj.header_user_menu_type, '');
    setF('pg-user-mod-id', pObj.header_user_module_id, '0');
    setF('pg-user-name-mode', pObj.header_user_name_mode, 'auto');
    setF('pg-user-name-col', pObj.header_user_name_color, '#1e293b');
    setF('pg-avatar-bg', pObj.header_user_avatar_bg, '#fde68a');
    setF('pg-avatar-txt', pObj.header_user_avatar_text, '#1e293b');
    setF('pg-udrop-bg', pObj.header_user_dropdown_bg, '#ffffff');
    setF('pg-udrop-txt', pObj.header_user_dropdown_text, '#1e293b');

    setF('pg-header-opacity', pObj.header_bg_opacity, '100');
    setF('pg-header-shadow', pObj.header_shadow, 'none');
    setF('pg-header-bb-w', pObj.header_border_bottom_width, '0');
    setF('pg-header-bb-c', pObj.header_border_bottom_color, '#cbd5e1');
    setF('pg-header-shrink-on', pObj.header_shrink_enable, '0');
    setF('pg-header-shrink-h', pObj.header_shrink_height, '56');
    setF('pg-header-shrink-lh', pObj.header_shrink_logo_height, '32');
    setF('pg-header-shrink-hidelogo', pObj.header_shrink_hide_logo, '0');
    setF('pg-offcanvas-enable', pObj.offcanvas_enable, '1');
    setF('pg-mobile-hide-header', pObj.mobile_hide_header, '0');
    setF('pg-offcanvas-pos', pObj.offcanvas_position, 'left');
    setF('pg-offcanvas-width', pObj.offcanvas_width, '310');
    setF('pg-offcanvas-mod-pos', pObj.offcanvas_module_pos, '');
    setF('pg-offcanvas-search', pObj.offcanvas_show_search, '1');
    setF('pg-offcanvas-user', pObj.offcanvas_show_user, '1');
    setF('pg-offcanvas-bg', pObj.offcanvas_bg_color, '#0f172a');
    setF('pg-offcanvas-txt', pObj.offcanvas_text_color, '#f8fafc');
    setF('pg-offcanvas-burger', pObj.offcanvas_burger_color, '#ffffff');
    setF('pg-art-full-layout', pObj.article_full_layout, 'default');
    setF('pg-art-reader-tools', pObj.article_reader_tools, '1');
    setF('pg-blog-social-share', pObj.blog_social_share, '0');
    setF('pg-blog-share-label', pObj.blog_social_share_label, 'Compartir este artículo:');
    setF('pg-blog-share-pos', pObj.blog_social_share_pos, 'bottom');
    setF('pg-art-toc-pos', pObj.article_toc_position, 'off');
    setF('pg-art-toc-title', pObj.article_toc_title, 'Índice de contenidos');
    setF('pg-art-toc-open', pObj.article_toc_open, '0');
    setF('pg-slide-enable', pObj.sliding_panel_enable, '1');
    setF('pg-slide-show-studio', pObj.sliding_panel_show_studio, '1');
    setF('pg-slide-side', pObj.sliding_panel_side, 'right');
    setF('pg-slide-top', pObj.sliding_panel_top, '46');
    setF('pg-slide-title', pObj.sliding_panel_title, 'Panel Deslizante');
    setF('pg-slide-mod-pos', pObj.sliding_panel_module_pos, '');
    setF('pg-slide-handle-col', pObj.sliding_panel_handle_color, '#43658B');
    setF('pg-slide-bg-col', pObj.sliding_panel_bg_color, '#0f172a');
    setF('pg-slide-txt-col', pObj.sliding_panel_text_color, '#f8fafc');
    setF('pg-slide-acc-col', pObj.sliding_panel_accent_color, '#43658B');
    setF('pg-art-img-pos', pObj.article_image_position, 'above');
    setF('pg-art-img-align', pObj.article_image_align, 'center');
    setF('pg-art-img-mt', pObj.article_image_mt, '0');
    setF('pg-art-img-mb', pObj.article_image_mb, '24');
    setF('pg-art-img-pad', pObj.article_image_padding, '0');
    setF('pg-art-img-rad', pObj.article_image_radius, '12');
    setF('pg-art-img-bw', pObj.article_image_border_width, '0');
    setF('pg-art-img-bc', pObj.article_image_border_color, '#cbd5e1');
    setF('pg-art-img-sh', pObj.article_image_shadow, 'none');
    setF('pg-art-tit-align', pObj.article_title_align, 'left');
    setF('pg-art-tit-mt', pObj.article_title_mt, '0');
    setF('pg-art-tit-mb', pObj.article_title_mb, '18');
    setF('pg-art-tit-pad', pObj.article_title_padding, '0');
    setF('pg-art-tit-rad', pObj.article_title_radius, '0');
    setF('pg-art-tit-bw', pObj.article_title_border_width, '0');
    setF('pg-art-tit-bc', pObj.article_title_border_color, '#cbd5e1');
    setF('pg-art-tit-bg', pObj.article_title_bg, '');
    setF('pg-art-tit-sh', pObj.article_title_shadow, 'none');
    setF('pg-favicon-url', pObj.favicon_url, '');
    setF('pg-body-preloader', pObj.body_preloader, '0');
    setF('pg-body-boxed', pObj.body_boxed, '0');
    setF('pg-container-width', pObj.container_max_width, '1320');
    setF('pg-footer-copy-enable', pObj.footer_copyright_enable, '1');
    setF('pg-footer-copy-pos', (pObj.footer_copyright_position === 'footer' || !pObj.footer_copyright_position) ? 'footer-1' : pObj.footer_copyright_position, 'footer-1');
    setF('pg-footer-copy-text', pObj.footer_copyright_text, '© {year} Todos los derechos reservados.');
    setF('pg-back-to-top-opt', pObj.back_to_top, '1');

    setF('pg-social-enable', pObj.social_enable, '0');
    setF('pg-social-pos', pObj.social_position, 'topbar-right');
    setF('pg-contact-enable', pObj.contact_enable, '0');
    setF('pg-contact-pos', pObj.contact_position, 'topbar-left');
    setF('pg-contact-phone', pObj.contact_phone, '');
    setF('pg-contact-mobile', pObj.contact_mobile, '');
    setF('pg-contact-email', pObj.contact_email, '');
    setF('pg-contact-hours', pObj.contact_hours, '');

    setF('pg-cs-enable', pObj.coming_soon_enable, '0');
    setF('pg-cs-preset', pObj.coming_soon_preset, 'card');
    setF('pg-cs-badge', pObj.coming_soon_badge, 'MUY PRONTO');
    setF('pg-cs-title', pObj.coming_soon_title, 'Próximamente');
    setF('pg-cs-content', pObj.coming_soon_content, '<p>Estamos preparando una nueva experiencia web.</p>');
    setF('pg-cs-date', pObj.coming_soon_date, '');
    setF('pg-cs-show-logo', pObj.coming_soon_show_logo, '1');
    setF('pg-cs-show-title', pObj.coming_soon_show_title, '1');
    setF('pg-cs-show-content', pObj.coming_soon_show_content, '1');
    setF('pg-cs-show-cd', pObj.coming_soon_show_countdown, '1');
    setF('pg-cs-show-soc', pObj.coming_soon_show_social, '0');
    setF('pg-cs-logo', pObj.coming_soon_logo, '');
    setF('pg-cs-bg', pObj.coming_soon_bg, '');
    setF('pg-cs-radius', pObj.coming_soon_radius, '18');
    setF('pg-cs-overlay', pObj.coming_soon_overlay_opacity, '55');
    setF('pg-cs-page-bg', pObj.coming_soon_page_bg, '#0f172a');
    setF('pg-cs-card-bg', pObj.coming_soon_card_bg, '#ffffff');
    setF('pg-cs-txt-col', pObj.coming_soon_text_color, '#1e293b');
    setF('pg-cs-acc-col', pObj.coming_soon_accent_color, '#43658B');

    setF('pg-err-enable', pObj.error_page_enable, '1');
    setF('pg-err-layout', pObj.error_page_layout, 'card');
    setF('pg-err-badge', pObj.error_page_badge, 'ERROR 404');
    setF('pg-err-show-badge', pObj.error_page_show_badge, '1');
    setF('pg-err-title', pObj.error_page_title, 'Página no encontrada (404)');
    setF('pg-err-content', pObj.error_page_content, '<p>Lo sentimos, la página que buscas no existe o se ha movido.</p>');
    setF('pg-err-show-img', pObj.error_page_show_image, '1');
    setF('pg-err-img', pObj.error_page_image, '');
    setF('pg-err-maxw', pObj.error_page_max_width, '760');
    setF('pg-err-imgw', pObj.error_page_img_width, '320');
    setF('pg-err-align', pObj.error_page_align, 'center');
    setF('pg-err-shadow', pObj.error_page_shadow, 'md');
    setF('pg-err-radius', pObj.error_page_radius, '16');
    setF('pg-err-bw', pObj.error_page_border_width, '1');
    setF('pg-err-py', pObj.error_page_pad_y, '44');
    setF('pg-err-px', pObj.error_page_pad_x, '32');
    setF('pg-err-bg', pObj.error_page_bg, '#f8fafc');
    setF('pg-err-bc', pObj.error_page_border_color, '#e2e8f0');
    setF('pg-err-tit-col', pObj.error_page_title_color, '#0f172a');
    setF('pg-err-txt-col', pObj.error_page_text_color, '#475569');
    setF('pg-err-btn-bg', pObj.error_page_btn_bg, '#43658B');
    setF('pg-err-btn-txt', pObj.error_page_btn_text, '#ffffff');
    setF('pg-err-show-search', pObj.error_page_show_search, '1');
    setF('pg-err-search-ph', pObj.error_page_search_ph, 'Buscar artículos o páginas en la web...');
    setF('pg-err-search-btn', pObj.error_page_search_btn, 'Buscar');
    setF('pg-err-show-home', pObj.error_page_show_home, '1');
    setF('pg-err-home-txt', pObj.error_page_home_text, 'Volver a la página de inicio');
    setF('pg-err-home-url', pObj.error_page_home_url, '');
    setF('pg-err-sec-txt', pObj.error_page_sec_text, '');
    setF('pg-err-sec-url', pObj.error_page_sec_url, '');

    setF('pg-account-enhance', pObj.account_views_enhance, '1');
    setF('pg-register-title', pObj.register_title, 'Crear una cuenta');
    setF('pg-register-subtitle', pObj.register_subtitle, 'Únete en menos de un minuto para acceder a todos los recursos y descargas');
    setF('pg-register-custom-url', pObj.register_custom_url, '');
    setF('pg-profile-default-cover', pObj.profile_default_cover, '');
    setF('pg-profile-maxw', pObj.profile_max_width, '1080');
    setF('pg-register-maxw', pObj.register_max_width, '680');
    setF('pg-prof-cov-c1', pObj.profile_cover_color1, '#43658B');
    setF('pg-prof-cov-c2', pObj.profile_cover_color2, '#1e293b');
    setF('pg-acc-card-bg', pObj.account_card_bg, '#ffffff');
    setF('pg-acc-fs-bg', pObj.account_fieldset_bg, '#f8fafc');
    setF('pg-login-preset', pObj.login_preset, 'card');
    setF('pg-login-title', pObj.login_title, 'Iniciar sesión');
    setF('pg-login-subtitle', pObj.login_subtitle, 'Accede con tu cuenta para continuar');
    setF('pg-login-show-logo', pObj.login_show_logo, '1');
    setF('pg-login-logo', pObj.login_logo_image, '');
    setF('pg-login-split-img', pObj.login_split_image, '');
    setF('pg-login-split-title', pObj.login_split_title, 'Bienvenido de nuevo');
    setF('pg-login-split-text', pObj.login_split_text, 'Gestiona tus descargas, licencias y soporte');
    setF('pg-login-user-lbl', pObj.login_user_label, 'Usuario o correo electrónico');
    setF('pg-login-user-ph', pObj.login_user_ph, 'Introduce tu usuario o email');
    setF('pg-login-pass-lbl', pObj.login_pass_label, 'Contraseña');
    setF('pg-login-btn-txt', pObj.login_btn_text, 'Entrar');
    setF('pg-login-show-rem', pObj.login_show_remember, '1');
    setF('pg-login-show-links', pObj.login_show_links, '1');
    setF('pg-login-maxw', pObj.login_max_width, '490');
    setF('pg-login-pad', pObj.login_padding, '36');
    setF('pg-login-radius', pObj.login_radius, '16');
    setF('pg-login-in-rad', pObj.login_input_radius, '10');
    setF('pg-login-bw', pObj.login_border_width, '1');
    setF('pg-login-blur', pObj.login_backdrop_blur, '10');
    setF('pg-login-card-bg', pObj.login_card_bg, '#ffffff');
    setF('pg-login-bc', pObj.login_border_color, '#e2e8f0');
    setF('pg-login-tit-col', pObj.login_title_color, '#0f172a');
    setF('pg-login-txt-col', pObj.login_text_color, '#475569');
    setF('pg-login-in-bg', pObj.login_input_bg, '#f8fafc');
    setF('pg-login-in-bc', pObj.login_input_border, '#cbd5e1');
    setF('pg-login-btn-bg', pObj.login_btn_bg, '#43658B');
    setF('pg-login-btn-txtcol', pObj.login_btn_text_color, '#ffffff');
    setF('pg-login-btn-hov', pObj.login_btn_hover_bg, '#324e6e');

    setF('pg-custom-style-enable', pObj.custom_style_enable, '0');
    setF('pg-color-primary', pObj.color_primary, '#43658B');
    setF('pg-color-primary-hover', pObj.color_primary_hover, '#324e6e');
    setF('pg-color-secondary', pObj.color_secondary, '#475569');
    setF('pg-color-secondary-hover', pObj.color_secondary_hover, '#334155');
    setF('pg-color-link', pObj.color_link, '#43658B');
    setF('pg-color-link-hover', pObj.color_link_hover, '#2b4563');
    setF('pg-color-bg', pObj.color_bg, '#ffffff');
    setF('pg-color-surface', pObj.color_surface, '#f8fafc');
    setF('pg-color-text', pObj.color_text, '#1e293b');
    setF('pg-color-heading', pObj.color_heading, '#0f172a');
    setF('pg-header-bg-mode', pObj.header_bg_mode, 'flat');
    setF('pg-header-grad-color', pObj.header_grad_color, '#1e293b');
    setF('pg-header-bg-color', pObj.header_bg_color, '#43658B');
    setF('pg-header-text-color', pObj.header_text_color, '#ffffff');
    setF('pg-header-link-hover', pObj.header_link_hover, '#bae6fd');
    document.querySelectorAll('[name="params[topbar_bg_color]"]').forEach((el) => { el.value = pObj.topbar_bg_color || '#1e293b'; });
    setF('pg-menu-link', pObj.menu_link_color, '#ffffff');
    setF('pg-menu-hover', pObj.menu_hover_color, '#bae6fd');
    setF('pg-menu-active', pObj.menu_active_color, '#7dd3fc');
    setF('pg-submenu-bg', pObj.submenu_bg_color, '#ffffff');
    setF('pg-submenu-hover', pObj.submenu_hover_color, '#eef3f8');
    setF('pg-mind-enable', pObj.menu_indicator_enable, '0');
    setF('pg-mind-shape', pObj.menu_indicator_shape, 'dot');
    setF('pg-mind-pos', pObj.menu_indicator_pos, 'bottom');
    setF('pg-mind-width', pObj.menu_indicator_width, '6px');
    setF('pg-mind-height', pObj.menu_indicator_height, '6');
    setF('pg-mind-offset', pObj.menu_indicator_offset, '4');
    setF('pg-mind-radius', pObj.menu_indicator_radius, '50');
    setF('pg-mind-color', pObj.menu_indicator_color, '#43658B');
    setF('pg-mind-hover-color', pObj.menu_indicator_hover_color, '#324e6e');
    setF('pg-mind-show-hover', pObj.menu_indicator_show_hover, '1');
    setF('pg-footer-bg', pObj.footer_bg_color, '#0f172a');
    setF('pg-footer-text', pObj.footer_text_color, '#cbd5e1');
    setF('pg-footer-link', pObj.footer_link_color, '#93c5fd');
    setF('pg-footer-link-hover', pObj.footer_link_hover, '#ffffff');
    setF('pg-footer-bg-basic', pObj.footer_bg_color, '#0f172a');
    setF('pg-footer-text-basic', pObj.footer_text_color, '#cbd5e1');
    setF('pg-footer-link-basic', pObj.footer_link_color, '#93c5fd');
    setF('pg-footer-link-hover-basic', pObj.footer_link_hover, '#ffffff');
    setF('pg-typo-footer-on', pObj.typo_footer_enable, '0');
    setF('pg-font-footer', pObj.font_stack_footer, 'inherit-body');
    setF('pg-font-footer-mirror', pObj.font_stack_footer, 'inherit-body');
    setF('pg-footer-size', pObj.footer_font_size, '14');
    setF('pg-footer-weight', pObj.footer_font_weight, '400');

    setF('pg-layout-mode', pObj.layout_builder_mode, 'zones');
    setF('pg-nav-menu-select', pObj.nav_selected_menu || (opts && opts.selectedMenu) || '', '');

    setF('pg-typo-body-on', pObj.typo_body_enable, '0');
    setF('pg-font-body', pObj.font_stack_body, 'system-ui');
    setF('pg-font-size', pObj.font_size_base, '16');
    setF('pg-body-weight', pObj.body_font_weight, '400');
    setF('pg-line-height', pObj.line_height_base, '1.6');
    setF('pg-body-ls', pObj.body_letter_spacing, '0');

    setF('pg-typo-head-on', pObj.typo_heading_enable, '0');
    setF('pg-font-heading', pObj.font_stack_heading, 'inherit-body');
    setF('pg-heading-weight', pObj.heading_weight, '700');
    setF('pg-heading-transform', pObj.heading_transform, 'none');
    setF('pg-heading-lh', pObj.heading_line_height, '1.25');
    setF('pg-heading-ls', pObj.heading_letter_spacing, '-0.02');
    setF('pg-heading-style', pObj.heading_style, 'normal');
    setF('pg-h1-size', pObj.h1_font_size, '36');
    setF('pg-h2-size', pObj.h2_font_size, '28');
    setF('pg-h3-size', pObj.h3_font_size, '22');

    setF('pg-typo-nav-on', pObj.typo_nav_enable, '0');
    setF('pg-font-nav', pObj.font_stack_nav, 'inherit-body');
    setF('pg-nav-size', pObj.nav_font_size, '15');
    setF('pg-nav-weight', pObj.nav_font_weight, '600');
    setF('pg-nav-transform', pObj.nav_transform, 'none');
    setF('pg-nav-ls', pObj.nav_letter_spacing, '0');

    setF('pg-typo-btn-on', pObj.typo_btn_enable, '0');
    setF('pg-font-btn', pObj.font_stack_btn, 'inherit-body');
    setF('pg-btn-size', pObj.btn_font_size, '15');
    setF('pg-btn-weight', pObj.btn_font_weight, '600');
    setF('pg-btn-transform', pObj.btn_transform, 'none');
    setF('pg-btn-ls', pObj.btn_letter_spacing, '0.01');

    setF('pg-typo-custom-on', pObj.typo_custom_enable, '0');
    setF('pg-typo-custom-sel', pObj.typo_custom_selector, '');
    setF('pg-typo-custom-font', pObj.typo_custom_font, 'editorial');
    setF('pg-typo-custom-size', pObj.typo_custom_size, '18');
    setF('pg-typo-custom-weight', pObj.typo_custom_weight, '600');
    setF('pg-typo-custom-transform', pObj.typo_custom_transform, 'none');

    setF('pg-blog-layout-mode', pObj.blog_layout_mode, 'template');
    setF('pg-blog-items-per-page', pObj.blog_items_per_page, '9');
    setF('pg-blog-pagination-type', pObj.blog_pagination_type, 'numbers');
    setF('pg-blog-show-search', pObj.blog_show_search, '1');
    setF('pg-blog-show-cats', pObj.blog_show_cat_filter, '1');
    setF('pg-blog-rm-style', pObj.blog_readmore_style, 'solid');
    setF('pg-blog-rm-arrow', pObj.blog_rm_arrow, '0');
    setF('pg-blog-rm-bg', pObj.blog_rm_bg, '#43658B');
    setF('pg-blog-rm-text', pObj.blog_rm_text, '#ffffff');
    setF('pg-blog-rm-bc', pObj.blog_rm_border_color, '#43658B');
    setF('pg-blog-rm-bg-hov', pObj.blog_rm_bg_hover, '#324e6e');
    setF('pg-blog-rm-text-hov', pObj.blog_rm_text_hover, '#ffffff');
    setF('pg-blog-rm-bc-hov', pObj.blog_rm_border_hover, '#324e6e');
    setF('pg-blog-rm-bw', pObj.blog_rm_border_width, '1');
    setF('pg-blog-rm-rad', pObj.blog_rm_radius, '8');
    setF('pg-blog-rm-py', pObj.blog_rm_pad_y, '8');
    setF('pg-blog-rm-px', pObj.blog_rm_pad_x, '16');
    setF('pg-blog-rm-size', pObj.blog_rm_font_size, '14');
    setF('pg-blog-rm-weight', pObj.blog_rm_font_weight, '600');
    setF('pg-blog-rm-transform', pObj.blog_rm_transform, 'none');
    setF('pg-tags-style', pObj.tags_style, 'pill');
    setF('pg-tags-bg', pObj.tags_bg, '#eef3f8');
    setF('pg-tags-text', pObj.tags_text, '#43658B');
    setF('pg-tags-bc', pObj.tags_border_color, '#cbd5e1');
    setF('pg-tags-bg-hov', pObj.tags_bg_hover, '#43658B');
    setF('pg-tags-text-hov', pObj.tags_text_hover, '#ffffff');
    setF('pg-tags-bw', pObj.tags_border_width, '1');
    setF('pg-tags-rad', pObj.tags_radius, '999');
    setF('pg-tags-py', pObj.tags_pad_y, '4');
    setF('pg-tags-px', pObj.tags_pad_x, '11');
    setF('pg-tags-size', pObj.tags_font_size, '12');
    setF('pg-tags-weight', pObj.tags_font_weight, '600');
    setF('pg-tags-gap', pObj.tags_gap, '6');
    setF('pg-tags-transform', pObj.tags_transform, 'none');
    setF('pg-blog-title-col', pObj.blog_title_color, '');
    setF('pg-blog-title-hov', pObj.blog_title_hover_color, '');
    setF('pg-blog-title-ul', pObj.blog_title_underline, '0');
    setF('pg-blog-pag-bg', pObj.blog_pag_bg, '#ffffff');
    setF('pg-blog-pag-text', pObj.blog_pag_text, '#1e293b');
    setF('pg-blog-pag-bc', pObj.blog_pag_border_color, '#cbd5e1');
    setF('pg-blog-pag-act-bg', pObj.blog_pag_active_bg, '#43658B');
    setF('pg-blog-pag-act-txt', pObj.blog_pag_active_text, '#ffffff');
    setF('pg-blog-pag-act-bc', pObj.blog_pag_active_border, '#43658B');
    setF('pg-blog-pag-hov-bg', pObj.blog_pag_hover_bg, '#f8fafc');
    setF('pg-blog-pag-hov-txt', pObj.blog_pag_hover_text, '#43658B');
    setF('pg-ext-links-on', pObj.ext_links_enable, '0');
    setF('pg-ext-links-scope', pObj.ext_links_scope, 'article');
    setF('pg-ext-links-ul', pObj.ext_links_underline, '1');
    setF('pg-ext-links-icon', pObj.ext_links_icon, '1');
    setF('pg-ext-links-newtab', pObj.ext_links_newtab, '1');
    setF('pg-ext-links-col', pObj.ext_links_color, '#43658B');
    setF('pg-ext-links-hov', pObj.ext_links_hover_color, '#2b4563');
    setF('pg-blog-card-bg', pObj.blog_card_bg, '#ffffff');
    setF('pg-blog-card-bc', pObj.blog_card_border_color, '#e2e8f0');
    setF('pg-blog-card-bw', pObj.blog_card_border_width, '1');
    setF('pg-blog-card-rad', pObj.blog_card_radius, '12');
    setF('pg-blog-card-pad', pObj.blog_card_padding, '20');
    setF('pg-blog-grid-gap', pObj.blog_grid_gap, '24');
    setF('pg-blog-img-small-sz', pObj.blog_img_small_size, '360x247');
    setF('pg-blog-img-thumb-sz', pObj.blog_img_thumb_size, '720x500');
    setF('pg-blog-img-medium-sz', pObj.blog_img_medium_size, '600x400');
    setF('pg-blog-img-large-sz', pObj.blog_img_large_size, '750x521');
    setF('pg-blog-crop', pObj.blog_crop_quality, '90');
    setF('pg-blog-rel-enable', pObj.blog_related_enable, '0');
    setF('pg-blog-rel-in-blog', pObj.blog_related_in_blog, '0');
    setF('pg-blog-rel-in-list', pObj.blog_related_in_list, '0');
    setF('pg-blog-rel-in-art', pObj.blog_related_in_article, '1');
    setF('pg-blog-rel-source', pObj.blog_related_source, 'related_cat');
    setF('pg-blog-rel-title', pObj.blog_related_title, 'Artículos Relacionados');
    setF('pg-blog-rel-count', pObj.blog_related_count, '3');
    setF('pg-blog-rel-cols', pObj.blog_related_cols, '3');
    setF('pg-blog-rel-img', pObj.blog_related_show_img, '1');
    setF('pg-blog-rel-date', pObj.blog_related_show_date, '1');
    setF('pg-blog-rel-ex', pObj.blog_related_show_excerpt, '0');
    setF('pg-blog-rel-bg', pObj.blog_related_bg, '#f8fafc');
    setF('pg-blog-rel-card-bg', pObj.blog_related_card_bg, '#ffffff');
    setF('pg-blog-rel-bc', pObj.blog_related_border_color, '#e2e8f0');
    setF('pg-blog-rel-rad', pObj.blog_related_radius, '14');
    setF('pg-blog-rel-pad', pObj.blog_related_padding, '24');
    setF('pg-blog-comm-engine', pObj.blog_comments_engine, 'disabled');
    setF('pg-blog-comm-ext', pObj.blog_comments_extension, '');
    setF('pg-catlist-enable', pObj.catlist_enable, '0');
    setF('pg-catlist-preset', pObj.catlist_preset, 'cards');
    setF('pg-catlist-cols', pObj.catlist_cols, '2');
    setF('pg-catlist-show-desc', pObj.catlist_show_desc, '1');
    setF('pg-catlist-desc-len', pObj.catlist_desc_length, '160');
    setF('pg-catlist-desc-src', pObj.catlist_desc_source, 'intro_or_meta');
    setF('pg-catlist-show-search', pObj.catlist_show_search, '1');
    setF('pg-catlist-search-ph', pObj.catlist_search_placeholder, 'Filtrar documentación o artículos...');
    setF('pg-catlist-show-icon', pObj.catlist_show_icon, '1');
    setF('pg-catlist-icon-type', pObj.catlist_icon_type, 'book');
    setF('pg-catlist-show-badge', pObj.catlist_show_badge, '1');
    setF('pg-catlist-show-num', pObj.catlist_show_numbers, '0');
    setF('pg-catlist-show-date', pObj.catlist_show_date, '0');
    setF('pg-catlist-show-author', pObj.catlist_show_author, '0');
    setF('pg-catlist-show-hits', pObj.catlist_show_hits, '0');
    setF('pg-catlist-show-btn', pObj.catlist_show_btn, '1');
    setF('pg-catlist-btn-txt', pObj.catlist_btn_text, 'Ver guía');
    setF('pg-catlist-card-bg', pObj.catlist_card_bg, '#ffffff');
    setF('pg-catlist-card-bc', pObj.catlist_card_border, '#e2e8f0');
    setF('pg-catlist-accent', pObj.catlist_accent_color, '#43658B');
    setF('pg-catlist-icon-bg', pObj.catlist_icon_bg, '#eef3f8');
    setF('pg-catlist-rad', pObj.catlist_radius, '12');
    setF('pg-catlist-pad', pObj.catlist_padding, '20');

    setF('pg-upd-email', pObj.update_email, '');
    setF('pg-upd-key', pObj.update_license_key, '');
    setF('pg-custom-css', pObj.custom_css, '');
    setF('pg-code-head', pObj.code_before_head, '');
    setF('pg-code-body', pObj.code_before_body, '');
    setF('pg-custom-js', pObj.custom_js, '');
    setF('pg-minify-css', pObj.minify_generated_css, '0');
    setF('pg-compress-js', pObj.compress_js, '0');
    setF('pg-adapter', pObj.template_adapter, 'auto');
    setF('pg-pwa-enable', pObj.pwa_enable, '0');
    setF('pg-pwa-name', pObj.pwa_name, '');
    setF('pg-pwa-short', pObj.pwa_short_name, '');
    setF('pg-pwa-icon', pObj.pwa_icon_url, '');

    ['pg-logo-image', 'pg-logo-mobile', 'pg-favicon-url', 'pg-cs-logo', 'pg-cs-bg', 'pg-err-img', 'pg-login-logo', 'pg-login-split-img', 'pg-profile-default-cover', 'pg-pwa-icon'].forEach(syncMediaPreview);
  };

  loadAllFromParams(params);

  // Enlaces personalizados en desplegable de usuario
  const userLinksList = document.getElementById('pg-user-custom-links-list');
  const userLinksJson = document.getElementById('pg-user-custom-links-json');
  let customUserLinks = [];
  try { customUserLinks = JSON.parse(params.header_user_custom_links_json || '[]'); } catch (e) {}
  if (!Array.isArray(customUserLinks)) customUserLinks = [];

  const renderUserCustomLinks = () => {
    if (!userLinksList) return;
    userLinksList.innerHTML = '';
    customUserLinks.forEach((item, idx) => {
      const row = document.createElement('div');
      row.className = 'pg-row-card';
      row.innerHTML = `
        <div class="pg-field-row">
          <div class="pg-field"><label>Texto enlace</label><input type="text" data-ucl-t="${idx}" value="${item.title || ''}" placeholder="Ej: Mis pedidos" /></div>
          <div class="pg-field"><label>URL</label><input type="text" data-ucl-u="${idx}" value="${item.url || ''}" placeholder="/mi-cuenta" /></div>
        </div>
        <button type="button" class="pg-icon-mini" data-ucl-del="${idx}">✕ Quitar</button>`;
      userLinksList.appendChild(row);
    });
    if (userLinksJson) userLinksJson.value = JSON.stringify(customUserLinks);
    userLinksList.querySelectorAll('[data-ucl-t]').forEach((el) => el.addEventListener('input', () => {
      customUserLinks[Number(el.dataset.uclT)].title = el.value;
      if (userLinksJson) userLinksJson.value = JSON.stringify(customUserLinks);
    }));
    userLinksList.querySelectorAll('[data-ucl-u]').forEach((el) => el.addEventListener('input', () => {
      customUserLinks[Number(el.dataset.uclU)].url = el.value;
      if (userLinksJson) userLinksJson.value = JSON.stringify(customUserLinks);
    }));
    userLinksList.querySelectorAll('[data-ucl-del]').forEach((b) => b.addEventListener('click', () => {
      customUserLinks.splice(Number(b.dataset.uclDel), 1);
      renderUserCustomLinks();
      fitDrawerToViewport();
    }));
  };
  renderUserCustomLinks();
  const addUclBtn = document.getElementById('pg-add-user-custom-link');
  if (addUclBtn) {
    addUclBtn.addEventListener('click', () => {
      customUserLinks.push({ title: '', url: '' });
      renderUserCustomLinks();
      fitDrawerToViewport();
    });
  }


  const studioAvBtn = document.getElementById('pg-studio-avatar-btn');
  if (studioAvBtn) {
    studioAvBtn.addEventListener('click', () => {
      const fi = document.getElementById('pg-studio-avatar-file');
      if (!fi || !fi.files || !fi.files[0]) {
        statusEl.textContent = 'Selecciona una imagen de avatar primero.';
        statusEl.className = 'pg-topbar__status is-err';
        setTimeout(() => { statusEl.textContent = ''; }, 3000);
        return;
      }
      studioAvBtn.disabled = true;
      statusEl.textContent = 'Subiendo avatar...';
      statusEl.className = 'pg-topbar__status';
      const fd = new FormData();
      fd.append('pg_action', 'upload_user_avatar');
      fd.append('pg_avatar_file', fi.files[0]);
      postAjax(fd).then((res) => {
        if (res && res.success && res.url) {
          const freshUrl = `${res.url}?t=${Date.now()}`;
          const avBtn = document.getElementById('pg-user-avatar-btn');
          if (avBtn) avBtn.innerHTML = `<img src="${freshUrl}" alt="Avatar" class="pg-user-avatar-img" />`;
          let prevWrap = document.getElementById('pg-studio-avatar-preview');
          if (!prevWrap) {
            prevWrap = document.createElement('div');
            prevWrap.id = 'pg-studio-avatar-preview';
            prevWrap.style.cssText = 'margin-top:8px;display:flex;align-items:center;gap:10px;';
            studioAvBtn.parentNode.appendChild(prevWrap);
          }
          prevWrap.innerHTML = `<img src="${freshUrl}" alt="Avatar" style="width:44px;height:44px;border-radius:50%;object-fit:cover;border:2px solid #43658B;" /><span style="font-size:12px;color:#15803d;font-weight:700;">✓ Avatar guardado</span>`;
          statusEl.textContent = res.message || 'Avatar actualizado.';
          statusEl.className = 'pg-topbar__status is-ok';
          fi.value = '';
        } else {
          statusEl.textContent = (res && res.message) || 'No se pudo subir el avatar.';
          statusEl.className = 'pg-topbar__status is-err';
        }
      }).catch(() => {
        statusEl.textContent = 'Error de conexión al subir avatar.';
        statusEl.className = 'pg-topbar__status is-err';
      }).finally(() => {
        studioAvBtn.disabled = false;
        setTimeout(() => { statusEl.textContent = ''; }, 4000);
      });
    });
  }

  // ==================== 8. LAYOUT BUILDER ====================
  const lList = document.getElementById('pg-layout-rows-list');
  const lJson = document.getElementById('pg-layout-builder-json');
  let lData = [];
  try { lData = JSON.parse(params.layout_builder_json || '[]'); } catch (e) {}

  if (!Array.isArray(lData) || lData.length < 6) {
    lData = [
      { name: 'Topbar', cols: '6+6', container: 'container', htmlTag: 'div', bgMode: 'solid', bg: '#1e293b', textColor: '#f8fafc', padTop: 6, padRight: 0, padBottom: 6, padLeft: 0, marginTop: 0, marginBottom: 0, borderWidth: 0, borderStyle: 'solid', borderColor: '#cbd5e1', radius: 0, shadow: 'none', columns: [{ title: 'Topbar Izquierda', contentType: 'position', position: 'topbar-left', textAlign: 'left' }, { title: 'Topbar Derecha', contentType: 'position', position: 'topbar-right', textAlign: 'right' }] },
      { name: 'Header (Logo + Menú + Buscar + Módulos)', cols: '4+8', container: 'container', htmlTag: 'header', bgMode: 'solid', bg: '#43658B', textColor: '#ffffff', padTop: 14, padRight: 0, padBottom: 14, padLeft: 0, marginTop: 0, marginBottom: 0, borderWidth: 0, borderStyle: 'solid', borderColor: '#cbd5e1', radius: 0, shadow: 'sm', columns: [{ title: 'Logotipo', contentType: 'logo', position: 'banner', textAlign: 'left' }, { title: 'Menú + Buscar + Módulos', contentType: 'menu', position: 'menu', textAlign: 'right' }] },
      { name: 'Breadcrumb', cols: '12', container: 'container', htmlTag: 'section', bgMode: 'solid', bg: '#f8fafc', textColor: '#475569', padTop: 10, padRight: 0, padBottom: 10, padLeft: 0, marginTop: 0, marginBottom: 0, borderWidth: 0, borderStyle: 'solid', borderColor: '#e2e8f0', radius: 0, shadow: 'none', columns: [{ title: 'Breadcrumb', contentType: 'position', position: 'breadcrumbs', textAlign: 'left' }] },
      { name: 'Banner', cols: '12', container: 'container-fluid', htmlTag: 'section', bgMode: 'solid', bg: '#eef3f8', textColor: '#1e293b', padTop: 0, padRight: 0, padBottom: 0, padLeft: 0, marginTop: 0, marginBottom: 0, borderWidth: 0, borderStyle: 'solid', borderColor: '#cbd5e1', radius: 0, shadow: 'none', columns: [{ title: 'Banner', contentType: 'position', position: 'banner', textAlign: 'center' }] },
      { name: 'Top A · Top B · Top C · Top D', cols: '3+3+3+3', container: 'container', htmlTag: 'section', bgMode: 'solid', bg: '#ffffff', textColor: '#1e293b', padTop: 24, padRight: 0, padBottom: 12, padLeft: 0, marginTop: 0, marginBottom: 0, borderWidth: 0, borderStyle: 'solid', borderColor: '#cbd5e1', radius: 0, shadow: 'none', columns: [{ title: 'Top A', contentType: 'position', position: 'top-a' }, { title: 'Top B', contentType: 'position', position: 'top-b' }, { title: 'Top C', contentType: 'position', position: 'top-c' }, { title: 'Top D', contentType: 'position', position: 'top-d' }] },
      { name: 'Cuerpo Principal (Sidebars + Componente)', cols: '3+6+3', container: 'container', htmlTag: 'section', bgMode: 'solid', bg: '#ffffff', textColor: '#1e293b', padTop: 28, padRight: 0, padBottom: 28, padLeft: 0, marginTop: 0, marginBottom: 0, borderWidth: 0, borderStyle: 'solid', borderColor: '#cbd5e1', radius: 0, shadow: 'none', columns: [{ title: 'Left Sidebar', contentType: 'position', position: 'sidebar-left', bg: '#f8fafc', padding: 14, radius: 8 }, { title: 'Componente Principal (Top / Componente / Bottom)', contentType: 'component', position: 'main-top', bottomPosition: 'main-bottom', textAlign: 'left' }, { title: 'Right Sidebar', contentType: 'position', position: 'sidebar-right', bg: '#f8fafc', padding: 14, radius: 8 }] },
      { name: 'Bottom A · Bottom B · Bottom C · Bottom D', cols: '3+3+3+3', container: 'container', htmlTag: 'section', bgMode: 'solid', bg: '#f8fafc', textColor: '#1e293b', padTop: 24, padRight: 0, padBottom: 24, padLeft: 0, marginTop: 0, marginBottom: 0, borderWidth: 0, borderStyle: 'solid', borderColor: '#cbd5e1', radius: 0, shadow: 'none', columns: [{ title: 'Bottom A', contentType: 'position', position: 'bottom-a' }, { title: 'Bottom B', contentType: 'position', position: 'bottom-b' }, { title: 'Bottom C', contentType: 'position', position: 'bottom-c' }, { title: 'Bottom D', contentType: 'position', position: 'bottom-d' }] },
      { name: 'Footer 1 · Footer 2', cols: '6+6', container: 'container', htmlTag: 'footer', bgMode: 'solid', bg: '#0f172a', textColor: '#cbd5e1', padTop: 28, padRight: 0, padBottom: 20, padLeft: 0, marginTop: 0, marginBottom: 0, borderWidth: 0, borderStyle: 'solid', borderColor: '#cbd5e1', radius: 0, shadow: 'none', columns: [{ title: 'Footer 1', contentType: 'position', position: 'footer-1' }, { title: 'Footer 2', contentType: 'position', position: 'footer-2' }] },
      { name: 'Copyright', cols: '12', container: 'container', htmlTag: 'div', bgMode: 'solid', bg: '#090d16', textColor: '#94a3b8', padTop: 14, padRight: 0, padBottom: 14, padLeft: 0, marginTop: 0, marginBottom: 0, borderWidth: 0, borderStyle: 'solid', borderColor: '#cbd5e1', radius: 0, shadow: 'none', columns: [{ title: 'Copyright', contentType: 'copyright', position: 'footer', textAlign: 'center' }] },
      { name: 'Debug', cols: '12', container: 'container', htmlTag: 'div', bgMode: 'solid', bg: '#ffffff', textColor: '#475569', padTop: 8, padRight: 0, padBottom: 8, padLeft: 0, marginTop: 0, marginBottom: 0, borderWidth: 0, borderStyle: 'solid', borderColor: '#cbd5e1', radius: 0, shadow: 'none', columns: [{ title: 'Debug', contentType: 'position', position: 'debug', textAlign: 'left' }] }
    ];
  }

  const applyLiveLayoutStyles = () => {
    let tag = document.getElementById('pg-live-layout-css');
    if (!tag) { tag = document.createElement('style'); tag.id = 'pg-live-layout-css'; document.head.appendChild(tag); }
    const rules = [];
    lData.forEach((row, idx) => {
      const sl = '.pg-section-' + (idx + 1);
      const rCss = [];
      if ((row.bgMode || 'solid') === 'solid' && row.bg) rCss.push(`background-color: ${row.bg};`);
      else if (row.bgMode === 'gradient') rCss.push(`background-image: linear-gradient(${row.gradAngle || 135}deg, ${row.gradColor1 || '#43658B'}, ${row.gradColor2 || '#1e293b'});`);
      else if (row.bgMode === 'image' && row.bgImage) rCss.push(`background-image: url('${row.bgImage}'); background-size: ${row.bgSize || 'cover'}; background-position: center;`);
      if (row.textColor) rCss.push(`color: ${row.textColor};`);
      rCss.push(`padding: ${row.padTop || 0}px ${row.padRight || 0}px ${row.padBottom || 0}px ${row.padLeft || 0}px;`);
      rCss.push(`margin-top: ${row.marginTop || 0}px; margin-bottom: ${row.marginBottom || 0}px;`);
      if ((row.borderWidth || 0) > 0) rCss.push(`border: ${row.borderWidth}px ${row.borderStyle || 'solid'} ${row.borderColor || '#cbd5e1'};`);
      if ((row.radius || 0) > 0) rCss.push(`border-radius: ${row.radius}px;`);
      rules.push(`${sl} { ${rCss.join(' ')} }`);
      if (Array.isArray(row.columns)) {
        row.columns.forEach((col, cIdx) => {
          const csl = `${sl}-col-${cIdx + 1}`;
          const cCss = [];
          if (col.bg) cCss.push(`background-color: ${col.bg};`);
          if (col.textColor) cCss.push(`color: ${col.textColor};`);
          if ((col.padding || 0) > 0) cCss.push(`padding: ${col.padding}px;`);
          if ((col.radius || 0) > 0) cCss.push(`border-radius: ${col.radius}px;`);
          if ((col.borderWidth || 0) > 0) cCss.push(`border: ${col.borderWidth}px solid ${col.borderColor || '#cbd5e1'};`);
          if (col.textAlign) cCss.push(`text-align: ${col.textAlign};`);
          if (cCss.length) rules.push(`${csl} { ${cCss.join(' ')} }`);
        });
      }
    });
    tag.textContent = rules.join('\n');
  };

  const lbModal = document.getElementById('pg-lb-inspector-modal');
  const lbModalTitle = document.getElementById('pg-lb-modal-title');
  const lbModalBody = document.getElementById('pg-lb-modal-body');
  const lbModalApply = document.getElementById('pg-lb-modal-apply');
  const lbGridModal = document.getElementById('pg-lb-grid-modal');
  const lbGridModalTitle = document.getElementById('pg-lb-grid-modal-title');
  const lbGridModalBody = document.getElementById('pg-lb-grid-modal-body');
  let inspTarget = null;
  let activeInspTab = 'general';

  const GRID_PRESETS = ['12', '6+6', '4+8', '8+4', '4+4+4', '3+6+3', '3+3+3+3', '2+8+2'];

  const openGridPickerModal = (rowIdx) => {
    if (!lbGridModal || !lbGridModalBody) return;
    const row = lData[rowIdx];
    if (lbGridModalTitle) lbGridModalTitle.textContent = `Distribución de Columnas · ${row.name || 'Fila'}`;
    lbGridModalBody.innerHTML = `
      <p class="pg-help" style="margin-bottom:8px;">Elige una distribución de rejilla de 12 columnas:</p>
      <div class="pg-helix-grid-choices">
        ${GRID_PRESETS.map((gp) => {
          const parts = gp.split('+');
          const bars = parts.map((p) => `<span style="flex:${p};">${p}</span>`).join('');
          return `<button type="button" class="pg-helix-grid-choice ${row.cols === gp ? 'is-active' : ''}" data-pick-gp="${gp}">${bars}</button>`;
        }).join('')}
      </div>
      <div class="pg-field" style="margin-top:10px;">
        <label>Rejilla personalizada (suma 12, ej: 3+9 o 2+6+4)</label>
        <div style="display:flex;gap:6px;">
          <input type="text" id="pg-custom-gp-inp" value="${row.cols || '12'}" />
          <button type="button" id="pg-custom-gp-apply" class="pg-tb-save">Aplicar</button>
        </div>
      </div>`;
    lbGridModal.hidden = false;

    lbGridModalBody.querySelectorAll('[data-pick-gp]').forEach((b) => {
      b.addEventListener('click', () => {
        lData[rowIdx].cols = b.dataset.pickGp;
        lbGridModal.hidden = true;
        rndLayout();
        pushHistory();
      });
    });
    const customBtn = document.getElementById('pg-custom-gp-apply');
    if (customBtn) {
      customBtn.addEventListener('click', () => {
        const val = (document.getElementById('pg-custom-gp-inp')?.value || '').trim();
        if (/^\d+(\+\d+)*$/.test(val)) {
          lData[rowIdx].cols = val;
          lbGridModal.hidden = true;
          rndLayout();
          pushHistory();
        }
      });
    }
  };

  if (lbGridModal) {
    document.getElementById('pg-lb-grid-modal-close')?.addEventListener('click', () => { lbGridModal.hidden = true; });
  }

  const openInspector = (kind, rowIdx, colIdx = 0) => {
    inspTarget = { kind, rowIdx, colIdx };
    activeInspTab = 'general';
    lbModal.querySelectorAll('.pg-insp-tab').forEach((t) => t.classList.toggle('is-active', t.dataset.inspTab === 'general'));
    const row = lData[rowIdx];
    const col = kind === 'col' ? row.columns[colIdx] : null;
    lbModalTitle.textContent = kind === 'row' ? `Ajustes de Fila: ${row.name || 'Sección'}` : `Ajustes de Columna: ${col.position || col.title || 'Bloque'}`;
    renderInspectorForm();
    lbModal.hidden = false;
  };

  const renderInspectorForm = () => {
    if (!inspTarget || !lbModalBody) return;
    const { kind, rowIdx, colIdx } = inspTarget;
    const row = lData[rowIdx];
    const target = kind === 'row' ? row : row.columns[colIdx];

    if (activeInspTab === 'general') {
      if (kind === 'row') {
        lbModalBody.innerHTML = `
          <div class="pg-field"><label>Título de la Fila</label><input type="text" id="insp-name" value="${target.name || ''}" /></div>
          <div class="pg-field-row">
            <div class="pg-field"><label>Contenedor</label><select id="insp-container"><option value="container" ${(target.container || 'container') === 'container' ? 'selected' : ''}>Contenedor Estándar</option><option value="container-fluid" ${target.container === 'container-fluid' ? 'selected' : ''}>Ancho Completo (100%)</option><option value="none" ${target.container === 'none' ? 'selected' : ''}>Sin envoltorio</option></select></div>
            <div class="pg-field"><label>Etiqueta HTML</label><select id="insp-htmlTag"><option value="section" ${(target.htmlTag || 'section') === 'section' ? 'selected' : ''}>&lt;section&gt;</option><option value="header" ${target.htmlTag === 'header' ? 'selected' : ''}>&lt;header&gt;</option><option value="main" ${target.htmlTag === 'main' ? 'selected' : ''}>&lt;main&gt;</option><option value="footer" ${target.htmlTag === 'footer' ? 'selected' : ''}>&lt;footer&gt;</option><option value="div" ${target.htmlTag === 'div' ? 'selected' : ''}>&lt;div&gt;</option></select></div>
          </div>
          <div class="pg-field-row">
            <div class="pg-field"><label>Alineación Vertical</label><select id="insp-vAlign"><option value="stretch" ${(target.vAlign || 'stretch') === 'stretch' ? 'selected' : ''}>Estirar</option><option value="flex-start" ${target.vAlign === 'flex-start' ? 'selected' : ''}>Arriba</option><option value="center" ${target.vAlign === 'center' ? 'selected' : ''}>Centro</option><option value="flex-end" ${target.vAlign === 'flex-end' ? 'selected' : ''}>Abajo</option></select></div>
            <div class="pg-field"><label>Separación Columnas (px)</label><input type="number" id="insp-gap" value="${target.gap ?? 24}" min="0" max="96" /></div>
          </div>`;
      } else {
        const posOpts = positions.map((p) => `<option value="${p}" ${p === target.position ? 'selected' : ''}>${p}</option>`).join('');
        const modOpts = siteModules.map((m) => `<option value="${m.id}" ${Number(m.id) === Number(target.moduleId) ? 'selected' : ''}>${m.title} (${m.module})</option>`).join('');
        const cType = target.contentType || 'position';
        lbModalBody.innerHTML = `
          <div class="pg-field"><label>Tipo de contenido</label><select id="insp-col-type"><option value="position" ${cType === 'position' ? 'selected' : ''}>Posición de Módulo (Joomla)</option><option value="component" ${cType === 'component' ? 'selected' : ''}>Component (Contenido principal Joomla)</option><option value="module_id" ${cType === 'module_id' ? 'selected' : ''}>Módulo Específico</option><option value="logo" ${cType === 'logo' ? 'selected' : ''}>Logo</option><option value="menu" ${cType === 'menu' ? 'selected' : ''}>Menu</option><option value="copyright" ${cType === 'copyright' ? 'selected' : ''}>Copyright</option></select></div>
          <div class="pg-field"><label>Posición de Módulo</label><select id="insp-col-pos">${posOpts}</select></div>
          <div class="pg-field"><label>Módulo específico (si elegiste Módulo Específico)</label><select id="insp-col-mod">${modOpts || '<option value="0">-- Sin módulos --</option>'}</select></div>
          <div class="pg-field"><label>Etiqueta visible / Título</label><input type="text" id="insp-col-title" value="${target.title || ''}" /></div>
          <div class="pg-field"><label>Alineación horizontal</label><select id="insp-col-align"><option value="left" ${(target.textAlign || 'left') === 'left' ? 'selected' : ''}>Izquierda</option><option value="center" ${target.textAlign === 'center' ? 'selected' : ''}>Centro</option><option value="right" ${target.textAlign === 'right' ? 'selected' : ''}>Derecha</option></select></div>`;
      }
    } else if (activeInspTab === 'style') {
      if (kind === 'row') {
        const bgMode = target.bgMode || 'solid';
        lbModalBody.innerHTML = `
          <div class="pg-field"><label>Tipo de Fondo de la Fila</label><select id="insp-bgMode"><option value="transparent" ${bgMode === 'transparent' ? 'selected' : ''}>Transparente</option><option value="solid" ${bgMode === 'solid' ? 'selected' : ''}>Color Sólido</option><option value="gradient" ${bgMode === 'gradient' ? 'selected' : ''}>Degradado Lineal</option><option value="image" ${bgMode === 'image' ? 'selected' : ''}>Imagen de Fondo</option></select></div>
          <div class="pg-color-grid">
            <label class="pg-color-item"><span>Color Fondo</span><input type="color" id="insp-bg" value="${target.bg || '#ffffff'}" /></label>
            <label class="pg-color-item"><span>Color Texto</span><input type="color" id="insp-textColor" value="${target.textColor || '#1e293b'}" /></label>
            <label class="pg-color-item"><span>Degradado 1</span><input type="color" id="insp-grad1" value="${target.gradColor1 || '#43658B'}" /></label>
            <label class="pg-color-item"><span>Degradado 2</span><input type="color" id="insp-grad2" value="${target.gradColor2 || '#1e293b'}" /></label>
          </div>
          <div class="pg-field"><label>URL Imagen de Fondo</label><input type="text" id="insp-bgImage" value="${target.bgImage || ''}" /></div>`;
      } else {
        lbModalBody.innerHTML = `
          <div class="pg-color-grid">
            <label class="pg-color-item"><span>Fondo Columna</span><input type="color" id="insp-col-bg" value="${target.bg || '#ffffff'}" /></label>
            <label class="pg-color-item"><span>Color Texto</span><input type="color" id="insp-col-txt" value="${target.textColor || '#1e293b'}" /></label>
            <label class="pg-color-item"><span>Color Enlaces</span><input type="color" id="insp-col-link" value="${target.linkColor || '#43658B'}" /></label>
            <label class="pg-color-item"><span>Color Borde</span><input type="color" id="insp-col-bc" value="${target.borderColor || '#cbd5e1'}" /></label>
          </div>
          <label class="pg-switch"><input type="checkbox" id="insp-col-bg-transparent" ${!target.bg ? 'checked' : ''} /><span>Mantener fondo transparente</span></label>`;
      }
    } else if (activeInspTab === 'spacing') {
      if (kind === 'row') {
        lbModalBody.innerHTML = `
          <div class="pg-field"><label>Padding Interno (px): Sup / Der / Inf / Izq</label><div class="pg-field-grid-4"><input type="number" id="insp-padTop" value="${target.padTop ?? 24}" /><input type="number" id="insp-padRight" value="${target.padRight ?? 0}" /><input type="number" id="insp-padBottom" value="${target.padBottom ?? 24}" /><input type="number" id="insp-padLeft" value="${target.padLeft ?? 0}" /></div></div>
          <div class="pg-field-row"><div class="pg-field"><label>Margen Sup (px)</label><input type="number" id="insp-marginTop" value="${target.marginTop ?? 0}" /></div><div class="pg-field"><label>Margen Inf (px)</label><input type="number" id="insp-marginBottom" value="${target.marginBottom ?? 0}" /></div></div>
          <div class="pg-field-row"><div class="pg-field"><label>Grosor Borde (px)</label><input type="number" id="insp-borderWidth" value="${target.borderWidth ?? 0}" /></div><div class="pg-field"><label>Radio Esquinas (px)</label><input type="number" id="insp-radius" value="${target.radius ?? 0}" /></div></div>`;
      } else {
        lbModalBody.innerHTML = `
          <div class="pg-field-row"><div class="pg-field"><label>Padding Interno (px)</label><input type="number" id="insp-col-pad" value="${target.padding ?? 0}" /></div><div class="pg-field"><label>Radio Esquinas (px)</label><input type="number" id="insp-col-rad" value="${target.radius ?? 0}" /></div></div>
          <div class="pg-field-row"><div class="pg-field"><label>Grosor Borde (px)</label><input type="number" id="insp-col-bw" value="${target.borderWidth ?? 0}" /></div><label class="pg-color-item"><span>Color Borde</span><input type="color" id="insp-col-bc2" value="${target.borderColor || '#cbd5e1'}" /></label></div>`;
      }
    } else if (activeInspTab === 'responsive') {
      lbModalBody.innerHTML = `
        <label class="pg-switch"><input type="checkbox" id="insp-hideDesktop" ${Number(target.hideDesktop || 0) === 1 ? 'checked' : ''} /><span>Ocultar en Escritorio</span></label>
        <label class="pg-switch"><input type="checkbox" id="insp-hideTablet" ${Number(target.hideTablet || 0) === 1 ? 'checked' : ''} /><span>Ocultar en Tablet</span></label>
        <label class="pg-switch"><input type="checkbox" id="insp-hideMobile" ${Number(target.hideMobile || 0) === 1 ? 'checked' : ''} /><span>Ocultar en Móvil</span></label>`;
    }
  };

  const commitInspectorChanges = () => {
    if (!inspTarget) return;
    const { kind, rowIdx, colIdx } = inspTarget;
    const row = lData[rowIdx];
    const target = kind === 'row' ? row : row.columns[colIdx];
    const gv = (id, def = '') => { const el = document.getElementById(id); return el ? el.value : def; };
    const gc = (id) => { const el = document.getElementById(id); return Boolean(el && el.checked); };

    if (activeInspTab === 'general') {
      if (kind === 'row') {
        target.name = gv('insp-name');
        target.container = gv('insp-container', 'container');
        target.htmlTag = gv('insp-htmlTag', 'section');
        target.vAlign = gv('insp-vAlign', 'stretch');
        target.gap = Number(gv('insp-gap', 24));
      } else {
        const nextType = gv('insp-col-type', 'position');
        if (nextType === 'component') {
          lData.forEach((r) => (r.columns || []).forEach((c) => {
            if (c !== target && c.contentType === 'component') {
              c.contentType = 'position';
              if (!c.position) c.position = 'main-top';
            }
          }));
        }
        target.title = gv('insp-col-title');
        target.contentType = nextType;
        target.position = gv('insp-col-pos');
        target.moduleId = Number(gv('insp-col-mod', 0));
        target.textAlign = gv('insp-col-align', 'left');
      }
    } else if (activeInspTab === 'style') {
      if (kind === 'row') {
        target.bgMode = gv('insp-bgMode', 'solid');
        target.bg = gv('insp-bg', '#ffffff');
        target.textColor = gv('insp-textColor', '#1e293b');
        target.gradColor1 = gv('insp-grad1', '#43658B');
        target.gradColor2 = gv('insp-grad2', '#1e293b');
        target.bgImage = gv('insp-bgImage');
      } else {
        const isTransp = gc('insp-col-bg-transparent');
        target.bg = isTransp ? '' : gv('insp-col-bg', '#ffffff');
        target.textColor = gv('insp-col-txt', '#1e293b');
        target.linkColor = gv('insp-col-link', '#43658B');
        target.borderColor = gv('insp-col-bc', '#cbd5e1');
      }
    } else if (activeInspTab === 'spacing') {
      if (kind === 'row') {
        target.padTop = Number(gv('insp-padTop', 24));
        target.padRight = Number(gv('insp-padRight', 0));
        target.padBottom = Number(gv('insp-padBottom', 24));
        target.padLeft = Number(gv('insp-padLeft', 0));
        target.marginTop = Number(gv('insp-marginTop', 0));
        target.marginBottom = Number(gv('insp-marginBottom', 0));
        target.borderWidth = Number(gv('insp-borderWidth', 0));
        target.radius = Number(gv('insp-radius', 0));
      } else {
        target.padding = Number(gv('insp-col-pad', 0));
        target.radius = Number(gv('insp-col-rad', 0));
        target.borderWidth = Number(gv('insp-col-bw', 0));
        target.borderColor = gv('insp-col-bc2', '#cbd5e1');
      }
    } else if (activeInspTab === 'responsive') {
      target.hideDesktop = gc('insp-hideDesktop') ? 1 : 0;
      target.hideTablet = gc('insp-hideTablet') ? 1 : 0;
      target.hideMobile = gc('insp-hideMobile') ? 1 : 0;
    }
  };

  lbModal.querySelectorAll('.pg-insp-tab').forEach((tab) => {
    tab.addEventListener('click', () => {
      commitInspectorChanges();
      activeInspTab = tab.dataset.inspTab;
      lbModal.querySelectorAll('.pg-insp-tab').forEach((t) => t.classList.toggle('is-active', t === tab));
      renderInspectorForm();
    });
  });

  lbModalApply.addEventListener('click', () => {
    commitInspectorChanges();
    lbModal.hidden = true;
    rndLayout();
    pushHistory();
  });

  document.getElementById('pg-lb-modal-close').addEventListener('click', () => { lbModal.hidden = true; });

  let draggedLbRowIdx = -1;
  let draggedLbCol = null;

  const getCleanColLabel = (col) => {
    const cType = col.contentType || 'position';
    if (cType === 'component') return 'Component';
    if (cType === 'logo') return 'logo';
    if (cType === 'menu') return 'menu';
    if (cType === 'copyright') return 'copyright';
    if (cType === 'module_id') {
      const m = siteModules.find((x) => Number(x.id) === Number(col.moduleId));
      return m ? m.title : 'module';
    }
    return col.position || col.title || 'position';
  };

  const rndLayout = () => {
    if (!lList) return;
    lList.innerHTML = '';

    const gridIconSvg = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>';
    const slidersIconSvg = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="4" y1="21" x2="4" y2="14"/><line x1="4" y1="10" x2="4" y2="3"/><line x1="12" y1="21" x2="12" y2="12"/><line x1="12" y1="8" x2="12" y2="3"/><line x1="20" y1="21" x2="20" y2="16"/><line x1="20" y1="12" x2="20" y2="3"/><line x1="1" y1="14" x2="7" y2="14"/><line x1="9" y1="8" x2="15" y2="8"/><line x1="17" y1="16" x2="23" y2="16"/></svg>';
    const trashIconSvg = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>';

    lData.forEach((row, i) => {
      const fracs = String(row.cols || '12').split('+');
      if (!Array.isArray(row.columns)) row.columns = [];
      while (row.columns.length < fracs.length) {
        row.columns.push({ title: 'position' + (row.columns.length + 1), contentType: 'position', position: positions[0] || 'top-a' });
      }
      row.columns = row.columns.slice(0, fracs.length);
      const hasComponent = row.columns.some((c) => c.contentType === 'component');

      const colsHtml = fracs.map((fr, ci) => {
        const col = row.columns[ci];
        const isComp = (col.contentType || 'position') === 'component';
        const label = getCleanColLabel(col);
        return `<div class="pg-helix-col-pill ${isComp ? 'is-component' : ''}" draggable="true" data-col-drag="${i}:${ci}" data-open-col="${i}:${ci}" title="Clic para configurar · Arrastra para mover">${label}</div>`;
      }).join('');

      const card = document.createElement('div');
      card.className = 'pg-helix-row-card';
      card.dataset.rowIdx = String(i);
      card.innerHTML = `
        <div class="pg-helix-row-head">
          <div class="pg-helix-row-left">
            <span class="pg-lb-row-grip" draggable="true" data-row-drag="${i}" title="Arrastrar fila">⋮⋮</span>
            <input type="text" class="pg-helix-row-title" data-rn="${i}" value="${row.name || ''}" />
          </div>
          <div class="pg-helix-row-tools">
            <button type="button" class="pg-helix-icon-btn" data-open-grid="${i}" title="Distribución de columnas">${gridIconSvg}</button>
            <button type="button" class="pg-helix-icon-btn" data-open-row="${i}" title="Ajustes de fila">${slidersIconSvg}</button>
            ${hasComponent ? '' : `<button type="button" class="pg-helix-icon-btn is-del" data-rdel="${i}" title="Eliminar fila">${trashIconSvg}</button>`}
          </div>
        </div>
        <div class="pg-helix-cols-grid" style="grid-template-columns:${fracs.map((f) => f + 'fr').join(' ')}">${colsHtml}</div>`;

      // Drag & Drop de Fila completa
      const rowGrip = card.querySelector('[data-row-drag]');
      rowGrip.addEventListener('dragstart', (e) => {
        e.stopPropagation();
        draggedLbRowIdx = i;
        draggedLbCol = null;
        card.classList.add('is-dragging');
        if (e.dataTransfer) {
          e.dataTransfer.effectAllowed = 'move';
          e.dataTransfer.setData('text/plain', 'row:' + i);
        }
      });
      rowGrip.addEventListener('dragend', () => {
        card.classList.remove('is-dragging');
        draggedLbRowIdx = -1;
        lList.querySelectorAll('.pg-helix-row-card').forEach((c) => c.classList.remove('is-drop-before', 'is-drop-after'));
      });
      card.addEventListener('dragover', (e) => {
        if (draggedLbRowIdx === -1 || draggedLbRowIdx === i) return;
        e.preventDefault();
        const rect = card.getBoundingClientRect();
        const isTop = (e.clientY - rect.top) < rect.height * 0.5;
        card.classList.toggle('is-drop-before', isTop);
        card.classList.toggle('is-drop-after', !isTop);
      });
      card.addEventListener('dragleave', (e) => {
        if (e.relatedTarget && card.contains(e.relatedTarget)) return;
        card.classList.remove('is-drop-before', 'is-drop-after');
      });
      card.addEventListener('drop', (e) => {
        if (draggedLbRowIdx === -1 || draggedLbRowIdx === i) return;
        e.preventDefault();
        e.stopPropagation();
        const rect = card.getBoundingClientRect();
        const isTop = (e.clientY - rect.top) < rect.height * 0.5;
        card.classList.remove('is-drop-before', 'is-drop-after');
        const [movedRow] = lData.splice(draggedLbRowIdx, 1);
        let insertIdx = i > draggedLbRowIdx ? i - 1 : i;
        if (!isTop) insertIdx += 1;
        lData.splice(Math.max(0, Math.min(lData.length, insertIdx)), 0, movedRow);
        draggedLbRowIdx = -1;
        rndLayout();
        pushHistory();
      });

      // Drag & Drop de Columnas entre cualquier fila
      card.querySelectorAll('[data-col-drag]').forEach((colPill) => {
        colPill.addEventListener('dragstart', (e) => {
          e.stopPropagation();
          const [ri, ci] = colPill.dataset.colDrag.split(':').map(Number);
          draggedLbCol = { rowIdx: ri, colIdx: ci };
          draggedLbRowIdx = -1;
          colPill.classList.add('is-dragging');
          if (e.dataTransfer) {
            e.dataTransfer.effectAllowed = 'move';
            e.dataTransfer.setData('text/plain', 'col:' + ri + ':' + ci);
          }
        });
        colPill.addEventListener('dragend', () => {
          colPill.classList.remove('is-dragging');
          draggedLbCol = null;
          lList.querySelectorAll('.pg-helix-col-pill').forEach((b) => b.classList.remove('is-col-drop-target'));
        });
        colPill.addEventListener('dragover', (e) => {
          if (!draggedLbCol) return;
          const [ti, tci] = colPill.dataset.colDrag.split(':').map(Number);
          if (draggedLbCol.rowIdx === ti && draggedLbCol.colIdx === tci) return;
          e.preventDefault();
          e.stopPropagation();
          colPill.classList.add('is-col-drop-target');
        });
        colPill.addEventListener('dragleave', (e) => {
          if (e.relatedTarget && colPill.contains(e.relatedTarget)) return;
          colPill.classList.remove('is-col-drop-target');
        });
        colPill.addEventListener('drop', (e) => {
          if (!draggedLbCol) return;
          e.preventDefault();
          e.stopPropagation();
          colPill.classList.remove('is-col-drop-target');
          const [ti, tci] = colPill.dataset.colDrag.split(':').map(Number);
          const { rowIdx: si, colIdx: sci } = draggedLbCol;
          draggedLbCol = null;
          if (si === ti && sci === tci) return;
          const tmp = lData[si].columns[sci];
          lData[si].columns[sci] = lData[ti].columns[tci];
          lData[ti].columns[tci] = tmp;
          rndLayout();
          pushHistory();
        });
      });

      lList.appendChild(card);
    });

    lList.querySelectorAll('[data-rn]').forEach((e) => e.addEventListener('input', () => { lData[Number(e.dataset.rn)].name = e.value; lJson.value = JSON.stringify(lData); }));
    lList.querySelectorAll('[data-open-grid]').forEach((b) => b.addEventListener('click', () => openGridPickerModal(Number(b.dataset.openGrid))));
    lList.querySelectorAll('[data-open-row]').forEach((b) => b.addEventListener('click', () => openInspector('row', Number(b.dataset.openRow))));
    lList.querySelectorAll('[data-open-col]').forEach((b) => b.addEventListener('click', () => { const [ri, ci] = b.dataset.openCol.split(':').map(Number); openInspector('col', ri, ci); }));
    lList.querySelectorAll('[data-rdel]').forEach((b) => b.addEventListener('click', () => { lData.splice(Number(b.dataset.rdel), 1); rndLayout(); pushHistory(); fitDrawerToViewport(); }));
    lJson.value = JSON.stringify(lData);
    applyLiveLayoutStyles();
  };
  rndLayout();

  document.getElementById('pg-add-layout-row').addEventListener('click', () => {
    lData.push({ name: 'Nueva Fila ' + (lData.length + 1), cols: '6+6', container: 'container', htmlTag: 'section', bgMode: 'solid', bg: '#ffffff', textColor: '#1e293b', padTop: 24, padRight: 0, padBottom: 24, padLeft: 0, marginTop: 0, marginBottom: 0, borderWidth: 0, borderStyle: 'solid', borderColor: '#cbd5e1', radius: 0, shadow: 'none', columns: [{ title: 'bottom1', contentType: 'position', position: 'bottom-a' }, { title: 'bottom2', contentType: 'position', position: 'bottom-b' }] });
    rndLayout();
    pushHistory();
    fitDrawerToViewport();
  });

  // ==================== 9. BLOG BUILDER (DIRECTO SOBRE LA PLANTILLA ACTIVA) ====================
  const blogRowsEl = document.getElementById('pg-blog-rows-list');
  const blogJsonEl = document.getElementById('pg-blog-builder-json');
  let blogRows = [];
  try { blogRows = JSON.parse(params.blog_builder_json || '[]'); } catch (e) {}
  if (!Array.isArray(blogRows) || blogRows.length === 0) {
    blogRows = [
      { name: 'Artículo Destacado', type: 'articles', cols: 1, count: 1, imageSize: 'large', imagePosition: 'top', showImage: 1, showTitle: 1, showMeta: 1, showExcerpt: 1, showTags: 1, showReadmore: 1, readmoreText: 'Leer más…', bg: '#ffffff', textColor: '#1e293b', borderWidth: 0, borderColor: '#e2e8f0', radius: 12, padding: 0, marginBottom: 28 },
      { name: 'Rejilla de Artículos', type: 'articles', cols: 3, count: 6, imageSize: 'medium', imagePosition: 'top', showImage: 1, showTitle: 1, showMeta: 1, showExcerpt: 1, showTags: 1, showReadmore: 1, readmoreText: 'Leer más…', bg: '#ffffff', textColor: '#1e293b', borderWidth: 0, borderColor: '#e2e8f0', radius: 12, padding: 0, marginBottom: 28 }
    ];
  }

  const moduleHtmlCache = {};
  const fetchModulePreviewHtml = (moduleId) => {
    if (!moduleId) return Promise.resolve('');
    if (moduleHtmlCache[moduleId] !== undefined) return Promise.resolve(moduleHtmlCache[moduleId]);
    const fd = new FormData();
    fd.append('pg_action', 'render_module_preview');
    fd.append('module_id', String(moduleId));
    return postAjax(fd).then((res) => {
      moduleHtmlCache[moduleId] = (res && res.html) ? String(res.html).trim() : '';
      return moduleHtmlCache[moduleId];
    });
  };

  let nativeCardsSnapshot = null;

  const styleCardFromRowConfig = (cardEl, rCfg) => {
    const pos = rCfg.imagePosition || 'top';
    cardEl.classList.add('pg-blog-card');
    cardEl.classList.remove('pg-card-img--top', 'pg-card-img--left', 'pg-card-img--right', 'pg-card-img--bottom', 'pg-card-img--cover');
    cardEl.classList.add('pg-card-img--' + pos);

    const mediaEl = cardEl.querySelector('.item-image, .pg-injected-blog-img, .pg-blog-card__media');
    if (mediaEl) {
      const wantImg = Number(rCfg.showImage ?? 1) !== 0;
      mediaEl.hidden = !wantImg;
      const imgTag = mediaEl.querySelector('img');
      if (imgTag) {
        const sizeKey = rCfg.imageSize ? ('img' + rCfg.imageSize.charAt(0).toUpperCase() + rCfg.imageSize.slice(1)) : '';
        const chosenSrc = (sizeKey && cardEl.dataset[sizeKey]) || cardEl.dataset.imgFallback || cardEl.dataset.imgLarge || cardEl.dataset.imgMedium || cardEl.dataset.imgSmall || imgTag.getAttribute('src') || '';
        if (chosenSrc) imgTag.src = chosenSrc;
      }
    }
    const metaEl = cardEl.querySelector('.article-info, .pg-blog-card__meta');
    if (metaEl) metaEl.hidden = Number(rCfg.showMeta ?? 1) !== 1;
    const titleEl = cardEl.querySelector('.page-header, .pg-blog-card__title');
    if (titleEl) titleEl.hidden = Number(rCfg.showTitle ?? 1) !== 1;
    const exEl = cardEl.querySelector('.item-content > p:not(.readmore), .com-content-category-blog__item > p:not(.readmore), .pg-blog-card__excerpt');
    if (exEl) exEl.hidden = Number(rCfg.showExcerpt ?? 1) !== 1;
    const tagsEl = cardEl.querySelector('.tags, .pg-blog-card__tags');
    if (tagsEl) tagsEl.hidden = Number(rCfg.showTags ?? 1) !== 1;
    const footEl = cardEl.querySelector('.readmore, .pg-blog-card__footer');
    if (footEl) {
      footEl.hidden = Number(rCfg.showReadmore ?? 1) !== 1;
      const btnEl = footEl.querySelector('a, .pg-blog-card__btn');
      if (btnEl && rCfg.readmoreText) btnEl.textContent = rCfg.readmoreText;
    }
  };

  const renderModuleIdsIntoSlot = (slotEl, rCfg) => {
    const ids = Array.isArray(rCfg.moduleIds) && rCfg.moduleIds.length > 0
      ? rCfg.moduleIds.map(Number).filter(Boolean)
      : (rCfg.moduleId ? [Number(rCfg.moduleId)] : []);
    if (ids.length === 0) {
      slotEl.innerHTML = '';
      slotEl.hidden = true;
      return;
    }
    slotEl.hidden = false;
    slotEl.innerHTML = '';
    let renderedAny = 0;
    Promise.all(ids.map((mid) => fetchModulePreviewHtml(mid))).then((htmlList) => {
      slotEl.innerHTML = '';
      htmlList.forEach((html) => {
        if (html && html.trim() !== '') {
          renderedAny++;
          const itemWrap = document.createElement('div');
          itemWrap.className = 'pg-blog-mod-item';
          itemWrap.innerHTML = html;
          slotEl.appendChild(itemWrap);
        }
      });
      if (renderedAny === 0) {
        slotEl.hidden = true;
      }
    });
  };

  const applyLiveBlogPreview = () => {
    if (document.body && ((document.body.classList.contains('com-pgbuilder') || document.body.classList.contains('com-sppagebuilder')) || document.body.classList.contains('view-article'))) {
      return;
    }

    const pagEl = document.getElementById('pg-blog-pagination-type');
    const searchChk = document.getElementById('pg-blog-show-search');
    const catsChk = document.getElementById('pg-blog-show-cats');

    const pagType = (pagEl && pagEl.value) ? pagEl.value : 'numbers';
    const showSearch = searchChk ? searchChk.checked : true;
    const showCats = catsChk ? catsChk.checked : true;

    const cardBgEl = document.getElementById('pg-blog-card-bg');
    const cardBcEl = document.getElementById('pg-blog-card-bc');
    const cardBwEl = document.getElementById('pg-blog-card-bw');
    const cardRadEl = document.getElementById('pg-blog-card-rad');
    const cardPadEl = document.getElementById('pg-blog-card-pad');
    const gridGapEl = document.getElementById('pg-blog-grid-gap');
    if (cardBgEl) root.style.setProperty('--pg-blog-card-bg', cardBgEl.value);
    if (cardBcEl) root.style.setProperty('--pg-blog-card-bc', cardBcEl.value);
    if (cardBwEl) root.style.setProperty('--pg-blog-card-bw', cardBwEl.value + 'px');
    if (cardRadEl) root.style.setProperty('--pg-blog-card-radius', cardRadEl.value + 'px');
    if (cardPadEl) root.style.setProperty('--pg-blog-card-padding', cardPadEl.value + 'px');
    if (gridGapEl) root.style.setProperty('--pg-blog-gap', gridGapEl.value + 'px');
    const bTitColLive = gv('pg-blog-title-col', '');
    const bTitHovLive = gv('pg-blog-title-hov', '');
    if (bTitColLive) root.style.setProperty('--pg-blog-title-color', bTitColLive);
    else root.style.removeProperty('--pg-blog-title-color');
    if (bTitHovLive) root.style.setProperty('--pg-blog-title-hover', bTitHovLive);
    else root.style.removeProperty('--pg-blog-title-hover');
    root.style.setProperty('--pg-blog-title-deco', gc('pg-blog-title-ul') ? 'underline' : 'none');
    root.style.setProperty('--pg-pag-bg', gv('pg-blog-pag-bg', '#ffffff'));
    root.style.setProperty('--pg-pag-text', gv('pg-blog-pag-text', '#1e293b'));
    root.style.setProperty('--pg-pag-bc', gv('pg-blog-pag-bc', '#cbd5e1'));
    root.style.setProperty('--pg-pag-active-bg', gv('pg-blog-pag-act-bg', '#43658B'));
    root.style.setProperty('--pg-pag-active-text', gv('pg-blog-pag-act-txt', '#ffffff'));
    root.style.setProperty('--pg-pag-active-bc', gv('pg-blog-pag-act-bc', '#43658B'));
    root.style.setProperty('--pg-pag-hover-bg', gv('pg-blog-pag-hov-bg', '#f8fafc'));
    root.style.setProperty('--pg-pag-hover-text', gv('pg-blog-pag-hov-txt', '#43658B'));
    root.style.setProperty('--pg-ext-link-color', gv('pg-ext-links-col', '#43658B'));
    root.style.setProperty('--pg-ext-link-hover', gv('pg-ext-links-hov', '#2b4563'));
    root.style.setProperty('--pg-catlist-bg', gv('pg-catlist-card-bg', '#ffffff'));
    root.style.setProperty('--pg-catlist-bc', gv('pg-catlist-card-bc', '#e2e8f0'));
    root.style.setProperty('--pg-catlist-accent', gv('pg-catlist-accent', '#43658B'));
    root.style.setProperty('--pg-catlist-icon-bg', gv('pg-catlist-icon-bg', '#eef3f8'));
    root.style.setProperty('--pg-catlist-radius', gv('pg-catlist-rad', '12') + 'px');
    root.style.setProperty('--pg-catlist-pad', gv('pg-catlist-pad', '20') + 'px');
    if (document.body) {
      document.body.classList.toggle('pg-ext-links--underline', gc('pg-ext-links-ul'));
    }

    const rmStyleVal = gv('pg-blog-rm-style', 'solid');
    const rmArrowOn = gc('pg-blog-rm-arrow');
    const rmCustomBox = document.getElementById('pg-blog-rm-custom-box');
    if (rmCustomBox) rmCustomBox.style.display = rmStyleVal === 'custom' ? 'flex' : 'none';
    if (document.body) {
      document.body.classList.remove('pg-rm-style--solid', 'pg-rm-style--pill', 'pg-rm-style--outline', 'pg-rm-style--soft', 'pg-rm-style--link', 'pg-rm-style--gradient', 'pg-rm-style--custom');
      document.body.classList.add('pg-rm-style--' + rmStyleVal);
      document.body.classList.toggle('pg-rm-arrow', rmArrowOn);
    }
    if (rmStyleVal === 'custom') {
      root.style.setProperty('--pg-rm-bg', gv('pg-blog-rm-bg', '#43658B'));
      root.style.setProperty('--pg-rm-text', gv('pg-blog-rm-text', '#ffffff'));
      root.style.setProperty('--pg-rm-bc', gv('pg-blog-rm-bc', '#43658B'));
      root.style.setProperty('--pg-rm-bg-hover', gv('pg-blog-rm-bg-hov', '#324e6e'));
      root.style.setProperty('--pg-rm-text-hover', gv('pg-blog-rm-text-hov', '#ffffff'));
      root.style.setProperty('--pg-rm-bc-hover', gv('pg-blog-rm-bc-hov', '#324e6e'));
      root.style.setProperty('--pg-rm-bw', gv('pg-blog-rm-bw', '1') + 'px');
      root.style.setProperty('--pg-rm-radius', gv('pg-blog-rm-rad', '8') + 'px');
      root.style.setProperty('--pg-rm-py', gv('pg-blog-rm-py', '8') + 'px');
      root.style.setProperty('--pg-rm-px', gv('pg-blog-rm-px', '16') + 'px');
      root.style.setProperty('--pg-rm-size', gv('pg-blog-rm-size', '14') + 'px');
      root.style.setProperty('--pg-rm-weight', gv('pg-blog-rm-weight', '600'));
      root.style.setProperty('--pg-rm-transform', gv('pg-blog-rm-transform', 'none'));
    } else {
      ['--pg-rm-bg', '--pg-rm-text', '--pg-rm-bc', '--pg-rm-bg-hover', '--pg-rm-text-hover', '--pg-rm-bc-hover', '--pg-rm-bw', '--pg-rm-radius', '--pg-rm-py', '--pg-rm-px', '--pg-rm-size', '--pg-rm-weight', '--pg-rm-transform'].forEach((prop) => root.style.removeProperty(prop));
    }

    const tagsStyleVal = gv('pg-tags-style', 'pill');
    if (document.body) {
      document.body.classList.remove('pg-tags-style--pill', 'pg-tags-style--badge', 'pg-tags-style--outline', 'pg-tags-style--hash');
      document.body.classList.add('pg-tags-style--' + tagsStyleVal);
    }
    root.style.setProperty('--pg-tag-bg', gv('pg-tags-bg', '#eef3f8'));
    root.style.setProperty('--pg-tag-text', gv('pg-tags-text', '#43658B'));
    root.style.setProperty('--pg-tag-bc', gv('pg-tags-bc', '#cbd5e1'));
    root.style.setProperty('--pg-tag-bg-hover', gv('pg-tags-bg-hov', '#43658B'));
    root.style.setProperty('--pg-tag-text-hover', gv('pg-tags-text-hov', '#ffffff'));
    root.style.setProperty('--pg-tag-bw', gv('pg-tags-bw', '1') + 'px');
    root.style.setProperty('--pg-tag-radius', gv('pg-tags-rad', '999') + 'px');
    root.style.setProperty('--pg-tag-py', gv('pg-tags-py', '4') + 'px');
    root.style.setProperty('--pg-tag-px', gv('pg-tags-px', '11') + 'px');
    root.style.setProperty('--pg-tag-size', gv('pg-tags-size', '12') + 'px');
    root.style.setProperty('--pg-tag-weight', gv('pg-tags-weight', '600'));
    root.style.setProperty('--pg-tag-gap', gv('pg-tags-gap', '6') + 'px');
    root.style.setProperty('--pg-tag-transform', gv('pg-tags-transform', 'none'));

    const syncAllPaginations = () => {
      let pagStyle = document.getElementById('pg-live-pagination-css');
      if (!pagStyle) {
        pagStyle = document.createElement('style');
        pagStyle.id = 'pg-live-pagination-css';
        document.head.appendChild(pagStyle);
      }
      pagStyle.textContent = `
        body.pg-enabled .pg-blog-pagination,
        body.pg-enabled .com-content-category-blog__pagination { margin-top: 2rem; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: .5rem; width: 100%; }
        body.pg-enabled .pg-blog-pagination .pagination { display: flex; flex-wrap: wrap; align-items: center; justify-content: center; gap: 6px; margin: 0; padding: 0; list-style: none; }
        body.pg-enabled .pg-blog-pagination.pg-blog-pag--numbers .pagination .page-item .page-link,
        body.pg-enabled .pg-blog-pagination.pg-blog-pag--numbers .pagination .page-item:first-child .page-link,
        body.pg-enabled .pg-blog-pagination.pg-blog-pag--numbers .pagination .page-item:last-child .page-link { border-radius: 6px; padding: .45rem .85rem; border: 1px solid #cbd5e1; color: var(--pg-text, #1e293b); background-color: #ffffff; box-shadow: none; }
        body.pg-enabled .pg-blog-pagination.pg-blog-pag--numbers .pagination .page-item.active .page-link { background-color: var(--pg-primary, #43658B); border-color: var(--pg-primary, #43658B); color: #ffffff; }
        body.pg-enabled .pg-blog-pagination.pg-blog-pag--pills .pagination { gap: 8px; }
        body.pg-enabled .pg-blog-pagination.pg-blog-pag--pills .pagination .page-item .page-link,
        body.pg-enabled .pg-blog-pagination.pg-blog-pag--pills .pagination .page-item:first-child .page-link,
        body.pg-enabled .pg-blog-pagination.pg-blog-pag--pills .pagination .page-item:last-child .page-link { border-radius: 999px; padding: .45rem 1rem; border: 1.5px solid #cbd5e1; background-color: #ffffff; color: var(--pg-text, #1e293b); font-weight: 600; }
        body.pg-enabled .pg-blog-pagination.pg-blog-pag--pills .pagination .page-item.active .page-link { background-color: var(--pg-primary, #43658B); border-color: var(--pg-primary, #43658B); color: #ffffff; box-shadow: 0 3px 10px rgba(67, 101, 139, .25); }
        body.pg-enabled .pg-blog-pagination.pg-blog-pag--minimal .pagination { gap: 14px; }
        body.pg-enabled .pg-blog-pagination.pg-blog-pag--minimal .pagination .page-item { display: none; }
        body.pg-enabled .pg-blog-pagination.pg-blog-pag--minimal .pagination .page-item:first-child,
        body.pg-enabled .pg-blog-pagination.pg-blog-pag--minimal .pagination .page-item:nth-child(2),
        body.pg-enabled .pg-blog-pagination.pg-blog-pag--minimal .pagination .page-item:nth-last-child(2),
        body.pg-enabled .pg-blog-pagination.pg-blog-pag--minimal .pagination .page-item:last-child { display: inline-flex; }
        body.pg-enabled .pg-blog-pagination.pg-blog-pag--minimal .pagination .page-item .page-link,
        body.pg-enabled .pg-blog-pagination.pg-blog-pag--minimal .pagination .page-item:first-child .page-link,
        body.pg-enabled .pg-blog-pagination.pg-blog-pag--minimal .pagination .page-item:last-child .page-link { border-radius: 8px; padding: .5rem 1.15rem; border: 1.5px solid var(--pg-primary, #43658B); background-color: #ffffff; color: var(--pg-primary, #43658B); font-weight: 700; }
        body.pg-enabled .pg-blog-pagination.pg-blog-pag--minimal .pagination .page-item.disabled .page-link { border-color: #cbd5e1; color: #94a3b8; background-color: #f8fafc; }
        body.pg-enabled .pg-blog-pagination.pg-blog-pag--compact .pagination { gap: 2px; border-bottom: 1px solid #e2e8f0; padding-bottom: 4px; }
        body.pg-enabled .pg-blog-pagination.pg-blog-pag--compact .pagination .page-item .page-link,
        body.pg-enabled .pg-blog-pagination.pg-blog-pag--compact .pagination .page-item:first-child .page-link,
        body.pg-enabled .pg-blog-pagination.pg-blog-pag--compact .pagination .page-item:last-child .page-link { border: none; background-color: transparent; border-radius: 0; padding: .4rem .75rem; color: #64748b; font-weight: 600; border-bottom: 2.5px solid transparent; }
        body.pg-enabled .pg-blog-pagination.pg-blog-pag--compact .pagination .page-item.active .page-link { color: var(--pg-primary, #43658B); font-weight: 800; border-bottom-color: var(--pg-primary, #43658B); }
      `;
      const pagTargets = Array.from(document.querySelectorAll('.pg-blog-pagination, .com-content-category-blog__pagination, .pagination__wrapper, nav[aria-label*="Pagin"]'));
      pagTargets.forEach((pEl) => {
        if (pEl.closest('#pg-fw-studio')) return;
        pEl.classList.add('pg-blog-pagination');
        pEl.classList.remove('pg-blog-pag--numbers', 'pg-blog-pag--pills', 'pg-blog-pag--minimal', 'pg-blog-pag--compact');
        pEl.classList.add('pg-blog-pag--' + pagType);
      });
    };

    const findNativeBlogContainer = () => {
      const selectors = [
        '.com-content-category-blog',
        '.blog-featured',
        '.com-content-featured',
        '.com-content-category',
        '.com-content-articles',
        '#sp-component .blog',
        'main .blog',
        '#sp-component .article-list',
        'main .article-list'
      ];
      for (const sel of selectors) {
        const candidates = Array.from(document.querySelectorAll(sel));
        for (const el of candidates) {
          if (el.closest('#pg-fw-studio')) continue;
          if (el.querySelector('header.header, header#sp-header, .pg-header-bar')) continue;
          return el;
        }
      }
      return null;
    };

    const nativeBlog = findNativeBlogContainer();
    if (!nativeBlog) {
      syncAllPaginations();
      return;
    }

    if (!nativeCardsSnapshot) {
      const rawCards = Array.from(nativeBlog.querySelectorAll('.com-content-category-blog__item, .blog-item, .sppb-addon-article'));
      if (rawCards.length > 0) {
        nativeCardsSnapshot = rawCards.map((c) => {
          const clone = c.cloneNode(true);
          clone.classList.remove('pg-card-img--top', 'pg-card-img--left', 'pg-card-img--right', 'pg-card-img--bottom', 'pg-card-img--cover');
          return clone;
        });
      }
    }

    if (!nativeCardsSnapshot || nativeCardsSnapshot.length === 0) {
      syncAllPaginations();
      return;
    }

    // Barra de búsqueda y filtro de categorías
    let toolbar = nativeBlog.querySelector('#pg-blog-toolbar');
    if (!toolbar) {
      toolbar = document.createElement('div');
      toolbar.id = 'pg-blog-toolbar';
      toolbar.className = 'pg-blog-toolbar';
      toolbar.setAttribute('role', 'search');
      toolbar.innerHTML = `
        <div class="pg-blog-toolbar__search" id="pg-blog-search-wrap">
          <label for="pg-blog-search-input" class="visually-hidden">Buscar artículos</label>
          <input type="search" id="pg-blog-search-input" class="pg-blog-input" placeholder="Buscar artículos por título o palabra clave..." />
        </div>`;
      const pagNode = nativeBlog.querySelector('.com-content-category-blog__pagination, .pagination__wrapper, .pg-blog-pagination');
      const itemsWrap = nativeBlog.querySelector('#pg-blog-rows-container, .com-content-category-blog__leading, .com-content-category-blog__items, .blog-items');
      if (itemsWrap && itemsWrap.parentNode) {
        itemsWrap.parentNode.insertBefore(toolbar, itemsWrap);
      } else if (pagNode && pagNode.parentNode) {
        pagNode.parentNode.insertBefore(toolbar, pagNode);
      } else {
        nativeBlog.prepend(toolbar);
      }
    }
    const searchWrap = toolbar.querySelector('#pg-blog-search-wrap');
    const catsWrap = toolbar.querySelector('#pg-blog-cats-wrap');
    toolbar.hidden = (!showSearch && !showCats);
    if (searchWrap) searchWrap.hidden = !showSearch;
    if (catsWrap) catsWrap.hidden = !showCats;

    // Contenedor de filas #pg-blog-rows-container dentro del blog nativo
    let rowsContainer = nativeBlog.querySelector('#pg-blog-rows-container');
    if (!rowsContainer) {
      rowsContainer = document.createElement('div');
      rowsContainer.id = 'pg-blog-rows-container';
      rowsContainer.className = 'pg-native-blog-builder';

      const leadingWrap = nativeBlog.querySelector('.com-content-category-blog__leading, .items-leading');
      const itemsWrap = nativeBlog.querySelector('.com-content-category-blog__items, .blog-items, .items-row');
      if (leadingWrap && itemsWrap) {
        leadingWrap.replaceWith(rowsContainer);
        itemsWrap.remove();
      } else if (itemsWrap) {
        itemsWrap.replaceWith(rowsContainer);
      } else if (leadingWrap) {
        leadingWrap.replaceWith(rowsContainer);
      } else {
        const pagNode = nativeBlog.querySelector('.com-content-category-blog__pagination, .pagination__wrapper, .pg-blog-pagination');
        if (pagNode && pagNode.parentNode) {
          pagNode.parentNode.insertBefore(rowsContainer, pagNode);
        } else {
          nativeBlog.appendChild(rowsContainer);
        }
      }
    }

    const maxPerPage = Math.max(1, Number(gv('pg-blog-items-per-page', '9')) || 9);
    const allCards = nativeCardsSnapshot.map((c) => c.cloneNode(true)).slice(0, maxPerPage);
    rowsContainer.innerHTML = '';
    let ptr = 0;

    blogRows.forEach((rCfg, idx) => {
      const rDiv = document.createElement('div');
      rDiv.style.backgroundColor = rCfg.bg || 'transparent';
      rDiv.style.border = (rCfg.borderWidth || 0) > 0 ? `${rCfg.borderWidth}px solid ${rCfg.borderColor || '#cbd5e1'}` : 'none';
      rDiv.style.borderRadius = (rCfg.radius || 0) + 'px';
      rDiv.style.padding = (rCfg.padding || 0) + 'px';
      rDiv.style.marginBottom = (rCfg.marginBottom ?? 28) + 'px';

      if (rCfg.type === 'module') {
        const mCols = Math.max(1, Math.min(4, Number(rCfg.modCols) || 1));
        rDiv.className = 'pg-blog-module-slot pg-blog-row-' + (idx + 1) + ' pg-blog-cols-' + mCols;
        rowsContainer.appendChild(rDiv);
        renderModuleIdsIntoSlot(rDiv, rCfg);
      } else {
        const cols = Math.max(1, Math.min(4, Number(rCfg.cols) || 3));
        const cnt = Math.max(0, Number(rCfg.count ?? 3));
        if (cnt === 0) return;
        rDiv.className = 'pg-blog-row pg-blog-row-' + (idx + 1) + ' pg-blog-grid pg-blog-cols-' + cols;
        allCards.slice(ptr, ptr + cnt).forEach((c) => { styleCardFromRowConfig(c, rCfg); rDiv.appendChild(c); });
        ptr += cnt;
        rowsContainer.appendChild(rDiv);
      }
    });

    if (ptr < allCards.length) {
      const restDiv = document.createElement('div');
      restDiv.className = 'pg-blog-row pg-blog-grid pg-blog-cols-3';
      allCards.slice(ptr).forEach((c) => {
        c.classList.add('pg-blog-card', 'pg-card-img--top');
        restDiv.appendChild(c);
      });
      rowsContainer.appendChild(restDiv);
    }

    syncAllPaginations();
  };

  const syncBlogJson = () => {
    if (blogJsonEl) blogJsonEl.value = JSON.stringify(blogRows);
    applyLiveBlogPreview();
  };

  const renderBlogBuilder = () => {
    if (!blogRowsEl) return;
    blogRowsEl.innerHTML = '';

    blogRows.forEach((row, idx) => {
      const card = document.createElement('div');
      card.className = 'pg-row-card';
      const isMod = row.type === 'module';

      const posOptions = positions.map((p) => `<option value="${p}" ${p === row.modulePosition ? 'selected' : ''}>${p}</option>`).join('');
      const selectedIds = Array.isArray(row.moduleIds) && row.moduleIds.length > 0
        ? row.moduleIds.map(Number)
        : (row.moduleId ? [Number(row.moduleId)] : []);

      const modSelectOptions = '<option value="">-- Añadir módulo --</option>'
        + siteModules.map((m) => `<option value="${m.id}">${m.title} (${m.module})</option>`).join('');

      const chipsHtml = selectedIds.map((mid) => {
        const found = siteModules.find((m) => Number(m.id) === mid);
        const label = found ? found.title : ('Módulo #' + mid);
        return `<span class="pg-mod-chip">${label} <button type="button" data-br-mrem="${idx}:${mid}" title="Quitar módulo">×</button></span>`;
      }).join('');

      const modMode = row.moduleMode || 'id';

      const specificBody = isMod
        ? `<div class="pg-field-row">
            <div class="pg-field"><label>Origen de módulos</label><select data-br-mmode="${idx}"><option value="id" ${modMode === 'id' ? 'selected' : ''}>Por Título (1 o varios)</option><option value="position" ${modMode === 'position' ? 'selected' : ''}>Por Posición</option></select></div>
            <div class="pg-field"><label>Columnas de módulos</label><select data-br-mcols="${idx}"><option value="1" ${Number(row.modCols || 1) === 1 ? 'selected' : ''}>1 Columna</option><option value="2" ${Number(row.modCols) === 2 ? 'selected' : ''}>2 Columnas</option><option value="3" ${Number(row.modCols) === 3 ? 'selected' : ''}>3 Columnas</option><option value="4" ${Number(row.modCols) === 4 ? 'selected' : ''}>4 Columnas</option></select></div>
          </div>
          ${modMode === 'id'
            ? `<div class="pg-field"><label>Seleccionar módulo para añadir</label><select data-br-madd="${idx}">${modSelectOptions}</select><div class="pg-selected-mods-chips">${chipsHtml}</div></div>`
            : `<div class="pg-field"><label>Posición de plantilla</label><select data-br-pos="${idx}">${posOptions}</select></div>`}`
        : `<div class="pg-field-row">
            <div class="pg-field"><label>Columnas por fila</label><select data-br-cols="${idx}"><option value="1" ${Number(row.cols) === 1 ? 'selected' : ''}>1 Columna</option><option value="2" ${Number(row.cols) === 2 ? 'selected' : ''}>2 Columnas</option><option value="3" ${Number(row.cols) === 3 ? 'selected' : ''}>3 Columnas</option><option value="4" ${Number(row.cols) === 4 ? 'selected' : ''}>4 Columnas</option></select></div>
            <div class="pg-field"><label>Nº Artículos (0 = ocultar)</label><input type="number" data-br-count="${idx}" value="${row.count ?? 3}" min="0" max="24" /></div>
          </div>
          <div class="pg-field-row">
            <div class="pg-field"><label>Posición Imagen</label><select data-br-imgpos="${idx}"><option value="top" ${(row.imagePosition || 'top') === 'top' ? 'selected' : ''}>Arriba</option><option value="left" ${row.imagePosition === 'left' ? 'selected' : ''}>Izquierda</option><option value="right" ${row.imagePosition === 'right' ? 'selected' : ''}>Derecha</option><option value="bottom" ${row.imagePosition === 'bottom' ? 'selected' : ''}>Debajo</option><option value="cover" ${row.imagePosition === 'cover' ? 'selected' : ''}>Fondo (Cover)</option></select></div>
            <div class="pg-field"><label>Copia Imagen</label><select data-br-img="${idx}"><option value="small" ${row.imageSize === 'small' ? 'selected' : ''}>Small</option><option value="thumbnail" ${row.imageSize === 'thumbnail' ? 'selected' : ''}>Thumbnail</option><option value="medium" ${row.imageSize === 'medium' ? 'selected' : ''}>Medium</option><option value="large" ${row.imageSize === 'large' ? 'selected' : ''}>Large</option></select></div>
          </div>
          <div class="pg-field"><label>Texto botón Leer más</label><input type="text" data-br-rmtxt="${idx}" value="${row.readmoreText || 'Leer más…'}" /></div>
          <div class="pg-field"><label>Elementos visibles</label><div class="pg-toggle-pills"><label class="pg-pill-check"><input type="checkbox" data-br-chk="showImage:${idx}" ${Number(row.showImage ?? 1) === 1 ? 'checked' : ''} /> Imagen</label><label class="pg-pill-check"><input type="checkbox" data-br-chk="showTitle:${idx}" ${Number(row.showTitle ?? 1) === 1 ? 'checked' : ''} /> Título</label><label class="pg-pill-check"><input type="checkbox" data-br-chk="showMeta:${idx}" ${Number(row.showMeta ?? 1) === 1 ? 'checked' : ''} /> Meta</label><label class="pg-pill-check"><input type="checkbox" data-br-chk="showExcerpt:${idx}" ${Number(row.showExcerpt ?? 1) === 1 ? 'checked' : ''} /> Resumen</label><label class="pg-pill-check"><input type="checkbox" data-br-chk="showTags:${idx}" ${Number(row.showTags ?? 1) === 1 ? 'checked' : ''} /> Etiquetas</label><label class="pg-pill-check"><input type="checkbox" data-br-chk="showReadmore:${idx}" ${Number(row.showReadmore ?? 1) === 1 ? 'checked' : ''} /> Leer más</label></div></div>`;

      card.innerHTML = `<div class="pg-row-card__top"><input type="text" class="pg-row-name-input" data-br-name="${idx}" value="${row.name || ''}" /><div class="pg-row-actions"><button type="button" class="pg-icon-mini" data-br-up="${idx}">↑</button><button type="button" class="pg-icon-mini" data-br-down="${idx}">↓</button><button type="button" class="pg-icon-mini" data-br-del="${idx}">✕</button></div></div>${specificBody}<div class="pg-color-grid"><label class="pg-color-item"><span>Fondo Fila</span><input type="color" data-br-bg="${idx}" value="${row.bg || '#ffffff'}" /></label><label class="pg-color-item"><span>Color Borde</span><input type="color" data-br-bc="${idx}" value="${row.borderColor || '#cbd5e1'}" /></label></div><div class="pg-field-row"><div class="pg-field"><label>Grosor Borde (px)</label><input type="number" data-br-bw="${idx}" value="${row.borderWidth || 0}" min="0" max="10" /></div><div class="pg-field"><label>Margen Inferior (px)</label><input type="number" data-br-mb="${idx}" value="${row.marginBottom ?? 28}" min="0" max="96" /></div></div>`;
      blogRowsEl.appendChild(card);
    });

    blogRowsEl.querySelectorAll('[data-br-name]').forEach((e) => e.addEventListener('input', () => { blogRows[Number(e.dataset.brName)].name = e.value; syncBlogJson(); }));
    blogRowsEl.querySelectorAll('[data-br-mmode]').forEach((e) => e.addEventListener('change', () => { blogRows[Number(e.dataset.brMmode)].moduleMode = e.value; renderBlogBuilder(); pushHistory(); }));
    blogRowsEl.querySelectorAll('[data-br-mcols]').forEach((e) => e.addEventListener('change', () => { blogRows[Number(e.dataset.brMcols)].modCols = Number(e.value); syncBlogJson(); pushHistory(); }));
    blogRowsEl.querySelectorAll('[data-br-madd]').forEach((sel) => sel.addEventListener('change', () => {
      const rIdx = Number(sel.dataset.brMadd);
      const mId = Number(sel.value);
      if (!mId) return;
      const cur = Array.isArray(blogRows[rIdx].moduleIds) ? blogRows[rIdx].moduleIds.map(Number) : (blogRows[rIdx].moduleId ? [Number(blogRows[rIdx].moduleId)] : []);
      if (!cur.includes(mId)) cur.push(mId);
      blogRows[rIdx].moduleIds = cur;
      blogRows[rIdx].moduleId = cur[0] || 0;
      renderBlogBuilder();
      pushHistory();
    }));
    blogRowsEl.querySelectorAll('[data-br-mrem]').forEach((btn) => btn.addEventListener('click', () => {
      const [rIdxStr, mIdStr] = btn.dataset.brMrem.split(':');
      const rIdx = Number(rIdxStr);
      const mId = Number(mIdStr);
      const cur = Array.isArray(blogRows[rIdx].moduleIds) ? blogRows[rIdx].moduleIds.map(Number) : [];
      blogRows[rIdx].moduleIds = cur.filter((x) => x !== mId);
      blogRows[rIdx].moduleId = blogRows[rIdx].moduleIds[0] || 0;
      renderBlogBuilder();
      pushHistory();
    }));
    blogRowsEl.querySelectorAll('[data-br-pos]').forEach((e) => e.addEventListener('change', () => { blogRows[Number(e.dataset.brPos)].modulePosition = e.value; syncBlogJson(); pushHistory(); }));
    blogRowsEl.querySelectorAll('[data-br-cols]').forEach((e) => e.addEventListener('change', () => { blogRows[Number(e.dataset.brCols)].cols = Number(e.value); syncBlogJson(); pushHistory(); }));
    blogRowsEl.querySelectorAll('[data-br-count]').forEach((e) => e.addEventListener('input', () => { blogRows[Number(e.dataset.brCount)].count = Math.max(0, Number(e.value || 0)); syncBlogJson(); }));
    blogRowsEl.querySelectorAll('[data-br-imgpos]').forEach((e) => e.addEventListener('change', () => { blogRows[Number(e.dataset.brImgpos)].imagePosition = e.value; syncBlogJson(); pushHistory(); }));
    blogRowsEl.querySelectorAll('[data-br-img]').forEach((e) => e.addEventListener('change', () => { blogRows[Number(e.dataset.brImg)].imageSize = e.value; syncBlogJson(); pushHistory(); }));
    blogRowsEl.querySelectorAll('[data-br-rmtxt]').forEach((e) => e.addEventListener('input', () => { blogRows[Number(e.dataset.brRmtxt)].readmoreText = e.value; syncBlogJson(); }));
    blogRowsEl.querySelectorAll('[data-br-chk]').forEach((c) => c.addEventListener('change', () => { const [prop, rIdx] = c.dataset.brChk.split(':'); blogRows[Number(rIdx)][prop] = c.checked ? 1 : 0; syncBlogJson(); pushHistory(); }));
    blogRowsEl.querySelectorAll('[data-br-mb]').forEach((e) => e.addEventListener('input', () => { blogRows[Number(e.dataset.brMb)].marginBottom = Number(e.value); syncBlogJson(); }));
    blogRowsEl.querySelectorAll('[data-br-bg]').forEach((e) => e.addEventListener('input', () => { blogRows[Number(e.dataset.brBg)].bg = e.value; syncBlogJson(); }));
    blogRowsEl.querySelectorAll('[data-br-bc]').forEach((e) => e.addEventListener('input', () => { blogRows[Number(e.dataset.brBc)].borderColor = e.value; syncBlogJson(); }));
    blogRowsEl.querySelectorAll('[data-br-bw]').forEach((e) => e.addEventListener('input', () => { blogRows[Number(e.dataset.brBw)].borderWidth = Number(e.value); syncBlogJson(); }));
    blogRowsEl.querySelectorAll('[data-br-up]').forEach((b) => b.addEventListener('click', () => { const i = Number(b.dataset.brUp); if (i > 0) { [blogRows[i - 1], blogRows[i]] = [blogRows[i], blogRows[i - 1]]; renderBlogBuilder(); pushHistory(); } }));
    blogRowsEl.querySelectorAll('[data-br-down]').forEach((b) => b.addEventListener('click', () => { const i = Number(b.dataset.brDown); if (i < blogRows.length - 1) { [blogRows[i + 1], blogRows[i]] = [blogRows[i], blogRows[i + 1]]; renderBlogBuilder(); pushHistory(); } }));
    blogRowsEl.querySelectorAll('[data-br-del]').forEach((b) => b.addEventListener('click', () => { blogRows.splice(Number(b.dataset.brDel), 1); renderBlogBuilder(); pushHistory(); fitDrawerToViewport(); }));

    syncBlogJson();
  };
  renderBlogBuilder();

  document.addEventListener('change', (e) => {
    const t = e.target;
    if (!t || !t.id) return;
    if (t.id === 'pg-blog-pagination-type' || t.id === 'pg-blog-items-per-page' || t.id === 'pg-blog-show-search' || t.id === 'pg-blog-show-cats') {
      applyLiveBlogPreview();
      pushHistory();
    }
  }, true);

  document.getElementById('pg-add-blog-articles-row').addEventListener('click', () => {
    blogRows.push({ name: 'Fila Artículos', type: 'articles', cols: 3, count: 3, imageSize: 'medium', imagePosition: 'top', showImage: 1, showTitle: 1, showMeta: 1, showExcerpt: 1, showTags: 1, showReadmore: 1, readmoreText: 'Leer más…', bg: '#ffffff', borderWidth: 0, borderColor: '#e2e8f0', radius: 12, padding: 0, marginBottom: 28 });
    renderBlogBuilder();
    pushHistory();
    fitDrawerToViewport();
  });

  document.getElementById('pg-add-blog-module-row').addEventListener('click', () => {
    blogRows.push({ name: 'Módulos / Banners', type: 'module', moduleMode: 'id', moduleIds: siteModules[0] ? [Number(siteModules[0].id)] : [], modCols: 1, modulePosition: 'banner', bg: '#f8fafc', borderWidth: 1, borderColor: '#cbd5e1', radius: 12, padding: 16, marginBottom: 28 });
    renderBlogBuilder();
    pushHistory();
    fitDrawerToViewport();
  });

  // ==================== 10. MENÚS Y FUENTES ====================
  const menuTreeEl = document.getElementById('pg-menu-items-tree');
  const menuSel = document.getElementById('pg-nav-menu-select');
  const bkLink = document.getElementById('pg-open-backend-menu');
  const updateBkHref = () => { if (bkLink && menuSel) bkLink.href = (opts.adminMenusUrl || '/administrator/index.php?option=com_menus&view=items') + '&menutype=' + encodeURIComponent(menuSel.value); };
  updateBkHref();

  const mutateMenu = (op, id, title = '') => {
    statusEl.textContent = 'Actualizando menú...';
    statusEl.className = 'pg-topbar__status';
    const fd = new FormData();
    fd.append('pg_action', 'mutate_menu_item');
    fd.append('operation', op);
    fd.append('item_id', String(id));
    fd.append('menutype', menuSel ? menuSel.value : 'mainmenu');
    fd.append('title', title);
    postAjax(fd).then((res) => {
      if (res && res.items) {
        renderMenuItems(res.items);
        fitDrawerToViewport();
      }
      statusEl.textContent = (res && res.success) ? 'Menú actualizado' : ((res && res.message) || 'Error al mover ítem');
      statusEl.className = (res && res.success) ? 'pg-topbar__status is-ok' : 'pg-topbar__status is-err';
      setTimeout(() => { statusEl.textContent = ''; }, 2500);
    });
  };
  let draggedMenuItemId = 0;
  let draggedRowEl = null;
  const clearRowDragVisuals = (el) => {
    el.classList.remove('is-drop-before', 'is-drop-after', 'is-drop-child');
    el.dataset.dropZone = '';
    const hint = el.querySelector('.pg-menu-drop-hint');
    if (hint) hint.remove();
  };
  const renderMenuItems = (items) => {
    if (!menuTreeEl) return;
    menuTreeEl.innerHTML = '';
    items.forEach((it) => {
      const row = document.createElement('div');
      row.className = 'pg-menu-node';
      row.draggable = true;
      row.dataset.itemId = String(it.id);
      row.dataset.level = String(it.level || 1);
      row.innerHTML = `<span class="pg-menu-node__grip" title="Arrastrar (vertical = ordenar · derecha = submenú)">⋮⋮</span><span class="pg-menu-node__title ${String(it.published) === '0' ? 'is-unpublished' : ''}">${it.title}</span><div class="pg-menu-node__btns"><button type="button" class="pg-icon-mini" data-op="move_up" title="Subir">↑</button><button type="button" class="pg-icon-mini" data-op="move_down" title="Bajar">↓</button><button type="button" class="pg-icon-mini" data-op="outdent" title="Desanidar">←</button><button type="button" class="pg-icon-mini" data-op="indent" title="Subnivel">→</button></div>`;
      row.addEventListener('dragstart', (e) => {
        draggedMenuItemId = Number(it.id);
        draggedRowEl = row;
        row.classList.add('is-dragging');
        if (e.dataTransfer) {
          e.dataTransfer.effectAllowed = 'move';
          e.dataTransfer.setData('text/plain', String(it.id));
        }
      });
      row.addEventListener('dragend', () => {
        row.classList.remove('is-dragging');
        draggedRowEl = null;
        menuTreeEl.querySelectorAll('.pg-menu-node').forEach(clearRowDragVisuals);
      });
      row.addEventListener('dragover', (e) => {
        e.preventDefault();
        if (Number(it.id) === draggedMenuItemId) return;
        if (e.dataTransfer) e.dataTransfer.dropEffect = 'move';
        const rect = row.getBoundingClientRect();
        const relY = e.clientY - rect.top;
        const relX = e.clientX - rect.left;
        let zone = relY < rect.height * 0.5 ? 'before' : 'after';
        let label = zone === 'before' ? '↑ Encima' : '↓ Debajo';
        if (relX > 64) {
          zone = 'child';
          label = '↳ Submenú';
        }
        if (row.dataset.dropZone !== zone) {
          menuTreeEl.querySelectorAll('.pg-menu-node').forEach((n) => { if (n !== row) clearRowDragVisuals(n); });
          row.classList.remove('is-drop-before', 'is-drop-after', 'is-drop-child');
          row.classList.add('is-drop-' + zone);
          row.dataset.dropZone = zone;
          let hint = row.querySelector('.pg-menu-drop-hint');
          if (!hint) {
            hint = document.createElement('span');
            hint.className = 'pg-menu-drop-hint';
            row.insertBefore(hint, row.querySelector('.pg-menu-node__btns'));
          }
          hint.textContent = label;
        }
      });
      row.addEventListener('dragleave', (e) => {
        if (e.relatedTarget && row.contains(e.relatedTarget)) return;
        clearRowDragVisuals(row);
      });
      row.addEventListener('drop', (e) => {
        e.preventDefault();
        e.stopPropagation();
        const zone = row.dataset.dropZone || 'after';
        clearRowDragVisuals(row);
        const srcId = draggedMenuItemId || Number(e.dataTransfer ? e.dataTransfer.getData('text/plain') : 0);
        const targetId = Number(it.id);
        if (srcId > 0 && targetId > 0 && srcId !== targetId) {
          if (draggedRowEl && draggedRowEl.parentNode === menuTreeEl) {
            if (zone === 'before') {
              menuTreeEl.insertBefore(draggedRowEl, row);
            } else if (zone === 'after') {
              menuTreeEl.insertBefore(draggedRowEl, row.nextSibling);
            } else if (zone === 'child') {
              draggedRowEl.dataset.level = String(Math.min(3, Number(row.dataset.level || 1) + 1));
              menuTreeEl.insertBefore(draggedRowEl, row.nextSibling);
            }
          }
          if (zone === 'child') {
            mutateMenu('make_child', srcId, String(targetId));
          } else {
            mutateMenu(zone === 'after' ? 'move_after' : 'move_before', srcId, String(targetId));
          }
        }
        draggedMenuItemId = 0;
        draggedRowEl = null;
      });
      row.querySelectorAll('[data-op]').forEach((b) => b.addEventListener('click', () => mutateMenu(b.dataset.op, it.id)));
      menuTreeEl.appendChild(row);
    });
  };
  const allMenuItemsMap = (opts.allMenuItems && typeof opts.allMenuItems === 'object') ? opts.allMenuItems : {};
  if (menuSel) {
    Array.from(menuSel.options).forEach((o) => {
      if (o.value && o.dataset.items && !Array.isArray(allMenuItemsMap[o.value])) {
        try { allMenuItemsMap[o.value] = JSON.parse(o.dataset.items); } catch (e) {}
      }
    });
    const preferredMenu = opts.selectedMenu || params.nav_selected_menu || '';
    if (preferredMenu && Array.from(menuSel.options).some((o) => o.value === preferredMenu)) {
      menuSel.value = preferredMenu;
    } else if (!menuSel.value && menuSel.options.length > 0) {
      menuSel.selectedIndex = 0;
    }
  }
  updateBkHref();
  const initialMenuItems = (menuSel && menuSel.value && Array.isArray(allMenuItemsMap[menuSel.value]))
    ? allMenuItemsMap[menuSel.value]
    : (Array.isArray(opts.menuItems) ? opts.menuItems : []);
  if (initialMenuItems.length > 0 || !menuTreeEl || menuTreeEl.children.length === 0) {
    renderMenuItems(initialMenuItems);
  }
  if (menuSel) {
    const fetchSelectedMenuItems = () => {
      updateBkHref();
      const mtVal = menuSel.value;
      params.nav_selected_menu = mtVal;
      opts.selectedMenu = mtVal;
      if (mtVal && Array.isArray(allMenuItemsMap[mtVal])) {
        renderMenuItems(allMenuItemsMap[mtVal]);
        fitDrawerToViewport();
      } else {
        renderMenuItems([]);
      }
      const fd = new FormData();
      fd.append('pg_action', 'get_menu_items');
      fd.append('menutype', mtVal);
      postAjax(fd).then((r) => {
        if (r && Array.isArray(r.items) && menuSel.value === mtVal) {
          allMenuItemsMap[mtVal] = r.items;
          renderMenuItems(r.items);
          fitDrawerToViewport();
        }
      }).catch(() => {});
    };
    menuSel.addEventListener('change', (e) => {
      e.stopPropagation();
      fetchSelectedMenuItems();
    });
    if (initialMenuItems.length === 0 && menuSel.value) {
      fetchSelectedMenuItems();
    }
  }
  document.getElementById('pg-btn-create-menu-item').addEventListener('click', () => {
    const inp = document.getElementById('pg-new-menu-title');
    if (inp && inp.value.trim() !== '') { mutateMenu('create', 0, inp.value.trim()); inp.value = ''; }
  });

  const GOOGLE_FONT_PRESETS = [
    { key: 'google:Inter', label: 'Inter (Google)' },
    { key: 'google:Plus Jakarta Sans', label: 'Plus Jakarta Sans (Google)' },
    { key: 'google:Poppins', label: 'Poppins (Google)' },
    { key: 'google:Montserrat', label: 'Montserrat (Google)' },
    { key: 'google:DM Sans', label: 'DM Sans (Google)' },
    { key: 'google:Roboto', label: 'Roboto (Google)' },
    { key: 'google:Open Sans', label: 'Open Sans (Google)' },
    { key: 'google:Lato', label: 'Lato (Google)' },
    { key: 'google:Playfair Display', label: 'Playfair Display (Google Serif)' },
    { key: 'google:Merriweather', label: 'Merriweather (Google Serif)' },
    { key: 'google:Lora', label: 'Lora (Google Serif)' },
    { key: 'google:JetBrains Mono', label: 'JetBrains Mono (Google Mono)' }
  ];

  let installedFonts = Array.isArray(opts.installedFonts) ? opts.installedFonts : [];
  const refreshFonts = () => {
    const chips = document.getElementById('pg-installed-fonts-list');
    if (chips) chips.innerHTML = installedFonts.map((f) => `<span class="pg-font-chip">${f.label}</span>`).join('');
    const customG = (document.getElementById('pg-google-fonts-custom')?.value || params.google_fonts_custom || '')
      .split(',').map((s) => s.trim()).filter(Boolean)
      .map((name) => ({ key: 'google:' + name, label: name + ' (Google)' }));
    const allGoogle = [...GOOGLE_FONT_PRESETS, ...customG];

    document.querySelectorAll('.pg-font-selector').forEach((sel) => {
      sel.querySelectorAll('option[data-local="1"], option[data-google="1"]').forEach((o) => o.remove());
      installedFonts.forEach((f) => {
        const o = document.createElement('option');
        o.value = f.key; o.textContent = '★ ' + f.label; o.dataset.local = '1';
        sel.appendChild(o);
      });
      allGoogle.forEach((gf) => {
        const o = document.createElement('option');
        o.value = gf.key; o.textContent = 'G · ' + gf.label; o.dataset.google = '1';
        sel.appendChild(o);
      });
    });
    setF('pg-font-body', params.font_stack_body, 'system-ui');
    setF('pg-font-heading', params.font_stack_heading, 'inherit-body');
    setF('pg-font-nav', params.font_stack_nav, 'inherit-body');
    setF('pg-font-btn', params.font_stack_btn, 'inherit-body');
    setF('pg-font-logo-text', params.font_stack_logo_text, 'inherit-body');
    setF('pg-font-slogan', params.font_stack_slogan, 'inherit-body');
    setF('pg-font-footer', params.font_stack_footer, 'inherit-body');
    setF('pg-font-footer-mirror', params.font_stack_footer, 'inherit-body');
    setF('pg-typo-custom-font', params.typo_custom_font, 'editorial');
  };
  refreshFonts();
  const gCustomInp = document.getElementById('pg-google-fonts-custom');
  if (gCustomInp) gCustomInp.addEventListener('change', refreshFonts);

  document.getElementById('pg-btn-upload-font').addEventListener('click', () => {
    const fi = document.getElementById('pg-upload-font-file');
    const ni = document.getElementById('pg-upload-font-name');
    if (!fi || !fi.files || !fi.files[0]) return;
    const fd = new FormData(); fd.append('pg_action', 'upload_font'); fd.append('pg_font_file', fi.files[0]); fd.append('pg_font_name', ni ? ni.value : '');
    postAjax(fd).then((r) => { if (r && r.success) { installedFonts = r.fonts || []; if (r.added) params.font_stack_body = r.added; refreshFonts(); fitDrawerToViewport(); } });
  });
  document.getElementById('pg-refresh-fonts').addEventListener('click', () => {
    const fd = new FormData(); fd.append('pg_action', 'sync_fonts');
    postAjax(fd).then((r) => { if (r && r.success) { installedFonts = r.fonts || []; refreshFonts(); fitDrawerToViewport(); } });
  });

  // ==================== 11. VISTA PREVIA EN VIVO + UNDO/REDO/RESET ====================
  const PRESETS = {
    preset1: { color_primary: '#43658B', color_primary_hover: '#324e6e', color_secondary: '#475569', color_secondary_hover: '#334155', color_link: '#43658B', color_link_hover: '#2b4563', color_bg: '#ffffff', color_surface: '#f8fafc', color_text: '#1e293b', color_heading: '#0f172a', header_bg_color: '#43658B', header_text_color: '#ffffff', header_link_hover: '#bae6fd', menu_link_color: '#ffffff', menu_hover_color: '#bae6fd', menu_active_color: '#7dd3fc', footer_bg_color: '#0f172a', footer_text_color: '#cbd5e1', footer_link_color: '#93c5fd', footer_link_hover: '#ffffff' },
    preset2: { color_primary: '#881337', color_primary_hover: '#6b0f2b', color_secondary: '#57534e', color_secondary_hover: '#44403c', color_link: '#881337', color_link_hover: '#6b0f2b', color_bg: '#fafaf9', color_surface: '#f5f5f4', color_text: '#292524', color_heading: '#1c1917', header_bg_color: '#881337', header_text_color: '#ffffff', header_link_hover: '#fde68a', menu_link_color: '#ffffff', menu_hover_color: '#fde68a', menu_active_color: '#fcd34d', footer_bg_color: '#1c1917', footer_text_color: '#d6d3d1', footer_link_color: '#fde68a', footer_link_hover: '#ffffff' },
    preset3: { color_primary: '#18181b', color_primary_hover: '#3f3f46', color_secondary: '#52525b', color_secondary_hover: '#27272a', color_link: '#18181b', color_link_hover: '#3b82f6', color_bg: '#ffffff', color_surface: '#f4f4f5', color_text: '#27272a', color_heading: '#09090b', header_bg_color: '#18181b', header_text_color: '#ffffff', header_link_hover: '#93c5fd', menu_link_color: '#ffffff', menu_hover_color: '#93c5fd', menu_active_color: '#60a5fa', footer_bg_color: '#09090b', footer_text_color: '#a1a1aa', footer_link_color: '#93c5fd', footer_link_hover: '#ffffff' },
    preset4: { color_primary: '#047857', color_primary_hover: '#065f46', color_secondary: '#334155', color_secondary_hover: '#1e293b', color_link: '#047857', color_link_hover: '#065f46', color_bg: '#ffffff', color_surface: '#f0fdf4', color_text: '#1e293b', color_heading: '#064e3b', header_bg_color: '#047857', header_text_color: '#ffffff', header_link_hover: '#a7f3d0', menu_link_color: '#ffffff', menu_hover_color: '#a7f3d0', menu_active_color: '#6ee7b7', footer_bg_color: '#022c22', footer_text_color: '#d1fae5', footer_link_color: '#6ee7b7', footer_link_hover: '#ffffff' }
  };

  const FONT_STACKS = {
    'system-ui': "system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif",
    humanist: "Seravek, 'Gill Sans Nova', Ubuntu, Calibri, sans-serif",
    geometric: "Avenir, Montserrat, Corbel, sans-serif",
    editorial: "Charter, Georgia, serif",
    mono: "ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace"
  };

  const ensureGoogleFontLoaded = (familyName) => {
    if (!familyName) return;
    const id = 'pg-gfont-' + familyName.toLowerCase().replace(/[^a-z0-9]+/g, '-');
    if (document.getElementById(id)) return;
    const link = document.createElement('link');
    link.id = id;
    link.rel = 'stylesheet';
    link.href = 'https://fonts.googleapis.com/css2?family=' + encodeURIComponent(familyName) + ':ital,wght@0,400;0,600;0,700;1,400&display=swap';
    document.head.appendChild(link);
  };

  const resolveJsFont = (key) => {
    if (key && key.startsWith('google:')) {
      const gName = key.slice(7).trim();
      if (gName) {
        ensureGoogleFontLoaded(gName);
        return `'${gName}', system-ui, sans-serif`;
      }
    }
    if (key && key.startsWith('local:')) {
      const slug = key.slice(6);
      const found = installedFonts.find((f) => f.slug === slug);
      if (found && found.family) return `'${found.family}', system-ui, sans-serif`;
    }
    return FONT_STACKS[key] || FONT_STACKS['system-ui'];
  };

  let initialBrandHtml = null;



  const applyLiveHeaderTopbarFooterPreview = () => {
    // 1. Topbar en vivo
    const tbOn = gc('pg-topbar-enable');
    const tbText = gv('pg-topbar-left-text', '').trim();
    const tbBg = gv('pg-topbar-bg', '#1e293b');
    const tbTxt = gv('pg-topbar-txt', '#f8fafc');
    const tbLink = gv('pg-topbar-link', '#93c5fd');
    const tbLinkHover = gv('pg-topbar-link-hover', '#ffffff');
    root.style.setProperty('--pg-topbar-bg', tbBg);
    root.style.setProperty('--pg-topbar-text', tbTxt);
    root.style.setProperty('--pg-topbar-link', tbLink);
    root.style.setProperty('--pg-topbar-link-hover', tbLinkHover);

    let tbEl = document.getElementById('pg-site-topbar');
    if (tbOn) {
      if (!tbEl) {
        tbEl = document.createElement('div');
        tbEl.id = 'pg-site-topbar';
        tbEl.className = 'pg-site-topbar';
        tbEl.innerHTML = '<div class="pg-container pg-site-topbar__inner"><div class="pg-site-topbar__left"></div><div class="pg-site-topbar__right"></div></div>';
        const hdr = document.querySelector('header');
        if (hdr && hdr.parentNode) hdr.parentNode.insertBefore(tbEl, hdr);
        else document.body.insertBefore(tbEl, document.body.firstChild);
      }
      tbEl.hidden = false;
      tbEl.style.display = 'block';
      const leftSlot = tbEl.querySelector('.pg-site-topbar__left');
      if (leftSlot && (!leftSlot.dataset.hasModules || tbText !== '')) {
        leftSlot.textContent = tbText || 'Barra superior PG Framework';
      }
    } else if (tbEl) {
      tbEl.hidden = true;
      tbEl.style.display = 'none';
    }

    // 2. Modelo rápido de Cabecera + Lupa + Avatar en vivo
    const preset = gv('pg-header-preset', 'standard');
    const isEdge = gc('pg-header-edge');
    const hdrEl = document.querySelector('header.header, header#sp-header, header.container-header') || document.querySelector('header');
    if (hdrEl) {
      let bar = hdrEl.querySelector('.pg-header-bar');
      if (preset !== 'standard') {
        if (!bar) {
          const logoEl = hdrEl.querySelector('a.brand-logo, a.navbar-brand, a.logo, .pg-header-logo, .navbar-brand');
          const allMenus = Array.from(document.querySelectorAll('header ul.mod-menu, .container-nav ul.mod-menu, header ul.navbar-nav'));
          const menuUl = allMenus[0] || null;
          allMenus.slice(1).forEach((dup) => {
            const navParent = dup.closest('nav, .container-nav, .navbar-collapse');
            if (navParent) navParent.remove();
            else dup.remove();
          });
          bar = document.createElement('div');
          bar.className = 'pg-header-bar';
          const inner = document.createElement('div');
          inner.className = 'pg-header-inner';
          if (logoEl) {
            const lWrap = document.createElement('div');
            lWrap.className = 'pg-header-logo-wrap';
            lWrap.appendChild(logoEl);
            inner.appendChild(lWrap);
          }
          if (menuUl) {
            const nWrap = document.createElement('nav');
            nWrap.className = 'pg-header-nav-wrap';
            nWrap.appendChild(menuUl);
            inner.appendChild(nWrap);
          }
          const existingTools = hdrEl.querySelector('.pg-header-tools');
          if (existingTools) inner.appendChild(existingTools);
          Array.from(hdrEl.children).forEach((ch) => { ch.style.display = 'none'; });
          bar.appendChild(inner);
          hdrEl.appendChild(bar);
        }
        const inner = bar.querySelector('.pg-header-inner');
        if (inner) {
          const splitRightNav = inner.querySelector('.pg-header-nav--right');
          const splitLeftNav = inner.querySelector('.pg-header-nav--left');
          const splitCenterLogo = inner.querySelector('.pg-header-center-logo');
          if (preset === 'center-split') {
            if (!splitRightNav) {
              const singleNav = inner.querySelector('.pg-header-nav-wrap');
              const logoNode = inner.querySelector('.pg-header-logo, .pg-header-logo-wrap');
              const mainUl = singleNav ? singleNav.querySelector('ul') : null;
              if (mainUl && logoNode) {
                const topLis = Array.from(mainUl.children).filter((el) => el.tagName === 'LI');
                if (topLis.length >= 2) {
                  const half = Math.ceil(topLis.length / 2);
                  const leftNav = document.createElement('nav');
                  leftNav.className = 'pg-header-nav-wrap pg-header-nav--left';
                  const leftUl = mainUl.cloneNode(false);
                  topLis.slice(0, half).forEach((li) => leftUl.appendChild(li));
                  leftNav.appendChild(leftUl);

                  const centerBox = document.createElement('div');
                  centerBox.className = 'pg-header-center-logo';
                  centerBox.appendChild(logoNode);

                  const rightNav = document.createElement('nav');
                  rightNav.className = 'pg-header-nav-wrap pg-header-nav--right';
                  const rightUl = mainUl.cloneNode(false);
                  topLis.slice(half).forEach((li) => rightUl.appendChild(li));
                  rightNav.appendChild(rightUl);

                  singleNav.remove();
                  const tools = inner.querySelector('.pg-header-tools');
                  inner.prepend(rightNav);
                  inner.prepend(centerBox);
                  inner.prepend(leftNav);
                  if (tools) inner.appendChild(tools);
                }
              }
            }
          } else if (splitLeftNav && splitRightNav && splitCenterLogo) {
            const leftUl = splitLeftNav.querySelector('ul');
            const rightUl = splitRightNav.querySelector('ul');
            const logoNode = splitCenterLogo.firstElementChild;
            if (leftUl && rightUl && logoNode) {
              Array.from(rightUl.children).forEach((li) => leftUl.appendChild(li));
              const unifiedNav = document.createElement('nav');
              unifiedNav.className = 'pg-header-nav-wrap';
              unifiedNav.appendChild(leftUl);
              const tools = inner.querySelector('.pg-header-tools');
              splitLeftNav.remove();
              splitCenterLogo.remove();
              splitRightNav.remove();
              inner.prepend(unifiedNav);
              inner.prepend(logoNode);
              if (tools) inner.appendChild(tools);
            }
          }
        }
        // Ocultar cualquier otro menú o contenedor de navegación duplicado fuera de .pg-header-bar
        document.querySelectorAll('.container-nav, header nav, header .navbar').forEach((navNode) => {
          if (!bar.contains(navNode)) {
            navNode.style.display = 'none';
          }
        });
        bar.style.display = 'flex';
        bar.className = 'pg-header-bar pg-header-preset--' + preset + (isEdge ? ' pg-header--edge' : '');
      } else if (bar) {
        bar.className = 'pg-header-bar pg-header-preset--standard' + (isEdge ? ' pg-header--edge' : '');
      }
      const isSidebarPreset = (preset === 'sidebar-left' || preset === 'sidebar-right');
      document.body.classList.toggle('pg-has-sidebar-header', isSidebarPreset);
      document.body.classList.toggle('pg-has-sidebar-header--left', preset === 'sidebar-left');
      document.body.classList.toggle('pg-has-sidebar-header--right', preset === 'sidebar-right');

      let sbTopbar = document.getElementById('pg-sidebar-topbar');
      if (isSidebarPreset) {
        if (!sbTopbar) {
          sbTopbar = document.createElement('div');
          sbTopbar.id = 'pg-sidebar-topbar';
          sbTopbar.className = 'pg-sidebar-topbar';
          sbTopbar.innerHTML = '<div class="pg-sidebar-topbar__inner"><div class="pg-sidebar-topbar__left"></div><div class="pg-sidebar-topbar__right"></div></div>';
          if (hdrEl.parentNode) hdrEl.parentNode.insertBefore(sbTopbar, hdrEl.nextSibling);
        }
        sbTopbar.hidden = false;
        sbTopbar.style.display = 'flex';
        const sbLeft = sbTopbar.querySelector('.pg-sidebar-topbar__left');
        if (sbLeft && sbLeft.innerHTML.trim() === '') {
          const bc = document.querySelector('.mod-breadcrumbs, .breadcrumb');
          sbLeft.innerHTML = bc ? bc.outerHTML : '<span style="font-size:12px;opacity:.85">Inicio / Ruta de navegación</span>';
        }
      } else if (sbTopbar) {
        sbTopbar.hidden = true;
        sbTopbar.style.display = 'none';
      }

      // Lupa en vivo
      const searchOn = gc('pg-header-search');
      const searchStyle = gv('pg-header-search-style', 'popover');
      const searchTheme = gv('pg-header-search-theme', 'light');
      const searchStroke = gv('pg-header-search-stroke', '2.4');
      const searchCustomCol = gv('pg-header-search-color', '#ffffff');
      const finalSearchColor = searchTheme === 'dark' ? '#0f172a' : (searchTheme === 'light' ? '#ffffff' : searchCustomCol);

      let toolsWrap = hdrEl.querySelector('.pg-header-tools');
      if (searchOn) {
        if (!toolsWrap) {
          toolsWrap = document.createElement('div');
          toolsWrap.className = 'pg-header-tools';
          const sbRightTarget = isSidebarPreset ? document.querySelector('#pg-sidebar-topbar .pg-sidebar-topbar__right') : null;
          const targetParent = sbRightTarget || hdrEl.querySelector('.pg-header-inner') || hdrEl;
          targetParent.appendChild(toolsWrap);
        }
        let searchBox = toolsWrap.querySelector('.pg-header-search');
        if (!searchBox) {
          searchBox = document.createElement('div');
          searchBox.className = 'pg-header-search pg-header-search--right';
          searchBox.innerHTML = '<button type="button" class="pg-search-toggle" id="pg-header-search-btn" aria-label="Buscar"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg></button><div class="pg-search-overlay" id="pg-header-search-overlay" hidden><form class="pg-search-popover" id="pg-header-search-form" action="index.php?option=com_finder&view=search" method="get"><input type="search" name="q" placeholder="Buscar en el sitio..." /><button type="submit" class="pg-search-submit">Buscar</button></form></div>';
          toolsWrap.appendChild(searchBox);
        }
        searchBox.hidden = false;
        searchBox.style.display = 'block';
        searchBox.dataset.searchStyle = searchStyle;
        const ov = searchBox.querySelector('.pg-search-overlay');
        const fm = searchBox.querySelector('.pg-search-popover');
        [ov, fm].forEach((el) => {
          if (!el) return;
          el.classList.remove('pg-search-mode--popover', 'pg-search-mode--medium', 'pg-search-mode--full', 'pg-search-mode--lightbox');
          el.classList.add('pg-search-mode--' + searchStyle);
        });
        const sBtn = searchBox.querySelector('.pg-search-toggle');
        if (sBtn) {
          sBtn.classList.toggle('pg-search-toggle--light', searchTheme === 'light');
          sBtn.classList.toggle('pg-search-toggle--dark', searchTheme === 'dark');
          sBtn.style.color = finalSearchColor;
          sBtn.style.borderColor = finalSearchColor;
          const svg = sBtn.querySelector('svg');
          if (svg) svg.setAttribute('stroke-width', searchStroke);
        }
      } else {
        const searchBox = hdrEl.querySelector('.pg-header-search');
        if (searchBox) searchBox.style.display = 'none';
      }

      // Avatar en vivo
      const userMenuOn = gc('pg-user-menu-on');
      if (userMenuOn) {
        if (!toolsWrap) {
          toolsWrap = document.createElement('div');
          toolsWrap.className = 'pg-header-tools';
          const sbRightTarget = isSidebarPreset ? document.querySelector('#pg-sidebar-topbar .pg-sidebar-topbar__right') : null;
          const targetParent = sbRightTarget || hdrEl.querySelector('.pg-header-inner') || hdrEl;
          targetParent.appendChild(toolsWrap);
        }
        let userBox = document.querySelector('.pg-header-user');
        if (!userBox) {
          userBox = document.createElement('div');
          userBox.className = 'pg-header-user pg-header-user--guest';
          userBox.innerHTML = '<button type="button" class="pg-user-avatar-btn pg-user-guest-btn" id="pg-user-avatar-btn" aria-label="Acceso / Registro"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg></button>';
          toolsWrap.appendChild(userBox);
        } else if (userBox.parentElement !== toolsWrap) {
          toolsWrap.appendChild(userBox);
        }
        userBox.hidden = false;
        userBox.style.display = 'block';
        const loginMode = gv('pg-hdr-login-display', 'icon');
        const loginIconKey = gv('pg-hdr-login-icon', 'user');
        const loginTxt = gv('pg-hdr-login-txt', 'Acceso').trim() || 'Acceso';
        const loginBtnSty = gv('pg-hdr-login-btnstyle', 'solid');
        const showDrop = gc('pg-hdr-login-drop');
        const btnStyleWrap = document.getElementById('pg-hdr-login-btnstyle-wrap');
        const bgWrap = document.getElementById('pg-hdr-login-bg-wrap');
        const bcWrap = document.getElementById('pg-hdr-login-bc-wrap');
        const bghovWrap = document.getElementById('pg-hdr-login-bghov-wrap');
        const dimsWrap = document.getElementById('pg-hdr-login-dims-wrap');
        const styleBox = document.getElementById('pg-hdr-login-style-box');
        if (styleBox) styleBox.style.display = loginMode === 'icon' ? 'none' : 'flex';
        if (btnStyleWrap) btnStyleWrap.style.display = loginMode === 'button' ? 'flex' : 'none';
        if (bgWrap) bgWrap.style.display = loginMode === 'button' ? 'flex' : 'none';
        if (bcWrap) bcWrap.style.display = loginMode === 'button' ? 'flex' : 'none';
        if (bghovWrap) bghovWrap.style.display = loginMode === 'button' ? 'flex' : 'none';
        if (dimsWrap) dimsWrap.style.display = loginMode === 'button' ? 'grid' : 'none';

        root.style.setProperty('--pg-login-bg', gv('pg-hdr-login-bg', '#ffffff'));
        root.style.setProperty('--pg-login-text', gv('pg-hdr-login-txtcol', loginMode === 'link' ? '#ffffff' : '#1e293b'));
        root.style.setProperty('--pg-login-bc', gv('pg-hdr-login-bc', '#ffffff'));
        root.style.setProperty('--pg-login-bg-hover', gv('pg-hdr-login-bghov', '#eef3f8'));
        root.style.setProperty('--pg-login-text-hover', gv('pg-hdr-login-txthov', loginMode === 'link' ? '#bae6fd' : '#0f172a'));
        root.style.setProperty('--pg-login-radius', gv('pg-hdr-login-rad', '8') + 'px');
        root.style.setProperty('--pg-login-px', gv('pg-hdr-login-px', '14') + 'px');
        root.style.setProperty('--pg-login-size', gv('pg-hdr-login-sz', '14') + 'px');
        root.style.setProperty('--pg-login-weight', gv('pg-hdr-login-w', '600'));

        const avBtn = userBox.querySelector('#pg-user-avatar-btn, .pg-user-avatar-btn, .pg-guest-access-link, .pg-guest-access-btn');
        const isGuestUser = userBox.classList.contains('pg-header-user--guest');
        if (isGuestUser) {
          const lIcons = {
            user: '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>',
            lock: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>',
            key: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3m-3.5 3.5L19 4"/></svg>',
            login: '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><polyline points="10 17 15 12 10 7"/><line x1="15" y1="12" x2="3" y2="12"/></svg>',
            none: ''
          };
          let svgPick = lIcons[loginIconKey] !== undefined ? lIcons[loginIconKey] : lIcons.user;
          if (loginMode === 'icon' && !svgPick) svgPick = lIcons.user;
          const dropMenu = userBox.querySelector('#pg-user-dropdown');
          if (loginMode === 'link' || loginMode === 'button') {
            const cls = loginMode === 'button' ? ('pg-guest-access-btn pg-guest-btn--' + loginBtnSty) : 'pg-guest-access-link';
            const inner = (svgPick ? `<span class="pg-guest-access__icon">${svgPick}</span>` : '') + `<span class="pg-guest-access__label">${loginTxt}</span>`;
            const newEl = document.createElement(showDrop ? 'button' : 'a');
            if (showDrop) { newEl.type = 'button'; newEl.id = 'pg-user-avatar-btn'; }
            else { newEl.href = gv('pg-hdr-login-url', '') || '#'; }
            newEl.className = cls;
            newEl.innerHTML = inner;
            if (avBtn) avBtn.replaceWith(newEl);
          } else {
            const newEl = document.createElement(showDrop ? 'button' : 'a');
            if (showDrop) { newEl.type = 'button'; newEl.id = 'pg-user-avatar-btn'; }
            else { newEl.href = gv('pg-hdr-login-url', '') || '#'; }
            newEl.className = 'pg-user-avatar-btn pg-user-guest-btn';
            newEl.innerHTML = svgPick;
            if (avBtn) avBtn.replaceWith(newEl);
          }
          if (dropMenu && !showDrop) dropMenu.hidden = true;
        }
        if (avBtn && !isGuestUser) {
          const showUName = gc('pg-user-show-name');
          avBtn.classList.toggle('has-name', showUName);
          let nameSpan = avBtn.querySelector('.pg-user-avatar-name');
          if (showUName) {
            if (!nameSpan) {
              const headName = document.querySelector('#pg-user-dropdown .pg-user-dropdown__head')?.textContent?.trim() || 'Usuario';
              nameSpan = document.createElement('span');
              nameSpan.className = 'pg-user-avatar-name';
              nameSpan.textContent = headName;
              avBtn.appendChild(nameSpan);
            }
            nameSpan.style.display = 'inline-block';
          } else {
            if (nameSpan) nameSpan.style.display = 'none';
          }
          if (!avBtn.querySelector('img')) {
            const isRand = gc('pg-avatar-random');
            const avBg = gv('pg-avatar-bg', '#fde68a');
            const avTxt = gv('pg-avatar-txt', '#1e293b');
            const targetCircle = avBtn.querySelector('.pg-user-avatar-circle') || avBtn;
            if (!isRand) {
              targetCircle.style.backgroundColor = avBg;
              targetCircle.style.color = avTxt;
            }
          }
        }
      } else {
        const userBox = document.querySelector('.pg-header-user');
        if (userBox) userBox.style.display = 'none';
      }

      const activeTools = document.querySelector('.pg-header-tools');
      if (activeTools) {
        const desiredParent = isSidebarPreset
          ? document.querySelector('#pg-sidebar-topbar .pg-sidebar-topbar__right')
          : (hdrEl.querySelector('.pg-header-inner') || hdrEl);
        if (desiredParent && activeTools.parentElement !== desiredParent) {
          desiredParent.appendChild(activeTools);
        }
      }
    }

    // 3. Footer y posición de Copyright en vivo
    const ftrOn = gc('pg-footer-enable');
    const copyOn = gc('pg-footer-copy-enable');
    const copyPos = gv('pg-footer-copy-pos', 'footer-1') || 'footer-1';
    const copyRaw = gv('pg-footer-copy-text', '© {year} Todos los derechos reservados.');
    const copyParsed = copyRaw.replace(/\{year\}/g, String(new Date().getFullYear()));
    const ftrMenuDirNow = gv('pg-footer-menu-layout', 'horizontal');
    let ftrEl = document.getElementById('pg-site-footer') || document.querySelector('footer.footer, footer.container-footer, footer');
    if (ftrOn || copyOn) {
      if (!ftrEl) {
        ftrEl = document.createElement('footer');
        ftrEl.id = 'pg-site-footer';
        ftrEl.className = 'container-footer footer pg-footer pg-footer-bar';
        ftrEl.innerHTML = '<div class="pg-container pg-footer-inner"><div class="pg-footer-col pg-footer-col--1"></div></div>';
        const studioEl = document.getElementById('pg-fw-studio');
        if (studioEl && studioEl.parentNode) studioEl.parentNode.insertBefore(ftrEl, studioEl);
        else document.body.appendChild(ftrEl);
      }
      ftrEl.hidden = false;
      ftrEl.style.display = 'flex';
      ftrEl.querySelectorAll('ul.mod-menu, ul.nav, ul.menu').forEach((ul) => {
        if (ftrMenuDirNow !== 'vertical') {
          ul.classList.remove('flex-column');
          ul.dataset.pgHadFlexCol = '1';
        } else if (ul.dataset.pgHadFlexCol === '1') {
          ul.classList.add('flex-column');
        }
      });
      const inner = ftrEl.querySelector('.pg-footer-inner') || ftrEl;
      let copyDiv = ftrEl.querySelector('.pg-footer-copy');
      if (!copyDiv) {
        copyDiv = document.createElement('div');
        copyDiv.id = 'pg-footer-copy';
        copyDiv.className = 'pg-footer-copy';
      }
      copyDiv.style.display = copyOn ? 'inline-flex' : 'none';
      copyDiv.innerHTML = copyParsed;

      if (copyOn) {
        const colCls = copyPos === 'footer-2' ? 'pg-footer-col--2' : (copyPos === 'footer-center' ? 'pg-footer-col--center' : 'pg-footer-col--1');
        let targetCol = inner.querySelector('.' + colCls);
        if (!targetCol) {
          targetCol = document.createElement('div');
          targetCol.className = 'pg-footer-col ' + colCls;
          if (colCls === 'pg-footer-col--1') inner.prepend(targetCol);
          else inner.appendChild(targetCol);
        }
        if (copyDiv.parentElement !== targetCol) {
          targetCol.appendChild(copyDiv);
        }
        inner.querySelectorAll('.pg-footer-col').forEach((colEl) => {
          if (colEl.children.length === 0 && colEl.textContent.trim() === '') {
            colEl.remove();
          }
        });
      }
    } else if (ftrEl && ftrEl.id === 'pg-site-footer') {
      ftrEl.hidden = true;
      ftrEl.style.display = 'none';
    }
  };

  const applyLiveLogoPreview = () => {
    let brandAnchors = Array.from(document.querySelectorAll('a.brand-logo, a.navbar-brand, a.logo, .navbar-brand > a, .pg-header-logo, .pg-header-logo-wrap > a'));
    if (brandAnchors.length === 0) {
      brandAnchors = Array.from(document.querySelectorAll('header a, .container-header a')).filter((a) => !a.closest('#pg-fw-studio') && !a.closest('nav') && !a.closest('.mod-menu') && !a.closest('.navbar-nav') && !a.classList.contains('visually-hidden'));
    }
    brandAnchors = brandAnchors.filter((a) => !a.closest('#pg-fw-studio') && !a.closest('.mod-menu') && !a.closest('.navbar-nav') && !a.classList.contains('visually-hidden'));
    if (brandAnchors.length === 0) return;
    if (initialBrandHtml === null) initialBrandHtml = brandAnchors[0].innerHTML;

    const logoType = gv('pg-logo-type', 'image');
    const logoImgVal = gv('pg-logo-image', '').trim();
    const logoTextVal = gv('pg-logo-text', '').trim();
    const showSlogan = gc('pg-logo-show-slogan');
    const sloganVal = gv('pg-logo-slogan', '').trim();

    let html = '';
    const logoFontOn = gc('pg-logo-text-font-on');
    if (logoType === 'image' && logoImgVal !== '') {
      const fullSrc = (logoImgVal.startsWith('http') || logoImgVal.startsWith('/')) ? logoImgVal : (rootUrl + logoImgVal.replace(/^\/+/, ''));
      const hPx = Math.max(20, Math.min(220, Number(gv('pg-logo-height', '44')) || 44));
      html += `<img src="${fullSrc}" alt="${logoTextVal || 'Logo'}" class="pg-custom-logo-img" style="max-height:${hPx}px;height:${hPx}px;width:auto;object-fit:contain;" />`;
    } else if (logoType === 'text' || logoTextVal !== '' || logoFontOn) {
      const existingTxt = (brandAnchors[0].textContent || '').trim();
      const siteNameGuess = (document.title || '').split(' - ')[0].trim() || 'Sitio';
      const fallbackTitle = logoTextVal || existingTxt || siteNameGuess;
      html += `<span class="pg-brand-text">${fallbackTitle}</span>`;
    } else {
      const tmp = document.createElement('div');
      tmp.innerHTML = initialBrandHtml;
      if (!tmp.querySelector('img, svg') && tmp.textContent.trim() !== '') {
        html += `<span class="pg-brand-text">${tmp.textContent.trim()}</span>`;
      } else {
        html += initialBrandHtml;
      }
    }

    if (showSlogan && sloganVal !== '') {
      html += `<span class="pg-brand-slogan">${sloganVal}</span>`;
    }
    const hPxNow = Math.max(20, Math.min(220, Number(gv('pg-logo-height', '44')) || 44));
    brandAnchors.forEach((a) => {
      a.innerHTML = html;
      a.querySelectorAll('img, svg').forEach((media) => {
        media.style.maxHeight = hPxNow + 'px';
        media.style.height = hPxNow + 'px';
        media.style.width = 'auto';
      });
    });
  };


  const preloaderChk = document.getElementById('pg-body-preloader');
  if (preloaderChk) {
    preloaderChk.addEventListener('change', () => {
      if (!preloaderChk.checked) return;
      let ov = document.getElementById('pg-preloader-preview');
      if (!ov) {
        ov = document.createElement('div');
        ov.id = 'pg-preloader-preview';
        ov.className = 'pg-preloader';
        ov.style.zIndex = '2147483500';
        ov.innerHTML = '<div style="display:flex;flex-direction:column;align-items:center;gap:12px;"><div class="pg-preloader__spinner"></div><span style="font-size:12px;font-weight:700;color:var(--pg-primary,#43658B);background:#fff;padding:4px 10px;border-radius:999px;border:1px solid #cbd5e1;">Vista previa Preloader</span></div>';
        document.body.appendChild(ov);
      }
      ov.style.opacity = '1';
      ov.hidden = false;
      setTimeout(() => {
        ov.style.opacity = '0';
        setTimeout(() => { ov.hidden = true; }, 280);
      }, 1200);
    });
  }


  const applyLiveContactSocialFavicon = () => {
    // Favicon en vivo
    const favVal = gv('pg-favicon-url', '').trim();
    if (favVal !== '') {
      const favSrc = (favVal.startsWith('http') || favVal.startsWith('/')) ? favVal : (rootUrl + favVal.replace(/^\/+/, ''));
      let linkIcon = document.querySelector('link[rel="icon"]');
      if (!linkIcon) {
        linkIcon = document.createElement('link');
        linkIcon.rel = 'icon';
        document.head.appendChild(linkIcon);
      }
      linkIcon.href = favSrc;
    }

    const injectIntoLivePos = (pos, elId, htmlContent, enabled) => {
      let existing = document.getElementById(elId);
      if (!enabled || !htmlContent) {
        if (existing) existing.remove();
        return;
      }
      if (!existing) {
        existing = document.createElement('div');
        existing.id = elId;
      }
      existing.innerHTML = htmlContent;

      let target = null;
      if (pos === 'topbar-left') target = document.querySelector('#pg-site-topbar .pg-site-topbar__left');
      else if (pos === 'topbar-right') target = document.querySelector('#pg-site-topbar .pg-site-topbar__right');
      else if (pos === 'footer' || pos === 'footer-1' || pos === 'footer-2') target = document.querySelector('#pg-site-footer .pg-footer-inner');
      else if (pos) {
        target = document.getElementById('sp-' + pos) || document.getElementById(pos) || document.querySelector('.position-' + pos + ', .container-' + pos + ', .' + pos);
      }
      if (!target) {
        if (pos && pos.startsWith('topbar')) target = document.querySelector('#pg-site-topbar .pg-site-topbar__right');
        else if (pos && pos.startsWith('footer')) target = document.querySelector('#pg-site-footer .pg-footer-inner');
      }
      if (!target || target.closest('.pgd-wrapper, .pgd-card, .com-pgdownloads')) {
        if (existing) existing.remove();
        return;
      }
      if (existing.parentElement !== target) {
        target.appendChild(existing);
      }
    };

    // Contacto en vivo con SVGs adaptables
    const contactOn = gc('pg-contact-enable');
    const cPos = gv('pg-contact-pos', 'topbar-left');
    const ph = gv('pg-contact-phone', '').trim();
    const mob = gv('pg-contact-mobile', '').trim();
    const em = gv('pg-contact-email', '').trim();
    const hr = gv('pg-contact-hours', '').trim();
    const svgPhone = '<svg class="pg-contact-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>';
    const svgMob = '<svg class="pg-contact-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="5" y="2" width="14" height="20" rx="2"/><line x1="12" y1="18" x2="12.01" y2="18"/></svg>';
    const svgMail = '<svg class="pg-contact-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>';
    const svgClock = '<svg class="pg-contact-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>';
    const cParts = [];
    if (ph) cParts.push(`<a href="tel:${ph}" class="pg-contact-item">${svgPhone}<span>${ph}</span></a>`);
    if (mob) cParts.push(`<a href="tel:${mob}" class="pg-contact-item">${svgMob}<span>${mob}</span></a>`);
    if (em) cParts.push(`<a href="mailto:${em}" class="pg-contact-item">${svgMail}<span>${em}</span></a>`);
    if (hr) cParts.push(`<span class="pg-contact-item">${svgClock}<span>${hr}</span></span>`);
    injectIntoLivePos(cPos, 'pg-contact-bar', `<div class="pg-contact-bar">${cParts.join('')}</div>`, contactOn && cParts.length > 0);

    // Redes sociales en vivo
    const socOn = gc('pg-social-enable');
    const sPos = gv('pg-social-pos', '');
    const stdIcons = {
      facebook: '<svg width="15" height="15" viewBox="0 0 24 24" fill="currentColor"><path d="M18 2h-3a5 5 0 0 0-5 5v3H7v4h3v8h4v-8h3l1-4h-4V7a1 1 0 0 1 1-1h3z"/></svg>',
      x: '<svg width="15" height="15" viewBox="0 0 24 24" fill="currentColor"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/></svg>',
      instagram: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="2" width="20" height="20" rx="5"/><path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z"/></svg>',
      youtube: '<svg width="15" height="15" viewBox="0 0 24 24" fill="currentColor"><path d="M23.498 6.186a3.016 3.016 0 0 0-2.122-2.136C19.505 3.545 12 3.545 12 3.545s-7.505 0-9.377.505A3.017 3.017 0 0 0 .502 6.186C0 8.07 0 12 0 12s0 3.93.502 5.814a3.016 3.016 0 0 0 2.122 2.136c1.871.505 9.376.505 9.376.505s7.505 0 9.377-.505a3.015 3.015 0 0 0 2.122-2.136C24 15.93 24 12 24 12s0-3.93-.502-5.814zM9.545 15.568V8.432L15.818 12l-6.273 3.568z"/></svg>',
      linkedin: '<svg width="15" height="15" viewBox="0 0 24 24" fill="currentColor"><path d="M16 8a6 6 0 0 1 6 6v7h-4v-7a2 2 0 0 0-2-2 2 2 0 0 0-2 2v7h-4v-7a6 6 0 0 1 6-6zM2 9h4v12H2z"/><circle cx="4" cy="4" r="2"/></svg>',
      tiktok: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 12a4 4 0 1 0 4 4V4a5 5 0 0 0 5 5"/></svg>',
      whatsapp: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>',
      telegram: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>'
    };
    const sLinks = [];
    form.querySelectorAll('[data-social]').forEach((inp) => {
      const u = inp.value.trim();
      if (u) sLinks.push(`<a href="${u}" class="pg-social-link" target="_blank" rel="noopener">${stdIcons[inp.dataset.social] || ''}</a>`);
    });
    customSocials.forEach((cs) => {
      if (cs.url && cs.url.trim()) {
        const iconObj = SOCIAL_ICONS_CATALOG[cs.icon] || SOCIAL_ICONS_CATALOG.globe;
        sLinks.push(`<a href="${cs.url.trim()}" class="pg-social-link" target="_blank" rel="noopener">${iconObj.svg}</a>`);
      }
    });
    injectIntoLivePos(sPos, 'pg-social-bar', `<div class="pg-social-bar">${sLinks.join('')}</div>`, socOn && sPos !== '' && sLinks.length > 0);
  };

  const applyLiveTypography = () => {
    let typoTag = document.getElementById('pg-live-typography-css');
    if (!typoTag) { typoTag = document.createElement('style'); typoTag.id = 'pg-live-typography-css'; document.head.appendChild(typoTag); }

    const css = [];
    const bodyFont = resolveJsFont(gv('pg-font-body', 'system-ui'));

    // Eslogan en vivo
    const slColor = gv('pg-slogan-color', '#e2e8f0');
    let slRule = `color: ${slColor};`;
    if (gc('pg-slogan-font-on')) {
      const sk = gv('pg-font-slogan', 'inherit-body');
      const sf = sk === 'inherit-body' ? bodyFont : resolveJsFont(sk);
      const ssz = gv('pg-slogan-size', '13');
      const sw = gv('pg-slogan-weight', '400');
      const sst = gv('pg-slogan-style', 'normal');
      const str = gv('pg-slogan-transform', 'none');
      slRule += ` font-family: ${sf}; font-size: ${ssz}px; font-weight: ${sw}; font-style: ${sst}; text-transform: ${str};`;
    }
    css.push(`body.pg-enabled .pg-brand-slogan, body.pg-enabled header .pg-brand-slogan, body.pg-enabled .pg-header-bar .pg-brand-slogan, body.pg-enabled .navbar-brand .pg-brand-slogan { ${slRule} }`);

    // Texto del Logo en vivo
    const ltColor = gv('pg-logo-text-color', '#ffffff');
    let ltRule = `color: ${ltColor};`;
    if (gc('pg-logo-text-font-on')) {
      const lk = gv('pg-font-logo-text', 'inherit-body');
      const lf = lk === 'inherit-body' ? bodyFont : resolveJsFont(lk);
      const lsz = gv('pg-logo-text-size', '22');
      const lw = gv('pg-logo-text-weight', '700');
      ltRule += ` font-family: ${lf}; font-size: ${lsz}px; font-weight: ${lw};`;
    }
    css.push(`body.pg-enabled .pg-brand-text, body.pg-enabled header .pg-brand-text, body.pg-enabled .pg-header-bar .pg-brand-text, body.pg-enabled .navbar-brand .pg-brand-text, body.pg-enabled a.brand-logo .pg-brand-text, body.pg-enabled a.pg-brand-anchor .pg-brand-text { ${ltRule} }`);

    document.body.classList.toggle('pg-boxed-layout', gc('pg-body-boxed'));

    if (gc('pg-typo-body-on')) {
      const sz = gv('pg-font-size', '16');
      const w = gv('pg-body-weight', '400');
      const lh = gv('pg-line-height', '1.6');
      const ls = gv('pg-body-ls', '0');
      css.push(`:root { --body-font-family: ${bodyFont}; --bs-body-font-family: ${bodyFont}; }`);
      css.push(`html { font-size: ${sz}px; } body.pg-enabled { font-family: ${bodyFont}; font-weight: ${w}; line-height: ${lh}; letter-spacing: ${ls}em; }`);
    }
    if (gc('pg-typo-head-on')) {
      const hk = gv('pg-font-heading', 'inherit-body');
      const hf = hk === 'inherit-body' ? bodyFont : resolveJsFont(hk);
      const hw = gv('pg-heading-weight', '700');
      const htr = gv('pg-heading-transform', 'none');
      const hlh = gv('pg-heading-lh', '1.25');
      const hls = gv('pg-heading-ls', '-0.02');
      const hst = gv('pg-heading-style', 'normal');
      const h1s = gv('pg-h1-size', '36');
      const h2s = gv('pg-h2-size', '28');
      const h3s = gv('pg-h3-size', '22');
      css.push(`:root { --heading-font-family: ${hf}; }`);
      css.push(`body.pg-enabled h1, body.pg-enabled h2, body.pg-enabled h3, body.pg-enabled h4, body.pg-enabled h5, body.pg-enabled h6, body.pg-enabled .h1, body.pg-enabled .h2, body.pg-enabled .h3, body.pg-enabled .h4, body.pg-enabled .h5, body.pg-enabled .h6 { font-family: ${hf}; font-weight: ${hw}; text-transform: ${htr}; line-height: ${hlh}; letter-spacing: ${hls}em; font-style: ${hst}; }`);
      css.push(`body.pg-enabled h1, body.pg-enabled .h1 { font-size: ${h1s}px; } body.pg-enabled h2, body.pg-enabled .h2 { font-size: ${h2s}px; } body.pg-enabled h3, body.pg-enabled .h3 { font-size: ${h3s}px; }`);
    }
    if (gc('pg-typo-nav-on')) {
      const nk = gv('pg-font-nav', 'inherit-body');
      const nf = nk === 'inherit-body' ? bodyFont : resolveJsFont(nk);
      const nsz = gv('pg-nav-size', '15');
      const nw = gv('pg-nav-weight', '600');
      const ntr = gv('pg-nav-transform', 'none');
      const nls = gv('pg-nav-ls', '0');
      css.push(`body.pg-enabled .mod-menu, body.pg-enabled .mod-menu a, body.pg-enabled .navbar-nav, body.pg-enabled .navbar-nav .nav-link, body.pg-enabled .pg-nav, body.pg-enabled .pg-nav a { font-family: ${nf}; font-size: ${nsz}px; font-weight: ${nw}; text-transform: ${ntr}; letter-spacing: ${nls}em; }`);
    }
    if (gc('pg-typo-footer-on')) {
      const ftk = gv('pg-font-footer', 'inherit-body');
      const ftf = ftk === 'inherit-body' ? bodyFont : resolveJsFont(ftk);
      const ftsz = gv('pg-footer-size', '14');
      const ftw = gv('pg-footer-weight', '400');
      css.push(`body.pg-enabled .pg-footer-bar, body.pg-enabled .pg-footer-bar *, body.pg-enabled footer#pg-site-footer, body.pg-enabled footer.footer, body.pg-enabled .container-footer, body.pg-enabled .pg-footer { font-family: ${ftf}; font-size: ${ftsz}px; font-weight: ${ftw}; }`);
    }
    if (gc('pg-typo-btn-on')) {
      const bk = gv('pg-font-btn', 'inherit-body');
      const bf = bk === 'inherit-body' ? bodyFont : resolveJsFont(bk);
      const bsz = gv('pg-btn-size', '15');
      const bw = gv('pg-btn-weight', '600');
      const btr = gv('pg-btn-transform', 'none');
      const bls = gv('pg-btn-ls', '0.01');
      css.push(`body.pg-enabled .btn, body.pg-enabled button.pg-btn, body.pg-enabled a.pg-btn, body.pg-enabled .pg-blog-card__btn, body.pg-enabled .readmore a { font-family: ${bf}; font-size: ${bsz}px; font-weight: ${bw}; text-transform: ${btr}; letter-spacing: ${bls}em; }`);
    }
    if (gc('pg-typo-custom-on')) {
      const sel = gv('pg-typo-custom-sel', '').trim();
      const cf = resolveJsFont(gv('pg-typo-custom-font', 'editorial'));
      const csz = gv('pg-typo-custom-size', '18');
      const cw = gv('pg-typo-custom-weight', '600');
      const ctr = gv('pg-typo-custom-transform', 'none');
      if (sel) css.push(`${sel} { font-family: ${cf}; font-size: ${csz}px; font-weight: ${cw}; text-transform: ${ctr}; }`);
    }
    typoTag.textContent = css.join('\n');
  };

  const applyLiveCustomCss = () => {
    const cssText = gv('pg-custom-css', '');
    const finalTag = document.getElementById('pg-custom-css-final');
    if (finalTag) finalTag.textContent = cssText;
    let liveStyleTag = document.getElementById('pg-live-custom-css-tag');
    if (!liveStyleTag) { liveStyleTag = document.createElement('style'); liveStyleTag.id = 'pg-live-custom-css-tag'; }
    document.head.appendChild(liveStyleTag);
    liveStyleTag.textContent = cssText;
  };

  const applyLivePreview = () => {
    const customStyleOn = gc('pg-custom-style-enable');
    const primary = gv('pg-color-primary', '#43658B');
    const primaryHover = gv('pg-color-primary-hover', '#324e6e');
    const secondary = gv('pg-color-secondary', '#475569');
    const secondaryHover = gv('pg-color-secondary-hover', '#334155');
    const link = gv('pg-color-link', '#43658B');
    const linkHover = gv('pg-color-link-hover', '#2b4563');
    const bg = gv('pg-color-bg', '#ffffff');
    const surface = gv('pg-color-surface', '#f8fafc');
    const text = gv('pg-color-text', '#1e293b');
    const heading = gv('pg-color-heading', '#0f172a');
    const headerBg = gv('pg-header-bg-color', '#43658B');
    const headerGrad = gv('pg-header-grad-color', '#1e293b');
    const headerMode = gv('pg-header-bg-mode', 'flat');
    const headerTxt = gv('pg-header-text-color', '#ffffff');
    const headerHover = gv('pg-header-link-hover', '#bae6fd');
    const menuLink = gv('pg-menu-link', '#ffffff');
    const menuHover = gv('pg-menu-hover', '#bae6fd');
    const menuActive = gv('pg-menu-active', '#7dd3fc');
    const subBg = gv('pg-submenu-bg', '#ffffff');
    const subHover = gv('pg-submenu-hover', '#eef3f8');
    const footerBg = gv('pg-footer-bg', '#0f172a');
    const footerTxt = gv('pg-footer-text', '#cbd5e1');
    const footerLink = gv('pg-footer-link', '#93c5fd');
    const footerLinkHover = gv('pg-footer-link-hover', '#ffffff');
    const logoUnderline = gc('pg-logo-underline');

    root.style.setProperty('--pg-primary', primary);
    root.style.setProperty('--pg-primary-hover', primaryHover);
    root.style.setProperty('--pg-secondary', secondary);
    root.style.setProperty('--pg-secondary-hover', secondaryHover);
    root.style.setProperty('--pg-link', link);
    root.style.setProperty('--pg-link-hover', linkHover);
    root.style.setProperty('--pg-bg', bg);
    root.style.setProperty('--pg-surface', surface);
    root.style.setProperty('--pg-text', text);
    root.style.setProperty('--pg-heading', heading);
    root.style.setProperty('--pg-header-bg', headerBg);
    root.style.setProperty('--pg-header-grad', headerGrad);
    root.style.setProperty('--pg-header-text', headerTxt);
    root.style.setProperty('--pg-header-link-hover', headerHover);
    root.style.setProperty('--pg-menu-link', menuLink);
    root.style.setProperty('--pg-menu-hover', menuHover);
    root.style.setProperty('--pg-menu-active', menuActive);
    root.style.setProperty('--pg-submenu-bg', subBg);
    root.style.setProperty('--pg-submenu-hover', subHover);
    const uNameModeLive = gv('pg-user-name-mode', 'auto');
    if (document.body) document.body.dataset.pgUnameAuto = uNameModeLive === 'custom' ? '0' : '1';
    const uNameWrapEl = document.getElementById('pg-user-name-col-wrap');
    if (uNameWrapEl) uNameWrapEl.style.opacity = uNameModeLive === 'custom' ? '1' : '.48';
    let finalUserNameCol = gv('pg-user-name-col', '#1e293b');
    if (uNameModeLive !== 'custom') {
      const avBtnNode = document.getElementById('pg-user-avatar-btn');
      const hdrNode = avBtnNode ? avBtnNode.parentElement : document.querySelector('.pg-header-bar, header.header, header#sp-header, .container-header, header');
      let foundComp = false;
      let el = hdrNode;
      while (el && el !== document.documentElement) {
        const stComp = window.getComputedStyle(el);
        const compBg = stComp.backgroundColor;
        const rgbM = compBg && compBg.match(/rgba?\((\d+),\s*(\d+),\s*(\d+)(?:,\s*([\d.]+))?\)/);
        if (rgbM && (rgbM[4] === undefined || parseFloat(rgbM[4]) > 0.25)) {
          const lumRgb = (0.299 * Number(rgbM[1]) + 0.587 * Number(rgbM[2]) + 0.114 * Number(rgbM[3])) / 255;
          finalUserNameCol = lumRgb > 0.62 ? '#1e293b' : '#ffffff';
          foundComp = true;
          break;
        }
        const biComp = stComp.backgroundImage;
        if (biComp && biComp !== 'none') {
          const gM = biComp.match(/rgba?\((\d+),\s*(\d+),\s*(\d+)/);
          if (gM) {
            const lumG = (0.299 * Number(gM[1]) + 0.587 * Number(gM[2]) + 0.114 * Number(gM[3])) / 255;
            finalUserNameCol = lumG > 0.62 ? '#1e293b' : '#ffffff';
            foundComp = true;
            break;
          }
        }
        el = el.parentElement;
      }
      if (!foundComp) finalUserNameCol = '#1e293b';
    }
    root.style.setProperty('--pg-user-name-color', finalUserNameCol);
    const liveAvName = document.querySelector('#pg-user-avatar-btn .pg-user-avatar-name');
    if (liveAvName) liveAvName.style.setProperty('color', finalUserNameCol, 'important');
    const rtContrastTag = document.getElementById('pg-user-contrast-runtime');
    if (rtContrastTag) rtContrastTag.textContent = `:root{--pg-user-name-color:${finalUserNameCol};}`;

    const mIndOn = gc('pg-mind-enable');
    const mIndPos = gv('pg-mind-pos', 'bottom');
    const mIndShowHov = gc('pg-mind-show-hover');
    let mIndWVal = gv('pg-mind-width', '6px').trim() || '6px';
    if (/^\d+(?:\.\d+)?$/.test(mIndWVal)) mIndWVal += 'px';
    const mIndHVal = gv('pg-mind-height', '6');
    const mIndOffVal = gv('pg-mind-offset', '4');
    const mIndRadVal = gv('pg-mind-radius', '50');
    const mIndColVal = gv('pg-mind-color', primary);
    const mIndHovVal = gv('pg-mind-hover-color', primaryHover);
    if (document.body) {
      document.body.classList.toggle('pg-menu-ind--on', mIndOn);
      document.body.classList.toggle('pg-menu-ind-pos--top', mIndPos === 'top');
      document.body.classList.toggle('pg-menu-ind-hover--on', mIndShowHov);
    }
    root.style.setProperty('--pg-mind-w', mIndWVal);
    root.style.setProperty('--pg-mind-h', mIndHVal + 'px');
    root.style.setProperty('--pg-mind-offset', mIndOffVal + 'px');
    root.style.setProperty('--pg-mind-radius', mIndRadVal + 'px');
    root.style.setProperty('--pg-mind-color', mIndColVal);
    root.style.setProperty('--pg-mind-hover-color', mIndHovVal);
    root.style.setProperty('--pg-footer-bg', footerBg);
    root.style.setProperty('--pg-footer-text', footerTxt);
    root.style.setProperty('--pg-footer-link', footerLink);
    root.style.setProperty('--pg-footer-link-hover', footerLinkHover);

    let liveStyleSheet = document.getElementById('pg-live-palette-overrides');
    if (!liveStyleSheet) { liveStyleSheet = document.createElement('style'); liveStyleSheet.id = 'pg-live-palette-overrides'; document.head.appendChild(liveStyleSheet); }

    const hdrBgRule = headerMode === 'gradient'
      ? `background-image: linear-gradient(135deg, ${headerBg}, ${headerGrad});`
      : `background-color: ${headerBg}; background-image: none;`;
    const ulRule = logoUnderline
      ? `.pg-brand-text { text-decoration: underline; text-underline-offset: 4px; }`
      : `.pg-brand-text, a.brand-logo, a.navbar-brand, .pg-brand-logo { text-decoration: none; }`;

    const ftrHVal = gv('pg-footer-height', '120');
    const ftrPyVal = gv('pg-footer-pad-y', '24');
    const ftrPxVal = gv('pg-footer-pad-x', '16');
    const ftrMenuDir = gv('pg-footer-menu-layout', 'horizontal');
    root.style.setProperty('--pg-footer-py', ftrPyVal + 'px');
    root.style.setProperty('--pg-footer-px', ftrPxVal + 'px');
    if (document.body) {
      document.body.classList.remove('pg-footer-menu--horizontal', 'pg-footer-menu--vertical');
      document.body.classList.add('pg-footer-menu--' + ftrMenuDir);
    }
    const slideDockEl = document.getElementById('pg-sliding-dock');
    if (slideDockEl) {
      const slideOn = gc('pg-slide-enable');
      const slideSide = gv('pg-slide-side', 'right');
      slideDockEl.style.display = slideOn ? 'flex' : 'none';
      slideDockEl.classList.toggle('pg-sliding-dock--left', slideSide === 'left');
      slideDockEl.style.setProperty('--pg-slide-top', gv('pg-slide-top', '46') + '%');
      slideDockEl.style.setProperty('--pg-slide-handle-bg', gv('pg-slide-handle-col', '#43658B'));
      slideDockEl.style.setProperty('--pg-slide-bg', gv('pg-slide-bg-col', '#0f172a'));
      slideDockEl.style.setProperty('--pg-slide-text', gv('pg-slide-txt-col', '#f8fafc'));
      slideDockEl.style.setProperty('--pg-slide-accent', gv('pg-slide-acc-col', '#43658B'));
      const slTitEl = slideDockEl.querySelector('.pg-sliding-tray__title');
      if (slTitEl) slTitEl.textContent = gv('pg-slide-title', 'Panel Deslizante') || 'Panel Deslizante';
    }
    root.style.setProperty('--pg-rel-bg', gv('pg-blog-rel-bg', '#f8fafc'));
    root.style.setProperty('--pg-rel-card-bg', gv('pg-blog-rel-card-bg', '#ffffff'));
    root.style.setProperty('--pg-rel-bc', gv('pg-blog-rel-bc', '#e2e8f0'));
    root.style.setProperty('--pg-rel-radius', gv('pg-blog-rel-rad', '14') + 'px');
    root.style.setProperty('--pg-rel-pad', gv('pg-blog-rel-pad', '24') + 'px');

    let sheetText = `.pg-header-bar, header.header, .container-header { ${hdrBgRule} }\n${ulRule}\nbody.pg-enabled .pg-footer-bar, body.pg-enabled footer#pg-site-footer, body.pg-enabled footer.footer, body.pg-enabled .container-footer, body.pg-enabled .pg-footer { min-height: ${ftrHVal}px; padding-block: ${ftrPyVal}px; padding-inline: ${ftrPxVal}px; background-color: ${footerBg}; background-image: none; color: ${footerTxt}; }\nbody.pg-enabled .pg-footer-bar a, body.pg-enabled footer#pg-site-footer a, body.pg-enabled footer.footer a, body.pg-enabled .container-footer a, body.pg-enabled .pg-footer a { color: ${footerLink}; }\nbody.pg-enabled .pg-footer-bar a:hover, body.pg-enabled footer#pg-site-footer a:hover, body.pg-enabled footer.footer a:hover, body.pg-enabled .container-footer a:hover, body.pg-enabled .pg-footer a:hover { color: ${footerLinkHover}; }`;
    if (customStyleOn) {
      sheetText += `
        :root { --bs-primary: ${primary}; --bs-body-bg: ${bg}; --bs-body-color: ${text}; --bs-link-color: ${link}; --bs-link-hover-color: ${linkHover}; --cassiopeia-color-primary: ${primary}; --cassiopeia-color-link: ${link}; --cassiopeia-color-hover: ${linkHover}; }
        body { background-color: ${bg}; color: ${text}; }
        a { color: ${link}; } a:hover { color: ${linkHover}; }
        a.btn-primary, .btn-primary, .pg-btn--primary { background-color: ${primary}; border-color: ${primary}; color: #ffffff; }
        .btn-primary:hover, .pg-btn--primary:hover { background-color: ${primaryHover}; border-color: ${primaryHover}; }
        a.btn-secondary, .btn-secondary, .readmore a, .readmore .btn { background-color: ${primary}; border-color: ${primary}; color: #ffffff; }
        .btn-secondary:hover { background-color: ${secondaryHover}; border-color: ${secondaryHover}; }
        .container-header .mod-menu > li > a, header.header .nav-link, .pg-nav a, .pg-header-bar a { color: ${menuLink}; }
        .container-header .mod-menu > li > a:hover, header.header .nav-link:hover, .pg-nav a:hover, .pg-header-bar a:hover { color: ${menuHover}; }
        .container-header .mod-menu > li.active > a, header.header .nav-link.active, .pg-nav a.active { color: ${menuActive}; }
        footer.footer, .container-footer, .pg-footer { background-color: ${footerBg}; color: ${footerTxt}; display: block; }
        footer.footer a, .container-footer a, .pg-footer a { color: ${footerLink}; }
        footer.footer a:hover, .container-footer a:hover, .pg-footer a:hover { color: ${footerLinkHover}; }
      `;
    }
    liveStyleSheet.textContent = sheetText;

    root.style.setProperty('--pg-logo-height', gv('pg-logo-height', '44') + 'px');
    root.style.setProperty('--pg-header-height', gv('pg-header-height', '80') + 'px');
    root.style.setProperty('--pg-container-max', gv('pg-container-width', '1320') + 'px');
    document.body.classList.toggle('pg-has-sticky-header', gc('pg-sticky-header'));
    document.body.classList.toggle('pg-boxed-layout', gc('pg-body-boxed'));

    // Vista previa en vivo de Header (borde, sombra, transparencia, shrink) y Artículo Completo
    let extraLiveTag = document.getElementById('pg-live-extra-css');
    if (!extraLiveTag) {
      extraLiveTag = document.createElement('style');
      extraLiveTag.id = 'pg-live-extra-css';
      document.head.appendChild(extraLiveTag);
    }
    const hexToRgbStr = (hex) => {
      let h = (hex || '#43658B').replace('#', '');
      if (h.length === 3) h = h[0]+h[0]+h[1]+h[1]+h[2]+h[2];
      return `${parseInt(h.slice(0,2),16)||67}, ${parseInt(h.slice(2,4),16)||101}, ${parseInt(h.slice(4,6),16)||139}`;
    };
    const shMap = { none: 'none', sm: '0 2px 8px rgba(15,23,42,.08)', md: '0 8px 22px rgba(15,23,42,.14)', lg: '0 16px 38px rgba(15,23,42,.22)' };
    const hOp = Math.max(10, Math.min(100, Number(gv('pg-header-opacity', '100')) || 100)) / 100;
    const hBbW = Math.max(0, Number(gv('pg-header-bb-w', '0')) || 0);
    const hBbC = gv('pg-header-bb-c', '#cbd5e1');
    const hSh = shMap[gv('pg-header-shadow', 'none')] || 'none';
    const hShrinkOn = gc('pg-header-shrink-on');
    const hShrinkH = Math.max(36, Number(gv('pg-header-shrink-h', '56')) || 56);
    const hShrinkLh = Math.max(18, Number(gv('pg-header-shrink-lh', '32')) || 32);
    const hShrinkHideLogo = gc('pg-header-shrink-hidelogo');

    const aImgPos = gv('pg-art-img-pos', 'above');
    const aImgAl = gv('pg-art-img-align', 'center');
    const aImgMt = Number(gv('pg-art-img-mt', '0')) || 0;
    const aImgMb = Number(gv('pg-art-img-mb', '24')) || 0;
    const aImgPad = Number(gv('pg-art-img-pad', '0')) || 0;
    const aImgRad = Number(gv('pg-art-img-rad', '12')) || 0;
    const aImgBw = Number(gv('pg-art-img-bw', '0')) || 0;
    const aImgBc = gv('pg-art-img-bc', '#cbd5e1');
    const aImgSh = shMap[gv('pg-art-img-sh', 'none')] || 'none';

    const aTitAl = gv('pg-art-tit-align', 'left');
    const aTitMt = Number(gv('pg-art-tit-mt', '0')) || 0;
    const aTitMb = Number(gv('pg-art-tit-mb', '18')) || 0;
    const aTitPad = Number(gv('pg-art-tit-pad', '0')) || 0;
    const aTitRad = Number(gv('pg-art-tit-rad', '0')) || 0;
    const aTitBw = Number(gv('pg-art-tit-bw', '0')) || 0;
    const aTitBc = gv('pg-art-tit-bc', '#cbd5e1');
    const aTitBg = gv('pg-art-tit-bg', '').trim();
    const aTitSh = shMap[gv('pg-art-tit-sh', 'none')] || 'none';
    const artLayoutMode = gv('pg-art-full-layout', 'default');
    document.body.classList.remove('pg-article-view--default', 'pg-article-view--boxed', 'pg-article-view--fullwidth');
    document.body.classList.add('pg-article-view--' + artLayoutMode);
    const readerToolsOn = gc('pg-art-reader-tools');
    const rTbEl = document.getElementById('pg-reader-toolbar');
    if (rTbEl) rTbEl.style.display = readerToolsOn ? 'flex' : 'none';

    const imgMarginAl = aImgAl === 'center' ? 'margin-left:auto;margin-right:auto;align-items:center;text-align:center;' : (aImgAl === 'right' ? 'margin-left:auto;margin-right:0;align-items:flex-end;text-align:right;' : 'margin-left:0;margin-right:auto;align-items:flex-start;text-align:left;');
    const imgInnerAl = aImgAl === 'center' ? 'margin-left:auto;margin-right:auto;' : (aImgAl === 'right' ? 'margin-left:auto;margin-right:0;' : 'margin-left:0;margin-right:auto;');
    const imgMaxW = aImgAl === 'center' ? '100%' : 'min(100%, 760px)';

    extraLiveTag.textContent = `
      body.pg-enabled .pg-header-bar, body.pg-enabled header.header, body.pg-enabled header#sp-header {
        ${hOp < 1 ? `background-color: rgba(${hexToRgbStr(headerBg)}, ${hOp}); backdrop-filter: blur(10px);` : ''}
        border-bottom: ${hBbW}px solid ${hBbC};
        box-shadow: ${hSh};
      }
      ${hShrinkOn ? `
        body.pg-enabled.pg-is-scrolled .pg-header-bar { min-height: ${hShrinkH}px; }
        body.pg-enabled.pg-is-scrolled .pg-header-bar .pg-custom-logo-img { max-height: ${hShrinkLh}px; height: ${hShrinkLh}px; }
        ${hShrinkHideLogo ? 'body.pg-enabled.pg-is-scrolled .pg-header-bar .pg-header-logo, body.pg-enabled.pg-is-scrolled .pg-header-bar .pg-header-logo-wrap, body.pg-enabled.pg-is-scrolled .pg-header-bar .pg-header-center-logo { display: none; }' : ''}
      ` : ''}
      body.pg-enabled .com-content-article .item-image, body.pg-enabled .item-page .item-image, body.pg-enabled .pg-injected-article-img {
        display: flex; flex-direction: column; width: ${imgMaxW}; ${imgMarginAl}
        margin-top: ${aImgMt}px; margin-bottom: ${aImgMb}px; padding: ${aImgPad}px;
        border-radius: ${aImgRad}px; border: ${aImgBw}px solid ${aImgBc}; box-shadow: ${aImgSh};
      }
      body.pg-enabled .com-content-article .item-image img, body.pg-enabled .item-page .item-image img, body.pg-enabled .pg-injected-article-img img {
        display: block; ${imgInnerAl}
      }
      body.pg-enabled .com-content-article .page-header, body.pg-enabled .item-page .page-header {
        text-align: ${aTitAl}; margin-top: ${aTitMt}px; margin-bottom: ${aTitMb}px; padding: ${aTitPad}px;
        border-radius: ${aTitRad}px; border: ${aTitBw}px solid ${aTitBc}; box-shadow: ${aTitSh};
        ${aTitBg ? `background-color: ${aTitBg};` : ''}
      }
      ${aImgPos === 'above' ? `
        body.pg-enabled .com-content-article, body.pg-enabled .item-page { display: flex; flex-direction: column; }
        body.pg-enabled .com-content-article > .item-image, body.pg-enabled .item-page > .item-image, body.pg-enabled .com-content-article > .pg-injected-article-img { order: -2; }
        body.pg-enabled .com-content-article > .page-header, body.pg-enabled .item-page > .page-header { order: -1; }
      ` : ''}
    `;

    applyLiveHeaderTopbarFooterPreview();
    applyLiveContactSocialFavicon();
    applyLiveLogoPreview();
    applyLiveTypography();
    applyLiveCustomCss();
    applyLiveBlogPreview();
  };

  // Historial Undo / Redo / Reset
  const undoBtn = document.getElementById('pg-btn-undo');
  const redoBtn = document.getElementById('pg-btn-redo');
  const resetBtn = document.getElementById('pg-btn-reset');
  const undoStack = [];
  const redoStack = [];
  let isRestoringHistory = false;

  const captureSnapshot = () => {
    const snap = {};
    form.querySelectorAll('input, select, textarea').forEach((el) => {
      if (!el.name) return;
      snap[el.name] = el.type === 'checkbox' ? (el.checked ? '1' : '0') : el.value;
    });
    snap.__blogRows = JSON.stringify(blogRows);
    snap.__layoutRows = JSON.stringify(lData);
    return JSON.stringify(snap);
  };

  const restoreSnapshot = (snapStr) => {
    if (!snapStr) return;
    isRestoringHistory = true;
    try {
      const snap = JSON.parse(snapStr);
      Object.entries(snap).forEach(([name, val]) => {
        if (name.startsWith('__')) return;
        const el = form.querySelector(`[name="${name}"]`);
        if (el) {
          if (el.type === 'checkbox') el.checked = val === '1';
          else el.value = val;
        }
      });
      if (snap.__blogRows) { blogRows = JSON.parse(snap.__blogRows); renderBlogBuilder(); }
      if (snap.__layoutRows) { lData = JSON.parse(snap.__layoutRows); rndLayout(); }
      ['pg-logo-image', 'pg-logo-mobile', 'pg-favicon-url', 'pg-cs-logo', 'pg-cs-bg', 'pg-err-img', 'pg-login-logo', 'pg-login-split-img', 'pg-profile-default-cover', 'pg-pwa-icon'].forEach(syncMediaPreview);
      applyLivePreview();
    } catch (e) {}
    isRestoringHistory = false;
  };

  const updateHistoryButtons = () => {
    if (undoBtn) undoBtn.disabled = undoStack.length <= 1;
    if (redoBtn) redoBtn.disabled = redoStack.length === 0;
  };

  const pushHistory = () => {
    if (isRestoringHistory) return;
    const current = captureSnapshot();
    if (undoStack.length > 0 && undoStack[undoStack.length - 1] === current) return;
    undoStack.push(current);
    if (undoStack.length > 40) undoStack.shift();
    redoStack.length = 0;
    updateHistoryButtons();
  };

  applyLivePreview();
  const initialSnapshot = captureSnapshot();
  undoStack.push(initialSnapshot);
  updateHistoryButtons();


  const autoEnableGroupForTarget = (el) => {
    if (!el || !el.id) return;
    const id = el.id;
    const enable = (chkId) => { const c = document.getElementById(chkId); if (c && !c.checked) c.checked = true; };
    if (['pg-font-slogan', 'pg-slogan-size', 'pg-slogan-weight', 'pg-slogan-style', 'pg-slogan-transform', 'pg-slogan-color'].includes(id)) enable('pg-slogan-font-on');
    else if (['pg-font-logo-text', 'pg-logo-text-size', 'pg-logo-text-weight', 'pg-logo-text-color'].includes(id)) enable('pg-logo-text-font-on');
    else if (['pg-font-body', 'pg-font-size', 'pg-body-weight', 'pg-line-height', 'pg-body-ls'].includes(id)) enable('pg-typo-body-on');
    else if (['pg-font-heading', 'pg-heading-weight', 'pg-heading-transform', 'pg-heading-lh', 'pg-heading-ls', 'pg-heading-style', 'pg-h1-size', 'pg-h2-size', 'pg-h3-size'].includes(id)) enable('pg-typo-head-on');
    else if (['pg-font-nav', 'pg-nav-size', 'pg-nav-weight', 'pg-nav-transform', 'pg-nav-ls'].includes(id)) enable('pg-typo-nav-on');
    else if (['pg-font-btn', 'pg-btn-size', 'pg-btn-weight', 'pg-btn-transform', 'pg-btn-ls'].includes(id)) enable('pg-typo-btn-on');
    else if (['pg-font-footer', 'pg-font-footer-mirror', 'pg-footer-size', 'pg-footer-weight'].includes(id)) enable('pg-typo-footer-on');
    else if (['pg-mind-shape', 'pg-mind-pos', 'pg-mind-width', 'pg-mind-height', 'pg-mind-offset', 'pg-mind-radius', 'pg-mind-color', 'pg-mind-hover-color'].includes(id)) enable('pg-mind-enable');
    else if (id === 'pg-user-name-col') { const mSel = document.getElementById('pg-user-name-mode'); if (mSel) mSel.value = 'custom'; }
  };

  form.addEventListener('input', (e) => {
    autoEnableGroupForTarget(e.target);
    if (e.target && e.target.tagName === 'SELECT') return;
    if (e.target && e.target.name) {
      document.querySelectorAll(`[name="${e.target.name}"]`).forEach((el) => { if (el !== e.target) el.value = e.target.value; });
    }
    if (e.target && e.target.id === 'pg-font-footer-mirror') {
      const mainF = document.getElementById('pg-font-footer');
      if (mainF) mainF.value = e.target.value;
    }
    if (e.target && e.target.id === 'pg-font-footer') {
      const mirF = document.getElementById('pg-font-footer-mirror');
      if (mirF) mirF.value = e.target.value;
    }
    if (e.target && e.target.id === 'pg-logo-text-color') {
      const onChk = document.getElementById('pg-logo-text-font-on');
      if (onChk && !onChk.checked) onChk.checked = true;
    }
    if (e.target && e.target.id === 'pg-slogan-color') {
      const onChk = document.getElementById('pg-slogan-font-on');
      if (onChk && !onChk.checked) onChk.checked = true;
    }
    applyLivePreview();
  });
  form.addEventListener('change', (e) => {
    if (e.target && e.target.id === 'pg-mind-shape') {
      const wInp = document.getElementById('pg-mind-width');
      const hInp = document.getElementById('pg-mind-height');
      const rInp = document.getElementById('pg-mind-radius');
      if (e.target.value === 'dot') {
        if (wInp) wInp.value = '6px';
        if (hInp) hInp.value = '6';
        if (rInp) rInp.value = '50';
      } else if (e.target.value === 'line') {
        if (wInp) wInp.value = '24px';
        if (hInp) hInp.value = '3';
        if (rInp) rInp.value = '4';
      } else if (e.target.value === 'full') {
        if (wInp) wInp.value = '100%';
        if (hInp) hInp.value = '3';
        if (rInp) rInp.value = '4';
      }
    }
    if (e.target && e.target.id === 'pg-hdr-login-display') {
      const txtColInp = document.getElementById('pg-hdr-login-txtcol');
      const txtHovInp = document.getElementById('pg-hdr-login-txthov');
      if (e.target.value === 'link') {
        if (txtColInp) txtColInp.value = '#ffffff';
        if (txtHovInp) txtHovInp.value = '#bae6fd';
      } else if (e.target.value === 'button') {
        if (txtColInp) txtColInp.value = '#1e293b';
        if (txtHovInp) txtHovInp.value = '#0f172a';
      }
    }
    autoEnableGroupForTarget(e.target);
    if (e.target && e.target.id === 'pg-font-footer-mirror') {
      const mainF = document.getElementById('pg-font-footer');
      if (mainF) mainF.value = e.target.value;
      const chkF = document.getElementById('pg-typo-footer-on');
      if (chkF) chkF.checked = true;
    }
    if (e.target && e.target.id === 'pg-font-footer') {
      const mirF = document.getElementById('pg-font-footer-mirror');
      if (mirF) mirF.value = e.target.value;
      const chkF = document.getElementById('pg-typo-footer-on');
      if (chkF) chkF.checked = true;
    }
    if (e.target && e.target.id === 'pg-layout-mode') {
      statusEl.textContent = e.target.value === 'custom_grid'
        ? 'Modo Rejilla PG activo (pulsa Guardar para aplicar estructura)'
        : 'Modo Plantilla nativa activo';
      statusEl.className = 'pg-topbar__status is-ok';
      setTimeout(() => { statusEl.textContent = ''; }, 3500);
    }
    applyLivePreview();
    pushHistory();
  });

  if (undoBtn) {
    undoBtn.addEventListener('click', () => {
      if (undoStack.length <= 1) return;
      redoStack.push(undoStack.pop());
      restoreSnapshot(undoStack[undoStack.length - 1]);
      updateHistoryButtons();
    });
  }
  if (redoBtn) {
    redoBtn.addEventListener('click', () => {
      if (redoStack.length === 0) return;
      const next = redoStack.pop();
      undoStack.push(next);
      restoreSnapshot(next);
      updateHistoryButtons();
    });
  }
  if (resetBtn) {
    resetBtn.addEventListener('click', () => {
      restoreSnapshot(initialSnapshot);
      undoStack.length = 0;
      undoStack.push(initialSnapshot);
      redoStack.length = 0;
      updateHistoryButtons();
      statusEl.textContent = 'Cambios restaurados.';
      statusEl.className = 'pg-topbar__status is-ok';
      setTimeout(() => { statusEl.textContent = ''; }, 2500);
    });
  }

  drawer.querySelectorAll('.pg-preset-card').forEach((card) => {
    card.addEventListener('click', () => {
      const p = PRESETS[card.dataset.preset];
      if (!p) return;
      document.getElementById('pg-custom-style-enable').checked = true;
      Object.entries(p).forEach(([k, v]) => {
        const inp = form.querySelector('[name="params[' + k + ']"]');
        if (inp) inp.value = v;
      });
      applyLivePreview();
      pushHistory();
    });
  });

  const customCssArea = document.getElementById('pg-custom-css');
  drawer.querySelectorAll('[data-insert-var]').forEach((chip) => {
    chip.addEventListener('click', () => {
      if (!customCssArea) return;
      const snippet = chip.dataset.insertVar;
      const start = customCssArea.selectionStart || 0;
      const end = customCssArea.selectionEnd || 0;
      customCssArea.value = customCssArea.value.slice(0, start) + snippet + customCssArea.value.slice(end);
      customCssArea.focus();
      applyLiveCustomCss();
      pushHistory();
    });
  });

  const downloadJsonFile = (obj, filename) => {
    const blob = new Blob([JSON.stringify(obj, null, 2)], { type: 'application/json' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = filename;
    a.click();
  };

  // 1. Import & Export GLOBAL (Todo el Framework)
  const exportBtn = document.getElementById('pg-export-json');
  if (exportBtn) {
    exportBtn.addEventListener('click', () => {
      if (lJson) lJson.value = JSON.stringify(lData);
      if (blogJsonEl) blogJsonEl.value = JSON.stringify(blogRows);
      const fd = new FormData(form);
      const out = { _pg_export_type: 'framework_full' };
      fd.forEach((v, k) => { const m = k.match(/^params\[(.+)\]$/); if (m) out[m[1]] = v; });
      downloadJsonFile(out, 'pg-framework-completo.json');
    });
  }

  const importInp = document.getElementById('pg-import-json');
  if (importInp) {
    importInp.addEventListener('change', (e) => {
      const file = e.target.files && e.target.files[0];
      if (!file) return;
      const reader = new FileReader();
      reader.onload = () => {
        try {
          const parsed = JSON.parse(String(reader.result));
          loadAllFromParams(parsed);
          if (parsed.layout_builder_json) {
            try { lData = JSON.parse(parsed.layout_builder_json); rndLayout(); } catch (e2) {}
          }
          if (parsed.blog_builder_json) {
            try { blogRows = JSON.parse(parsed.blog_builder_json); renderBlogBuilder(); } catch (e2) {}
          }
          applyLivePreview();
          pushHistory();
          statusEl.textContent = 'Configuración completa importada.';
          statusEl.className = 'pg-topbar__status is-ok';
        } catch (err) {
          statusEl.textContent = 'JSON inválido.';
          statusEl.className = 'pg-topbar__status is-err';
        }
      };
      reader.readAsText(file);
      importInp.value = '';
    });
  }

  // 2. Import & Export ESTRUCTURA (Solo Layout Builder)
  const exportLayoutBtn = document.getElementById('pg-export-layout-json');
  if (exportLayoutBtn) {
    exportLayoutBtn.addEventListener('click', () => {
      const payload = {
        _pg_export_type: 'layout_builder',
        layout_builder_mode: gv('pg-layout-mode', 'zones'),
        rows: lData
      };
      downloadJsonFile(payload, 'pg-estructura-layout.json');
    });
  }

  const importLayoutInp = document.getElementById('pg-import-layout-json');
  if (importLayoutInp) {
    importLayoutInp.addEventListener('change', (e) => {
      const file = e.target.files && e.target.files[0];
      if (!file) return;
      const reader = new FileReader();
      reader.onload = () => {
        try {
          const parsed = JSON.parse(String(reader.result));
          const rows = Array.isArray(parsed) ? parsed : (Array.isArray(parsed.rows) ? parsed.rows : (parsed.layout_builder_json ? JSON.parse(parsed.layout_builder_json) : null));
          if (!Array.isArray(rows) || rows.length === 0) throw new Error('Sin filas');
          lData = rows;
          if (parsed.layout_builder_mode) setF('pg-layout-mode', parsed.layout_builder_mode, 'zones');
          rndLayout();
          pushHistory();
          statusEl.textContent = 'Estructura de Layout importada.';
          statusEl.className = 'pg-topbar__status is-ok';
        } catch (err) {
          statusEl.textContent = 'Archivo de estructura no válido.';
          statusEl.className = 'pg-topbar__status is-err';
        }
      };
      reader.readAsText(file);
      importLayoutInp.value = '';
    });
  }

  // 3. Import & Export BLOG (Solo Diseño del Blog)
  const BLOG_KEYS = [
    'blog_layout_mode', 'blog_items_per_page', 'blog_pagination_type',
    'blog_show_search', 'blog_show_cat_filter', 'blog_card_bg',
    'blog_card_border_color', 'blog_card_border_width', 'blog_card_radius',
    'blog_card_padding', 'blog_grid_gap', 'blog_img_small_size',
    'blog_img_thumb_size', 'blog_img_medium_size', 'blog_img_large_size',
    'blog_crop_quality', 'blog_comments_engine', 'blog_comments_extension'
  ];
  const exportBlogBtn = document.getElementById('pg-export-blog-json');
  if (exportBlogBtn) {
    exportBlogBtn.addEventListener('click', () => {
      const fd = new FormData(form);
      const settings = {};
      BLOG_KEYS.forEach((bk) => {
        const val = fd.get('params[' + bk + ']');
        if (val !== null) settings[bk] = val;
      });
      settings.blog_show_search = gc('pg-blog-show-search') ? '1' : '0';
      settings.blog_show_cat_filter = gc('pg-blog-show-cats') ? '1' : '0';
      const payload = {
        _pg_export_type: 'blog_builder',
        settings,
        rows: blogRows
      };
      downloadJsonFile(payload, 'pg-diseno-blog.json');
    });
  }

  const importBlogInp = document.getElementById('pg-import-blog-json');
  if (importBlogInp) {
    importBlogInp.addEventListener('change', (e) => {
      const file = e.target.files && e.target.files[0];
      if (!file) return;
      const reader = new FileReader();
      reader.onload = () => {
        try {
          const parsed = JSON.parse(String(reader.result));
          const rows = Array.isArray(parsed) ? parsed : (Array.isArray(parsed.rows) ? parsed.rows : (parsed.blog_builder_json ? JSON.parse(parsed.blog_builder_json) : null));
          if (!Array.isArray(rows) || rows.length === 0) throw new Error('Sin filas de blog');
          if (parsed.settings && typeof parsed.settings === 'object') {
            loadAllFromParams(Object.assign({}, params, parsed.settings));
          }
          blogRows = rows;
          renderBlogBuilder();
          applyLiveBlogPreview();
          pushHistory();
          statusEl.textContent = 'Diseño de Blog importado.';
          statusEl.className = 'pg-topbar__status is-ok';
        } catch (err) {
          statusEl.textContent = 'Archivo de blog no válido.';
          statusEl.className = 'pg-topbar__status is-err';
        }
      };
      reader.readAsText(file);
      importBlogInp.value = '';
    });
  }

  // ==================== 12. GUARDAR Y COMPILAR ====================
  saveBtn.addEventListener('click', () => {
    const socialMap = {};
    form.querySelectorAll('[data-social]').forEach((inp) => { if (inp.value.trim()) socialMap[inp.dataset.social] = inp.value.trim(); });
    const socLinksEl = document.getElementById('pg-social-links-json');
    if (socLinksEl) socLinksEl.value = JSON.stringify(socialMap);
    if (customSocialJson) customSocialJson.value = JSON.stringify(customSocials);
    if (lJson) lJson.value = JSON.stringify(lData);
    if (blogJsonEl) blogJsonEl.value = JSON.stringify(blogRows);

    const fd = new FormData();
    fd.append('pg_action', 'save');
    form.querySelectorAll('input[name], select[name], textarea[name]').forEach((el) => {
      if (!el.name || el.disabled) return;
      if (el.type === 'checkbox') {
        fd.append(el.name, el.checked ? '1' : '0');
      } else if (el.type === 'radio') {
        if (el.checked) fd.append(el.name, el.value);
      } else {
        fd.append(el.name, el.value);
      }
    });

    saveBtn.disabled = true;
    statusEl.textContent = 'Guardando...';
    statusEl.className = 'pg-topbar__status';

    postAjax(fd).then((r) => {
      statusEl.textContent = (r && r.success) ? (r.message || 'Guardado') : ((r && r.message) || 'Error');
      statusEl.className = (r && r.success) ? 'pg-topbar__status is-ok' : 'pg-topbar__status is-err';
      if (r && r.success) {
        const prevBlogMode = params.blog_layout_mode || 'template';
        const nextBlogMode = gv('pg-blog-layout-mode', 'template');
        if (r.params && typeof r.params === 'object') {
          Object.assign(params, r.params);
        }
        if (currentViewport !== 'desktop' && deviceIframe.src) {
          deviceIframe.contentWindow.location.reload();
        }
        if (prevBlogMode !== nextBlogMode || studio.dataset.openSection === 'blog' || studio.dataset.openSection === 'layout') {
          const cleanReloadUrl = new URL(window.location.href);
          cleanReloadUrl.searchParams.delete('pg_force_tpl');
          cleanReloadUrl.searchParams.delete('pg_force_custom');
          cleanReloadUrl.searchParams.delete('pg_preview_only');
          cleanReloadUrl.searchParams.set('_ts', String(Date.now()));
          setTimeout(() => { window.location.href = cleanReloadUrl.toString(); }, 250);
        }
      }
    }).catch(() => {
      statusEl.textContent = 'Error de conexión';
      statusEl.className = 'pg-topbar__status is-err';
    }).finally(() => {
      saveBtn.disabled = false;
      setTimeout(() => { statusEl.textContent = ''; }, 4000);
    });
  });

  // ==================== BUSCADOR INSTANTÁNEO EN PG STUDIO ====================
  const studioSearchInp = document.getElementById('pg-studio-search-input');
  const studioSearchClear = document.getElementById('pg-studio-search-clear');
  if (studioSearchInp) {
    const normalizeSearch = (s) => (s || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
    const filterStudioSettings = () => {
      const q = normalizeSearch(studioSearchInp.value.trim());
      if (studioSearchClear) studioSearchClear.hidden = q === '';
      let emptyNotice = form.querySelector('.pg-studio-search-empty');
      if (emptyNotice) emptyNotice.remove();

      form.querySelectorAll('.pg-search-tag, .pg-studio-search-empty').forEach((t) => t.remove());
      if (q === '') {
        // Restaurar vista normal por pestaña activa sin pisar controles ocultos por lógica propia
        form.querySelectorAll('.pg-acc, .pg-field, .pg-switch, .pg-color-item, .pg-presets-grid, .pg-card-info, .pg-code-toolbar, .pg-lb-canvas, #pg-add-layout-row').forEach((el) => {
          if (el.style.display === 'none' && !el.hidden) el.style.display = '';
        });
        const activeSection = studio.dataset.openSection || 'basic';
        panes.forEach((p) => {
          const isMatch = p.dataset.pane === activeSection;
          p.hidden = !isMatch;
          p.style.display = isMatch ? 'block' : 'none';
        });
        drawer.classList.toggle('is-wide', activeSection === 'customcode' || activeSection === 'layout' || activeSection === 'blog');
        requestAnimationFrame(fitDrawerToViewport);
        return;
      }

      // Buscar en TODOS los paneles y desplegables
      drawer.classList.remove('is-wide');
      let matchesCount = 0;
      panes.forEach((pane) => {
        const paneKey = pane.dataset.pane || '';
        const dockBtn = dock.querySelector(`.pg-dock__item[data-section="${paneKey}"] span`);
        const sectionLabel = dockBtn ? dockBtn.textContent.trim() : paneKey;
        let paneHasMatch = false;

        const accs = Array.from(pane.querySelectorAll(':scope > details.pg-acc'));
        if (accs.length > 0) {
          accs.forEach((acc) => {
            const headEl = acc.querySelector(':scope > summary.pg-acc__head');
            const collectMeta = (node) => {
              if (!node) return '';
              const parts = [node.textContent || '', node.dataset?.searchTerms || '', node.getAttribute?.('aria-label') || ''];
              node.querySelectorAll?.('[data-search-terms],[placeholder],[aria-label]').forEach((child) => {
                parts.push(child.dataset?.searchTerms || '', child.getAttribute('placeholder') || '', child.getAttribute('aria-label') || '');
              });
              return normalizeSearch(parts.join(' '));
            };
            const headTxt = collectMeta(headEl);
            const accTxt = collectMeta(acc);
            const isMatch = accTxt.includes(q);
            acc.style.display = isMatch ? '' : 'none';
            if (isMatch) {
              acc.open = true;
              paneHasMatch = true;
              matchesCount++;
              if (headEl && !headEl.querySelector('.pg-search-tag')) {
                const badge = document.createElement('span');
                badge.className = 'pg-search-tag';
                badge.textContent = sectionLabel;
                headEl.prepend(badge);
              }
              // Resaltar/filtrar campos internos si el título del acordeón no coincide directamente
              const fields = Array.from(acc.querySelectorAll('.pg-acc__body > .pg-field, .pg-acc__body > .pg-field-row, .pg-acc__body > .pg-switch, .pg-acc__body > .pg-color-grid'));
              if (!headTxt.includes(q) && fields.length > 0) {
                fields.forEach((f) => {
                  f.style.display = collectMeta(f).includes(q) ? '' : 'none';
                });
              } else {
                fields.forEach((f) => { f.style.display = ''; });
              }
            }
          });
        } else {
          // Paneles sin acordeones (Estructura, Licencia, Código)
          const paneTxt = normalizeSearch(pane.textContent);
          if (paneTxt.includes(q)) {
            paneHasMatch = true;
            matchesCount++;
          }
        }

        pane.hidden = !paneHasMatch;
        pane.style.display = paneHasMatch ? 'block' : 'none';
      });

      if (matchesCount === 0) {
        const emptyDiv = document.createElement('div');
        emptyDiv.className = 'pg-studio-search-empty';
        emptyDiv.textContent = `No se encontraron ajustes para "${studioSearchInp.value.trim()}".`;
        form.appendChild(emptyDiv);
      }
      requestAnimationFrame(fitDrawerToViewport);
    };

    studioSearchInp.addEventListener('input', filterStudioSettings);
    if (studioSearchClear) {
      studioSearchClear.addEventListener('click', () => {
        studioSearchInp.value = '';
        filterStudioSettings();
        studioSearchInp.focus();
      });
    }
  }
});

// ==================== PARCHE v3.9.11: LOGO PG, ESLOGAN SIN BUCLE Y REJILLA SEGURA ====================
(() => {
  const getStudioLogoUrl = () => {
    const body = document.body;
    const base = (window.Joomla && Joomla.getOptions && Joomla.getOptions('system.paths')?.root) || '';
    const customLogo = document.getElementById('pg-logo-image')?.value?.trim();
    if (customLogo) {
      if (/^(https?:\/\/|\/)/i.test(customLogo)) return customLogo;
      return (base ? base.replace(/\/+$/, '') : '') + '/' + customLogo.replace(/^\/+/, '');
    }
    return (base ? base.replace(/\/+$/, '') : '') + '/media/plg_system_pg_framework/images/pg-logo.svg';
  };

  const syncStudioAndSlidingLogos = () => {
    const url = getStudioLogoUrl();
    document.querySelectorAll('#pg-fw-topbar .pg-topbar__logo, .pg-sliding-panel__logo, .pg-sliding-handle img').forEach((img) => {
      if (img.tagName === 'IMG' && img.getAttribute('src') !== url) {
        img.setAttribute('src', url);
      }
    });
  };

  let sloganSyncBusy = false;
  const syncSloganSafe = () => {
    if (sloganSyncBusy) return;
    sloganSyncBusy = true;
    try {
      const showChk = document.getElementById('pg-logo-show-slogan');
      const sloganInp = document.getElementById('pg-logo-slogan');
      const enabled = !!(showChk && showChk.checked);
      const text = sloganInp ? sloganInp.value.trim() : '';

      document.querySelectorAll('.pg-header-logo, .pg-header-logo-wrap').forEach((wrap) => {
        // Eliminar cualquier eslogan duplicado fuera del primero
        const existing = Array.from(wrap.querySelectorAll('.pg-logo-slogan'));
        existing.slice(1).forEach((el) => el.remove());
        let el = existing[0] || null;

        if (!enabled || !text) {
          if (el) el.remove();
          return;
        }
        if (!el) {
          el = document.createElement('span');
          el.className = 'pg-logo-slogan';
          wrap.appendChild(el);
        }
        if (el.textContent !== text) {
          el.textContent = text;
        }
      });
    } finally {
      sloganSyncBusy = false;
    }
  };

  const syncBlogGridSafe = () => {
    const modeSel = document.getElementById('pg-blog-layout-mode');
    const mode = modeSel ? modeSel.value : 'template';
    document.body.classList.toggle('pg-blog-mode--template', mode === 'template');
    document.body.classList.toggle('pg-blog-mode--custom', mode !== 'template');

    // Nunca ocultar #pg-blog-rows-container si contiene tarjetas visibles
    const rowsContainer = document.getElementById('pg-blog-rows-container');
    if (rowsContainer) {
      rowsContainer.hidden = false;
      rowsContainer.style.display = '';
    }
  };

  const syncLiveExtras = () => {
    syncStudioAndSlidingLogos();
    syncSloganSafe();
    syncBlogGridSafe();

    const strokeVal = String(document.getElementById('pg-header-search-stroke')?.value || '2.4');
    document.querySelectorAll('.pg-header-search svg, .pg-search-toggle svg').forEach((svg) => {
      svg.style.strokeWidth = strokeVal;
      svg.querySelectorAll('path, circle, line, polyline').forEach((p) => p.setAttribute('stroke-width', strokeVal));
    });

    const hideMobileHdr = !!document.getElementById('pg-mobile-hide-header')?.checked;
    const bttChk = document.getElementById('pg-back-to-top-opt');
    const showBtt = bttChk ? !!bttChk.checked : true;
    const showLeadTags = document.querySelector('[data-br-chk^="showTags:0"]')?.checked ?? true;
    const shrinkLh = Math.max(18, Number(document.getElementById('pg-header-shrink-lh')?.value || '32') || 32);

    let st = document.getElementById('pg-v3911-live-style');
    if (!st) {
      st = document.createElement('style');
      st.id = 'pg-v3911-live-style';
      document.head.appendChild(st);
    }
    st.textContent = `
      body.pg-enabled.pg-is-scrolled header img,
      body.pg-enabled.pg-is-scrolled .pg-header-bar img,
      body.pg-enabled.pg-is-scrolled .navbar-brand img { max-height: ${shrinkLh}px !important; height: auto !important; }
      ${hideMobileHdr ? '@media (max-width: 767.98px) { body.pg-enabled header, body.pg-enabled .pg-header-bar { display: none !important; } }' : ''}
      .pg-back-to-top, #pg-back-to-top, .back-to-top { display: ${showBtt ? '' : 'none !important'}; }
      .pg-blog-row-1 .pg-blog-card__tags, .pg-blog-row-1 .tags { display: ${showLeadTags ? '' : 'none !important'}; }
    `;
  };

  document.addEventListener('input', (e) => {
    if (e.target && e.target.closest('#pg-editor-form')) syncLiveExtras();
  });
  document.addEventListener('change', (e) => {
    if (e.target && e.target.closest('#pg-editor-form')) syncLiveExtras();
  });
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', syncLiveExtras);
  } else {
    syncLiveExtras();
  }
})();


// ==================== PARCHE v3.9.12: DEDUPLICAR CABECERA EN DOM ====================
(() => {
  const dedupHeaders = () => {
    const hdrs = Array.from(document.querySelectorAll('header.pg-header-bar'));
    if (hdrs.length > 1) {
      hdrs.slice(1).forEach((h) => h.remove());
    }
    document.querySelectorAll('.pg-sliding-panel img, .pg-sliding-handle img').forEach((img) => {
      if (!img.dataset.pgFallbackBound) {
        img.dataset.pgFallbackBound = '1';
        img.addEventListener('error', () => {
          img.src = 'data:image/svg+xml,%3Csvg xmlns=%27http://www.w3.org/2000/svg%27 viewBox=%270 0 64 64%27%3E%3Crect width=%2764%27 height=%2764%27 rx=%2712%27 fill=%27%2343658B%27/%3E%3Ctext x=%2732%27 y=%2741%27 text-anchor=%27middle%27 font-family=%27sans-serif%27 font-size=%2724%27 font-weight=%27800%27 fill=%27%23fff%27%3EPG%3C/text%3E%3C/svg%3E';
        }, { once: true });
      }
    });
  };
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', dedupHeaders);
  } else {
    dedupHeaders();
  }
})();


// ==================== PARCHE v3.9.59: VERSIÓN REAL + ANTI-CLONADO EN REJILLA ====================
(() => {
  const fixVersionAndClones = () => {
    const topVer = document.getElementById('pg-topbar-version');
    if (topVer && topVer.textContent.trim() !== 'v3.9.59') topVer.textContent = 'v3.9.59';
    const dockVer = document.querySelector('.pg-dock__ver');
    if (dockVer && dockVer.textContent.trim() !== 'v3.9.59') dockVer.textContent = 'v3.9.59';

    // Eliminar cualquier #pg-fw-studio o iframe anidado dentro del contenido principal del blog
    document.querySelectorAll('.com-content-category-blog #pg-fw-studio, .pg-blog-wrapper #pg-fw-studio, .com-content-category-blog iframe[src*="pg_studio_open"]').forEach((el) => el.remove());

    // Mantener solo la primera cabecera PG visible
    const hdrs = Array.from(document.querySelectorAll('header.pg-header-bar'));
    if (hdrs.length > 1) hdrs.slice(1).forEach((h) => h.remove());
  };
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', fixVersionAndClones);
  } else {
    fixVersionAndClones();
  }
  setTimeout(fixVersionAndClones, 300);
})();


// ==================== PARCHE v3.9.59: LOGO EN PESTAÑA + ANTI-DUPLICADO DE REJILLA ====================
(() => {
  const applyV3914 = () => {
    const topVer = document.getElementById('pg-topbar-version');
    if (topVer && topVer.textContent.trim() !== 'v3.9.59') topVer.textContent = 'v3.9.59';
    const dockVer = document.querySelector('.pg-dock__ver');
    if (dockVer && dockVer.textContent.trim() !== 'v3.9.59') dockVer.textContent = 'v3.9.59';

    // Evitar barras duplicadas apiladas dentro de la rejilla personalizada
    const bars = Array.from(document.querySelectorAll('.pg-header-bar'));
    if (bars.length > 1) {
      bars.slice(1).forEach((b) => b.remove());
    }
    
  };
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', applyV3914);
  } else {
    applyV3914();
  }
  setTimeout(applyV3914, 300);
})();


// ==================== PARCHE v3.9.59: LIMPIEZA FINAL CABECERA REJILLA ====================
(() => {
  const cleanGridHeader = () => {
    document.querySelectorAll('header.pg-section .pg-header-bar').forEach((bar) => {
      const hdr = bar.closest('header.pg-section');
      if (!hdr) return;
      hdr.querySelectorAll(':scope > .pg-container').forEach((c) => {
        if (c.style.display === 'none' || c.hidden) c.remove();
      });
    });
  };
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', cleanGridHeader);
  } else {
    cleanGridHeader();
  }
  setTimeout(cleanGridHeader, 250);
})();


// ==================== PARCHE v3.9.59: DESACTIVAR REJILLA PROPIA ROTA ====================
(() => {
  const lockZonesMode = () => {
    const sel = document.getElementById('pg-layout-mode');
    if (sel) {
      if (sel.value === 'custom_grid') sel.value = 'zones';
      const opt = sel.querySelector('option[value="custom_grid"]');
      if (opt) { opt.disabled = true; opt.hidden = true; }
    }
    const optsScript = document.getElementById('pg-editor-options');
    if (optsScript && optsScript.textContent) {
      try {
        const data = JSON.parse(optsScript.textContent);
        if (data && data.params && data.params.layout_builder_mode === 'custom_grid') {
          data.params.layout_builder_mode = 'zones';
          optsScript.textContent = JSON.stringify(data);
        }
      } catch (e) {}
    }
  };
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', lockZonesMode);
  } else {
    lockZonesMode();
  }
})();


// ==================== PARCHE v3.9.59: POSICIONES PERSONALIZADAS EN LAYOUT BUILDER ====================
(() => {
  const syncCustomPositions = () => {
    const hiddenJson = document.getElementById('pg-layout-builder-json');
    if (!hiddenJson || !hiddenJson.value) return;
    try {
      const rows = JSON.parse(hiddenJson.value);
      if (!Array.isArray(rows)) return;
      const positions = [];
      rows.forEach((row) => {
        if (!row || !Array.isArray(row.columns)) return;
        row.columns.forEach((col) => {
          if (!col) return;
          const p = String(col.position || '').trim();
          if (p && !positions.includes(p)) positions.push(p);
          const bp = String(col.bottomPosition || '').trim();
          if (bp && !positions.includes(bp)) positions.push(bp);
        });
      });
      document.body.setAttribute('data-pg-layout-positions', positions.join(','));
    } catch (e) {}
  };
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', syncCustomPositions);
  } else {
    syncCustomPositions();
  }
  document.addEventListener('change', (ev) => {
    if (ev.target && (ev.target.id === 'pg-layout-builder-json' || ev.target.closest('#pg-layout-rows-list'))) {
      setTimeout(syncCustomPositions, 60);
    }
  });
})();


// ==================== PARCHE v3.9.59: POSICIONES INVENTADAS EN INSPECTOR DE COLUMNA ====================
(() => {
  const enhanceColModal = () => {
    const body = document.getElementById('pg-lb-modal-body');
    if (!body || body.dataset.pgCustomPosBound === '1') return;
    const sel = body.querySelector('select[name*="position"], select[data-col-pos]');
    if (!sel) return;
    body.dataset.pgCustomPosBound = '1';
    const wrap = document.createElement('div');
    wrap.className = 'pg-field pg-custom-pos-manual';
    wrap.innerHTML = '<label>O escribe una posición inventada de Joomla</label><input type="text" class="pg-custom-pos-input" placeholder="Ej: mi-bloque-promo" />';
    const inp = wrap.querySelector('input');
    inp.value = sel.value || '';
    inp.addEventListener('input', () => {
      const val = inp.value.trim();
      if (!val) return;
      let opt = Array.from(sel.options).find((o) => o.value === val);
      if (!opt) {
        opt = document.createElement('option');
        opt.value = val;
        opt.textContent = val + ' (personalizada)';
        sel.appendChild(opt);
      }
      sel.value = val;
      sel.dispatchEvent(new Event('change', { bubbles: true }));
    });
    sel.parentElement.appendChild(wrap);
  };
  const obs = new MutationObserver(() => enhanceColModal());
  const modalBody = document.getElementById('pg-lb-modal-body');
  if (modalBody) obs.observe(modalBody, { childList: true, subtree: true });
})();


(() => {
  const pgPersistPos = (sel, val) => {
    const hidden = document.getElementById('pg-layout-builder-json');
    const modalBody = document.getElementById('pg-lb-modal-body');
    if (!hidden || !hidden.value || !modalBody) return;
    const colKey = modalBody.getAttribute('data-pg-col-key') || '';
    if (!colKey) return;
    const parts = colKey.split(':');
    const rIdx = parseInt(parts[0], 10);
    const cIdx = parseInt(parts[1], 10);
    if (Number.isNaN(rIdx) || Number.isNaN(cIdx)) return;
    try {
      const rows = JSON.parse(hidden.value);
      if (rows[rIdx] && rows[rIdx].columns && rows[rIdx].columns[cIdx]) {
        rows[rIdx].columns[cIdx].position = val;
        hidden.value = JSON.stringify(rows);
        hidden.dispatchEvent(new Event('change', { bubbles: true }));
      }
    } catch (e) {}
  };
  document.addEventListener('click', (ev) => {
    const pill = ev.target && ev.target.closest('[data-open-col]');
    const modalBody = document.getElementById('pg-lb-modal-body');
    if (pill && modalBody) {
      modalBody.setAttribute('data-pg-col-key', pill.getAttribute('data-open-col') || '');
    }
  }, true);
  document.addEventListener('input', (ev) => {
    const inp = ev.target && ev.target.closest('.pg-custom-pos-input');
    if (!inp) return;
    const modalBody = document.getElementById('pg-lb-modal-body');
    const sel = modalBody && modalBody.querySelector('select[name*="position"], select[data-col-pos]');
    if (sel) {
      const v = inp.value.trim();
      if (v) {
        sel.value = v;
        pgPersistPos(sel, v);
      }
    }
  });
})();


// ==================== PARCHE v3.9.59: HIDRATAR POSICIONES EN INSPECTOR DE COLUMNA ====================
(() => {
  const getAllPositions = () => {
    const list = [];
    const add = (p) => {
      const v = String(p || '').trim();
      if (v && !list.includes(v)) list.push(v);
    };
    const optsEl = document.getElementById('pg-editor-options');
    if (optsEl && optsEl.textContent) {
      try {
        const d = JSON.parse(optsEl.textContent);
        if (Array.isArray(d.positions)) d.positions.forEach(add);
        const lbRaw = d && d.params && d.params.layout_builder_json;
        if (lbRaw) {
          const rows = typeof lbRaw === 'string' ? JSON.parse(lbRaw) : lbRaw;
          if (Array.isArray(rows)) {
            rows.forEach((r) => {
              if (r && Array.isArray(r.columns)) {
                r.columns.forEach((c) => {
                  if (!c) return;
                  add(c.position);
                  add(c.bottomPosition);
                });
              }
            });
          }
        }
      } catch (e) {}
    }
    const bodyRaw = (document.body && document.body.getAttribute('data-pg-layout-positions')) || '';
    bodyRaw.split(',').forEach(add);
    return list;
  };

  const hydrateModalSelects = () => {
    const modalBody = document.getElementById('pg-lb-modal-body');
    if (!modalBody) return;
    const allPos = getAllPositions();
    if (!allPos.length) return;
    const selects = modalBody.querySelectorAll('select');
    selects.forEach((sel) => {
      const nameAttr = (sel.getAttribute('name') || '').toLowerCase();
      const dataAttr = (sel.getAttribute('data-col-pos') || sel.getAttribute('data-field') || '').toLowerCase();
      const hasKnownPos = Array.from(sel.options).some((o) =>
        ['sidebar-left', 'sidebar-right', 'banner', 'footer-1', 'footer-2', 'topbar-left', 'topbar-right'].includes(o.value)
      );
      if (!hasKnownPos && !nameAttr.includes('pos') && !dataAttr.includes('pos')) return;
      const currentVal = sel.value;
      allPos.forEach((pos) => {
        if (!Array.from(sel.options).some((o) => o.value === pos)) {
          const opt = document.createElement('option');
          opt.value = pos;
          opt.textContent = pos;
          sel.appendChild(opt);
        }
      });
      if (currentVal && Array.from(sel.options).some((o) => o.value === currentVal)) {
        sel.value = currentVal;
      }
      // Asegurar que exista el input manual de posición personalizada justo debajo del select
      if (!sel.parentElement.querySelector('.pg-custom-pos-input')) {
        const wrap = document.createElement('div');
        wrap.className = 'pg-field pg-custom-pos-manual';
        wrap.innerHTML = '<label>Posición personalizada (inventada en Joomla)</label><input type="text" class="pg-custom-pos-input" placeholder="Ej: mi-bloque-promo" />';
        const inp = wrap.querySelector('input');
        inp.value = sel.value || '';
        sel.parentElement.appendChild(wrap);
      } else {
        const inp = sel.parentElement.querySelector('.pg-custom-pos-input');
        if (inp && document.activeElement !== inp) {
          inp.value = sel.value || '';
        }
      }
    });
  };

  const modalBody = document.getElementById('pg-lb-modal-body');
  if (modalBody) {
    const mo = new MutationObserver(() => setTimeout(hydrateModalSelects, 20));
    mo.observe(modalBody, { childList: true, subtree: true });
  }
  document.addEventListener('click', (ev) => {
    if (ev.target && ev.target.closest('[data-open-col], [data-open-row]')) {
      setTimeout(hydrateModalSelects, 60);
    }
  }, true);
})();


// v3.9.59: asegurar persistencia al cambiar cualquier select de posición en el modal
document.addEventListener('change', (ev) => {
  const sel = ev.target && ev.target.closest('#pg-lb-modal-body select');
  if (!sel) return;
  const nameAttr = (sel.getAttribute('name') || '').toLowerCase();
  const dataAttr = (sel.getAttribute('data-col-pos') || sel.getAttribute('data-field') || '').toLowerCase();
  if (!nameAttr.includes('pos') && !dataAttr.includes('pos')) return;
  const hidden = document.getElementById('pg-layout-builder-json');
  const modalBody = document.getElementById('pg-lb-modal-body');
  if (!hidden || !hidden.value || !modalBody) return;
  const colKey = modalBody.getAttribute('data-pg-col-key') || '';
  const parts = colKey.split(':');
  const rIdx = parseInt(parts[0], 10);
  const cIdx = parseInt(parts[1], 10);
  if (Number.isNaN(rIdx) || Number.isNaN(cIdx)) return;
  try {
    const rows = JSON.parse(hidden.value);
    if (rows[rIdx] && rows[rIdx].columns && rows[rIdx].columns[cIdx]) {
      rows[rIdx].columns[cIdx].position = sel.value;
      hidden.value = JSON.stringify(rows);
      hidden.dispatchEvent(new Event('input', { bubbles: true }));
    }
  } catch (e) {}
}, true);
