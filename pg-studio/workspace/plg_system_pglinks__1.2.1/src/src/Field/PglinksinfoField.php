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

/**
 * Muestra la ficha de información dinámica del plugin PG Links sin estilos inline.
 *
 * @since  1.0.0
 */
final class PglinksinfoField extends FormField
{
    /**
     * Tipo de campo.
     *
     * @var    string
     * @since  1.0.0
     */
    protected $type = 'Pglinksinfo';

    /**
     * Renderiza el HTML semántico de la tarjeta informativa.
     *
     * @return  string
     *
     * @since   1.0.0
     */
    protected function getInput(): string
    {
        $version      = '1.2.1';
        $manifestPath = JPATH_PLUGINS . '/system/pglinks/pglinks.xml';

        if (is_file($manifestPath)) {
            $xml = simplexml_load_file($manifestPath);

            if ($xml !== false && isset($xml->version)) {
                $version = (string) $xml->version;
            }
        }

        $title   = htmlspecialchars(Text::_('PLG_SYSTEM_PGLINKS'), ENT_QUOTES, 'UTF-8');
        $verText = htmlspecialchars(Text::sprintf('PLG_SYSTEM_PGLINKS_INFO_VERSION', $version), ENT_QUOTES, 'UTF-8');
        $desc    = htmlspecialchars(Text::_('PLG_SYSTEM_PGLINKS_INFO_DESC'), ENT_QUOTES, 'UTF-8');
        $webLbl  = htmlspecialchars(Text::_('PLG_SYSTEM_PGLINKS_INFO_WEB'), ENT_QUOTES, 'UTF-8');
        $docLbl  = htmlspecialchars(Text::_('PLG_SYSTEM_PGLINKS_INFO_DOCS'), ENT_QUOTES, 'UTF-8');
        $licText = htmlspecialchars(Text::_('PLG_SYSTEM_PGLINKS_INFO_LICENSE'), ENT_QUOTES, 'UTF-8');

        return <<<HTML
<div class="pg-links-info-card">
    <div class="pg-links-info-header">
        <span class="pg-links-info-title">{$title}</span>
        <span class="pg-links-info-badge">{$verText}</span>
    </div>
    <p class="pg-links-info-desc">{$desc}</p>
    <div class="pg-links-info-actions">
        <a href="https://pacoguio.com" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-primary" data-pglinks-ignore="1">{$webLbl}</a>
        <a href="https://pacoguio.com/recursos/documentacion/documentacion-pg-links" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-secondary" data-pglinks-ignore="1">{$docLbl}</a>
    </div>
    <p class="pg-links-info-license">{$licText}</p>
</div>
HTML;
    }
}
