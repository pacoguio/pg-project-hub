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

use Joomla\CMS\Factory;
use Joomla\CMS\Form\FormField;
use Joomla\CMS\Language\Text;

class PgiconField extends FormField
{
    protected $type = 'Pgicon';

    private const ICONS = [
        ''                               => 'Sin icono',
        'fa-solid fa-layer-group'        => 'Capas / Todas',
        'fa-solid fa-folder'             => 'Carpeta',
        'fa-solid fa-folder-open'        => 'Carpeta abierta',
        'fa-solid fa-tag'                => 'Etiqueta',
        'fa-solid fa-tags'               => 'Etiquetas',
        'fa-solid fa-newspaper'          => 'Noticias / Blog',
        'fa-solid fa-pen-nib'            => 'Redacción / Pluma',
        'fa-solid fa-book-open'          => 'Lectura / Guía',
        'fa-solid fa-bookmark'           => 'Marcador',
        'fa-solid fa-seedling'           => 'Vida rural / Naturaleza',
        'fa-solid fa-tree'               => 'Árbol / Campo',
        'fa-solid fa-tractor'            => 'Tractor / Agricultura',
        'fa-solid fa-utensils'           => 'Gastronomía / Comer',
        'fa-solid fa-mug-hot'            => 'Café / Cocina',
        'fa-solid fa-wine-glass'         => 'Bebidas / Vino',
        'fa-solid fa-landmark'           => 'Cultura / Patrimonio',
        'fa-solid fa-masks-theater'      => 'Arte / Teatro',
        'fa-solid fa-camera-retro'       => 'Fotografía',
        'fa-solid fa-laptop-code'        => 'Tecnología y Web',
        'fa-solid fa-code'               => 'Código / Desarrollo',
        'fa-solid fa-microchip'          => 'Hardware / IA',
        'fa-solid fa-globe'              => 'Internet / Web',
        'fa-solid fa-hammer'             => 'Bricolaje / Herramientas',
        'fa-solid fa-screwdriver-wrench' => 'Taller / Artesanía',
        'fa-solid fa-paint-roller'       => 'Pintura / Restauración',
        'fa-solid fa-box-open'           => 'Cajón de sastre / Varios',
        'fa-solid fa-star'               => 'Destacado / Estrella',
        'fa-solid fa-bolt'               => 'Rápido / Novedad',
        'fa-solid fa-lightbulb'          => 'Ideas / Consejos',
        'fa-solid fa-heart'              => 'Favoritos',
        'fa-solid fa-compass'            => 'Explorar / Rutas',
        'fa-solid fa-download'           => 'Descargas',
        'fa-solid fa-puzzle-piece'       => 'Extensiones / Plugins',
        'fa-solid fa-circle-info'        => 'Información',
        'fa-solid fa-comments'           => 'Opinión / Debate',
    ];

    protected function getInput(): string
    {
        $doc = Factory::getApplication()->getDocument();
        $wa  = $doc->getWebAssetManager();
        $wa->getRegistry()->addExtensionRegistryFile('mod_pg_categories');
        $wa->useScript('mod_pg_categories.admin');
        $wa->useStyle('mod_pg_categories.admin');

        $id          = htmlspecialchars($this->id, ENT_QUOTES, 'UTF-8');
        $name        = htmlspecialchars($this->name, ENT_QUOTES, 'UTF-8');
        $value       = htmlspecialchars((string) $this->value, ENT_QUOTES, 'UTF-8');
        $currentName = self::ICONS[$this->value] ?? ($this->value !== '' ? $this->value : 'Sin icono');

        $html   = [];
        $html[] = '<div class="pg-icon-picker" data-pg-icon-picker>';
        $html[] = '  <input type="hidden" id="' . $id . '" name="' . $name . '" value="' . $value . '" data-pg-icon-input>';
        $html[] = '  <button type="button" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2 pg-icon-trigger" data-pg-icon-trigger>';
        $html[] = '    <span class="pg-icon-preview" data-pg-icon-preview>';
        if ($value !== '') {
            $html[] = '<i class="' . $value . '"></i>';
        } else {
            $html[] = '<span class="text-muted small">—</span>';
        }
        $html[] = '    </span>';
        $html[] = '    <span class="pg-icon-label" data-pg-icon-label>' . htmlspecialchars($currentName, ENT_QUOTES, 'UTF-8') . '</span>';
        $html[] = '    <i class="fa-solid fa-chevron-down ms-1 small opacity-75"></i>';
        $html[] = '  </button>';

        $html[] = '  <div class="pg-icon-dropdown shadow-sm border rounded bg-white p-2" hidden data-pg-icon-dropdown>';
        $html[] = '    <input type="search" class="form-control form-control-sm mb-2" placeholder="' . Text::_('MOD_PG_CATEGORIES_SEARCH_ICON') . '" data-pg-icon-search>';
        $html[] = '    <div class="pg-icon-grid">';

        foreach (self::ICONS as $iconClass => $label) {
            $isSelected = ($this->value === $iconClass) ? ' is-selected' : '';
            $escClass   = htmlspecialchars($iconClass, ENT_QUOTES, 'UTF-8');
            $escLabel   = htmlspecialchars($label, ENT_QUOTES, 'UTF-8');

            $html[] = '<button type="button" class="pg-icon-option' . $isSelected . '" data-pg-icon-option="' . $escClass . '" data-pg-icon-title="' . $escLabel . '" title="' . $escLabel . '">';
            if ($iconClass !== '') {
                $html[] = '<i class="' . $escClass . '"></i>';
            } else {
                $html[] = '<span class="small fw-bold">✕</span>';
            }
            $html[] = '  <span class="pg-icon-option-text">' . $escLabel . '</span>';
            $html[] = '</button>';
        }

        $html[] = '    </div>';
        $html[] = '  </div>';
        $html[] = '</div>';

        return implode("\n", $html);
    }
}