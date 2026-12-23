<?php
/**
 * @package     Joomla.Plugin
 * @subpackage  Content.autonewsletter
 *
 * @copyright   (C) 2026 Paco Guio <https://pacoguio.com>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

class PlgContentAutonewsletterInstallerScript
{
    private $savedParams = null;

    public function preflight($type, InstallerAdapter $parent)
    {
        if ($type === 'update') {
            $db = Factory::getDbo();
            $query = $db->getQuery(true)
                ->select($db->quoteName('params'))
                ->from($db->quoteName('#__extensions'))
                ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                ->where($db->quoteName('folder') . ' = ' . $db->quote('content'))
                ->where($db->quoteName('element') . ' = ' . $db->quote('autonewsletter'));
            $db->setQuery($query);
            $this->savedParams = $db->loadResult();
        }
        return true;
    }

    public function postflight($type, InstallerAdapter $parent)
    {
        if ($type !== 'install' && $type !== 'update') {
            return true;
        }

        if ($type === 'update' && !empty($this->savedParams) && $this->savedParams !== '{}') {
            $db = Factory::getDbo();
            $restore = $db->getQuery(true)
                ->update($db->quoteName('#__extensions'))
                ->set($db->quoteName('params') . ' = ' . $db->quote($this->savedParams))
                ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                ->where($db->quoteName('folder') . ' = ' . $db->quote('content'))
                ->where($db->quoteName('element') . ' = ' . $db->quote('autonewsletter'));
            $db->setQuery($restore);
            $db->execute();
        }

        $groupId     = $this->ensureFieldGroup();
        $this->ensureCustomField($groupId);
        $extensionId = $this->enablePluginAndGetId();

        $lang = Factory::getApplication()->getLanguage();
        $lang->load('plg_content_autonewsletter', JPATH_ADMINISTRATOR)
            || $lang->load('plg_content_autonewsletter', JPATH_PLUGINS . '/content/autonewsletter');

        if ($extensionId > 0) {
            $editUrl = Route::_('index.php?option=com_plugins&task=plugin.edit&extension_id=' . $extensionId, false);
            $tpl = Text::_('PLG_CONTENT_AUTONEWSLETTER_INSTALL_SUCCESS_LINK');
            if ($tpl === 'PLG_CONTENT_AUTONEWSLETTER_INSTALL_SUCCESS_LINK') {
                $tpl = "Auto Newsletter instalado y activado correctamente (Licencia GNU GPL v2+). Recuerda mantener siempre una copia de seguridad de tu web. Se ha creado la pestaña <strong>Auto Newsletter</strong> en tus artículos. <a href='%s' class='btn btn-sm btn-primary ms-2'>Haz clic aquí para configurar tu API y categorías ahora</a>.";
            }
            $msg = sprintf($tpl, $editUrl);
        } else {
            $msg = Text::_('PLG_CONTENT_AUTONEWSLETTER_INSTALL_SUCCESS');
            if ($msg === 'PLG_CONTENT_AUTONEWSLETTER_INSTALL_SUCCESS') {
                $msg = "Auto Newsletter instalado y activado correctamente (Licencia GNU GPL v2+). Recuerda mantener siempre una copia de seguridad de tu web. Se ha creado la pestaña 'Auto Newsletter' en tus artículos.";
            }
        }

        Factory::getApplication()->enqueueMessage($msg, 'message');

        return true;
    }

    private function ensureFieldGroup()
    {
        $db = Factory::getDbo();
        $groupTitle = 'Auto Newsletter';

        $query = $db->getQuery(true)
            ->select($db->quoteName(['id', 'state']))
            ->from($db->quoteName('#__fields_groups'))
            ->where($db->quoteName('context') . ' = ' . $db->quote('com_content.article'))
            ->where($db->quoteName('title') . ' = ' . $db->quote($groupTitle));
        $db->setQuery($query);
        $existing = $db->loadObject();

        if ($existing) {
            if ((int) $existing->state !== 1) {
                $upd = $db->getQuery(true)
                    ->update($db->quoteName('#__fields_groups'))
                    ->set($db->quoteName('state') . ' = 1')
                    ->where($db->quoteName('id') . ' = ' . (int) $existing->id);
                $db->setQuery($upd);
                $db->execute();
            }
            return (int) $existing->id;
        }

        try {
            $mvcFactory = Factory::getApplication()->bootComponent('com_fields')->getMVCFactory();
            $groupModel = $mvcFactory->createModel('Group', 'Administrator', ['ignore_request' => true]);

            $groupData = [
                'id'          => 0,
                'context'     => 'com_content.article',
                'title'       => $groupTitle,
                'note'        => 'Pestaña creada por el plugin Auto Newsletter.',
                'description' => 'Opciones de envío automático por newsletter al publicar el artículo.',
                'state'       => 1,
                'access'      => 1,
                'language'    => '*',
            ];

            if ($groupModel && $groupModel->save($groupData)) {
                return (int) $groupModel->getState($groupModel->getName() . '.id');
            }
        } catch (\Throwable $e) {
            // Respaldo directo en BD
        }

        $user = Factory::getApplication()->getIdentity();
        $userId = $user ? (int) $user->id : 0;
        $now = Factory::getDate()->toSql();

        $groupObj = (object) [
            'asset_id'         => 0,
            'context'          => 'com_content.article',
            'title'            => $groupTitle,
            'note'             => 'Pestaña creada por el plugin Auto Newsletter.',
            'description'      => 'Opciones de envío automático por newsletter al publicar el artículo.',
            'state'            => 1,
            'checked_out'      => 0,
            'checked_out_time' => null,
            'ordering'         => 0,
            'params'           => '{}',
            'language'         => '*',
            'created'          => $now,
            'created_by'       => $userId,
            'modified'         => $now,
            'modified_by'      => $userId,
            'access'           => 1,
        ];

        $db->insertObject('#__fields_groups', $groupObj);
        return (int) $db->insertid();
    }

    private function ensureCustomField($groupId = 0)
    {
        $db = Factory::getDbo();
        $fieldName = 'enviar-por-newsletter';

        $query = $db->getQuery(true)
            ->select($db->quoteName(['id', 'state', 'group_id', 'params']))
            ->from($db->quoteName('#__fields'))
            ->where($db->quoteName('context') . ' = ' . $db->quote('com_content.article'))
            ->where($db->quoteName('name') . ' = ' . $db->quote($fieldName));
        $db->setQuery($query);
        $existing = $db->loadObject();

        if ($existing) {
            $currentParams = json_decode((string) $existing->params, true);
            if (!is_array($currentParams)) {
                $currentParams = [];
            }
            $currentParams['display'] = '0';

            $upd = $db->getQuery(true)
                ->update($db->quoteName('#__fields'))
                ->set($db->quoteName('state') . ' = 1')
                ->set($db->quoteName('params') . ' = ' . $db->quote(json_encode($currentParams)));
            if ($groupId > 0 && (int) $existing->group_id !== $groupId) {
                $upd->set($db->quoteName('group_id') . ' = ' . (int) $groupId);
            }
            $upd->where($db->quoteName('id') . ' = ' . (int) $existing->id);
            $db->setQuery($upd);
            $db->execute();
            return;
        }

        try {
            $mvcFactory = Factory::getApplication()->bootComponent('com_fields')->getMVCFactory();
            $model = $mvcFactory->createModel('Field', 'Administrator', ['ignore_request' => true]);

            $data = [
                'id'            => 0,
                'context'       => 'com_content.article',
                'group_id'      => $groupId,
                'title'         => 'Enviar por Newsletter',
                'name'          => $fieldName,
                'label'         => 'Enviar por Newsletter',
                'default_value' => '0',
                'type'          => 'list',
                'note'          => 'Interruptor automático creado por el plugin Auto Newsletter.',
                'description'   => 'Selecciona Sí para enviar este artículo a su lista de correo al guardar en estado Publicado.',
                'state'         => 1,
                'required'      => 0,
                'access'        => 1,
                'language'      => '*',
                'params'        => [
                    'display'          => '0',
                    'showlabel'        => '1',
                    'display_readonly' => '2',
                ],
                'fieldparams'   => [
                    'multiple' => '',
                    'options'  => [
                        'options0' => ['name' => 'No', 'value' => '0'],
                        'options1' => ['name' => 'Sí, enviar al guardar', 'value' => '1'],
                    ],
                ],
            ];

            if ($model && $model->save($data)) {
                $fix = $db->getQuery(true)
                    ->select($db->quoteName(['id', 'params']))
                    ->from($db->quoteName('#__fields'))
                    ->where($db->quoteName('context') . ' = ' . $db->quote('com_content.article'))
                    ->where($db->quoteName('name') . ' = ' . $db->quote($fieldName));
                $db->setQuery($fix);
                $created = $db->loadObject();
                if ($created) {
                    $p = json_decode((string) $created->params, true) ?: [];
                    $p['display'] = '0';
                    $u = $db->getQuery(true)
                        ->update($db->quoteName('#__fields'))
                        ->set($db->quoteName('params') . ' = ' . $db->quote(json_encode($p)))
                        ->where($db->quoteName('id') . ' = ' . (int) $created->id);
                    $db->setQuery($u);
                    $db->execute();
                }
                return;
            }
        } catch (\Throwable $e) {
            // Respaldo directo en BD
        }

        $params = json_encode([
            'hint' => '',
            'class' => '',
            'label_class' => '',
            'show_on' => '',
            'render_class' => '',
            'value_render_class' => '',
            'showlabel' => '1',
            'label_render_class' => '',
            'display' => '0',
            'prefix' => '',
            'suffix' => '',
            'layout' => '',
            'display_readonly' => '2',
        ]);

        $user = Factory::getApplication()->getIdentity();
        $userId = $user ? (int) $user->id : 0;
        $now = Factory::getDate()->toSql();

        $field = (object) [
            'asset_id'            => 0,
            'context'             => 'com_content.article',
            'group_id'            => $groupId,
            'title'               => 'Enviar por Newsletter',
            'name'                => $fieldName,
            'label'               => 'Enviar por Newsletter',
            'default_value'       => '0',
            'type'                => 'list',
            'note'                => 'Interruptor automático creado por el plugin Auto Newsletter.',
            'description'         => 'Selecciona Sí para enviar este artículo a su lista de correo al guardar en estado Publicado.',
            'state'               => 1,
            'required'            => 0,
            'only_use_in_subform' => 0,
            'checked_out'         => 0,
            'checked_out_time'    => null,
            'ordering'            => 0,
            'params'              => $params,
            'fieldparams'         => json_encode([
                'multiple' => '',
                'options'  => [
                    'options0' => ['name' => 'No', 'value' => '0'],
                    'options1' => ['name' => 'Sí, enviar al guardar', 'value' => '1'],
                ],
            ]),
            'language'            => '*',
            'created_time'        => $now,
            'created_user_id'     => $userId,
            'modified_time'       => $now,
            'modified_by'         => $userId,
            'access'              => 1,
        ];

        $db->insertObject('#__fields', $field);
    }

    private function enablePluginAndGetId()
    {
        $db = Factory::getDbo();
        $query = $db->getQuery(true)
            ->update($db->quoteName('#__extensions'))
            ->set($db->quoteName('enabled') . ' = 1')
            ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
            ->where($db->quoteName('folder') . ' = ' . $db->quote('content'))
            ->where($db->quoteName('element') . ' = ' . $db->quote('autonewsletter'));
        $db->setQuery($query);
        $db->execute();

        $sel = $db->getQuery(true)
            ->select($db->quoteName('extension_id'))
            ->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
            ->where($db->quoteName('folder') . ' = ' . $db->quote('content'))
            ->where($db->quoteName('element') . ' = ' . $db->quote('autonewsletter'));
        $db->setQuery($sel);
        return (int) $db->loadResult();
    }
}
