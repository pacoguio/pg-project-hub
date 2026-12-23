<?php

/**
 * @package     Joomla.Plugin
 * @subpackage  System.pg_framework
 *
 * @copyright   (C) 2026 Paco Guio - pacoguio.com
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace PacoGuio\Plugin\System\PgFramework\Field;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\FormField;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;

class PgarticlebadgeField extends FormField
{
    protected $type = 'Pgarticlebadge';

    protected function getLabel(): string { return ''; }

    protected function getInput(): string
    {
        $app = Factory::getApplication();
        $doc = $app->getDocument();
        if (method_exists($doc, 'getWebAssetManager')) {
            $wa = $doc->getWebAssetManager();
            $wa->getRegistry()->addExtensionRegistryFile('plg_system_pg_framework');
            $wa->useStyle('plg_system_pg_framework.admin');
            $wa->useScript('plg_system_pg_framework.article');
        }
        $rawVal  = is_string($this->value) ? $this->value : (is_array($this->value) ? json_encode($this->value) : '{}');
        $decoded = json_decode($rawVal ?: '{}', true);
        if (!is_array($decoded)) {
            $decoded = [];
        }
        $safeJson = htmlspecialchars(json_encode($decoded, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}', ENT_QUOTES, 'UTF-8');
        $token    = htmlspecialchars(Session::getFormToken(), ENT_QUOTES, 'UTF-8');
        $rootUrl  = htmlspecialchars(rtrim(Uri::root(true), '/') . '/', ENT_QUOTES, 'UTF-8');
        $ajaxUrl  = htmlspecialchars(rtrim(Uri::base(true), '/') . '/index.php?option=com_ajax&plugin=pg_framework&group=system&format=json', ENT_QUOTES, 'UTF-8');
        $fieldId  = htmlspecialchars($this->id, ENT_QUOTES, 'UTF-8');
        $fieldNm  = htmlspecialchars($this->name, ENT_QUOTES, 'UTF-8');

        return <<<HTML
<div class="pg-art-blog-box pg-art-badge-box" id="pg-art-badge-widget" data-ajax-url="{$ajaxUrl}" data-token="{$token}" data-root-url="{$rootUrl}" data-input-id="{$fieldId}">
    <div class="pg-art-blog-head">
        <h4>Distintivo / Badge del Artículo en Vista Blog</h4>
        <p>Añade un distintivo personalizable (<em>Nuevo, Destacado, Guía, Oferta…</em>) para identificar este artículo en los listados de blog. Puedes elegir texto, icono, posición, forma y colores.</p>
    </div>

    <div class="pg-badge-editor-grid">
        <div class="pg-badge-controls-col">
            <label class="pg-badge-switch">
                <input type="checkbox" id="pg-badge-enable" />
                <span><strong>Activar Badge en este artículo</strong></span>
            </label>

            <div class="pg-badge-field">
                <label for="pg-badge-text">Texto del Badge</label>
                <input type="text" id="pg-badge-text" class="form-control" placeholder="Ej: Destacado, Nuevo, Guía..." maxlength="40" />
            </div>

            <div class="pg-badge-field">
                <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;">
                    <label>Icono del Badge</label>
                    <span id="pg-badge-icon-selected-name" style="font-size:.76rem;font-weight:700;color:#43658B;">Estrella (Destacado)</span>
                </div>
                <input type="hidden" id="pg-badge-icon" value="star" />
                <div class="pg-badge-icon-palette" id="pg-badge-icon-palette" role="group" aria-label="Selector visual de iconos">
                <button type="button" class="pg-badge-icon-btn" data-icon-val="none" title="Sin icono"><span>Ninguno</span></button>
                <button type="button" class="pg-badge-icon-btn" data-icon-val="star" title="Estrella (Destacado)"><svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg></button>
                <button type="button" class="pg-badge-icon-btn" data-icon-val="star-outline" title="Estrella contorno"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg></button>
                <button type="button" class="pg-badge-icon-btn" data-icon-val="flame" title="Fuego (Tendencia / Hot)"><svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2c.5 3.5-1.5 5.5-3 7.5-1.2 1.6-2 3.2-2 5 0 3.3 2.7 6 6 6s6-2.7 6-6c0-4.4-3.3-8.1-7-12.5zm0 16c-1.7 0-3-1.3-3-3 0-1.1.6-2.1 1.5-3 .4 1.1 1.3 1.8 2.5 1.8.8 0 1.5-.3 2-.8.3.6.5 1.3.5 2 0 1.7-1.6 3-3.5 3z"/></svg></button>
                <button type="button" class="pg-badge-icon-btn" data-icon-val="bolt" title="Rayo (Novedad / Flash)"><svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg></button>
                <button type="button" class="pg-badge-icon-btn" data-icon-val="sparkles" title="Destellos (Premium / Pro)"><svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2l2.2 5.8L20 10l-5.8 2.2L12 18l-2.2-5.8L4 10l5.8-2.2L12 2zm7 13l1.1 2.9L23 19l-2.9 1.1L19 23l-1.1-2.9L15 19l2.9-1.1L19 15z"/></svg></button>
                <button type="button" class="pg-badge-icon-btn" data-icon-val="crown" title="Corona (VIP / Exclusivo)"><svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M2 18h20v2H2v-2zm2-2L2 6l5.5 4.5L12 4l4.5 6.5L22 6l-2 10H4z"/></svg></button>
                <button type="button" class="pg-badge-icon-btn" data-icon-val="gem" title="Diamante (Top / Lujo)"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><polygon points="6 3 18 3 22 9 12 21 2 9 6 3"/><line x1="2" y1="9" x2="22" y2="9"/></svg></button>
                <button type="button" class="pg-badge-icon-btn" data-icon-val="award" title="Medalla (Recomendado)"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" aria-hidden="true"><circle cx="12" cy="8" r="6"/><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"/></svg></button>
                <button type="button" class="pg-badge-icon-btn" data-icon-val="trophy" title="Trofeo (Ganador / Top 1)"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M6 9H4.5a2.5 2.5 0 0 1 0-5H6"/><path d="M18 9h1.5a2.5 2.5 0 0 0 0-5H18"/><path d="M4 22h16"/><path d="M10 14.66V17c0 .55-.47.98-.97 1.21C7.85 18.75 7 20.24 7 22"/><path d="M14 14.66V17c0 .55.47.98.97 1.21C16.15 18.75 17 20.24 17 22"/><path d="M18 2H6v7a6 6 0 0 0 12 0V2Z"/></svg></button>
                <button type="button" class="pg-badge-icon-btn" data-icon-val="tag" title="Etiqueta (Oferta / Promo)"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" aria-hidden="true"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/></svg></button>
                <button type="button" class="pg-badge-icon-btn" data-icon-val="percent" title="Porcentaje (Descuento)"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><line x1="19" y1="5" x2="5" y2="19"/><circle cx="6.5" cy="6.5" r="2.5"/><circle cx="17.5" cy="17.5" r="2.5"/></svg></button>
                <button type="button" class="pg-badge-icon-btn" data-icon-val="gift" title="Regalo (Bonus / Gratis)"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><polyline points="20 12 20 22 4 22 4 12"/><rect x="2" y="7" width="20" height="5"/><line x1="12" y1="22" x2="12" y2="7"/><path d="M12 7H7.5a2.5 2.5 0 0 1 0-5C11 2 12 7 12 7z"/><path d="M12 7h4.5a2.5 2.5 0 0 0 0-5C13 2 12 7 12 7z"/></svg></button>
                <button type="button" class="pg-badge-icon-btn" data-icon-val="check" title="Verificado (Check)"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg></button>
                <button type="button" class="pg-badge-icon-btn" data-icon-val="shield-check" title="Escudo Verificado (Oficial)"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><polyline points="9 12 11 14 15 10"/></svg></button>
                <button type="button" class="pg-badge-icon-btn" data-icon-val="rocket" title="Cohete (Lanzamiento)"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M4.5 16.5c-1.5 1.26-2 5-2 5s3.74-.5 5-2c.71-.84.7-2.13-.09-2.91a2.18 2.18 0 0 0-2.91-.09z"/><path d="m12 15-3-3a22 22 0 0 1 2-3.95A12.88 12.88 0 0 1 22 2c0 2.72-.78 7.5-6 11a22.35 22.35 0 0 1-4 2z"/></svg></button>
                <button type="button" class="pg-badge-icon-btn" data-icon-val="trending-up" title="Tendencia (En alza)"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/></svg></button>
                <button type="button" class="pg-badge-icon-btn" data-icon-val="megaphone" title="Megáfono (Anuncio / Noticia)"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="m3 11 18-5v12L3 13v-2z"/><path d="M11.6 16.8a3 3 0 1 1-5.8-1.6"/></svg></button>
                <button type="button" class="pg-badge-icon-btn" data-icon-val="bell" title="Campana (Alerta / Aviso)"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg></button>
                <button type="button" class="pg-badge-icon-btn" data-icon-val="clock" title="Reloj (Última hora / Rápido)"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg></button>
                <button type="button" class="pg-badge-icon-btn" data-icon-val="calendar" title="Calendario (Evento / Fecha)"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg></button>
                <button type="button" class="pg-badge-icon-btn" data-icon-val="pin" title="Chincheta (Fijado)"><svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M16 3H8v2h1v5l-2 2v2h4v7l1 1 1-1v-7h4v-2l-2-2V5h1V3z"/></svg></button>
                <button type="button" class="pg-badge-icon-btn" data-icon-val="bookmark" title="Marcador (Imprescindible)"><svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"/></svg></button>
                <button type="button" class="pg-badge-icon-btn" data-icon-val="heart" title="Corazón (Favorito)"><svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg></button>
                <button type="button" class="pg-badge-icon-btn" data-icon-val="thumbs-up" title="Pulgar arriba (Popular)"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M14 9V5a3 3 0 0 0-3-3l-4 9v11h11.28a2 2 0 0 0 2-1.7l1.38-9a2 2 0 0 0-2-2.3zM7 22H4a2 2 0 0 1-2-2v-7a2 2 0 0 1 2-2h3"/></svg></button>
                <button type="button" class="pg-badge-icon-btn" data-icon-val="eye" title="Ojo (Más visto)"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg></button>
                <button type="button" class="pg-badge-icon-btn" data-icon-val="video" title="Vídeo (Play)"><svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><polygon points="5 3 19 12 5 21 5 3"/></svg></button>
                <button type="button" class="pg-badge-icon-btn" data-icon-val="camera" title="Cámara (Galería / Fotos)"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg></button>
                <button type="button" class="pg-badge-icon-btn" data-icon-val="mic" title="Micrófono (Podcast / Audio)"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M12 1a3 3 0 0 0-3 3v8a3 3 0 0 0 6 0V4a3 3 0 0 0-3-3z"/><path d="M19 10v2a7 7 0 0 1-14 0v-2"/><line x1="12" y1="19" x2="12" y2="23"/></svg></button>
                <button type="button" class="pg-badge-icon-btn" data-icon-val="book" title="Libro (Guía / Tutorial)"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" aria-hidden="true"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg></button>
                <button type="button" class="pg-badge-icon-btn" data-icon-val="file-text" title="Documento (Informe / PDF)"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg></button>
                <button type="button" class="pg-badge-icon-btn" data-icon-val="code" title="Código (Desarrollo / Tech)"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><polyline points="16 18 22 12 16 6"/><polyline points="8 6 2 12 8 18"/></svg></button>
                <button type="button" class="pg-badge-icon-btn" data-icon-val="download" title="Descarga (Recurso)"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg></button>
                <button type="button" class="pg-badge-icon-btn" data-icon-val="lock" title="Candado (Solo miembros)"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg></button>
                <button type="button" class="pg-badge-icon-btn" data-icon-val="lightbulb" title="Bombilla (Idea / Consejo)"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M9 18h6"/><path d="M10 22h4"/><path d="M15.09 14c.18-.98.65-1.74 1.41-2.5A4.65 4.65 0 0 0 18 8 6 6 0 0 0 6 8c0 1 .23 2.23 1.5 3.5A4.61 4.61 0 0 1 8.91 14"/></svg></button>
                <button type="button" class="pg-badge-icon-btn" data-icon-val="compass" title="Brújula (Explorar / Rutas)"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polygon points="16.24 7.76 14.12 14.12 7.76 16.24 9.88 9.88 16.24 7.76"/></svg></button>
                <button type="button" class="pg-badge-icon-btn" data-icon-val="info" title="Información (Nota / Info)"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg></button>
                <button type="button" class="pg-badge-icon-btn" data-icon-val="custom" title="Subir icono propio"><span>+ Subir</span></button>
            </div>
            </div>

            <div class="pg-badge-custom-icon-bar" id="pg-badge-custom-icon-wrap" hidden>
                <input type="file" id="pg-badge-icon-file" accept="image/svg+xml,image/png,image/webp,image/jpeg" class="form-control form-control-sm" />
                <button type="button" id="pg-badge-icon-upload-btn" class="btn btn-sm btn-secondary">Subir icono</button>
                <span id="pg-badge-icon-status" class="pg-badge-mini-status"></span>
            </div>

            <div class="pg-badge-row-2">
                <div class="pg-badge-field">
                    <label for="pg-badge-pos">Posición en la tarjeta</label>
                    <select id="pg-badge-pos" class="form-select">
                        <option value="top-left">Sobre imagen · Arriba Izquierda</option>
                        <option value="top-right">Sobre imagen · Arriba Derecha</option>
                        <option value="bottom-left">Sobre imagen · Abajo Izquierda</option>
                        <option value="bottom-right">Sobre imagen · Abajo Derecha</option>
                        <option value="above-title">Encima del título</option>
                        <option value="inline-title">Junto al título (en línea)</option>
                        <option value="below-title">Debajo del título / meta</option>
                    </select>
                </div>
                <div class="pg-badge-field">
                    <label for="pg-badge-shape">Forma del Badge</label>
                    <select id="pg-badge-shape" class="form-select">
                        <option value="pill">Cápsula redondeada (Pill)</option>
                        <option value="rounded">Rectangular redondeado</option>
                        <option value="square">Rectangular recto</option>
                        <option value="ribbon-left">Cinta lateral izquierda</option>
                        <option value="ribbon-right">Cinta lateral derecha</option>
                        <option value="tag-cut">Etiqueta biselada</option>
                    </select>
                </div>
            </div>

            <div class="pg-badge-row-3">
                <div class="pg-badge-field">
                    <label for="pg-badge-bg-mode">Tipo de fondo</label>
                    <select id="pg-badge-bg-mode" class="form-select">
                        <option value="solid">Color sólido</option>
                        <option value="gradient">Degradado</option>
                    </select>
                </div>
                <div class="pg-badge-field">
                    <label for="pg-badge-bg">Color Fondo 1</label>
                    <input type="color" id="pg-badge-bg" class="form-control form-control-color w-100" value="#43658B" />
                </div>
                <div class="pg-badge-field" id="pg-badge-bg2-wrap">
                    <label for="pg-badge-bg2">Color Fondo 2</label>
                    <input type="color" id="pg-badge-bg2" class="form-control form-control-color w-100" value="#1e293b" />
                </div>
            </div>

            <div class="pg-badge-row-3">
                <div class="pg-badge-field">
                    <label for="pg-badge-text-col">Color Texto / Icono</label>
                    <input type="color" id="pg-badge-text-col" class="form-control form-control-color w-100" value="#ffffff" />
                </div>
                <div class="pg-badge-field">
                    <label for="pg-badge-border-col">Color Borde</label>
                    <input type="color" id="pg-badge-border-col" class="form-control form-control-color w-100" value="#ffffff" />
                </div>
                <div class="pg-badge-field">
                    <label for="pg-badge-border-w">Grosor Borde (px)</label>
                    <input type="number" id="pg-badge-border-w" class="form-control" min="0" max="5" value="0" />
                </div>
            </div>

            <div class="pg-badge-row-4">
                <div class="pg-badge-field">
                    <label for="pg-badge-size">Tamaño (px)</label>
                    <input type="number" id="pg-badge-size" class="form-control" min="9" max="20" value="11" />
                </div>
                <div class="pg-badge-field">
                    <label for="pg-badge-weight">Peso</label>
                    <select id="pg-badge-weight" class="form-select">
                        <option value="600">600</option>
                        <option value="700" selected>700</option>
                        <option value="800">800</option>
                    </select>
                </div>
                <div class="pg-badge-field">
                    <label for="pg-badge-transform">Mayúsculas</label>
                    <select id="pg-badge-transform" class="form-select">
                        <option value="uppercase" selected>MAYÚS</option>
                        <option value="none">Normal</option>
                        <option value="capitalize">Capital</option>
                    </select>
                </div>
                <div class="pg-badge-field">
                    <label for="pg-badge-shadow">Sombra</label>
                    <select id="pg-badge-shadow" class="form-select">
                        <option value="sm" selected>Suave</option>
                        <option value="md">Media</option>
                        <option value="none">Sin sombra</option>
                    </select>
                </div>
            </div>

            <div class="pg-badge-row-3">
                <div class="pg-badge-field">
                    <label for="pg-badge-pad-y">Padding Vert. (px)</label>
                    <input type="number" id="pg-badge-pad-y" class="form-control" min="2" max="16" value="4" />
                </div>
                <div class="pg-badge-field">
                    <label for="pg-badge-pad-x">Padding Hor. (px)</label>
                    <input type="number" id="pg-badge-pad-x" class="form-control" min="5" max="28" value="10" />
                </div>
                <div class="pg-badge-field">
                    <label for="pg-badge-offset">Separación borde (px)</label>
                    <input type="number" id="pg-badge-offset" class="form-control" min="0" max="32" value="12" />
                </div>
            </div>
        </div>

        <div class="pg-badge-preview-col">
            <div class="pg-badge-preview-label">Vista previa en tarjeta de Blog</div>
            <div class="pg-badge-mock-card" id="pg-badge-mock-card">
                <div class="pg-badge-mock-media" id="pg-badge-mock-media">
                    <span>Imagen del artículo</span>
                </div>
                <div class="pg-badge-mock-body" id="pg-badge-mock-body">
                    <div class="pg-badge-mock-meta">CATEGORÍA · FECHA</div>
                    <div class="pg-badge-mock-title" id="pg-badge-mock-title">Título de ejemplo del artículo</div>
                    <div class="pg-badge-mock-lines"></div>
                </div>
            </div>
        </div>
    </div>

    <input type="hidden" name="{$fieldNm}" id="{$fieldId}" value="{$safeJson}" />
</div>
HTML;
    }
}
