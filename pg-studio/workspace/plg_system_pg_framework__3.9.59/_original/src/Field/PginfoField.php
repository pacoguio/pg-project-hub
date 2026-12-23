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
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Uri\Uri;
use PacoGuio\Plugin\System\PgFramework\Helper\CssCompiler;
use PacoGuio\Plugin\System\PgFramework\Helper\EditorAuthHelper;

class PginfoField extends FormField
{
    protected $type = 'Pginfo';

    protected function getLabel(): string { return ''; }

    protected function getInput(): string
    {
        $app = Factory::getApplication();
        $doc = $app->getDocument();
        if (method_exists($doc, 'getWebAssetManager')) {
            $doc->getWebAssetManager()->getRegistry()->addExtensionRegistryFile('plg_system_pg_framework');
            $doc->getWebAssetManager()->useStyle('plg_system_pg_framework.admin');
        }
        $xml      = @simplexml_load_file(JPATH_PLUGINS . '/system/pg_framework/pg_framework.xml');
        $extN     = $xml ? Text::_((string) $xml->name) : 'PG Framework';
        $extV     = $xml ? (string) $xml->version : '3.9.4';
        $isEn     = PluginHelper::isEnabled('system', 'pg_framework');
        $cssOk    = is_file(CssCompiler::getOutputFilePath());
        $lUrl     = htmlspecialchars(Uri::root(true) . '/media/plg_system_pg_framework/images/pg-logo.svg', ENT_QUOTES, 'UTF-8');
        $bUrl     = htmlspecialchars(EditorAuthHelper::buildLaunchUrl(), ENT_QUOTES, 'UTF-8');
        $btnLabel = htmlspecialchars(Text::_('PLG_SYSTEM_PG_FRAMEWORK_OPEN_EDITOR'), ENT_QUOTES, 'UTF-8');
        $btn      = $isEn
            ? '<a href="' . $bUrl . '" target="_blank" rel="noopener noreferrer" class="btn pg-btn-editor" style="background-color:#2f646e;background:#2f646e;color:#ffffff;border:2px solid #1d3f46;border-radius:6px;font-weight:700;font-size:14px;text-decoration:none;display:inline-flex;align-items:center;gap:8px;box-shadow:0 4px 12px rgba(47,100,110,.3);">' . $btnLabel . '</a>'
            : '<span class="pg-status-warn">' . htmlspecialchars(Text::_('PLG_SYSTEM_PG_FRAMEWORK_ENABLE_FIRST_HINT'), ENT_QUOTES, 'UTF-8') . '</span>';
        $stat     = $cssOk
            ? '<span class="pg-status-ok">' . htmlspecialchars(Text::_('PLG_SYSTEM_PG_FRAMEWORK_INFO_CSS_OK'), ENT_QUOTES, 'UTF-8') . '</span>'
            : '<span class="pg-status-warn">' . htmlspecialchars(Text::_('PLG_SYSTEM_PG_FRAMEWORK_INFO_CSS_PENDING'), ENT_QUOTES, 'UTF-8') . '</span>';
        $docL     = htmlspecialchars(Text::_('PLG_SYSTEM_PG_FRAMEWORK_INFO_DOC_LINK'), ENT_QUOTES, 'UTF-8');

        return <<<HTML
<div class="pg-admin-footer-bar">
    <div class="pg-admin-footer-info">
        <img src="{$lUrl}" alt="Paco Guio" width="22" height="22" class="pg-admin-footer-logo" />
        <strong>{$extN} v{$extV}</strong> · <a href="https://pacoguio.com" target="_blank" rel="noopener noreferrer">Paco Guio</a> · {$stat} · <a href="https://pacoguio.com/ayuda/documentacion/documentacion-pg-framework" target="_blank" rel="noopener noreferrer">{$docL}</a>
    </div>
    <div class="pg-admin-footer-actions">{$btn}</div>
</div>
HTML;
    }
}
