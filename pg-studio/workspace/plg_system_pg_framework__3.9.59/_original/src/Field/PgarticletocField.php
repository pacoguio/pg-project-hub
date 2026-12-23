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

use Joomla\CMS\Form\FormField;

class PgarticletocField extends FormField
{
    protected $type = 'Pgarticletoc';

    protected function getLabel(): string
    {
        return '';
    }

    protected function getInput(): string
    {
        $val     = is_string($this->value) && $this->value !== '' ? $this->value : 'global';
        $fieldId = htmlspecialchars($this->id, ENT_QUOTES, 'UTF-8');
        $fieldNm = htmlspecialchars($this->name, ENT_QUOTES, 'UTF-8');

        $options = [
            'global'        => 'Según configuración global de PG Framework (Por defecto)',
            'top'           => 'Mostrar índice desplegable al principio de este artículo',
            'after_first_p' => 'Mostrar índice desplegable después del primer párrafo',
            'off'           => 'No mostrar índice en este artículo',
        ];

        $optsHtml = '';
        foreach ($options as $k => $lbl) {
            $sel = ($val === $k) ? ' selected="selected"' : '';
            $optsHtml .= '<option value="' . htmlspecialchars($k, ENT_QUOTES, 'UTF-8') . '"' . $sel . '>' . htmlspecialchars($lbl, ENT_QUOTES, 'UTF-8') . '</option>';
        }

        return <<<HTML
<div class="pg-art-blog-box pg-art-toc-box">
    <div class="pg-art-blog-head">
        <h4>Índice de Contenidos (Tabla de Contenidos automática)</h4>
        <p>Elige si deseas mostrar un índice desplegable generado automáticamente a partir de los encabezados (<code>H2</code>, <code>H3</code>, <code>H4</code>) de este artículo en concreto.</p>
    </div>
    <div class="pg-badge-field" style="max-width:480px;">
        <label for="{$fieldId}">Comportamiento del índice en este artículo</label>
        <select name="{$fieldNm}" id="{$fieldId}" class="form-select">
            {$optsHtml}
        </select>
    </div>
</div>
HTML;
    }
}
