<?php

/**
 * @package     Joomla.Plugin
 * @subpackage  System.pglinks
 *
 * @copyright   (C) 2026 Paco Guio. Todos los derechos reservados.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace PacoGuio\Plugin\System\PgLinks\Field;

\defined('_JEXEC') or die;

use Joomla\CMS\Form\FormField;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Joomla\Registry\Registry;
use PacoGuio\Plugin\System\PgLinks\Helper\LinksRegistryHelper;

/**
 * Auditor en vivo de todas las extensiones pg_* instaladas con detector de URLs rotas/vacías y reparación en 1 clic.
 *
 * @since  1.0.0
 */
final class PglinksinventoryField extends FormField
{
    /**
     * Tipo de campo.
     *
     * @var    string
     * @since  1.0.0
     */
    protected $type = 'Pglinksinventory';

    /**
     * Renderiza el listado de extensiones detectadas, sus enlaces, estado HTTP y botones de reparación.
     *
     * @return  string
     *
     * @since   1.0.0
     */
    protected function getInput(): string
    {
        $plugin     = PluginHelper::getPlugin('system', 'pglinks');
        $params     = new Registry($plugin ? $plugin->params : '');
        $rules      = LinksRegistryHelper::getMergedRules($params);
        $installed  = LinksRegistryHelper::getInstalledPgExtensions();
        $baseDomain = rtrim(
            LinksRegistryHelper::sanitizeHttpUrl((string) $params->get('default_base_domain', 'https://pacoguio.com')),
            '/'
        );

        if ($baseDomain === '') {
            $baseDomain = 'https://pacoguio.com';
        }

        $intro = htmlspecialchars(Text::_('PLG_SYSTEM_PGLINKS_INVENTORY_INTRO'), ENT_QUOTES, 'UTF-8');

        if ($installed === []) {
            $empty = htmlspecialchars(Text::_('PLG_SYSTEM_PGLINKS_INVENTORY_EMPTY'), ENT_QUOTES, 'UTF-8');

            return '<div class="alert alert-info">' . $empty . '</div>';
        }

        $token     = Session::getFormToken();
        $checkUrl  = htmlspecialchars(
            Uri::base() . 'index.php?option=com_ajax&plugin=pglinks&group=system&format=json&pgaction=check_url&' . $token . '=1',
            ENT_QUOTES,
            'UTF-8'
        );
        $repairUrl = htmlspecialchars(
            Uri::base() . 'index.php?option=com_ajax&plugin=pglinks&group=system&format=json&pgaction=repair_url&' . $token . '=1',
            ENT_QUOTES,
            'UTF-8'
        );

        $auditBtnLbl    = htmlspecialchars(Text::_('PLG_SYSTEM_PGLINKS_AUDIT_BTN'), ENT_QUOTES, 'UTF-8');
        $auditingLbl    = htmlspecialchars(Text::_('PLG_SYSTEM_PGLINKS_AUDITING'), ENT_QUOTES, 'UTF-8');
        $auditSummary   = htmlspecialchars(Text::_('PLG_SYSTEM_PGLINKS_AUDIT_READY'), ENT_QUOTES, 'UTF-8');
        $repairBtnLbl   = htmlspecialchars(Text::_('PLG_SYSTEM_PGLINKS_REPAIR_BTN'), ENT_QUOTES, 'UTF-8');
        $repairedLbl    = htmlspecialchars(Text::_('PLG_SYSTEM_PGLINKS_REPAIRED_BADGE'), ENT_QUOTES, 'UTF-8');
        $emptyValLbl    = htmlspecialchars(Text::_('PLG_SYSTEM_PGLINKS_HEALTH_EMPTY'), ENT_QUOTES, 'UTF-8');
        $pendingLbl     = htmlspecialchars(Text::_('PLG_SYSTEM_PGLINKS_HEALTH_PENDING'), ENT_QUOTES, 'UTF-8');
        $escBaseDomain  = htmlspecialchars($baseDomain, ENT_QUOTES, 'UTF-8');

        $labels = [
            'website_url'  => Text::_('PLG_SYSTEM_PGLINKS_RULE_WEBSITE_LABEL'),
            'docs_url'     => Text::_('PLG_SYSTEM_PGLINKS_RULE_DOCS_LABEL'),
            'article_url'  => Text::_('PLG_SYSTEM_PGLINKS_RULE_ARTICLE_LABEL'),
            'demo_url'     => Text::_('PLG_SYSTEM_PGLINKS_RULE_DEMO_LABEL'),
            'download_url' => Text::_('PLG_SYSTEM_PGLINKS_RULE_DOWNLOAD_LABEL'),
        ];

        $cards = [];

        foreach ($installed as $ext) {
            $el       = $ext['element'];
            $hasRule  = isset($rules[$el]);
            $rule     = $hasRule ? $rules[$el] : LinksRegistryHelper::buildFallbackRule($el, $params);
            $badgeLbl = $hasRule
                ? Text::_('PLG_SYSTEM_PGLINKS_STATUS_CUSTOM')
                : Text::_('PLG_SYSTEM_PGLINKS_STATUS_FALLBACK');
            $badgeCls = $hasRule ? 'badge bg-success' : 'badge bg-secondary';
            $ver      = $ext['version'] !== '' ? 'v' . $ext['version'] : '';

            $escEl    = htmlspecialchars($el, ENT_QUOTES, 'UTF-8');
            $escVer   = htmlspecialchars($ver, ENT_QUOTES, 'UTF-8');
            $escBadge = htmlspecialchars($badgeLbl, ENT_QUOTES, 'UTF-8');

            $itemsHtml = '';

            foreach ($labels as $key => $lbl) {
                $val     = trim((string) ($rule[$key] ?? ''));
                $isEmpty = ($val === '');
                $escLbl  = htmlspecialchars($lbl, ENT_QUOTES, 'UTF-8');
                $escVal  = htmlspecialchars($val, ENT_QUOTES, 'UTF-8');
                $escKey  = htmlspecialchars($key, ENT_QUOTES, 'UTF-8');

                $stateClass = $isEmpty ? 'is-empty' : 'is-pending';
                $stateText  = $isEmpty ? $emptyValLbl : $pendingLbl;
                $repairCls  = $isEmpty ? 'btn btn-xs btn-warning pg-links-repair-btn' : 'btn btn-xs btn-danger pg-links-repair-btn is-hidden';

                $linkDisplay = $isEmpty
                    ? '<span class="pg-links-url-placeholder">—</span>'
                    : '<a href="' . $escVal . '" target="_blank" rel="noopener noreferrer" class="pg-links-url-anchor" data-pglinks-ignore="1">' . $escVal . '</a>';

                $itemsHtml .= <<<HTML
<li class="pg-links-inventory-row" data-element="{$escEl}" data-field-key="{$escKey}" data-url="{$escVal}" data-fallback-target="{$escBaseDomain}">
    <div class="pg-links-row-top">
        <strong>{$escLbl}:</strong>
        <span class="pg-links-health-badge {$stateClass}">{$stateText}</span>
        <button type="button" class="{$repairCls}" data-repaired-text="{$repairedLbl}">
            <span class="icon-wrench" aria-hidden="true"></span> {$repairBtnLbl}
        </button>
    </div>
    <div class="pg-links-row-url">{$linkDisplay}</div>
</li>
HTML;
            }

            $cards[] = <<<HTML
<div class="pg-links-inventory-card">
    <div class="pg-links-inventory-head">
        <span class="pg-links-inventory-code">{$escEl}</span>
        <span class="pg-links-inventory-ver">{$escVer}</span>
        <span class="{$badgeCls}">{$escBadge}</span>
    </div>
    <ul class="pg-links-inventory-list">{$itemsHtml}</ul>
</div>
HTML;
        }

        $cardsHtml = implode("
", $cards);

        return <<<HTML
<p class="pg-links-inventory-intro">{$intro}</p>
<div class="pg-links-audit-toolbar" data-check-url="{$checkUrl}" data-repair-url="{$repairUrl}">
    <button type="button" class="btn btn-primary pg-links-audit-btn" data-auditing-text="{$auditingLbl}" data-default-text="{$auditBtnLbl}">
        <span class="icon-search" aria-hidden="true"></span> {$auditBtnLbl}
    </button>
    <div class="pg-links-audit-summary" role="status" aria-live="polite">{$auditSummary}</div>
</div>
<div class="pg-links-inventory-grid">{$cardsHtml}</div>
HTML;
    }
}
