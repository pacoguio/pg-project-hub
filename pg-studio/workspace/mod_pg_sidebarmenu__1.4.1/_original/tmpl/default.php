<?php
/**
 * @package     PG Sidebar Menu (mod_pg_sidebarmenu)
 * @author      Paco Guio <info@pacoguio.com>
 * @copyright   (C) 2026 Paco Guio. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;

/** @var Joomla\CMS\WebAsset\WebAssetManager $wa */
$wa = $app->getDocument()->getWebAssetManager();
$wa->registerAndUseStyle('mod_pg_sidebarmenu.css', 'mod_pg_sidebarmenu/sidebar.css', [], ['version' => '1.4.1']);
$wa->registerAndUseScript('mod_pg_sidebarmenu.js', 'mod_pg_sidebarmenu/sidebar.js', [], ['defer' => true, 'version' => '1.4.1']);

$moduleId               = (int) $module->id;
$side                   = $params->get('position_side', 'left') === 'right' ? 'right' : 'left';
$hideTemplateHeader     = (bool) $params->get('hide_template_header', 0);
$templateHeaderSelector = trim((string) $params->get('template_header_selector', '#pg-header, .pg-header, #sp-header, header.header, .container-header'));
$hideMenuSelector       = trim((string) $params->get('hide_main_menu_selector', ''));
$showSidebarSearch      = (bool) $params->get('show_sidebar_search', 1);
$showSidebarUser        = (bool) $params->get('show_sidebar_user', 1);
$startCollapsed         = (bool) $params->get('start_collapsed', 0);
$rememberState          = (bool) $params->get('remember_state', 1);
$pushBody               = (bool) $params->get('push_body', 1);
$showToggle             = (bool) $params->get('show_toggle', 1);
$toggleLabel            = htmlspecialchars((string) $params->get('toggle_label', Text::_('MOD_PG_SIDEBARMENU_TOGGLE_DEFAULT')), ENT_QUOTES, 'UTF-8');
$accordion              = (bool) $params->get('accordion', 1);
$autoIcons              = (bool) $params->get('auto_icons', 1);
$showDashboardIcon      = (bool) $params->get('show_dashboard_icon', 1);
$dashboardIconAll       = (bool) $params->get('dashboard_icon_all', 0);
$showQuicktaskPlus      = (bool) $params->get('show_quicktask_plus', 1);
$showToolbar            = (bool) $params->get('show_toolbar', 1);
$toolbarTitle           = trim((string) $params->get('toolbar_title', ''));
$toolbarTitle           = $toolbarTitle !== '' ? $toolbarTitle : $docTitle;
$toolbarIcon            = trim((string) $params->get('toolbar_icon', ''));
$toolbarLogoRaw         = trim((string) $params->get('toolbar_logo_url', ''));
$toolbarLogoAuto        = (bool) $params->get('toolbar_logo_auto', 1);
$toolbarLogoUrl         = '';

if ($toolbarLogoRaw !== '') {
    $toolbarLogoUrl = (str_starts_with($toolbarLogoRaw, 'http://') || str_starts_with($toolbarLogoRaw, 'https://') || str_starts_with($toolbarLogoRaw, '/'))
        ? $toolbarLogoRaw
        : Uri::root() . ltrim($toolbarLogoRaw, '/');
} elseif ($toolbarLogoAuto) {
    $tpl = $app->getTemplate(true);
    if ($tpl && isset($tpl->params)) {
        foreach (['logoFile', 'logo', 'logo_image', 'brand_logo', 'site_logo'] as $logoKey) {
            $candidate = trim((string) $tpl->params->get($logoKey, ''));
            if ($candidate !== '') {
                $cleanLogo = HTMLHelper::cleanImageURL($candidate);
                $toolbarLogoUrl = !empty($cleanLogo->url) ? Uri::root() . ltrim($cleanLogo->url, '/') : '';
                if ($toolbarLogoUrl !== '') {
                    break;
                }
            }
        }
    }
}

$moduleClassSfx = htmlspecialchars((string) $params->get('moduleclass_sfx', ''), ENT_QUOTES, 'UTF-8');

