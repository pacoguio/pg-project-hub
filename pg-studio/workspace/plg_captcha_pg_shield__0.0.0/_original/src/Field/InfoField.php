<?php

declare(strict_types=1);

namespace PacoGuio\Plugin\Captcha\PgShield\Field;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\FormField;
use Joomla\CMS\Language\Text;

final class InfoField extends FormField
{
    protected $type = 'Info';

    protected function getInput(): string
    {
        $app = Factory::getApplication();
        $wa  = $app->getDocument()->getWebAssetManager();
        $wa->getRegistry()->addExtensionRegistryFile('plg_captcha_pg_shield');
        $wa->useStyle('plg_captcha_pg_shield.style');

        $manifestPath = JPATH_PLUGINS . '/captcha/pg_shield/pg_shield.xml';
        $version      = '1.0.3';

        if (is_file($manifestPath)) {
            $xml = simplexml_load_file($manifestPath);

            if ($xml !== false && isset($xml->version)) {
                $version = (string) $xml->version;
            }
        }

        $title   = htmlspecialchars(Text::_('PLG_CAPTCHA_PG_SHIELD'), ENT_QUOTES, 'UTF-8');
        $verSafe = htmlspecialchars($version, ENT_QUOTES, 'UTF-8');
        $desc    = htmlspecialchars(Text::_('PLG_CAPTCHA_PG_SHIELD_INFO_DESC'), ENT_QUOTES, 'UTF-8');
        $docText = htmlspecialchars(Text::_('PLG_CAPTCHA_PG_SHIELD_INFO_DOCS'), ENT_QUOTES, 'UTF-8');
        $webText = htmlspecialchars(Text::_('PLG_CAPTCHA_PG_SHIELD_INFO_AUTHOR_WEB'), ENT_QUOTES, 'UTF-8');

        return <<<HTML
        <div class="pg-shield-admin-card card border-primary mb-3">
            <div class="card-body d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                <div>
                    <h4 class="card-title mb-1">
                        {$title} <span class="badge bg-primary ms-2">v{$verSafe}</span>
                    </h4>
                    <p class="card-text text-muted mb-0">{$desc}</p>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <a href="https://pacoguio.com/recursos/documentacion/documentacion-pg-shield" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-primary">
                        {$docText}
                    </a>
                    <a href="https://pacoguio.com" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-secondary">
                        {$webText}
                    </a>
                </div>
            </div>
        </div>
        HTML;
    }
}
