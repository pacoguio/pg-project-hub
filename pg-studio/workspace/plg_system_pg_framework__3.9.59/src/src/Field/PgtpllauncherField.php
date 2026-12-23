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
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use PacoGuio\Plugin\System\PgFramework\Helper\EditorAuthHelper;

class PgtpllauncherField extends FormField
{
    protected $type = 'Pgtpllauncher';

    protected function getLabel(): string { return ''; }

    protected function getInput(): string
    {
        $app = Factory::getApplication();
        if (method_exists($app->getDocument(), 'getWebAssetManager')) {
            $app->getDocument()->getWebAssetManager()->getRegistry()->addExtensionRegistryFile('plg_system_pg_framework');
            $app->getDocument()->getWebAssetManager()->useStyle('plg_system_pg_framework.admin');
        }
        $tpl = (string) ($this->form->getData()->get('template') ?? 'cassiopeia');
        if (!EditorAuthHelper::isStandaloneTemplate($tpl)) {
            return '<div class="pg-tpl-box pg-tpl-box--warn">La plantilla ' . htmlspecialchars($tpl, ENT_QUOTES, 'UTF-8') . ' usa otro framework monolítico.</div>';
        }
        if (!PluginHelper::isEnabled('system', 'pg_framework')) {
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $db->setQuery($db->getQuery(true)->select('extension_id')->from('#__extensions')->where('element="pg_framework"')->where('type="plugin"'));
            $id  = (int) $db->loadResult();
            $url = Route::_('index.php?option=com_plugins&task=plugin.edit&extension_id=' . $id, false);
            return '<div class="pg-tpl-box"><a href="' . $url . '" class="btn btn-warning">Activar PG Framework</a></div>';
        }
        $url  = htmlspecialchars(EditorAuthHelper::buildLaunchUrl($app->getInput()->getInt('id', 0)), ENT_QUOTES, 'UTF-8');
        $logo = htmlspecialchars(Uri::root(true) . '/media/plg_system_pg_framework/images/pg-logo.svg', ENT_QUOTES, 'UTF-8');
        $stpl = htmlspecialchars($tpl, ENT_QUOTES, 'UTF-8');

        return '<div class="pg-tpl-box"><div class="pg-tpl-box__head"><img src="' . $logo . '" width="36" height="36" alt="PG" /><h3>Personalizar ' . $stpl . ' en vivo</h3></div><p>Plantilla compatible con PG Framework.</p><a href="' . $url . '" target="_blank" rel="noopener noreferrer" class="pg-btn-editor" style="background-color:#2f646e;background:#2f646e;color:#ffffff;border:2px solid #1d3f46;border-radius:6px;font-weight:700;font-size:14px;text-decoration:none;display:inline-flex;align-items:center;gap:8px;">Abrir Personalizador Visual</a></div>';
    }
}