$getAtumSvgIcon = static function (string $title, int $index): string {
    $t = mb_strtolower($title, 'UTF-8');
    if (str_contains($t, 'inicio') || str_contains($t, 'home') || str_contains($t, 'panel')) {
        return '<svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M10 20v-6h4v6h5v-8h3L12 3 2 12h3v8z"/></svg>';
    }
    if (str_contains($t, 'contenido') || str_contains($t, 'artículo') || str_contains($t, 'articulo') || str_contains($t, 'blog') || str_contains($t, 'acerca')) {
        return '<svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8l-6-6zm1 7V3.5L19.5 8H15z"/></svg>';
    }
    if (str_contains($t, 'menú') || str_contains($t, 'menu') || str_contains($t, 'document')) {
        return '<svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M4 6h16v2H4zm0 5h16v2H4zm0 5h16v2H4z"/></svg>';
    }
    if (str_contains($t, 'component') || str_contains($t, 'extensión') || str_contains($t, 'extension')) {
        return '<svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M20.5 11H19V7c0-1.1-.9-2-2-2h-4V3.5C13 2.12 11.88 1 10.5 1S8 2.12 8 3.5V5H4c-1.1 0-1.99.9-1.99 2v3.8H3.5c1.49 0 2.7 1.21 2.7 2.7s-1.21 2.7-2.7 2.7H2V20c0 1.1.9 2 2 2h3.8v-1.5c0-1.49 1.21-2.7 2.7-2.7 1.49 0 2.7 1.21 2.7 2.7V22H17c1.1 0 2-.9 2-2v-4h1.5c1.38 0 2.5-1.12 2.5-2.5S21.88 11 20.5 11z"/></svg>';
    }
    if (str_contains($t, 'usuario') || str_contains($t, 'socio') || str_contains($t, 'cliente') || str_contains($t, 'perfil')) {
        return '<svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M16 11c1.66 0 2.99-1.34 2.99-3S17.66 5 16 5c-1.66 0-3 1.34-3 3s1.34 3 3 3zm-8 0c1.66 0 2.99-1.34 2.99-3S9.66 5 8 5C6.34 5 5 6.34 5 8s1.34 3 3 3zm0 2c-2.33 0-7 1.17-7 3.5V19h14v-2.5c0-2.33-4.67-3.5-7-3.5zm8 0c-.29 0-.62.02-.97.05 1.16.84 1.97 1.97 1.97 3.45V19h6v-2.5c0-2.33-4.67-3.5-7-3.5z"/></svg>';
    }
    if (str_contains($t, 'sistema') || str_contains($t, 'soporte') || str_contains($t, 'ajuste') || str_contains($t, 'config')) {
        return '<svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M22.7 19l-9.1-9.1c.9-2.3.4-5-1.5-6.9-2-2-5-2.4-7.4-1.3L9 6 6 9 1.6 4.7C.4 7.1.9 10.1 2.9 12.1c1.9 1.9 4.6 2.4 6.9 1.5l9.1 9.1c.4.4 1 .4 1.4 0l2.3-2.3c.5-.4.5-1.1.1-1.4z"/></svg>';
    }
    if (str_contains($t, 'ayuda') || str_contains($t, 'info') || str_contains($t, 'faq')) {
        return '<svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-6h2v6zm0-8h-2V7h2v2z"/></svg>';
    }
    $cycle = [
        '<svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8l-6-6zm1 7V3.5L19.5 8H15z"/></svg>',
        '<svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M4 6h16v2H4zm0 5h16v2H4zm0 5h16v2H4z"/></svg>',
        '<svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M10 4H4c-1.1 0-2 .9-2 2v12c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V8c0-1.1-.9-2-2-2h-8l-2-2z"/></svg>',
    ];
    return $cycle[$index % count($cycle)];
};

