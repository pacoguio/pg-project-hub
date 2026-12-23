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
use PacoGuio\Plugin\System\PgLinks\Extension\PgLinks;
use PacoGuio\Plugin\System\PgLinks\Helper\LinksRegistryHelper;

/**
 * Muestra la cabecera contextual dentro de la pestaña PG Links inyectada en cada extensión pg_*.
 *
 * @since  1.2.0
 */
final class PglinksextbannerField extends FormField
{
    /**
     * Tipo de campo.
     *
     * @var    string
     * @since  1.2.0
     */
    protected $type = 'Pglinksextbanner';

    /**
     * Renderiza la tarjeta informativa con acceso directo al panel centralizado de PG Links.
     *
     * @return  string
     *
     * @since   1.2.0
     */
    protected function getInput(): string
    {
        $element   = PgLinks::getActiveFormExtension() ?? 'pg_*';
        $centralUrl = htmlspecialchars(LinksRegistryHelper::getOwnPluginEditUrl(), ENT_QUOTES, 'UTF-8');
        $title     = htmlspecialchars(Text::sprintf('PLG_SYSTEM_PGLINKS_EXT_BANNER_TITLE', $element), ENT_QUOTES, 'UTF-8');
        $desc      = htmlspecialchars(Text::_('PLG_SYSTEM_PGLINKS_EXT_BANNER_DESC'), ENT_QUOTES, 'UTF-8');
        $btnLabel  = htmlspecialchars(Text::_('PLG_SYSTEM_PGLINKS_EXT_BANNER_CENTRAL_BTN'), ENT_QUOTES, 'UTF-8');

        return <<<HTML
<div class="pg-links-info-card">
    <div class="pg-links-info-header">
        <span class="pg-links-info-title">{$title}</span>
        <span class="pg-links-info-badge">PG Links</span>
    </div>
    <p class="pg-links-info-desc">{$desc}</p>
    <div class="pg-links-info-actions">
        <a href="{$centralUrl}" class="btn btn-sm btn-outline-primary" data-pglinks-ignore="1">
            <span class="icon-cog" aria-hidden="true"></span> {$btnLabel}
        </a>
    </div>
</div>
HTML;
    }
}
