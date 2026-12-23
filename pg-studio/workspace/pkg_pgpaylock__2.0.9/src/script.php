<?php

declare(strict_types=1);

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerScript;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;

class Pkg_PgpaylockInstallerScript extends InstallerScript
{
    public function postflight(string $type, object $parent): bool
    {
        if (!in_array($type, ['install', 'update'], true)) {
            return true;
        }

        // Copiar assets estáticos del Constructor Visual directamente a /media/plg_content_pgpaylock
        try {
            $sourceRoot = $parent->getParent()->getPath('source');
            $mediaSrc   = $sourceRoot . '/media_content';
            $mediaDest  = JPATH_ROOT . '/media/plg_content_pgpaylock';

            foreach (['', '/css', '/js'] as $sub) {
                if (!is_dir($mediaDest . $sub)) {
                    @mkdir($mediaDest . $sub, 0755, true);
                }
            }

            $assetMap = [
                'joomla.asset.json',
                'css/visual-builder.css',
                'js/visual-builder.js',
            ];

            foreach ($assetMap as $relFile) {
                if (is_file($mediaSrc . '/' . $relFile)) {
                    @copy($mediaSrc . '/' . $relFile, $mediaDest . '/' . $relFile);
                }
            }
        } catch (\Throwable) {
            // Continuar
        }

        // Copiar archivos de idioma de paquete y plugins directamente a administrator/language
        try {
            $sourceRoot = $parent->getParent()->getPath('source');
            $langFiles  = [
                'pkg_pgpaylock.sys.ini',
                'plg_content_pgpaylock.ini',
                'plg_content_pgpaylock.sys.ini',
                'plg_editors-xtd_pgpaylock.ini',
                'plg_editors-xtd_pgpaylock.sys.ini',
            ];

            foreach (['es-ES', 'en-GB'] as $tag) {
                $dstDir = JPATH_ADMINISTRATOR . '/language/' . $tag;
                if (!is_dir($dstDir)) {
                    continue;
                }
                foreach ($langFiles as $file) {
                    $srcFile = $sourceRoot . '/language/' . $tag . '/' . $file;
                    if (is_file($srcFile)) {
                        @copy($srcFile, $dstDir . '/' . $file);
                        if (str_starts_with($file, 'plg_content_pgpaylock')) {
                            $plgLangDir = JPATH_PLUGINS . '/content/pgpaylock/language/' . $tag;
                            if (!is_dir($plgLangDir)) {
                                @mkdir($plgLangDir, 0755, true);
                            }
                            @copy($srcFile, $plgLangDir . '/' . $file);
                        }
                    }
                }
            }
        } catch (\Throwable) {
            // Continuar
        }

        // Deshabilitar versión antigua jfpaylock si estuviera instalada
        try {
            $db    = Factory::getContainer()->get(DatabaseInterface::class);
            $query = $db->getQuery(true)
                ->update($db->quoteName('#__extensions'))
                ->set($db->quoteName('enabled') . ' = 0')
                ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                ->where($db->quoteName('element') . ' = ' . $db->quote('jfpaylock'));
            $db->setQuery($query)->execute();
        } catch (\Throwable) {
            // Continuar
        }

        $app       = Factory::getApplication();
        $root      = rtrim(Uri::root(), '/');
        $adminBase = $root . '/administrator/index.php';

        $searchTerm    = rawurlencode('PG Paylock');
        $filterContent = $adminBase . '?option=com_plugins&filter[search]=' . $searchTerm . '&filter[folder]=content';
        $filterEditors = $adminBase . '?option=com_plugins&filter[search]=' . $searchTerm . '&filter[folder]=editors-xtd';

        $linkContent = '<a href="' . htmlspecialchars($filterContent, ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener"><strong>Activar y abrir Guía: PG Paylock - Contenido de Pago →</strong></a>';
        $linkEditors = '<a href="' . htmlspecialchars($filterEditors, ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener"><strong>Activar: PG Paylock - Botón Editor →</strong></a>';

        $action = $type === 'update' ? 'actualizado' : 'instalado';

        $msg = '<div class="p-2">'
             . '<h4 class="mb-2">&#10003; PG Paylock v2.0.9 ' . $action . ' correctamente</h4>'
             . '<p class="mb-2">Activa los dos plugins haciendo clic en cada enlace y cambiando su estado a <strong>Habilitado</strong>:</p>'
             . '<ol class="mb-2">'
             . '<li class="mb-1"><strong>Plugin de contenido</strong> — incluye una guía paso a paso nada más entrar<br>' . $linkContent . '</li>'
             . '<li class="mb-1"><strong>Botón del editor</strong> — añade el botón PG Paylock dentro de <em>Contenido CMS</em> al editar un artículo<br>' . $linkEditors . '</li>'
             . '</ol>'
             . '</div>';

        $app->enqueueMessage($msg, 'message');

        return true;
    }
}
