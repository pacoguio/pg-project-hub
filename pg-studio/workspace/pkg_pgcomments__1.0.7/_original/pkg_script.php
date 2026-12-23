<?php

declare(strict_types=1);

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScript;

class Pkg_PgcommentsInstallerScript extends InstallerScript
{
    protected $minimumPhp = '8.2.0';
    protected $minimumJoomla = '5.0.0';

    public function postflight(string $type, InstallerAdapter $parent): bool
    {
        if ($type === 'uninstall') {
            return true;
        }

        try {
            $msg = 'PG Comments v1.0.6 instalado correctamente. '
                . '<a class="alert-link" href="index.php?option=com_pgcomments&amp;view=comments">Abrir panel de PG Comments</a>.';
            Factory::getApplication()->enqueueMessage($msg, 'message');
        } catch (\Throwable) {}

        return true;
    }
}
