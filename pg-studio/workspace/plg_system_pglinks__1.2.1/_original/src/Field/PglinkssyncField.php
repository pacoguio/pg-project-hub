<?php

/**
 * @package     Joomla.Plugin
 * @subpackage  System.pglinks
 *
 * @copyright   (C) 2026 Paco Guio. Todos los derechos reservados.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace PacoGuio\Plugin\System\PgLinks\Field;

\defined('_JEXEC') or die;

use Joomla\CMS\Form\FormField;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use PacoGuio\Plugin\System\PgLinks\Helper\LinksRegistryHelper;

/**
 * Botón de sincronización manual, exportación JSON y estado de la caché remota.
 *
 * @since  1.0.0
 */
final class PglinkssyncField extends FormField
{
    /**
     * Tipo de campo.
     *
     * @var    string
     * @since  1.0.0
     */
    protected $type = 'Pglinkssync';

    /**
     * Renderiza los controles de sincronización y exportación AJAX.
     *
     * @return  string
     *
     * @since   1.0.0
     */
    protected function getInput(): string
    {
        $cacheFile   = LinksRegistryHelper::getCacheFilePath();
        $statusText  = Text::_('PLG_SYSTEM_PGLINKS_CACHE_EMPTY');
        $statusClass = 'pg-links-sync-status is-empty';

        if (is_file($cacheFile)) {
            $mtime       = gmdate('Y-m-d H:i:s', (int) filemtime($cacheFile)) . ' UTC';
            $statusText  = Text::sprintf('PLG_SYSTEM_PGLINKS_CACHE_LAST_SYNC', $mtime);
            $statusClass = 'pg-links-sync-status is-ready';
        }

        $token     = Session::getFormToken();
        $syncUrl   = htmlspecialchars(
            Uri::base() . 'index.php?option=com_ajax&plugin=pglinks&group=system&format=json&pgaction=sync&' . $token . '=1',
            ENT_QUOTES,
            'UTF-8'
        );
        $exportUrl = htmlspecialchars(
            Uri::base() . 'index.php?option=com_ajax&plugin=pglinks&group=system&format=json&pgaction=export&' . $token . '=1',
            ENT_QUOTES,
            'UTF-8'
        );
        $btnLabel  = htmlspecialchars(Text::_('PLG_SYSTEM_PGLINKS_SYNC_BTN'), ENT_QUOTES, 'UTF-8');
        $expLabel  = htmlspecialchars(Text::_('PLG_SYSTEM_PGLINKS_EXPORT_BTN'), ENT_QUOTES, 'UTF-8');
        $syncing   = htmlspecialchars(Text::_('PLG_SYSTEM_PGLINKS_SYNCING'), ENT_QUOTES, 'UTF-8');
        $escStat   = htmlspecialchars($statusText, ENT_QUOTES, 'UTF-8');

        return <<<HTML
<div class="pg-links-sync-wrapper">
    <button
        type="button"
        class="btn btn-primary pg-links-sync-btn"
        data-pglinks-sync-url="{$syncUrl}"
        data-pglinks-syncing-text="{$syncing}"
        data-pglinks-default-text="{$btnLabel}"
    >
        <span class="icon-refresh" aria-hidden="true"></span> {$btnLabel}
    </button>
    <button
        type="button"
        class="btn btn-outline-secondary pg-links-export-btn"
        data-pglinks-export-url="{$exportUrl}"
    >
        <span class="icon-download" aria-hidden="true"></span> {$expLabel}
    </button>
    <div class="{$statusClass}" role="status" aria-live="polite">{$escStat}</div>
</div>
<div class="pg-links-export-panel is-hidden" aria-live="polite">
    <label class="form-label" for="pg-links-export-textarea">{$expLabel}</label>
    <textarea id="pg-links-export-textarea" class="form-control pg-links-export-code" rows="10" readonly></textarea>
</div>
HTML;
    }
}
