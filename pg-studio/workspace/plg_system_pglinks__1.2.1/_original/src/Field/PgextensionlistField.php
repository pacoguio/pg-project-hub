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

use Joomla\CMS\Form\Field\ListField;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use PacoGuio\Plugin\System\PgLinks\Helper\LinksRegistryHelper;

/**
 * Desplegable dinámico con las extensiones pg_* detectadas en el sitio.
 *
 * @since  1.0.0
 */
final class PgextensionlistField extends ListField
{
    /**
     * Tipo de campo.
     *
     * @var    string
     * @since  1.0.0
     */
    protected $type = 'Pgextensionlist';

    /**
     * Construye las opciones del selector a partir de las extensiones pg_* instaladas.
     *
     * @return  array<int, object>
     *
     * @since   1.0.0
     */
    protected function getOptions(): array
    {
        $options   = parent::getOptions();
        $installed = LinksRegistryHelper::getInstalledPgExtensions();
        $seen      = [];

        $options[] = HTMLHelper::_('select.option', '', Text::_('PLG_SYSTEM_PGLINKS_SELECT_EXTENSION_PLACEHOLDER'));

        foreach ($installed as $ext) {
            $el       = $ext['element'];
            $seen[$el] = true;
            $ver      = $ext['version'] !== '' ? ' (v' . $ext['version'] . ')' : '';
            $label    = $el . ' — ' . strtoupper($ext['type']) . $ver;

            $options[] = HTMLHelper::_('select.option', $el, $label);
        }

        $currentVal = strtolower(trim((string) $this->value));

        if ($currentVal !== '' && !isset($seen[$currentVal])) {
            $options[] = HTMLHelper::_(
                'select.option',
                $currentVal,
                $currentVal . ' — ' . Text::_('PLG_SYSTEM_PGLINKS_NOT_INSTALLED_TAG')
            );
        }

        return $options;
    }
}
