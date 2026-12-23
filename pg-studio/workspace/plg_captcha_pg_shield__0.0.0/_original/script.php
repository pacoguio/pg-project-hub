<?php

declare(strict_types=1);

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

return new class () implements InstallerScriptInterface {
    public function install(InstallerAdapter $adapter): bool
    {
        return true;
    }

    public function update(InstallerAdapter $adapter): bool
    {
        return true;
    }

    public function uninstall(InstallerAdapter $adapter): bool
    {
        return true;
    }

    public function preflight(string $type, InstallerAdapter $adapter): bool
    {
        return true;
    }

    public function postflight(string $type, InstallerAdapter $adapter): bool
    {
        if ($type === 'uninstall') {
            return true;
        }

        $app = Factory::getApplication();
        $app->getLanguage()->load('plg_captcha_pg_shield', JPATH_PLUGINS . '/captcha/pg_shield');

        $extensionId = $this->getPluginExtensionId();

        if ($extensionId > 0) {
            $editUrl   = Route::_('index.php?option=com_plugins&task=plugin.edit&extension_id=' . $extensionId, false);
            $configUrl = Route::_('index.php?option=com_config', false);

            $message = Text::sprintf(
                'PLG_CAPTCHA_PG_SHIELD_POSTFLIGHT_NOTICE',
                htmlspecialchars($editUrl, ENT_QUOTES, 'UTF-8'),
                htmlspecialchars($configUrl, ENT_QUOTES, 'UTF-8')
            );

            $app->enqueueMessage($message, 'info');
        }

        return true;
    }

    private function getPluginExtensionId(): int
    {
        $db      = Factory::getContainer()->get(DatabaseInterface::class);
        $type    = 'plugin';
        $folder  = 'captcha';
        $element = 'pg_shield';

        $query = $db->getQuery(true)
            ->select($db->quoteName('extension_id'))
            ->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('type') . ' = :type')
            ->where($db->quoteName('folder') . ' = :folder')
            ->where($db->quoteName('element') . ' = :element')
            ->bind(':type', $type, ParameterType::STRING)
            ->bind(':folder', $folder, ParameterType::STRING)
            ->bind(':element', $element, ParameterType::STRING);

        $db->setQuery($query);

        return (int) $db->loadResult();
    }
};
