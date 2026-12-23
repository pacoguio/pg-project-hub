(() => {
  const boot = () => {
    const rootEl = document.getElementById('pgpb-app');
    if (!rootEl) return;

    const cfgEl = document.getElementById('pgpb-cfg'); const cfg = JSON.parse(cfgEl ? cfgEl.textContent : '{}');
    const hiddenInput = document.getElementById(cfg.inputId);
    let state = cfg.initial || { container: {}, blocks: [] };
    let selectedTarget = 'container'; // 'container' o id de bloque

    const presets = {
      clean_light: {
        name: 'Blanco limpio',
        container: { bgColor: '#f8fafc', bgImage: '', bgOverlay: 0, textColor: '#1e293b', borderWidth: 2, borderStyle: 'solid', borderColor: '#cbd5e1', borderRadius: 16, padding: 32, shadow: 'soft', align: 'center', maxWidth: 680 }
      },
      soft_blue: {
        name: 'Azul profesional',
        container: { bgColor: '#eff6ff', bgImage: '', bgOverlay: 0, textColor: '#1e3a8a', borderWidth: 2, borderStyle: 'solid', borderColor: '#93c5fd', borderRadius: 18, padding: 34, shadow: 'medium', align: 'center', maxWidth: 680 }
      },
      warm_gold: {
        name: 'Dorado VIP',
        container: { bgColor: '#fffbeb', bgImage: '', bgOverlay: 0, textColor: '#78350f', borderWidth: 2, borderStyle: 'dashed', borderColor: '#f59e0b', borderRadius: 16, padding: 32, shadow: 'soft', align: 'center', maxWidth: 680 }
      },
      dark_modern: {
        name: 'Oscuro Dark',
        container: { bgColor: '#0f172a', bgImage: '', bgOverlay: 0, textColor: '#f8fafc', borderWidth: 1, borderStyle: 'solid', borderColor: '#334155', borderRadius: 18, padding: 36, shadow: 'strong', align: 'center', maxWidth: 680 }
      }
    };

    const shadows = {
      none: 'none',
      soft: '0 4px 14px rgba(15, 23, 42, 0.07)',
      medium: '0 10px 25px -5px rgba(15, 23, 42, 0.14), 0 8px 10px -6px rgba(15, 23, 42, 0.08)',
      strong: '0 20px 35px -5px rgba(15, 23, 42, 0.25), 0 10px 15px -6px rgba(15, 23, 42, 0.15)'
    };

    const esc = (s) => String(s ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#039;');

    const resolveImg = (raw) => {
      if (!raw) return '';
      const clean = String(raw).split('#')[0].trim();
      if (!clean) return '';
      if (/^https?:\/\//i.test(clean)) return clean;
      return cfg.rootUrl + '/' + clean.replace(/^\/+/, '');
    };

    const getLivePrice = () => {
      const pInput = document.querySelector('[name="jform[params][price]"]');
      const cInput = document.querySelector('[name="jform[params][currency]"]');
      const num = pInput ? parseFloat(String(pInput.value).replace(',', '.')) : cfg.price;
      const cur = cInput ? cInput.value : cfg.currency;
      const val = Number.isNaN(num) || num <= 0 ? 9.99 : num;
      if (cur === 'EUR') return val.toFixed(2).replace('.', ',') + ' €';
      if (cur === 'USD') return '$' + val.toFixed(2);
      if (cur === 'GBP') return '£' + val.toFixed(2);
      return val.toFixed(2) + ' ' + cur;
    };

    const saveState = () => {
      if (hiddenInput) {
        hiddenInput.value = JSON.stringify(state);
      }
    };

    const renderIconSvg = (icon, color, size) => {
      let inner = '<rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>';
      if (icon === 'crown') inner = '<path d="M2 17l2-10 5 4 3-6 3 6 5-4 2 10H2z"/><path d="M2 20h20"/>';
      if (icon === 'star') inner = '<polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>';
      if (icon === 'key') inner = '<circle cx="7.5" cy="15.5" r="5.5"/><path d="M21 2l-9.6 9.6"/><path d="M15.5 7.5l3 3L22 7l-3-3"/>';
      if (icon === 'shield') inner = '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>';
      return `<svg width="${size}" height="${size}" viewBox="0 0 24 24" fill="none" stroke="${esc(color)}" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">${inner}</svg>`;
    };

    const renderBlockPreview = (blk, idx, total) => {
      const c = state.container;
      const align = c.align === 'left' ? 'left' : 'center';
      const isSel = selectedTarget === blk.id ? 'is-selected' : '';
      let inner = '';

      if (blk.type === 'icon') {
        const sz = blk.size || 32;
        const boxSz = sz + 22;
        const margin = align === 'left' ? '0 0 0.5rem 0' : '0 auto 0.5rem auto';
        inner = `<div style="width:${boxSz}px;height:${boxSz}px;border-radius:50%;background:rgba(128,128,128,0.14);display:flex;align-items:center;justify-content:center;margin:${margin};">${renderIconSvg(blk.icon || 'lock', blk.color || c.textColor, sz)}</div>`;
      } else if (blk.type === 'heading') {
        inner = `<h3 style="margin:0;font-size:${blk.fontSize || 24}px;font-weight:700;line-height:1.25;color:${esc(blk.color || c.textColor)};">${esc(blk.text || 'Título')}</h3>`;
      } else if (blk.type === 'text') {
        inner = `<p style="margin:0;font-size:${blk.fontSize || 16}px;line-height:1.6;color:${esc(blk.color || c.textColor)};">${esc(blk.text || '').replace(/\n/g, '<br>')}</p>`;
      } else if (blk.type === 'image') {
        const src = resolveImg(blk.url);
        const margin = align === 'left' ? '0' : '0 auto';
        if (src) {
          inner = `<div style="max-width:${blk.width || 100}%;margin:${margin};"><img src="${esc(src)}" alt="${esc(blk.alt || '')}" style="width:100%;height:auto;display:block;border-radius:${blk.borderRadius ?? 10}px;"></div>`;
        } else {
          inner = `<div style="padding:18px;border:2px dashed #94a3b8;border-radius:8px;color:#64748b;font-size:13px;">Haz clic aquí y selecciona una imagen en el panel derecho</div>`;
        }
      } else if (blk.type === 'checklist') {
        const lines = String(blk.items || '').split('\n').map(s => s.trim()).filter(Boolean);
        const ulStyle = align === 'center' ? 'list-style:none;padding:0;margin:0 auto;display:inline-block;text-align:left;' : 'list-style:none;padding:0;margin:0;text-align:left;';
        inner = `<ul style="${ulStyle}">` + lines.map(l => `<li style="display:flex;align-items:center;gap:6px;margin-bottom:4px;font-size:15px;color:${esc(blk.color || c.textColor)};"><span style="color:${esc(blk.checkColor || '#16a34a')};font-weight:700;">&#10003;</span><span>${esc(l)}</span></li>`).join('') + `</ul>`;
      } else if (blk.type === 'price_badge') {
        const label = (blk.template || 'Acceso inmediato por {precio}').replace('{precio}', getLivePrice());
        inner = `<div><span style="display:inline-block;padding:0.4rem 1rem;border-radius:999px;font-weight:700;font-size:15px;background:${esc(blk.bgColor || '#e2e8f0')};color:${esc(blk.textColor || '#0f172a')};">${esc(label)}</span></div>`;
      } else if (blk.type === 'buttons') {
        const r = blk.borderRadius ?? 8;
        const justify = align === 'left' ? 'flex-start' : 'center';
        const btnCss = `display:inline-flex;align-items:center;gap:6px;padding:0.7rem 1.35rem;font-size:15px;font-weight:600;border-radius:${r}px;line-height:1.2;`;
        let btns = '';
        if ((blk.stripeText || '').trim() !== '') {
          btns += `<span style="${btnCss}background:${esc(blk.stripeBg || '#2563eb')};color:${esc(blk.stripeColor || '#ffffff')};">&#128179; ${esc(blk.stripeText)}</span>`;
        }
        if ((blk.paypalText || '').trim() !== '') {
          btns += `<span style="${btnCss}background:${esc(blk.paypalBg || '#ffc439')};color:${esc(blk.paypalColor || '#111827')};">&#127359; ${esc(blk.paypalText)}</span>`;
        }
        inner = `<div style="display:flex;flex-wrap:wrap;gap:8px;justify-content:${justify};">${btns || '<em style="font-size:12px;opacity:.7">Sin botones activos</em>'}</div>`;
      } else if (blk.type === 'divider') {
        inner = `<hr style="border:none;border-top:${blk.height || 1}px solid ${esc(blk.color || '#cbd5e1')};margin:6px 0;opacity:0.7;">`;
      }

      return `
        <div class="pgpb-block-item ${isSel}" data-select-block="${esc(blk.id)}">
          <div class="pgpb-block-actions">
            ${idx > 0 ? `<button type="button" data-move-up="${idx}" title="Subir">&#9650;</button>` : ''}
            ${idx < total - 1 ? `<button type="button" data-move-down="${idx}" title="Bajar">&#9660;</button>` : ''}
            <button type="button" data-dup-block="${idx}" title="Duplicar">&#10697;</button>
            <button type="button" class="del" data-del-block="${idx}" title="Eliminar">&#10005;</button>
          </div>
          ${inner}
        </div>
      `;
    };

    const openMediaPicker = (onSelect) => {
      const modal = document.createElement('div');
      modal.className = 'pgpb-media-modal';
      modal.innerHTML = `
        <div class="pgpb-media-dialog">
          <div class="d-flex justify-content-between align-items-center p-3 border-bottom bg-light">
            <strong>Seleccionar o subir imagen (Gestor Multimedia de Joomla)</strong>
            <button type="button" class="btn btn-sm btn-secondary" id="pgpb-close-media">Cerrar</button>
          </div>
          <iframe src="${esc(cfg.mediaUrl)}" style="border:0;width:100%;flex:1;"></iframe>
          <div class="p-2 bg-light border-top d-flex justify-content-between align-items-center">
            <small class="text-muted">Haz clic en una imagen dentro del gestor para seleccionarla, o pega su ruta directamente.</small>
            <button type="button" class="btn btn-primary btn-sm" id="pgpb-confirm-media">Usar imagen seleccionada</button>
          </div>
        </div>
      `;
      document.body.appendChild(modal);

      let chosenPath = '';
      const iframe = modal.querySelector('iframe');
      iframe.addEventListener('load', () => {
        try {
          const doc = iframe.contentDocument || iframe.contentWindow.document;
          doc.addEventListener('click', (ev) => {
            const item = ev.target.closest('[data-path], .media-browser-item, .img-preview');
            if (item && item.dataset && item.dataset.path) {
              chosenPath = 'images/' + item.dataset.path.replace(/^\/+/, '');
            }
          });
        } catch (e) {
          // Cross-origin fallback
        }
      });

      const close = () => modal.remove();
      modal.querySelector('#pgpb-close-media').addEventListener('click', close);
      modal.querySelector('#pgpb-confirm-media').addEventListener('click', () => {
        try {
          const win = iframe.contentWindow;
          if (win && win.Joomla && win.Joomla.selectedMediaFile && win.Joomla.selectedMediaFile.path) {
            chosenPath = win.Joomla.selectedMediaFile.path;
          }
        } catch (e) {}
        if (chosenPath) {
          onSelect(chosenPath);
        }
        close();
      });
    };

    const renderInspector = () => {
      const c = state.container;

      if (selectedTarget === 'container') {
        const bgImg = esc(c.bgImage || '');
        return `
          <div class="pgpb-inspector-header">
            <strong>&#127912; Estilo del Contenedor</strong>
            <span class="badge bg-primary">Fondo y Bordes</span>
          </div>

          <div class="pgpb-field">
            <label>Plantillas rápidas de color</label>
            <div class="d-flex flex-wrap gap-1">
              ${Object.entries(presets).map(([k, p]) => `<button type="button" class="btn btn-sm btn-outline-secondary" data-apply-preset="${k}">${esc(p.name)}</button>`).join('')}
            </div>
          </div>

          <div class="pgpb-row-2">
            <div class="pgpb-field">
              <label>Color de fondo</label>
              <input type="color" class="form-control form-control-color w-100" data-c-prop="bgColor" value="${esc(c.bgColor || '#f8fafc')}">
            </div>
            <div class="pgpb-field">
              <label>Color texto base</label>
              <input type="color" class="form-control form-control-color w-100" data-c-prop="textColor" value="${esc(c.textColor || '#1e293b')}">
            </div>
          </div>

          <div class="pgpb-field">
            <label>Imagen de fondo (opcional)</label>
            <div class="input-group input-group-sm">
              <input type="text" class="form-control" data-c-prop="bgImage" value="${bgImg}" placeholder="images/mi-fondo.jpg">
              <button type="button" class="btn btn-outline-primary" data-pick-media="container.bgImage">Elegir</button>
              ${bgImg ? `<button type="button" class="btn btn-outline-danger" data-clear-bg="1">&#10005;</button>` : ''}
            </div>
          </div>

          ${bgImg ? `
          <div class="pgpb-field">
            <label>Oscurecer imagen de fondo (${c.bgOverlay || 0}%)</label>
            <input type="range" class="form-range" min="0" max="85" step="5" data-c-prop="bgOverlay" data-num="1" value="${c.bgOverlay || 0}">
          </div>` : ''}

          <div class="pgpb-row-2">
            <div class="pgpb-field">
              <label>Grosor borde (${c.borderWidth ?? 2}px)</label>
              <input type="range" class="form-range" min="0" max="10" data-c-prop="borderWidth" data-num="1" value="${c.borderWidth ?? 2}">
            </div>
            <div class="pgpb-field">
              <label>Color del borde</label>
              <input type="color" class="form-control form-control-color w-100" data-c-prop="borderColor" value="${esc(c.borderColor || '#cbd5e1')}">
            </div>
          </div>

          <div class="pgpb-row-2">
            <div class="pgpb-field">
              <label>Estilo de borde</label>
              <select class="form-select form-select-sm" data-c-prop="borderStyle">
                <option value="solid" ${c.borderStyle === 'solid' ? 'selected' : ''}>Continua (Solid)</option>
                <option value="dashed" ${c.borderStyle === 'dashed' ? 'selected' : ''}>Discontinua (Dashed)</option>
                <option value="dotted" ${c.borderStyle === 'dotted' ? 'selected' : ''}>Puntos (Dotted)</option>
                <option value="double" ${c.borderStyle === 'double' ? 'selected' : ''}>Doble línea</option>
                <option value="none" ${c.borderStyle === 'none' ? 'selected' : ''}>Sin borde</option>
              </select>
            </div>
            <div class="pgpb-field">
              <label>Redondeo esquinas (${c.borderRadius ?? 16}px)</label>
              <input type="range" class="form-range" min="0" max="50" data-c-prop="borderRadius" data-num="1" value="${c.borderRadius ?? 16}">
            </div>
          </div>

          <div class="pgpb-row-2">
            <div class="pgpb-field">
              <label>Espacio interior (${c.padding ?? 32}px)</label>
              <input type="range" class="form-range" min="12" max="64" step="2" data-c-prop="padding" data-num="1" value="${c.padding ?? 32}">
            </div>
            <div class="pgpb-field">
              <label>Sombra</label>
              <select class="form-select form-select-sm" data-c-prop="shadow">
                <option value="none" ${c.shadow === 'none' ? 'selected' : ''}>Sin sombra</option>
                <option value="soft" ${c.shadow === 'soft' ? 'selected' : ''}>Suave</option>
                <option value="medium" ${c.shadow === 'medium' ? 'selected' : ''}>Media</option>
                <option value="strong" ${c.shadow === 'strong' ? 'selected' : ''}>Pronunciada</option>
              </select>
            </div>
          </div>

          <div class="pgpb-row-2">
            <div class="pgpb-field">
              <label>Alineación</label>
              <select class="form-select form-select-sm" data-c-prop="align">
                <option value="center" ${c.align !== 'left' ? 'selected' : ''}>Centrado</option>
                <option value="left" ${c.align === 'left' ? 'selected' : ''}>Izquierda</option>
              </select>
            </div>
            <div class="pgpb-field">
              <label>Ancho máx. (${c.maxWidth ?? 680}px)</label>
              <input type="range" class="form-range" min="360" max="1000" step="20" data-c-prop="maxWidth" data-num="1" value="${c.maxWidth ?? 680}">
            </div>
          </div>
        `;
      }

      const blk = state.blocks.find(b => b.id === selectedTarget);
      if (!blk) {
        selectedTarget = 'container';
        return renderInspector();
      }

      const backBtn = `<button type="button" class="btn btn-sm btn-outline-secondary" data-select-container="1">&larr; Fondo y Bordes</button>`;

      if (blk.type === 'icon') {
        return `
          <div class="pgpb-inspector-header"><strong>Icono</strong>${backBtn}</div>
          <div class="pgpb-field">
            <label>Tipo de icono</label>
            <select class="form-select form-select-sm" data-b-prop="icon">
              <option value="lock" ${blk.icon === 'lock' ? 'selected' : ''}>Candado</option>
              <option value="crown" ${blk.icon === 'crown' ? 'selected' : ''}>Corona VIP</option>
              <option value="star" ${blk.icon === 'star' ? 'selected' : ''}>Estrella</option>
              <option value="key" ${blk.icon === 'key' ? 'selected' : ''}>Llave</option>
              <option value="shield" ${blk.icon === 'shield' ? 'selected' : ''}>Escudo seguro</option>
            </select>
          </div>
          <div class="pgpb-row-2">
            <div class="pgpb-field">
              <label>Color</label>
              <input type="color" class="form-control form-control-color w-100" data-b-prop="color" value="${esc(blk.color || c.textColor)}">
            </div>
            <div class="pgpb-field">
              <label>Tamaño (${blk.size || 32}px)</label>
              <input type="range" class="form-range" min="20" max="56" data-b-prop="size" data-num="1" value="${blk.size || 32}">
            </div>
          </div>
        `;
      }

      if (blk.type === 'heading') {
        return `
          <div class="pgpb-inspector-header"><strong>Título</strong>${backBtn}</div>
          <div class="pgpb-field">
            <label>Texto del título</label>
            <input type="text" class="form-control form-control-sm" data-b-prop="text" value="${esc(blk.text || '')}">
          </div>
          <div class="pgpb-row-2">
            <div class="pgpb-field">
              <label>Color</label>
              <input type="color" class="form-control form-control-color w-100" data-b-prop="color" value="${esc(blk.color || c.textColor)}">
            </div>
            <div class="pgpb-field">
              <label>Tamaño (${blk.fontSize || 24}px)</label>
              <input type="range" class="form-range" min="16" max="40" data-b-prop="fontSize" data-num="1" value="${blk.fontSize || 24}">
            </div>
          </div>
        `;
      }

      if (blk.type === 'text') {
        return `
          <div class="pgpb-inspector-header"><strong>Bloque de Texto</strong>${backBtn}</div>
          <div class="pgpb-field">
            <label>Contenido</label>
            <textarea class="form-control form-control-sm" rows="4" data-b-prop="text">${esc(blk.text || '')}</textarea>
          </div>
          <div class="pgpb-row-2">
            <div class="pgpb-field">
              <label>Color</label>
              <input type="color" class="form-control form-control-color w-100" data-b-prop="color" value="${esc(blk.color || c.textColor)}">
            </div>
            <div class="pgpb-field">
              <label>Tamaño (${blk.fontSize || 16}px)</label>
              <input type="range" class="form-range" min="12" max="26" data-b-prop="fontSize" data-num="1" value="${blk.fontSize || 16}">
            </div>
          </div>
        `;
      }

      if (blk.type === 'image') {
        return `
          <div class="pgpb-inspector-header"><strong>Imagen</strong>${backBtn}</div>
          <div class="pgpb-field">
            <label>Imagen (desde Joomla o URL)</label>
            <div class="input-group input-group-sm">
              <input type="text" class="form-control" data-b-prop="url" value="${esc(blk.url || '')}" placeholder="images/banner.jpg">
              <button type="button" class="btn btn-primary" data-pick-media="block.url">Elegir</button>
            </div>
          </div>
          <div class="pgpb-field">
            <label>Texto alternativo (accesibilidad)</label>
            <input type="text" class="form-control form-control-sm" data-b-prop="alt" value="${esc(blk.alt || '')}">
          </div>
          <div class="pgpb-row-2">
            <div class="pgpb-field">
              <label>Ancho (${blk.width || 100}%)</label>
              <input type="range" class="form-range" min="20" max="100" step="5" data-b-prop="width" data-num="1" value="${blk.width || 100}">
            </div>
            <div class="pgpb-field">
              <label>Redondeo (${blk.borderRadius ?? 10}px)</label>
              <input type="range" class="form-range" min="0" max="50" data-b-prop="borderRadius" data-num="1" value="${blk.borderRadius ?? 10}">
            </div>
          </div>
        `;
      }

      if (blk.type === 'checklist') {
        return `
          <div class="pgpb-inspector-header"><strong>Lista de Ventajas</strong>${backBtn}</div>
          <div class="pgpb-field">
            <label>Elementos (uno por línea)</label>
            <textarea class="form-control form-control-sm" rows="4" data-b-prop="items">${esc(blk.items || '')}</textarea>
          </div>
          <div class="pgpb-row-2">
            <div class="pgpb-field">
              <label>Color texto</label>
              <input type="color" class="form-control form-control-color w-100" data-b-prop="color" value="${esc(blk.color || c.textColor)}">
            </div>
            <div class="pgpb-field">
              <label>Color check (&#10003;)</label>
              <input type="color" class="form-control form-control-color w-100" data-b-prop="checkColor" value="${esc(blk.checkColor || '#16a34a')}">
            </div>
          </div>
        `;
      }

      if (blk.type === 'price_badge') {
        return `
          <div class="pgpb-inspector-header"><strong>Etiqueta de Precio</strong>${backBtn}</div>
          <div class="pgpb-field">
            <label>Texto (usa {precio} para el importe automático)</label>
            <input type="text" class="form-control form-control-sm" data-b-prop="template" value="${esc(blk.template || 'Acceso inmediato por {precio}')}">
          </div>
          <div class="pgpb-row-2">
            <div class="pgpb-field">
              <label>Fondo etiqueta</label>
              <input type="color" class="form-control form-control-color w-100" data-b-prop="bgColor" value="${esc(blk.bgColor || '#e2e8f0')}">
            </div>
            <div class="pgpb-field">
              <label>Color texto</label>
              <input type="color" class="form-control form-control-color w-100" data-b-prop="textColor" value="${esc(blk.textColor || '#0f172a')}">
            </div>
          </div>
        `;
      }

      if (blk.type === 'buttons') {
        return `
          <div class="pgpb-inspector-header"><strong>Botones de Pago</strong>${backBtn}</div>
          <div class="pgpb-field">
            <label>Texto botón Tarjeta (Stripe) — vacío para ocultar</label>
            <input type="text" class="form-control form-control-sm" data-b-prop="stripeText" value="${esc(blk.stripeText ?? 'Pagar con tarjeta')}">
          </div>
          <div class="pgpb-row-2">
            <div class="pgpb-field">
              <label>Fondo Tarjeta</label>
              <input type="color" class="form-control form-control-color w-100" data-b-prop="stripeBg" value="${esc(blk.stripeBg || '#2563eb')}">
            </div>
            <div class="pgpb-field">
              <label>Texto Tarjeta</label>
              <input type="color" class="form-control form-control-color w-100" data-b-prop="stripeColor" value="${esc(blk.stripeColor || '#ffffff')}">
            </div>
          </div>
          <hr class="my-2">
          <div class="pgpb-field">
            <label>Texto botón PayPal — vacío para ocultar</label>
            <input type="text" class="form-control form-control-sm" data-b-prop="paypalText" value="${esc(blk.paypalText ?? 'Pagar con PayPal')}">
          </div>
          <div class="pgpb-row-2">
            <div class="pgpb-field">
              <label>Fondo PayPal</label>
              <input type="color" class="form-control form-control-color w-100" data-b-prop="paypalBg" value="${esc(blk.paypalBg || '#ffc439')}">
            </div>
            <div class="pgpb-field">
              <label>Texto PayPal</label>
              <input type="color" class="form-control form-control-color w-100" data-b-prop="paypalColor" value="${esc(blk.paypalColor || '#111827')}">
            </div>
          </div>
          <div class="pgpb-field">
            <label>Redondeo de botones (${blk.borderRadius ?? 8}px)</label>
            <input type="range" class="form-range" min="0" max="40" data-b-prop="borderRadius" data-num="1" value="${blk.borderRadius ?? 8}">
          </div>
        `;
      }

      if (blk.type === 'divider') {
        return `
          <div class="pgpb-inspector-header"><strong>Separador</strong>${backBtn}</div>
          <div class="pgpb-row-2">
            <div class="pgpb-field">
              <label>Color línea</label>
              <input type="color" class="form-control form-control-color w-100" data-b-prop="color" value="${esc(blk.color || '#cbd5e1')}">
            </div>
            <div class="pgpb-field">
              <label>Grosor (${blk.height || 1}px)</label>
              <input type="range" class="form-range" min="1" max="6" data-b-prop="height" data-num="1" value="${blk.height || 1}">
            </div>
          </div>
        `;
      }

      return '';
    };

    const render = () => {
      const c = state.container;
      const bw = c.borderWidth ?? 2;
      const bs = c.borderStyle || 'solid';
      const borderCss = (bw === 0 || bs === 'none') ? 'none' : `${bw}px ${bs} ${c.borderColor || '#cbd5e1'}`;
      const shadowCss = shadows[c.shadow || 'soft'] || shadows.soft;
      const bgImg = resolveImg(c.bgImage);
      let bgStyle = `background-color:${esc(c.bgColor || '#f8fafc')};`;
      if (bgImg) {
        const ov = (c.bgOverlay || 0) / 100;
        bgStyle += ov > 0
          ? `background-image:linear-gradient(rgba(15,23,42,${ov}),rgba(15,23,42,${ov})),url('${esc(bgImg)}');background-size:cover;background-position:center;`
          : `background-image:url('${esc(bgImg)}');background-size:cover;background-position:center;`;
      }

      const boxStyle = `${bgStyle}color:${esc(c.textColor || '#1e293b')};border:${borderCss};border-radius:${c.borderRadius ?? 16}px;padding:${c.padding ?? 32}px;text-align:${c.align === 'left' ? 'left' : 'center'};box-shadow:${shadowCss};max-width:${c.maxWidth ?? 680}px;margin:0 auto;`;

      const blocksHtml = state.blocks.map((b, i) => renderBlockPreview(b, i, state.blocks.length)).join('');

      rootEl.innerHTML = `
        <div class="pgpb-wrap">
          <div class="pgpb-canvas-panel">
            <div class="pgpb-toolbar">
              <div>
                <strong>Vista previa interactiva</strong>
                <div class="text-muted" style="font-size:12px;">Haz clic en cualquier elemento para editarlo o en el fondo para cambiar bordes y colores</div>
              </div>
              <button type="button" class="btn btn-sm btn-outline-primary" data-select-container="1">&#9881; Editar Fondo y Bordes</button>
            </div>

            <div class="pgpb-stage" data-select-container="1">
              <div class="pgpb-box-shell ${selectedTarget === 'container' ? 'is-selected' : ''}" style="${boxStyle}" data-select-container="1">
                ${blocksHtml}
              </div>
            </div>

            <div class="pgpb-add-bar">
              <button type="button" class="pgpb-add-btn" data-add-block="heading">+ Título</button>
              <button type="button" class="pgpb-add-btn" data-add-block="text">+ Texto</button>
              <button type="button" class="pgpb-add-btn" data-add-block="image">+ Imagen</button>
              <button type="button" class="pgpb-add-btn" data-add-block="checklist">+ Lista</button>
              <button type="button" class="pgpb-add-btn" data-add-block="price_badge">+ Precio</button>
              <button type="button" class="pgpb-add-btn" data-add-block="icon">+ Icono</button>
              <button type="button" class="pgpb-add-btn" data-add-block="divider">+ Línea</button>
            </div>
          </div>

          <div class="pgpb-inspector">
            ${renderInspector()}
          </div>
        </div>
      `;

      saveState();
    };

    // Delegación de clics
    rootEl.addEventListener('click', (e) => {
      const target = e.target;

      const moveUp = target.closest('[data-move-up]');
      if (moveUp) {
        e.stopPropagation();
        const idx = parseInt(moveUp.dataset.moveUp, 10);
        if (idx > 0) {
          [state.blocks[idx - 1], state.blocks[idx]] = [state.blocks[idx], state.blocks[idx - 1]];
          render();
        }
        return;
      }

      const moveDown = target.closest('[data-move-down]');
      if (moveDown) {
        e.stopPropagation();
        const idx = parseInt(moveDown.dataset.moveDown, 10);
        if (idx < state.blocks.length - 1) {
          [state.blocks[idx + 1], state.blocks[idx]] = [state.blocks[idx], state.blocks[idx + 1]];
          render();
        }
        return;
      }

      const dupBtn = target.closest('[data-dup-block]');
      if (dupBtn) {
        e.stopPropagation();
        const idx = parseInt(dupBtn.dataset.dupBlock, 10);
        const clone = JSON.parse(JSON.stringify(state.blocks[idx]));
        clone.id = 'blk_' + Date.now();
        state.blocks.splice(idx + 1, 0, clone);
        selectedTarget = clone.id;
        render();
        return;
      }

      const delBtn = target.closest('[data-del-block]');
      if (delBtn) {
        e.stopPropagation();
        const idx = parseInt(delBtn.dataset.delBlock, 10);
        state.blocks.splice(idx, 1);
        selectedTarget = 'container';
        render();
        return;
      }

      const addBtn = target.closest('[data-add-block]');
      if (addBtn) {
        e.stopPropagation();
        const type = addBtn.dataset.addBlock;
        const id = 'blk_' + Date.now();
        const c = state.container;
        const defaults = {
          heading: { id, type: 'heading', text: 'Nuevo subtítulo destacado', color: c.textColor, fontSize: 20 },
          text: { id, type: 'text', text: 'Escribe aquí tu mensaje adicional para convencer al lector.', color: c.textColor, fontSize: 15 },
          image: { id, type: 'image', url: '', alt: '', width: 100, borderRadius: 10 },
          checklist: { id, type: 'checklist', items: 'Acceso inmediato tras el pago\nContenido 100 % actualizado\nSin suscripciones ocultas', color: c.textColor, checkColor: '#16a34a' },
          price_badge: { id, type: 'price_badge', template: 'Acceso inmediato por {precio}', bgColor: '#e2e8f0', textColor: '#0f172a' },
          icon: { id, type: 'icon', icon: 'star', color: c.textColor, size: 32 },
          divider: { id, type: 'divider', color: c.borderColor || '#cbd5e1', height: 1 }
        };
        if (defaults[type]) {
          state.blocks.push(defaults[type]);
          selectedTarget = id;
          render();
        }
        return;
      }

      const presetBtn = target.closest('[data-apply-preset]');
      if (presetBtn) {
        e.stopPropagation();
        const p = presets[presetBtn.dataset.applyPreset];
        if (p) {
          state.container = { ...state.container, ...p.container };
          render();
        }
        return;
      }

      const pickMedia = target.closest('[data-pick-media]');
      if (pickMedia) {
        e.stopPropagation();
        const mode = pickMedia.dataset.pickMedia;
        openMediaPicker((path) => {
          if (mode === 'container.bgImage') {
            state.container.bgImage = path;
          } else if (mode === 'block.url') {
            const blk = state.blocks.find(b => b.id === selectedTarget);
            if (blk) blk.url = path;
          }
          render();
        });
        return;
      }

      const clearBg = target.closest('[data-clear-bg]');
      if (clearBg) {
        e.stopPropagation();
        state.container.bgImage = '';
        render();
        return;
      }

      const blkEl = target.closest('[data-select-block]');
      if (blkEl) {
        e.stopPropagation();
        const newId = blkEl.dataset.selectBlock;
        if (selectedTarget !== newId) {
          selectedTarget = newId;
          render();
        }
        return;
      }

      const contEl = target.closest('[data-select-container]');
      if (contEl && selectedTarget !== 'container') {
        selectedTarget = 'container';
        render();
      }
    });

    // Actualización en vivo al escribir o mover sliders en el inspector (sin perder el foco)
    const syncInspectorInput = (e) => {
      const el = e.target;
      if (el.dataset.cProp) {
        const prop = el.dataset.cProp;
        state.container[prop] = el.dataset.num ? parseInt(el.value, 10) : el.value;
        updateCanvasOnly();
      } else if (el.dataset.bProp) {
        const blk = state.blocks.find(b => b.id === selectedTarget);
        if (blk) {
          const prop = el.dataset.bProp;
          blk[prop] = el.dataset.num ? parseInt(el.value, 10) : el.value;
          updateCanvasOnly();
        }
      }
    };

    const updateCanvasOnly = () => {
      const c = state.container;
      const bw = c.borderWidth ?? 2;
      const bs = c.borderStyle || 'solid';
      const borderCss = (bw === 0 || bs === 'none') ? 'none' : `${bw}px ${bs} ${c.borderColor || '#cbd5e1'}`;
      const shadowCss = shadows[c.shadow || 'soft'] || shadows.soft;
      const bgImg = resolveImg(c.bgImage);
      let bgStyle = `background-color:${esc(c.bgColor || '#f8fafc')};`;
      if (bgImg) {
        const ov = (c.bgOverlay || 0) / 100;
        bgStyle += ov > 0
          ? `background-image:linear-gradient(rgba(15,23,42,${ov}),rgba(15,23,42,${ov})),url('${esc(bgImg)}');background-size:cover;background-position:center;`
          : `background-image:url('${esc(bgImg)}');background-size:cover;background-position:center;`;
      }
      const boxStyle = `${bgStyle}color:${esc(c.textColor || '#1e293b')};border:${borderCss};border-radius:${c.borderRadius ?? 16}px;padding:${c.padding ?? 32}px;text-align:${c.align === 'left' ? 'left' : 'center'};box-shadow:${shadowCss};max-width:${c.maxWidth ?? 680}px;margin:0 auto;`;

      const stage = rootEl.querySelector('.pgpb-stage');
      if (stage) {
        const blocksHtml = state.blocks.map((b, i) => renderBlockPreview(b, i, state.blocks.length)).join('');
        stage.innerHTML = `<div class="pgpb-box-shell ${selectedTarget === 'container' ? 'is-selected' : ''}" style="${boxStyle}" data-select-container="1">${blocksHtml}</div>`;
      }
      saveState();
    };

    rootEl.addEventListener('input', syncInspectorInput);
    rootEl.addEventListener('change', (e) => {
      syncInspectorInput(e);
      if (e.target.tagName === 'SELECT') render();
    });

    // Sincronizar también si el usuario cambia el precio en la pestaña 4
    document.addEventListener('input', (e) => {
      if (e.target && (e.target.name === 'jform[params][price]' || e.target.name === 'jform[params][currency]')) {
        updateCanvasOnly();
      }
    });

    render();

    const syncModeVisibility = () => {
      const checked = document.querySelector('[name="jform[params][custom_html_mode]"]:checked');
      const isHtml = checked ? checked.value === '1' : false;
      const vbWrapper = rootEl.closest('.control-group');
      const editorField = document.querySelector('[name="jform[params][notice_html]"]');
      const editorGroup = editorField ? editorField.closest('.control-group') : null;
      const infoButtons = document.querySelector('[data-pgpaylock-info] .alert-success');
      const infoButtonsGroup = infoButtons ? infoButtons.closest('.control-group') : null;

      if (vbWrapper) {
        vbWrapper.style.setProperty('display', isHtml ? 'none' : 'flex', 'important');
      }
      if (editorGroup) {
        editorGroup.style.setProperty('display', isHtml ? 'block' : 'none', 'important');
      }
      if (infoButtonsGroup) {
        infoButtonsGroup.style.setProperty('display', isHtml ? 'flex' : 'none', 'important');
      }
    };

    document.addEventListener('change', (e) => {
      if (e.target && e.target.name === 'jform[params][custom_html_mode]') {
        syncModeVisibility();
      }
    });
    document.addEventListener('click', (e) => {
      if (e.target && e.target.closest && e.target.closest('label[for^="jform_params_custom_html_mode"]')) {
        setTimeout(syncModeVisibility, 15);
      }
    });
    syncModeVisibility();

  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
  window.addEventListener('load', () => {
    const el = document.getElementById('pgpb-app');
    if (el && !el.querySelector('.pgpb-wrap')) {
      boot();
    }
  });
})();