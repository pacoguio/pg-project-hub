<?php
/**
 * @package     Joomla.Site
 * @subpackage  mod_pg_categories
 *
 * @copyright   (C) 2026 Paco Guio. Todos los derechos reservados.
 * @license     GNU General Public License version 2 or later
 */

namespace PacoGuio\Module\PgCategories\Site\Field;

\defined('_JEXEC') or die;

use Joomla\CMS\Form\FormField;
use Joomla\CMS\Language\Text;

class PgextinfoField extends FormField
{
    protected $type = 'Pgextinfo';

    protected function getLabel(): string
    {
        return '';
    }

    protected function getInput(): string
    {
        $xmlPath = JPATH_SITE . '/modules/mod_pg_categories/mod_pg_categories.xml';
        $version = '4.0.0';

        if (is_file($xmlPath)) {
            $xml = @simplexml_load_file($xmlPath);
            if ($xml !== false && isset($xml->version)) {
                $version = (string) $xml->version;
            }
        }

        $extName = Text::_('MOD_PG_CATEGORIES');

        return sprintf(
            '<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-4 pt-3 border-top text-muted small">'
            . '  <div>'
            . '    <strong class="text-body">%1$s</strong> '
            . '    <span class="badge bg-secondary ms-1">v%2$s</span>'
            . '  </div>'
            . '  <div>'
            . '    <a href="https://pacoguio.com" target="_blank" rel="noopener noreferrer" class="fw-semibold text-decoration-none">pacoguio.com</a>'
            . '  </div>'
            . '</div>',
            htmlspecialchars($extName, ENT_QUOTES, 'UTF-8'),
            htmlspecialchars($version, ENT_QUOTES, 'UTF-8')
        );
    }
}