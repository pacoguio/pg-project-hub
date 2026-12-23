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

class PgblogimageField extends FormField
{
    protected $type = 'Pgblogimage';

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
<div class="pg-art-blog-box" id="pg-art-blog-widget" data-ajax-url="{$ajaxUrl}" data-token="{$token}" data-root-url="{$rootUrl}" data-input-id="{$fieldId}">
    <div class="pg-art-blog-head">
        <h4>Imagen Principal de Blog (Generación automática de 4 tamaños)</h4>
        <p>Sube una única imagen: PG Framework generará automáticamente las copias <strong>Small</strong>, <strong>Thumbnail</strong>, <strong>Medium</strong> y <strong>Large</strong> organizadas en carpetas <code>images/pg_blog/AAAA/MM/DD/</code>.</p>
    </div>
    <div class="pg-art-blog-controls">
        <input type="file" id="pg-art-blog-file" accept="image/jpeg,image/png,image/webp" class="form-control" />
        <button type="button" id="pg-art-blog-upload-btn" class="btn btn-primary pg-btn-editor">Subir y Generar 4 Copias</button>
        <button type="button" id="pg-art-blog-clear-btn" class="btn btn-outline-danger">Eliminar imágenes</button>
    </div>
    <div id="pg-art-blog-status" class="pg-art-blog-status" role="status"></div>
    <div id="pg-art-blog-grid" class="pg-art-blog-grid"></div>
    <input type="hidden" name="{$fieldNm}" id="{$fieldId}" value="{$safeJson}" />
</div>
HTML;
    }
}
