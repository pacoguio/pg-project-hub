<?php
/**
 * @package     PG Sidebar Menu (mod_pg_sidebarmenu)
 * @author      Paco Guio <info@pacoguio.com>
 * @copyright   (C) 2026 Paco Guio. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace PacoGuio\Module\PgSidebarmenu\Site\Field;

defined('_JEXEC') or die;

use Joomla\CMS\Form\FormField;
use Joomla\CMS\Language\Text;

class PginfoField extends FormField
{
    protected $type = 'Pginfo';

    protected function getLabel(): string
    {
        return '';
    }

    protected function getInput(): string
    {
        static $cachedVersion = null;

        if ($cachedVersion === null) {
            $cachedVersion = '1.4.0';
            $manifestPath  = JPATH_SITE . '/modules/mod_pg_sidebarmenu/mod_pg_sidebarmenu.xml';

            if (is_file($manifestPath)) {
                $content = @file_get_contents($manifestPath);
                if ($content !== false && preg_match('/<version>([^<]+)<\/version>/i', $content, $m)) {
                    $cachedVersion = trim($m[1]);
                }
            }
        }

        $safeVersion = htmlspecialchars($cachedVersion, ENT_QUOTES, 'UTF-8');
        $docUrl      = 'https://pacoguio.com/recursos/documentacion/documentacion-pg-sidebarmenu';
        $siteUrl     = 'https://pacoguio.com';

        return '<div class="card border-primary mt-2">'
            . '<div class="card-body">'
            . '<h4 class="card-title mb-1">PG Sidebar Menu <span class="badge bg-primary">v' . $safeVersion . '</span></h4>'
            . '<p class="text-muted mb-2">' . Text::_('MOD_PG_SIDEBARMENU_INFO_AUTHOR') . ' <strong>Paco Guio</strong> · '
            . Text::_('MOD_PG_SIDEBARMENU_INFO_LICENSE') . '</p>'
            . '<div class="d-flex flex-wrap gap-2">'
            . '<a href="' . $siteUrl . '" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-primary">'
            . Text::_('MOD_PG_SIDEBARMENU_INFO_WEBSITE') . '</a>'
            . '<a href="' . $docUrl . '" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-primary">'
            . Text::_('MOD_PG_SIDEBARMENU_INFO_DOCS') . '</a>'
            . '</div>'
            . '</div>'
            . '</div>';
    }
}