$config = [
    'id'                     => $moduleId,
    'side'                   => $side,
    'hideTemplateHeader'     => $hideTemplateHeader,
    'templateHeaderSelector' => $templateHeaderSelector,
    'hideMenuSelector'       => $hideMenuSelector,
    'startCollapsed'         => $startCollapsed,
    'rememberState'          => $rememberState,
    'pushBody'               => $pushBody,
    'accordion'              => $accordion,
    'showToolbar'            => $showToolbar,
    'mobileBp'               => (int) $params->get('mobile_breakpoint', 992),
    'vars'                   => [
        '--pg-sb-width'           => (int) $params->get('sidebar_width', 260) . 'px',
        '--pg-sb-collapsed-width' => (int) $params->get('sidebar_collapsed_width', 54) . 'px',
        '--pg-sb-top-offset'      => (int) $params->get('top_offset', 0) . 'px',
        '--pg-sb-zindex'          => (string) (int) $params->get('z_index', 1030),
        '--pg-sb-bg'              => (string) $params->get('color_bg', '#1a3963'),
        '--pg-sb-bg-dark'         => (string) $params->get('color_bg_dark', '#153055'),
        '--pg-sb-text'            => (string) $params->get('color_text', '#ffffff'),
        '--pg-sb-text-hover'      => (string) $params->get('color_text_hover', '#ffffff'),
        '--pg-sb-hover-bg'        => (string) $params->get('color_hover_bg', '#254c80'),
        '--pg-sb-active-bg'       => (string) $params->get('color_active_bg', '#3a6196'),
        '--pg-sb-accent'          => (string) $params->get('color_accent', '#42a5f5'),
        '--pg-sb-border'          => (string) $params->get('color_border', '#2b4c77'),
        '--pg-sb-submenu-bg'      => (string) $params->get('color_submenu_bg', '#1f4170'),
        '--pg-tb-height'          => (int) $params->get('toolbar_height', 54) . 'px',
        '--pg-tb-bg'              => (string) $params->get('toolbar_bg', '#132f53'),
        '--pg-tb-text'            => (string) $params->get('toolbar_text', '#ffffff'),
        '--pg-tb-border'          => (string) $params->get('toolbar_border', '#0e2440'),
    ],
];
$configJson = htmlspecialchars(json_encode($config, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
?>
<div class="pg-sb-root<?php echo $moduleClassSfx ? ' ' . $moduleClassSfx : ''; ?>"
     id="pg-sb-root-<?php echo $moduleId; ?>"
     data-pg-sidebar-config="<?php echo $configJson; ?>">

    <?php if ($showToolbar) : ?>
        <header class="pg-tb-header pg-tb-side-<?php echo $side; ?>" role="banner">
            <?php if ($params->get('toolbar_show_brand', 1)) : ?>
                <div class="pg-tb-brand-wrap">
                    <a class="pg-tb-brand" href="<?php echo Uri::root(); ?>">
                        <?php if ($toolbarLogoUrl !== '') : ?>
                            <img src="<?php echo htmlspecialchars($toolbarLogoUrl, ENT_QUOTES, 'UTF-8'); ?>"
                                 alt="<?php echo htmlspecialchars((string) $params->get('toolbar_brand_text', 'Logo'), ENT_QUOTES, 'UTF-8'); ?>"
                                 class="pg-tb-brand-img" />
                        <?php else : ?>
                            <span class="pg-tb-brand-svg" aria-hidden="true">
                                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <circle cx="12" cy="12" r="9" opacity="0.25"></circle>
                                    <path d="M9 12a3 3 0 0 1 6 0v3"></path>
                                    <path d="M12 9a3 3 0 0 1 0 6H9"></path>
                                    <path d="M15 12a3 3 0 0 1-6 0V9"></path>
                                    <path d="M12 15a3 3 0 0 1 0-6h3"></path>
                                </svg>
                            </span>
                            <span class="pg-tb-brand-text"><?php echo htmlspecialchars((string) $params->get('toolbar_brand_text', 'Joomla!'), ENT_QUOTES, 'UTF-8'); ?></span>
                        <?php endif; ?>
                    </a>
                </div>
            <?php endif; ?>

            <div class="pg-tb-main">
                <div class="pg-tb-left">
                    <button type="button"
                            class="pg-tb-mobile-btn"
                            data-pg-mobile-toggle="<?php echo $moduleId; ?>"
                            aria-label="<?php echo $toggleLabel; ?>"
                            aria-controls="pg-sidebar-wrapper-<?php echo $moduleId; ?>"
                            aria-expanded="false">
                        <span class="pg-tb-burger" aria-hidden="true"></span>
                    </button>

                    <div class="pg-tb-title">
                        <?php if ($toolbarIcon !== '') : ?>
                            <span class="<?php echo htmlspecialchars($toolbarIcon, ENT_QUOTES, 'UTF-8'); ?> pg-tb-title-icon" aria-hidden="true"></span>
                        <?php else : ?>
                            <span class="pg-tb-title-svg" aria-hidden="true">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8l-6-6zm1 7V3.5L19.5 8H15z"/></svg>
                            </span>
                        <?php endif; ?>
                        <span><?php echo htmlspecialchars($toolbarTitle, ENT_QUOTES, 'UTF-8'); ?></span>
                    </div>
                </div>

                <div class="pg-tb-right">
                    <?php if ($params->get('toolbar_show_site_link', 1)) : ?>
                        <a class="pg-tb-pill" href="<?php echo Uri::root(); ?>">
                            <span class="pg-tb-pill-icon" aria-hidden="true">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path><polyline points="15 3 21 3 21 9"></polyline><line x1="10" y1="14" x2="21" y2="3"></line></svg>
                            </span>
                            <span class="pg-tb-pill-text"><?php echo htmlspecialchars((string) $params->get('toolbar_site_link_label', 'Inicio'), ENT_QUOTES, 'UTF-8'); ?></span>
                        </a>
                    <?php endif; ?>

                    <?php if ($params->get('toolbar_show_user', 1) && $user && !$user->guest) : ?>
                        <a class="pg-tb-pill pg-tb-user" href="<?php echo Route::_((string) $params->get('toolbar_user_profile_url', 'index.php?option=com_users&view=profile')); ?>">
                            <span class="pg-tb-pill-icon" aria-hidden="true">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>
                            </span>
                            <span class="pg-tb-pill-text"><?php echo htmlspecialchars($user->name, ENT_QUOTES, 'UTF-8'); ?></span>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </header>
    <?php endif; ?>

    <div class="pg-sb-backdrop" data-pg-backdrop="<?php echo $moduleId; ?>" aria-hidden="true"></div>

    <aside id="pg-sidebar-wrapper-<?php echo $moduleId; ?>"
           class="pg-sb-wrapper pg-sb-side-<?php echo $side; ?><?php echo $startCollapsed ? ' is-collapsed' : ''; ?><?php echo $showToolbar ? ' has-toolbar' : ''; ?>"
           aria-label="<?php echo htmlspecialchars($module->title, ENT_QUOTES, 'UTF-8'); ?>">
        <div class="pg-sb-sticky">
            <?php if ($showToggle) : ?>
                <div class="pg-sb-toggle-item">
                    <button type="button"
                            class="pg-sb-collapse-btn"
                            data-pg-collapse-toggle="<?php echo $moduleId; ?>"
                            aria-label="<?php echo $toggleLabel; ?>"
                            aria-expanded="<?php echo $startCollapsed ? 'false' : 'true'; ?>">
                        <span class="pg-sb-toggle-pill-icon" aria-hidden="true">
                            <span class="pg-sb-toggle-dot"></span>
                        </span>
                        <span class="pg-sb-item-title"><?php echo $toggleLabel; ?></span>
                    </button>
                </div>
            <?php endif; ?>

            <nav class="pg-sb-nav-container" aria-label="<?php echo htmlspecialchars($module->title, ENT_QUOTES, 'UTF-8'); ?>">
                <ul class="pg-sb-nav pg-sb-metismenu">
                    <?php $lvl1Index = 0; foreach ($list as $i => $item) :
                        $isParent = $item->parent;
                        $isActive = $item->active;
                        $lvl      = (int) $item->level;
                        $liClass  = ['pg-sb-item', 'pg-sb-level-' . $lvl];

                        if ($item->type === 'separator') {
                            $liClass[] = 'pg-sb-divider';
                        } elseif ($item->type === 'heading') {
                            $liClass[] = 'pg-sb-group-heading';
                        }

                        if ($isParent) {
                            $liClass[] = 'pg-sb-parent';
                        }
                        if ($isActive) {
                            $liClass[] = 'is-active';
                        }
                        if ($isParent && $isActive) {
                            $liClass[] = 'is-open';
                        }
                        $showDash = $showDashboardIcon && $lvl === 1 && ($isParent || $dashboardIconAll);
                        ?>
                        <li class="<?php echo implode(' ', $liClass); ?>">
                            <?php if ($item->type === 'separator') : ?>
                                <span class="pg-sb-divider-line" role="separator"></span>
                            <?php elseif ($item->type === 'heading') : ?>
                                <span class="pg-sb-item-title"><?php echo $item->title; ?></span>
                            <?php else : ?>
                                <div class="pg-sb-row">
                                    <a href="<?php echo htmlspecialchars($item->flink, ENT_QUOTES, 'UTF-8'); ?>"
                                       class="pg-sb-link <?php echo $isParent ? 'pg-sb-has-arrow' : 'pg-sb-no-dropdown'; ?><?php echo $isActive ? ' is-current' : ''; ?>"
                                       <?php echo ($item->browserNav == 1) ? 'target="_blank" rel="noopener noreferrer"' : ''; ?>
                                       aria-label="<?php echo $item->title; ?>"
                                       <?php if ($isParent) : ?>aria-expanded="<?php echo $isActive ? 'true' : 'false'; ?>"<?php endif; ?>
                                       <?php if ((int) $item->id === (int) $active_id) : ?>aria-current="page"<?php endif; ?>>
                                        <?php if ($item->menu_icon !== '') : ?>
                                            <span class="pg-sb-icon <?php echo htmlspecialchars($item->menu_icon, ENT_QUOTES, 'UTF-8'); ?>" aria-hidden="true"></span>
                                        <?php elseif ($lvl === 1 && $autoIcons) : ?>
                                            <span class="pg-sb-icon pg-sb-svg-icon" aria-hidden="true"><?php echo $getAtumSvgIcon($item->title, $lvl1Index++); ?></span>
                                        <?php endif; ?>
                                        <span class="pg-sb-item-title"><?php echo $item->title; ?></span>
                                    </a>

                                    <?php if ($showDash) : ?>
                                        <a class="pg-sb-dashboard" href="<?php echo htmlspecialchars($item->flink, ENT_QUOTES, 'UTF-8'); ?>" title="<?php echo $item->title; ?>" aria-label="<?php echo $item->title; ?>">
                                            <svg width="16" height="16" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true">
                                                <rect x="1" y="1" width="6" height="6" rx="1"></rect>
                                                <rect x="9" y="1" width="6" height="6" rx="1"></rect>
                                                <rect x="1" y="9" width="6" height="6" rx="1"></rect>
                                                <rect x="9" y="9" width="6" height="6" rx="1"></rect>
                                            </svg>
                                        </a>
                                    <?php endif; ?>

                                    <?php if ($showQuicktaskPlus && $lvl === 2 && !$isParent) : ?>
                                        <a class="pg-sb-quicktask" href="<?php echo htmlspecialchars($item->flink, ENT_QUOTES, 'UTF-8'); ?>" title="<?php echo $item->title; ?>" aria-label="<?php echo $item->title; ?>">
                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true">
                                                <line x1="12" y1="5" x2="12" y2="19"></line>
                                                <line x1="5" y1="12" x2="19" y2="12"></line>
                                            </svg>
                                        </a>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>

                            <?php if ($item->deeper) : ?>
                                <ul class="pg-sb-collapse pg-sb-collapse-level-<?php echo $lvl; ?><?php echo $isActive ? ' is-show' : ''; ?>">
                            <?php elseif ($item->shallower) : ?>
                                </li>
                                <?php echo str_repeat('</ul></li>', (int) $item->level_diff); ?>
                            <?php else : ?>
                                </li>
                            <?php endif; ?>
                    <?php endforeach; ?>
                </ul>
            </nav>

            <?php if ($showSidebarSearch || $showSidebarUser) : ?>
                <div class="pg-sb-utilities">
                    <?php if ($showSidebarSearch) : ?>
                        <form class="pg-sb-search-form" action="<?php echo Route::_('index.php?option=com_finder&view=search'); ?>" method="get" role="search">
                            <input type="hidden" name="option" value="com_finder" />
                            <input type="hidden" name="view" value="search" />
                            <span class="pg-sb-util-icon" aria-hidden="true">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                            </span>
                            <input type="search" name="q" class="pg-sb-search-input" placeholder="<?php echo Text::_('JSEARCH_FILTER'); ?>" aria-label="<?php echo Text::_('JSEARCH_FILTER'); ?>" />
                        </form>
                    <?php endif; ?>

                    <?php if ($showSidebarUser) : ?>
                        <a class="pg-sb-user-link" href="<?php echo Route::_((string) $params->get('toolbar_user_profile_url', 'index.php?option=com_users&view=profile')); ?>">
                            <span class="pg-sb-util-icon" aria-hidden="true">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>
                            </span>
                            <span class="pg-sb-item-title">
                                <?php echo ($user && !$user->guest) ? htmlspecialchars($user->name, ENT_QUOTES, 'UTF-8') : Text::_('JLOGIN'); ?>
                            </span>
                        </a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </aside>
</div>
