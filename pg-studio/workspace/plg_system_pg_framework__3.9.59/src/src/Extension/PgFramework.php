<?php

/**
 * @package     Joomla.Plugin
 * @subpackage  System.pg_framework
 *
 * @copyright   (C) 2026 Paco Guio - pacoguio.com
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace PacoGuio\Plugin\System\PgFramework\Extension;

defined('_JEXEC') or die;

use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Helper\ModuleHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Toolbar\Toolbar;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Event\Event;
use Joomla\Event\SubscriberInterface;
use Joomla\Registry\Registry;
use PacoGuio\Plugin\System\PgFramework\Controller\AjaxController;
use PacoGuio\Plugin\System\PgFramework\Helper\CssCompiler;
use PacoGuio\Plugin\System\PgFramework\Helper\EditorAuthHelper;
use PacoGuio\Plugin\System\PgFramework\Helper\FontManagerHelper;
use PacoGuio\Plugin\System\PgFramework\Helper\SiteInspectorHelper;

final class PgFramework extends CMSPlugin implements SubscriberInterface
{
    use DatabaseAwareTrait;

    protected $autoloadLanguage = true;

    public static function getSubscribedEvents(): array
    {
        return [
            'onAfterInitialise'    => 'onAfterInitialise',
            'onError'              => 'onError',
            'onBeforeRespond'      => 'onBeforeRespond',
            'onAjaxPg_framework'   => 'onAjaxPgFramework',
            'onAjaxPgFramework'    => 'onAjaxPgFramework',
            'onAfterRoute'         => 'onAfterRoute',
            'onBeforeCompileHead'  => 'onBeforeCompileHead',
            'onAfterRender'        => 'onAfterRender',
            'onExtensionAfterSave' => 'onExtensionAfterSave',
            'onContentPrepareForm' => 'onContentPrepareForm',
            'onBeforeRender'       => 'onBeforeRender',
            'onContentBeforeSave'  => 'onContentBeforeSave',
            'onContentAfterSave'   => 'onContentAfterSave',
            'onContentPrepare'     => 'onContentPrepare',
        ];
    }

    private static bool $custom404Served = false;

    private function extractErrorCodeFromEvent(Event $event): int
    {
        $error = null;
        if (method_exists($event, 'getError')) {
            $error = $event->getError();
        }
        if (!$error) {
            try {
                $error = $event->getArgument('error');
            } catch (\Throwable $e) {
            }
        }
        if (!$error) {
            try {
                $error = $event->getArgument('subject');
            } catch (\Throwable $e) {
            }
        }
        if ($error instanceof \Throwable) {
            $code = (int) $error->getCode();
            if ($code === 404) {
                return 404;
            }
            if (method_exists($error, 'getStatusCode') && (int) $error->getStatusCode() === 404) {
                return 404;
            }
            $msg = strtolower($error->getMessage());
            if (str_contains($msg, 'not found') || str_contains($msg, 'no encontrado') || str_contains($msg, '404')) {
                return 404;
            }
        }
        return 0;
    }

    public function onError(Event $event): void
    {
        try {
            $app = $this->getApplication();
            if (!$app || !$app->isClient('site')) {
                return;
            }
            $code = $this->extractErrorCodeFromEvent($event);
            if ($code === 404) {
                $app->getInput()->set('error', 404);
                if (!headers_sent()) {
                    http_response_code(404);
                }
            }
        } catch (\Throwable $e) {
        }
    }

    public function onBeforeRespond(Event $event): void
    {
        try {
            if (self::$custom404Served) {
                return;
            }
            $app = $this->getApplication();
            if (!$app || !$app->isClient('site') || $this->isEmbedOrModalRequest()) {
                return;
            }
            $this->reloadFreshParams();
            if ((int) $this->params->get('error_page_enable', 1) !== 1) {
                return;
            }
            $body = (string) $app->getBody();
            if ($body === '' || str_contains($body, 'pg-404-custom')) {
                return;
            }
            $httpCode = function_exists('http_response_code') ? (int) http_response_code() : 200;
            $is404Doc = ($httpCode === 404)
                || ($app->getInput()->getInt('error', 0) === 404)
                || (preg_match('#<body\b[^>]*\bclass=(["\'])[^"\']*\b(?:error_site|error-page|com-error)\b[^"\']*\1#i', $body) === 1);
            if (!$is404Doc) {
                return;
            }

            // En Joomla 5/6, ErrorDocument (error.php) ya ha renderizado <head> con todos los CSS/JS de la plantilla y PG Framework,
            // además de <header> y <footer> nativos, pero salta onAfterRender().
            // Sustituimos el bloque de error central por nuestra página 404 y ejecutamos onAfterRender() sobre el documento completo.
            $custom404Markup = $this->buildCustom404Html();
            if (($siteGrid = $this->extractBalancedTag($body, '#<(div)\b[^>]*\bclass=(["\'])[^"\']*\bsite-grid\b[^"\']*\2[^>]*>#i')) !== '') {
                $body = str_replace($siteGrid, '<div class="site-grid"><div class="grid-child container-component">' . $custom404Markup . '</div></div>', $body);
            } elseif (($errCont = $this->extractBalancedTag($body, '#<(div)\b[^>]*\bclass=(["\'])[^"\']*\b(?:container-component|com-error)\b[^"\']*\2[^>]*>#i')) !== '') {
                $body = str_replace($errCont, '<div class="container-component">' . $custom404Markup . '</div>', $body);
            } elseif (preg_match('#<main\b[^>]*>.*?</main>#is', $body) === 1) {
                $body = (string) preg_replace('#(<main\b[^>]*>)(.*?)(</main>)#is', '$1' . $custom404Markup . '$3', $body, 1);
            } else {
                $body = (string) preg_replace('#(<body\b[^>]*>)#i', '$1' . $custom404Markup, $body, 1);
            }

            // Limpiar clases de error nativas en <body> para que herede la estética exacta de una página normal del sitio
            $body = (string) preg_replace_callback('#<body\b([^>]*)>#i', static function (array $bm): string {
                $attrs = (string) preg_replace('#\b(?:error_site|error-page|com-error)\b#i', '', $bm[1]);
                return '<body' . $attrs . '>';
            }, $body, 1);

            $app->getInput()->set('error', 404);
            $app->setBody($body);
            $this->onAfterRender($event);
            self::$custom404Served = true;
        } catch (\Throwable $e) {
        }
    }

    private function buildCustom404Html(): string
    {
        $layout      = in_array($this->params->get('error_page_layout'), ['card', 'split', 'minimal', 'hero', 'glass'], true)
            ? (string) $this->params->get('error_page_layout') : 'card';
        $errorBadge  = trim((string) $this->params->get('error_page_badge', 'ERROR 404'));
        $showBadge   = (int) $this->params->get('error_page_show_badge', 1) === 1 && $errorBadge !== '';
        $errorTitle  = trim((string) $this->params->get('error_page_title', '')) ?: '¡Vaya! Página no encontrada';
        $errorHtml   = trim((string) $this->params->get('error_page_content', '')) ?: '<p>Parece que el enlace está roto o esta página ya no existe. Puedes volver al inicio o buscar lo que necesitas aquí abajo:</p>';
        $showImg     = (int) $this->params->get('error_page_show_image', 1) === 1;
        $errImgRaw   = trim((string) $this->params->get('error_page_image', ''));
        $errImgUrl   = $errImgRaw !== ''
            ? $this->normalizeSiteAssetUrl($errImgRaw)
            : (rtrim(Uri::root(true), '/') . '/media/plg_system_pg_framework/images/pg-404.svg');
        $showSearch  = (int) $this->params->get('error_page_show_search', 1) === 1;
        $searchPh    = htmlspecialchars(trim((string) $this->params->get('error_page_search_ph', 'Buscar artículos o páginas en la web...')) ?: 'Buscar artículos o páginas en la web...', ENT_QUOTES, 'UTF-8');
        $searchBtn   = htmlspecialchars(trim((string) $this->params->get('error_page_search_btn', 'Buscar')) ?: 'Buscar', ENT_QUOTES, 'UTF-8');
        $showHome    = (int) $this->params->get('error_page_show_home', 1) === 1;
        $homeText    = htmlspecialchars(trim((string) $this->params->get('error_page_home_text', 'Volver a la página de inicio')) ?: 'Volver a la página de inicio', ENT_QUOTES, 'UTF-8');
        $homeUrlRaw  = trim((string) $this->params->get('error_page_home_url', ''));
        $homeHref404 = htmlspecialchars($homeUrlRaw !== '' ? $homeUrlRaw : (rtrim(Uri::root(true), '/') . '/'), ENT_QUOTES, 'UTF-8');
        $secText     = htmlspecialchars(trim((string) $this->params->get('error_page_sec_text', '')), ENT_QUOTES, 'UTF-8');
        $secUrl      = htmlspecialchars(trim((string) $this->params->get('error_page_sec_url', '')), ENT_QUOTES, 'UTF-8');
        $searchAct404 = htmlspecialchars(Route::_('index.php?option=com_finder&view=search'), ENT_QUOTES, 'UTF-8');

        $artHtml = $showImg
            ? '<div class="pg-404-custom__art"><img src="' . htmlspecialchars($errImgUrl, ENT_QUOTES, 'UTF-8') . '" alt="Error 404" loading="eager" /></div>'
            : '';
        $badgeHtml = $showBadge
            ? '<span class="pg-404-custom__badge">' . htmlspecialchars($errorBadge, ENT_QUOTES, 'UTF-8') . '</span>'
            : '';
        $searchHtml = $showSearch
            ? '<form class="pg-404-custom__search" action="' . $searchAct404 . '" method="get" role="search">'
              . '<input type="search" name="q" placeholder="' . $searchPh . '" aria-label="' . $searchBtn . '" />'
              . '<button type="submit">' . $searchBtn . '</button>'
              . '</form>'
            : '';

        $btnsHtml = '';
        if ($showHome) {
            $btnsHtml .= '<a href="' . $homeHref404 . '" class="pg-404-custom__home-btn">'
                . '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>'
                . '<span>' . $homeText . '</span>'
                . '</a>';
        }
        if ($secText !== '' && $secUrl !== '') {
            $btnsHtml .= '<a href="' . $secUrl . '" class="pg-404-custom__sec-btn">' . $secText . '</a>';
        }
        $actionsHtml = $btnsHtml !== '' ? '<div class="pg-404-custom__actions">' . $btnsHtml . '</div>' : '';

        $mainContentHtml = '<div class="pg-404-custom__content">'
            . $badgeHtml
            . '<h1 class="pg-404-custom__title">' . htmlspecialchars($errorTitle, ENT_QUOTES, 'UTF-8') . '</h1>'
            . '<div class="pg-404-custom__body">' . $errorHtml . '</div>'
            . $searchHtml
            . $actionsHtml
            . '</div>';

        if ($layout === 'split') {
            return '<section class="pg-404-custom pg-404-preset--split">'
                . '<div class="pg-404-custom__split-inner">'
                . ($artHtml !== '' ? '<div class="pg-404-custom__split-media">' . $artHtml . '</div>' : '')
                . '<div class="pg-404-custom__split-main">' . $mainContentHtml . '</div>'
                . '</div>'
                . '</section>';
        }

        return '<section class="pg-404-custom pg-404-preset--' . $layout . '">'
            . $artHtml
            . $mainContentHtml
            . '</section>';
    }

    public function onAfterInitialise(Event $event): void
    {
        try {
            $app = $this->getApplication();
            if (!$app || !$app->isClient('site')) {
                return;
            }
            $inInit = $app->getInput();
            if (($inInit->getCmd('option', '') === 'com_users' && $inInit->getCmd('task', '') === 'user.logout')
                || $inInit->getCmd('pg_action', '') === 'logout_user'
            ) {
                EditorAuthHelper::clearEditorSession();
                return;
            }
            // Capturar firma y sembrar cookie ANTES de que el filtro de idioma redirija a /es/ o /en/
            EditorAuthHelper::authorizeFrontendEditor($app);


        } catch (\Throwable $e) {
            // Ignorar errores en inicialización
        }
    }

    public function onAjaxPgFramework(Event $event): void
    {
        $event->addArgument('result', AjaxController::handle());
    }

    private function resolveDefaultMenuData(): array
    {
        $allMenus     = SiteInspectorHelper::getSiteMenus();
        $allMenuItems = [];
        foreach ($allMenus as $m) {
            $mt = (string) ($m['menutype'] ?? '');
            if ($mt !== '') {
                $allMenuItems[$mt] = SiteInspectorHelper::getMenuItemsByType($mt);
            }
        }
        $selected = (string) $this->params->get('nav_selected_menu', '');
        if ($selected !== '' && array_key_exists($selected, $allMenuItems)) {
            $items = $allMenuItems[$selected];
        } else {
            $items = [];
            foreach ($allMenuItems as $mtKey => $candItems) {
                if (!empty($candItems)) {
                    $selected = (string) $mtKey;
                    $items    = $candItems;
                    break;
                }
            }
        }
        if ($selected === '' && !empty($allMenus[0]['menutype'])) {
            $selected = (string) $allMenus[0]['menutype'];
        }
        if ($selected === '') {
            $selected = 'mainmenu';
        }
        return [
            'menus'        => $allMenus,
            'selectedMenu' => $selected,
            'menuItems'    => $items,
            'allMenuItems' => $allMenuItems,
        ];
    }

    private function isEmbedOrModalRequest(): bool
    {
        $app = $this->getApplication();
        if (!$app) {
            return true;
        }
        $input  = $app->getInput();
        $tmpl   = $input->getCmd('tmpl', '');
        $format = $input->getCmd('format', 'html');
        return $tmpl === 'component' || ($format !== '' && $format !== 'html');
    }

    private function reloadFreshParams(): void
    {
        $base = [];
        foreach ([JPATH_ROOT . '/media/pg_framework_config.json', JPATH_ROOT . '/media/plg_system_pg_framework/pg_framework_config.json', JPATH_PLUGINS . '/system/pg_framework/pg_framework_config.json'] as $cfgFile) {
            if (is_file($cfgFile)) {
                $arr = json_decode((string) (@file_get_contents($cfgFile) ?: ''), true);
                if (is_array($arr) && count($arr) > count($base)) {
                    $base = $arr;
                }
            }
        }
        try {
            $db = $this->getDatabase();
            if ($db) {
                $q = $db->getQuery(true)
                    ->select($db->quoteName('params'))
                    ->from($db->quoteName('#__extensions'))
                    ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                    ->where($db->quoteName('folder') . ' = ' . $db->quote('system'))
                    ->where($db->quoteName('element') . ' = ' . $db->quote('pg_framework'));
                $db->setQuery($q);
                $raw   = (string) ($db->loadResult() ?: '');
                $dbArr = json_decode($raw, true);
                if (is_array($dbArr) && !empty($dbArr)) {
                    foreach ($dbArr as $dk => $dv) {
                        if ($dv === '' && !empty($base[$dk])) {
                            continue;
                        }
                        $base[$dk] = $dv;
                    }
                }
            }
        } catch (\Throwable $e) {
        }
        if (!empty($base)) {
            $curLb = json_decode((string) ($base['layout_builder_json'] ?? '[]'), true);
            if (!is_array($curLb) || count($curLb) < 6) {
                $base['layout_builder_json'] = json_encode([
                    ['name' => 'Topbar', 'cols' => '6+6', 'container' => 'container', 'htmlTag' => 'div', 'bgMode' => 'solid', 'bg' => '#1e293b', 'textColor' => '#f8fafc', 'padTop' => 6, 'padRight' => 0, 'padBottom' => 6, 'padLeft' => 0, 'marginTop' => 0, 'marginBottom' => 0, 'borderWidth' => 0, 'borderStyle' => 'solid', 'borderColor' => '#cbd5e1', 'radius' => 0, 'shadow' => 'none', 'columns' => [['title' => 'Topbar Izquierda', 'contentType' => 'position', 'position' => 'topbar-left', 'textAlign' => 'left'], ['title' => 'Topbar Derecha', 'contentType' => 'position', 'position' => 'topbar-right', 'textAlign' => 'right']]],
                    ['name' => 'Header (Menú + Buscar + Módulos)', 'cols' => '4+8', 'container' => 'container', 'htmlTag' => 'header', 'bgMode' => 'solid', 'bg' => '#43658B', 'textColor' => '#ffffff', 'padTop' => 14, 'padRight' => 0, 'padBottom' => 14, 'padLeft' => 0, 'marginTop' => 0, 'marginBottom' => 0, 'borderWidth' => 0, 'borderStyle' => 'solid', 'borderColor' => '#cbd5e1', 'radius' => 0, 'shadow' => 'sm', 'columns' => [['title' => 'Logotipo', 'contentType' => 'logo', 'position' => 'banner', 'textAlign' => 'left'], ['title' => 'Menú + Buscar + Módulos', 'contentType' => 'menu', 'position' => 'menu', 'textAlign' => 'right']]],
                    ['name' => 'Breadcrumb', 'cols' => '12', 'container' => 'container', 'htmlTag' => 'section', 'bgMode' => 'solid', 'bg' => '#f8fafc', 'textColor' => '#475569', 'padTop' => 10, 'padRight' => 0, 'padBottom' => 10, 'padLeft' => 0, 'marginTop' => 0, 'marginBottom' => 0, 'borderWidth' => 0, 'borderStyle' => 'solid', 'borderColor' => '#e2e8f0', 'radius' => 0, 'shadow' => 'none', 'columns' => [['title' => 'Breadcrumb', 'contentType' => 'position', 'position' => 'breadcrumbs', 'textAlign' => 'left']]],
                    ['name' => 'Banner', 'cols' => '12', 'container' => 'container-fluid', 'htmlTag' => 'section', 'bgMode' => 'solid', 'bg' => '#eef3f8', 'textColor' => '#1e293b', 'padTop' => 0, 'padRight' => 0, 'padBottom' => 0, 'padLeft' => 0, 'marginTop' => 0, 'marginBottom' => 0, 'borderWidth' => 0, 'borderStyle' => 'solid', 'borderColor' => '#cbd5e1', 'radius' => 0, 'shadow' => 'none', 'columns' => [['title' => 'Banner', 'contentType' => 'position', 'position' => 'banner', 'textAlign' => 'center']]],
                    ['name' => 'Top A · Top B · Top C · Top D', 'cols' => '3+3+3+3', 'container' => 'container', 'htmlTag' => 'section', 'bgMode' => 'solid', 'bg' => '#ffffff', 'textColor' => '#1e293b', 'padTop' => 24, 'padRight' => 0, 'padBottom' => 12, 'padLeft' => 0, 'marginTop' => 0, 'marginBottom' => 0, 'borderWidth' => 0, 'borderStyle' => 'solid', 'borderColor' => '#cbd5e1', 'radius' => 0, 'shadow' => 'none', 'columns' => [['title' => 'Top A', 'contentType' => 'position', 'position' => 'top-a'], ['title' => 'Top B', 'contentType' => 'position', 'position' => 'top-b'], ['title' => 'Top C', 'contentType' => 'position', 'position' => 'top-c'], ['title' => 'Top D', 'contentType' => 'position', 'position' => 'top-d']]],
                    ['name' => 'Cuerpo Principal (Sidebars + Top/Componente/Bottom Content)', 'cols' => '3+6+3', 'container' => 'container', 'htmlTag' => 'section', 'bgMode' => 'solid', 'bg' => '#ffffff', 'textColor' => '#1e293b', 'padTop' => 28, 'padRight' => 0, 'padBottom' => 28, 'padLeft' => 0, 'marginTop' => 0, 'marginBottom' => 0, 'borderWidth' => 0, 'borderStyle' => 'solid', 'borderColor' => '#cbd5e1', 'radius' => 0, 'shadow' => 'none', 'columns' => [['title' => 'Left Sidebar', 'contentType' => 'position', 'position' => 'sidebar-left', 'bg' => '#f8fafc', 'padding' => 14, 'radius' => 8], ['title' => 'Top Content · Componente · Bottom Content', 'contentType' => 'component', 'position' => 'main-top', 'bottomPosition' => 'main-bottom', 'textAlign' => 'left'], ['title' => 'Right Sidebar', 'contentType' => 'position', 'position' => 'sidebar-right', 'bg' => '#f8fafc', 'padding' => 14, 'radius' => 8]]],
                    ['name' => 'Bottom A · Bottom B · Bottom C · Bottom D', 'cols' => '3+3+3+3', 'container' => 'container', 'htmlTag' => 'section', 'bgMode' => 'solid', 'bg' => '#f8fafc', 'textColor' => '#1e293b', 'padTop' => 24, 'padRight' => 0, 'padBottom' => 24, 'padLeft' => 0, 'marginTop' => 0, 'marginBottom' => 0, 'borderWidth' => 0, 'borderStyle' => 'solid', 'borderColor' => '#cbd5e1', 'radius' => 0, 'shadow' => 'none', 'columns' => [['title' => 'Bottom A', 'contentType' => 'position', 'position' => 'bottom-a'], ['title' => 'Bottom B', 'contentType' => 'position', 'position' => 'bottom-b'], ['title' => 'Bottom C', 'contentType' => 'position', 'position' => 'bottom-c'], ['title' => 'Bottom D', 'contentType' => 'position', 'position' => 'bottom-d']]],
                    ['name' => 'Footer 1 · Footer 2', 'cols' => '6+6', 'container' => 'container', 'htmlTag' => 'footer', 'bgMode' => 'solid', 'bg' => '#0f172a', 'textColor' => '#cbd5e1', 'padTop' => 28, 'padRight' => 0, 'padBottom' => 20, 'padLeft' => 0, 'marginTop' => 0, 'marginBottom' => 0, 'borderWidth' => 0, 'borderStyle' => 'solid', 'borderColor' => '#cbd5e1', 'radius' => 0, 'shadow' => 'none', 'columns' => [['title' => 'Footer 1', 'contentType' => 'position', 'position' => 'footer-1'], ['title' => 'Footer 2', 'contentType' => 'position', 'position' => 'footer-2']]],
                    ['name' => 'Copyright', 'cols' => '12', 'container' => 'container', 'htmlTag' => 'div', 'bgMode' => 'solid', 'bg' => '#090d16', 'textColor' => '#94a3b8', 'padTop' => 14, 'padRight' => 0, 'padBottom' => 14, 'padLeft' => 0, 'marginTop' => 0, 'marginBottom' => 0, 'borderWidth' => 0, 'borderStyle' => 'solid', 'borderColor' => '#cbd5e1', 'radius' => 0, 'shadow' => 'none', 'columns' => [['title' => 'Copyright', 'contentType' => 'copyright', 'position' => 'footer', 'textAlign' => 'center']]],
                    ['name' => 'Debug', 'cols' => '12', 'container' => 'container', 'htmlTag' => 'div', 'bgMode' => 'solid', 'bg' => '#ffffff', 'textColor' => '#475569', 'padTop' => 8, 'padRight' => 0, 'padBottom' => 8, 'padLeft' => 0, 'marginTop' => 0, 'marginBottom' => 0, 'borderWidth' => 0, 'borderStyle' => 'solid', 'borderColor' => '#cbd5e1', 'radius' => 0, 'shadow' => 'none', 'columns' => [['title' => 'Debug', 'contentType' => 'position', 'position' => 'debug', 'textAlign' => 'left']]],
                ], JSON_UNESCAPED_UNICODE);
            }
            if (!isset($base['header_user_menu_enable']) || $base['header_user_menu_enable'] === '') {
                $base['header_user_menu_enable'] = 1;
            }
            if (!isset($base['header_guest_login_enable']) || $base['header_guest_login_enable'] === '') {
                $base['header_guest_login_enable'] = 1;
            }
            if (!isset($base['header_user_show_name']) || $base['header_user_show_name'] === '') {
                $base['header_user_show_name'] = 1;
            }
            $this->params = new Registry($base);
        }
    }

    public function onAfterRoute(Event $event): void
    {
        $this->reloadFreshParams();
        $app = $this->getApplication();
        if (!$app || (!$app->isClient('site') && !$app->isClient('administrator'))) {
            return;
        }
        $inAjax   = $app->getInput();
        $rawOpt   = $inAjax->get->getCmd('option', $inAjax->post->getCmd('option', ''));
        $rawPlg   = $inAjax->get->getCmd('plugin', $inAjax->post->getCmd('plugin', ''));
        $isPgAjax = ($inAjax->getCmd('option', '') === 'com_ajax' && in_array($inAjax->getCmd('plugin', ''), ['pg_framework', 'PgFramework'], true))
            || ($rawOpt === 'com_ajax' && in_array($rawPlg, ['pg_framework', 'PgFramework'], true));
        if ($isPgAjax) {
            $res = AjaxController::handle();
            while (ob_get_level() > 0) {
                @ob_end_clean();
            }
            if (!headers_sent()) {
                header('Content-Type: application/json; charset=utf-8');
                header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            }
            echo json_encode([
                'success'  => true,
                'message'  => null,
                'messages' => null,
                'data'     => [$res],
            ], JSON_UNESCAPED_UNICODE);
            $app->close();
        }
        if (!$app->isClient('site')) {
            return;
        }
        if ($this->isEmbedOrModalRequest()) {
            return;
        }
        $isEditorReq = EditorAuthHelper::authorizeFrontendEditor($app);
        if ((int) $this->params->get('enable_frontend', 1) !== 1 && !$isEditorReq) {
            return;
        }
        // El Blog Builder actúa directamente sobre el blog de la plantilla activa (sin override paralelo pgblog.php)
        $tplObjClean  = $app->getTemplate(true);
        $tplNamesList = array_unique(array_filter([
            basename((string) ($tplObjClean->template ?? $app->getTemplate())),
            basename((string) ($tplObjClean->parent ?? '')),
            'cassiopeia',
        ]));
        foreach ($tplNamesList as $tplNameClean) {
            foreach (['category', 'featured'] as $vClean) {
                $ovDirClean = JPATH_SITE . '/templates/' . $tplNameClean . '/html/com_content/' . $vClean;
                $ovFile     = $ovDirClean . '/pgblog.php';
                if (is_file($ovFile)) {
                    @unlink($ovFile);
                    clearstatcache(true, $ovFile);
                }
            }
        }
    }

    public function onContentPrepareForm(Event $event): void
    {
        $app = $this->getApplication();
        if (!$app) {
            return;
        }
        /** @var Form $form */
        $form = $event->getArgument(0);
        $data = $event->getArgument(1);
        if (!($form instanceof Form)) {
            return;
        }
        if ($form->getName() === 'com_templates.style' && (int) $this->params->get('integrate_templates_ui', 1) === 1) {
            $cId = is_object($data) ? (int) ($data->client_id ?? 0) : (is_array($data) ? (int) ($data['client_id'] ?? 0) : 0);
            $tpl = is_object($data) ? (string) ($data->template ?? '') : (is_array($data) ? (string) ($data['template'] ?? '') : '');
            if ($cId === 0 && ($tpl === '' || EditorAuthHelper::isStandaloneTemplate($tpl))) {
                $form->load('<?xml version="1.0" encoding="utf-8"?><form><fields name="params" addfieldprefix="PacoGuio\Plugin\System\PgFramework\Field"><fieldset name="pg_framework_tab" label="PG Framework"><field name="pg_tpl_launcher" type="pgtpllauncher" hiddenLabel="true" /></fieldset></fields></form>', false);
            }
        }
        if ($form->getName() === 'com_content.article' && (int) $this->params->get('enable_article_blog_tab', 1) === 1) {
            $form->load('<?xml version="1.0" encoding="utf-8"?><form><fields name="attribs" addfieldprefix="PacoGuio\Plugin\System\PgFramework\Field"><fieldset name="pg_blog_tab" label="PG Blog"><field name="pg_blog_images" type="pgblogimage" hiddenLabel="true" /><field name="pg_article_badge" type="pgarticlebadge" hiddenLabel="true" /><field name="pg_article_toc" type="pgarticletoc" hiddenLabel="true" /><field name="pg_blog_info" type="pginfo" hiddenLabel="true" /></fieldset></fields></form>', false);
        }
    }

    public function onContentPrepare(Event $event): void
    {
        try {
            $context = (string) $event->getArgument(0);
            $article = $event->getArgument(1);
            if (!is_object($article) || empty($article->id) || !str_starts_with($context, 'com_content.')) {
                return;
            }
            $aid     = (int) $article->id;
            $attribs = [];
            if (isset($article->attribs)) {
                if ($article->attribs instanceof Registry) {
                    $attribs = $article->attribs->toArray();
                } elseif (is_string($article->attribs) && $article->attribs !== '') {
                    $attribs = json_decode($article->attribs, true) ?: [];
                } elseif (is_array($article->attribs)) {
                    $attribs = $article->attribs;
                }
            }
            $pgImgs = $attribs['pg_blog_images'] ?? null;
            if (is_string($pgImgs) && $pgImgs !== '') {
                $pgImgs = json_decode($pgImgs, true) ?: [];
            }
            if (!is_array($pgImgs) || empty($pgImgs)) {
                $db = $this->getDatabase();
                if ($db) {
                    $q = $db->getQuery(true)->select('attribs')->from('#__content')->where('id = ' . $aid);
                    $db->setQuery($q);
                    $rawAtt = json_decode((string) ($db->loadResult() ?: '{}'), true) ?: [];
                    $pgImgs = $rawAtt['pg_blog_images'] ?? [];
                    if (is_string($pgImgs) && $pgImgs !== '') {
                        $pgImgs = json_decode($pgImgs, true) ?: [];
                    }
                }
            }
            if (!is_array($pgImgs) || empty($pgImgs)) {
                return;
            }
            $bestIntro = (string) ($pgImgs['medium'] ?? $pgImgs['small'] ?? $pgImgs['large'] ?? $pgImgs['original'] ?? '');
            $bestFull  = (string) ($pgImgs['large'] ?? $pgImgs['medium'] ?? $pgImgs['original'] ?? $bestIntro);
            if ($bestIntro === '') {
                return;
            }

            if (isset($article->attribs)) {
                if ($article->attribs instanceof Registry) {
                    if (trim((string) $article->attribs->get('helix_ultimate_image', '')) === '') {
                        $article->attribs->set('helix_ultimate_image', $bestIntro);
                    }
                } elseif (is_string($article->attribs)) {
                    $attArr = json_decode($article->attribs, true) ?: [];
                    if (empty($attArr['helix_ultimate_image'])) {
                        $attArr['helix_ultimate_image'] = $bestIntro;
                        $article->attribs = json_encode($attArr, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                    }
                }
            }

            if (isset($article->params) && $article->params instanceof Registry) {
                $article->params->set('show_intro_image', 1);
                $article->params->set('show_full_image', 1);
            }
            if (isset($article->images)) {
                if ($article->images instanceof Registry) {
                    if (trim((string) $article->images->get('image_intro', '')) === '') {
                        $article->images->set('image_intro', $bestIntro);
                    }
                    if (trim((string) $article->images->get('image_fulltext', '')) === '' && $bestFull !== '') {
                        $article->images->set('image_fulltext', $bestFull);
                    }
                } elseif (is_string($article->images)) {
                    $imgArr = json_decode($article->images, true) ?: [];
                    if (empty($imgArr['image_intro'])) {
                        $imgArr['image_intro'] = $bestIntro;
                    }
                    if (empty($imgArr['image_fulltext']) && $bestFull !== '') {
                        $imgArr['image_fulltext'] = $bestFull;
                    }
                    $article->images = json_encode($imgArr, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                } elseif (is_array($article->images)) {
                    if (empty($article->images['image_intro'])) {
                        $article->images['image_intro'] = $bestIntro;
                    }
                    if (empty($article->images['image_fulltext']) && $bestFull !== '') {
                        $article->images['image_fulltext'] = $bestFull;
                    }
                }
            }
        } catch (\Throwable $e) {
        }
    }

    public function onContentBeforeSave(Event $event): void
    {
        try {
            $context = (string) $event->getArgument(0);
            $article = $event->getArgument(1);
            if ($context !== 'com_content.article' || !is_object($article)) {
                return;
            }
            $attribs = is_string($article->attribs ?? '') ? (json_decode($article->attribs, true) ?: []) : (is_array($article->attribs ?? null) ? $article->attribs : []);
            $app     = $this->getApplication();
            $rawPost = $app ? $app->getInput()->post->get('jform', [], 'raw') : [];
            if (is_array($rawPost) && isset($rawPost['attribs']['pg_blog_images'])) {
                $attribs['pg_blog_images'] = $rawPost['attribs']['pg_blog_images'];
            }
            if (is_array($rawPost) && isset($rawPost['attribs']['pg_article_badge'])) {
                $rawBadge = is_string($rawPost['attribs']['pg_article_badge']) ? (json_decode($rawPost['attribs']['pg_article_badge'], true) ?: []) : $rawPost['attribs']['pg_article_badge'];
                if (is_array($rawBadge)) {
                    $attribs['pg_article_badge'] = $rawBadge;
                    $article->attribs = json_encode($attribs, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                }
            }
            if (is_array($rawPost) && isset($rawPost['attribs']['pg_article_toc'])) {
                $tocVal = (string) $rawPost['attribs']['pg_article_toc'];
                if (in_array($tocVal, ['global', 'top', 'after_first_p', 'off'], true)) {
                    $attribs['pg_article_toc'] = $tocVal;
                    $article->attribs = json_encode($attribs, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                }
            }
            $pgImgs = $attribs['pg_blog_images'] ?? null;
            if (is_string($pgImgs) && $pgImgs !== '') {
                $pgImgs = json_decode($pgImgs, true) ?: [];
            }
            if (is_array($pgImgs) && !empty($pgImgs)) {
                $attribs['pg_blog_images'] = $pgImgs;
                $best = (string) ($pgImgs['medium'] ?? $pgImgs['large'] ?? $pgImgs['small'] ?? $pgImgs['original'] ?? '');
                if ($best !== '') {
                    if (empty($attribs['helix_ultimate_image'])) {
                        $attribs['helix_ultimate_image'] = $best;
                    }
                    $images = is_string($article->images ?? '') ? (json_decode($article->images, true) ?: []) : (is_array($article->images ?? null) ? $article->images : []);
                    if (empty($images['image_intro'])) {
                        $images['image_intro'] = $best;
                    }
                    if (empty($images['image_fulltext']) && !empty($pgImgs['large'])) {
                        $images['image_fulltext'] = (string) $pgImgs['large'];
                    }
                    $article->images = json_encode($images, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                }
                $article->attribs = json_encode($attribs, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            }
        } catch (\Throwable $e) {
        }
    }

    public function onContentAfterSave(Event $event): void
    {
        try {
            $context = (string) $event->getArgument(0);
            $article = $event->getArgument(1);
            if ($context !== 'com_content.article' || !is_object($article) || empty($article->id)) {
                return;
            }
            $app     = $this->getApplication();
            $rawPost = $app ? $app->getInput()->post->get('jform', [], 'raw') : [];
            if (!is_array($rawPost) || !isset($rawPost['attribs'])) {
                return;
            }
            $hasBadge = isset($rawPost['attribs']['pg_article_badge']);
            $hasImgs  = isset($rawPost['attribs']['pg_blog_images']);
            $hasToc   = isset($rawPost['attribs']['pg_article_toc']);
            if (!$hasBadge && !$hasImgs && !$hasToc) {
                return;
            }
            $db = $this->getDatabase();
            if (!$db) {
                return;
            }
            $aid = (int) $article->id;
            $q   = $db->getQuery(true)->select('attribs')->from('#__content')->where('id = ' . $aid);
            $db->setQuery($q);
            $attribs = json_decode((string) ($db->loadResult() ?: '{}'), true);
            if (!is_array($attribs)) {
                $attribs = [];
            }
            if ($hasBadge) {
                $rawBadge = is_string($rawPost['attribs']['pg_article_badge'])
                    ? (json_decode($rawPost['attribs']['pg_article_badge'], true) ?: [])
                    : $rawPost['attribs']['pg_article_badge'];
                if (is_array($rawBadge)) {
                    $prevBadge = is_array($attribs['pg_article_badge'] ?? null) ? $attribs['pg_article_badge'] : [];
                    if (empty($rawBadge['icon']) && !empty($prevBadge['icon'])) {
                        $rawBadge['icon'] = $prevBadge['icon'];
                    }
                    if (empty($rawBadge['customIcon']) && !empty($prevBadge['customIcon'])) {
                        $rawBadge['customIcon'] = $prevBadge['customIcon'];
                    }
                    $attribs['pg_article_badge'] = $rawBadge;
                }
            }
            if ($hasImgs) {
                $rawImgs = is_string($rawPost['attribs']['pg_blog_images'])
                    ? (json_decode($rawPost['attribs']['pg_blog_images'], true) ?: [])
                    : $rawPost['attribs']['pg_blog_images'];
                if (is_array($rawImgs) && !empty($rawImgs)) {
                    $attribs['pg_blog_images'] = $rawImgs;
                }
            }
            if ($hasToc) {
                $tocVal = (string) $rawPost['attribs']['pg_article_toc'];
                if (in_array($tocVal, ['global', 'top', 'after_first_p', 'off'], true)) {
                    $attribs['pg_article_toc'] = $tocVal;
                }
            }
            $uq = $db->getQuery(true)
                ->update('#__content')
                ->set('attribs = ' . $db->quote(json_encode($attribs, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)))
                ->where('id = ' . $aid);
            $db->setQuery($uq);
            $db->execute();
        } catch (\Throwable $e) {
        }
    }

    public function onBeforeRender(Event $event): void
    {
        $app = $this->getApplication();
        if (!$app) {
            return;
        }
        if ($app->isClient('site')) {
            $this->reloadFreshParams();
            $inS = $app->getInput();
            if ($inS->getCmd('option', '') === 'com_content' && $inS->getCmd('layout', '') === 'pgblog') {
                $inS->set('layout', $inS->getCmd('view', '') === 'featured' ? 'default' : 'blog');
            }
            return;
        }
        if (!$app->isClient('administrator') || (int) $this->params->get('integrate_templates_ui', 1) !== 1) {
            return;
        }
        $i = $app->getInput();
        if ($i->getCmd('option') === 'com_templates' && in_array($i->getCmd('view'), ['styles', 'style'], true)) {
            $doc = $app->getDocument();
            if (method_exists($doc, 'getWebAssetManager')) {
                $doc->getWebAssetManager()->getRegistry()->addExtensionRegistryFile('plg_system_pg_framework');
                $doc->getWebAssetManager()->useStyle('plg_system_pg_framework.admin');
            }
            Toolbar::getInstance('toolbar')
                ->linkButton('pg-framework-customizer')
                ->text(Text::_('PLG_SYSTEM_PG_FRAMEWORK_OPEN_EDITOR'))
                ->url(EditorAuthHelper::buildLaunchUrl($i->getCmd('view') === 'style' ? $i->getInt('id', 0) : 0))
                ->icon('icon-palette')
                ->buttonClass('btn pg-btn-editor')
                ->attributes([
                    'target' => '_blank',
                    'rel'    => 'noopener noreferrer',
                ]);
        }
    }

    public function onBeforeCompileHead(Event $event): void
    {
        $this->injectContextualHelp();

        try {
        $this->reloadFreshParams();

        $app = $this->getApplication();
        if (!$app || !$app->isClient('site') || $this->isEmbedOrModalRequest()) {
            return;
        }
        $isEditorReq = EditorAuthHelper::authorizeFrontendEditor($app);
        if ((int) $this->params->get('enable_frontend', 1) !== 1 && !$isEditorReq) {
            return;
        }
        $doc = $app->getDocument();
        if (!($doc instanceof HtmlDocument)) {
            return;
        }
        $css = CssCompiler::getOutputFilePath();
        if (!is_file($css)) {
            CssCompiler::compile($this->params, $app->getTemplate());
        }
        try {
            $wa = $doc->getWebAssetManager();
            $wa->getRegistry()->addExtensionRegistryFile('plg_system_pg_framework');
            if ((int) $this->params->get('load_utility_classes', 1) === 1) {
                $wa->useStyle('plg_system_pg_framework.core');
            }
            if (is_file($css)) {
                $hash = (string) (@filemtime($css) ?: '1.4.0');
                $wa->registerAndUseStyle('plg_system_pg_framework.custom', CssCompiler::getOutputRelativeUrl(), ['version' => $hash], [], ['plg_system_pg_framework.core']);
            }
            $wa->useScript('plg_system_pg_framework.core');
        } catch (\Throwable $eWa) {
            $rootPrefixWa = rtrim(Uri::root(true), '/');
            if ((int) $this->params->get('load_utility_classes', 1) === 1) {
                $doc->addStyleSheet($rootPrefixWa . '/media/plg_system_pg_framework/css/pg-framework.css?v=3.9.59');
            }
            if (is_file($css)) {
                $hash = (string) (@filemtime($css) ?: '1.4.0');
                $doc->addStyleSheet($rootPrefixWa . '/' . CssCompiler::getOutputRelativeUrl() . '?v=' . $hash);
            }
            $doc->addScript($rootPrefixWa . '/media/plg_system_pg_framework/js/pg-framework.js?v=3.9.59', [], ['defer' => true]);
        }

        $gFontsUrl = FontManagerHelper::buildGoogleFontsStylesheetUrl($this->params);
        if ($gFontsUrl !== '') {
            $doc->addCustomTag('<link rel="preconnect" href="https://fonts.googleapis.com" />');
            $doc->addCustomTag('<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />');
            $doc->addCustomTag('<link rel="stylesheet" href="' . htmlspecialchars($gFontsUrl, ENT_QUOTES, 'UTF-8') . '" />');
        }

        $fav = trim((string) $this->params->get('favicon_url', ''));
        if ($fav !== '') {
            $favHref = $this->normalizeSiteAssetUrl($fav);
            if ($favHref !== '') {
                $doc->addHeadLink($favHref, 'icon', 'rel');
                $doc->addHeadLink($favHref, 'shortcut icon', 'rel');
            }
        }
        if ((int) $this->params->get('pwa_enable', 0) === 1 && is_file(JPATH_ROOT . '/manifest.webmanifest')) {
            $doc->addHeadLink(rtrim(Uri::root(true), '/') . '/manifest.webmanifest', 'manifest', 'rel');
            $doc->setMetaData('theme-color', (string) $this->params->get('pwa_theme_color', '#43658B'));
        }

        // code_before_head se inyecta directamente antes de </head> en onAfterRender

        if ((int) $this->params->get('enable_visual_editor', 1) === 1 && EditorAuthHelper::authorizeFrontendEditor($app) && $app->getInput()->getInt('pg_preview_only', 0) !== 1) {
            $activeTemplate = $app->getTemplate();
            $menuData = $this->resolveDefaultMenuData();

            $doc->addScriptOptions('plg_system_pg_framework.editor', [
                'params'            => $this->params->toArray(),
                'activeTemplate'    => $activeTemplate,
                'positions'         => SiteInspectorHelper::getTemplatePositions($activeTemplate),
                'siteModules'       => SiteInspectorHelper::getSiteModules(),
                'menus'             => $menuData['menus'],
                'selectedMenu'      => $menuData['selectedMenu'],
                'menuItems'         => $menuData['menuItems'],
                'allMenuItems'      => $menuData['allMenuItems'],
                'installedFonts'    => FontManagerHelper::getInstalledFonts(),
                'commentExtensions' => SiteInspectorHelper::getInstalledCommentExtensions(),
                'ajaxUrl'           => rtrim(Uri::root(true), '/') . '/index.php?option=com_ajax&plugin=pg_framework&group=system&format=json',
                'adminMenusUrl'     => rtrim(Uri::root(true), '/') . '/administrator/index.php?option=com_menus&view=items',
                'adminMediaUrl'     => rtrim(Uri::root(true), '/') . '/administrator/index.php?option=com_media',
                'token'             => Session::getFormToken(),
                'rootUrl'           => rtrim(Uri::root(true), '/') . '/',
            ]);
        }
        } catch (\Throwable $e) {
            // Evitar error 500 en cabecera
        }
    }

    public function onAfterRender(Event $event): void
    {
        try {
        $this->reloadFreshParams();

        $app = $this->getApplication();
        if (!$app || !$app->isClient('site') || $this->isEmbedOrModalRequest()) {
            return;
        }
        $isEditorReq = EditorAuthHelper::authorizeFrontendEditor($app);
        if ((int) $this->params->get('enable_frontend', 1) !== 1 && !$isEditorReq) {
            return;
        }
        $body = $app->getBody();
        if ($body === '' || stripos($body, '<body') === false) {
            return;
        }

        $auth = ((int) $this->params->get('enable_visual_editor', 1) === 1) && EditorAuthHelper::authorizeFrontendEditor($app);
        if ((int) $this->params->get('coming_soon_enable', 0) === 1 && !$auth) {
            $app->setBody($this->renderComingSoonPage());
            return;
        }

        $tpl   = $app->getTemplate();
        $adp   = CssCompiler::resolveAdapter((string) $this->params->get('template_adapter', 'auto'), $tpl);
        $dm    = (string) $this->params->get('dark_mode', 'off');
        $cls   = ['pg-enabled', 'pg-adapter-' . preg_replace('/[^a-z0-9_-]/i', '', $adp)];
        if ((int) $this->params->get('sticky_header', 0) === 1) {
            $cls[] = 'pg-has-sticky-header';
        }
        if ((int) $this->params->get('body_boxed', 0) === 1) {
            $cls[] = 'pg-boxed-layout';
        }
        $artFullView = preg_replace('/[^a-z0-9_-]/i', '', (string) $this->params->get('article_full_layout', 'default')) ?: 'default';
        $cls[]       = 'pg-article-view--' . $artFullView;
        $rmStyleCls  = preg_replace('/[^a-z0-9_-]/i', '', (string) $this->params->get('blog_readmore_style', 'solid')) ?: 'solid';
        $cls[]       = 'pg-rm-style--' . $rmStyleCls;
        $tagsStyleCls = preg_replace('/[^a-z0-9_-]/i', '', (string) $this->params->get('tags_style', 'pill')) ?: 'pill';
        $cls[]        = 'pg-tags-style--' . $tagsStyleCls;
        if ((int) $this->params->get('blog_rm_arrow', 0) === 1) {
            $cls[] = 'pg-rm-arrow';
        }
        if ((int) $this->params->get('menu_indicator_enable', 0) === 1) {
            $cls[] = 'pg-menu-ind--on';
            if ((string) $this->params->get('menu_indicator_pos', 'bottom') === 'top') {
                $cls[] = 'pg-menu-ind-pos--top';
            }
            if ((int) $this->params->get('menu_indicator_show_hover', 1) === 1) {
                $cls[] = 'pg-menu-ind-hover--on';
            }
        }
        $ftrMenuDir  = (string) $this->params->get('footer_menu_layout', 'horizontal') === 'vertical' ? 'vertical' : 'horizontal';
        $cls[]       = 'pg-footer-menu--' . $ftrMenuDir;
        $hdrPr = (string) $this->params->get('header_preset', 'standard');
        if ($hdrPr === 'sidebar-left') {
            $cls[] = 'pg-has-sidebar-header pg-has-sidebar-header--left';
        } elseif ($hdrPr === 'sidebar-right') {
            $cls[] = 'pg-has-sidebar-header pg-has-sidebar-header--right';
        }
        $footerInjections = '';
        if ((int) $this->params->get('sliding_panel_enable', 1) === 1) {
            $footerInjections .= $this->buildSlidingPanelHtml(EditorAuthHelper::isAdminUser($app), $auth);
        }

        if ((int) $this->params->get('offcanvas_enable', 1) === 1) {
            $cls[] = 'pg-has-offcanvas';
        }
        if ((int) $this->params->get('mobile_hide_header', 0) === 1) {
            $cls[] = 'pg-mobile-hide-header';
        }
        if ($auth) {
            $cls[] = 'pg-studio-active';
        }
        $clStr = implode(' ', $cls);


        $favUrlAfter = trim((string) $this->params->get('favicon_url', ''));
        if ($favUrlAfter !== '' && stripos($body, '</head>') !== false) {
            $favResolved = $this->normalizeSiteAssetUrl($favUrlAfter);
            if ($favResolved !== '') {
                $favVer  = (string) time();
                $favRel  = ltrim((string) parse_url($favResolved, PHP_URL_PATH), '/');
                $pRoot   = rtrim(Uri::root(true), '/');
                if ($pRoot !== '' && str_starts_with('/' . $favRel, $pRoot . '/')) {
                    $favRel = ltrim(substr('/' . $favRel, strlen($pRoot)), '/');
                }
                if ($favRel !== '' && is_file(JPATH_ROOT . '/' . $favRel)) {
                    $favVer = (string) (@filemtime(JPATH_ROOT . '/' . $favRel) ?: $favVer);
                }
                $favWithVer = $favResolved . (str_contains($favResolved, '?') ? '&' : '?') . 'v=' . $favVer;
                $favExt     = strtolower((string) pathinfo((string) parse_url($favResolved, PHP_URL_PATH), PATHINFO_EXTENSION));
                $favMime    = match ($favExt) {
                    'svg'   => 'image/svg+xml',
                    'png'   => 'image/png',
                    'webp'  => 'image/webp',
                    'gif'   => 'image/gif',
                    'jpg', 'jpeg' => 'image/jpeg',
                    default => 'image/x-icon',
                };
                $favEsc  = htmlspecialchars($favWithVer, ENT_QUOTES, 'UTF-8');
                $body    = (string) preg_replace('#<link\b[^>]*\brel=(["\'])(?:shortcut\s+icon|alternate\s+icon|icon|mask-icon|apple-touch-icon)\1[^>]*>#i', '', $body);
                $favTags = '<link rel="icon" type="' . $favMime . '" sizes="any" href="' . $favEsc . '" />' . "\n"
                    . '<link rel="shortcut icon" type="' . $favMime . '" href="' . $favEsc . '" />' . "\n"
                    . '<link rel="apple-touch-icon" href="' . $favEsc . '" />';
                $body = (string) preg_replace('#</head>#i', $favTags . "\n</head>", $body, 1);
            }
        }

        $htmlAt = ' data-pg-framework="active" data-pg-adapter="' . htmlspecialchars($adp, ENT_QUOTES, 'UTF-8') . '"';
        if ($dm === 'dark') {
            $htmlAt .= ' data-bs-theme="dark"';
        }
        $body = (string) preg_replace('#<html\b([^>]*)>#i', '<html$1' . $htmlAt . '>', $body, 1);

        $resolvedTocMode = (string) $this->params->get('article_toc_position', 'off');
        $artIdTocCheck   = ($app->getInput()->getCmd('option', '') === 'com_content' && $app->getInput()->getCmd('view', '') === 'article')
            ? $app->getInput()->getInt('id', 0) : 0;
        if ($artIdTocCheck > 0 && ($dbToc = $this->getDatabase())) {
            try {
                $qToc = $dbToc->getQuery(true)->select('attribs')->from('#__content')->where('id = ' . $artIdTocCheck);
                $dbToc->setQuery($qToc);
                $attToc = json_decode((string) ($dbToc->loadResult() ?: '{}'), true) ?: [];
                $perArtToc = (string) ($attToc['pg_article_toc'] ?? 'global');
                if (in_array($perArtToc, ['top', 'after_first_p', 'off'], true)) {
                    $resolvedTocMode = $perArtToc;
                }
            } catch (\Throwable $eToc) {
            }
        }
        if ((int) $this->params->get('ext_links_underline', 1) === 1) {
            $body = (string) preg_replace_callback('#<body\b([^>]*)>#i', static function (array $bm): string {
                if (preg_match('#\bclass=(["\'])(.*?)\1#i', $bm[1], $cm) === 1) {
                    return '<body' . preg_replace('#\bclass=(["\'])(.*?)\1#i', 'class=' . $cm[1] . trim($cm[2] . ' pg-ext-links--underline') . $cm[1], $bm[1], 1) . '>';
                }
                return '<body' . $bm[1] . ' class="pg-ext-links--underline">';
            }, $body, 1);
        }
        $tocModeAttr    = htmlspecialchars($resolvedTocMode, ENT_QUOTES, 'UTF-8');
        $tocTitleAttr   = htmlspecialchars(trim((string) $this->params->get('article_toc_title', 'Índice de contenidos')) ?: 'Índice de contenidos', ENT_QUOTES, 'UTF-8');
        $tocOpenAttr    = (int) $this->params->get('article_toc_open', 0) === 1 ? '1' : '0';
        $uNameAutoAttr  = ((string) $this->params->get('header_user_name_mode', 'auto') !== 'custom') ? '1' : '0';
        $extLinksOnAttr = (int) $this->params->get('ext_links_enable', 0) === 1 ? '1' : '0';
        $extScopeAttr   = htmlspecialchars((string) $this->params->get('ext_links_scope', 'article'), ENT_QUOTES, 'UTF-8');
        $extIconAttr    = (int) $this->params->get('ext_links_icon', 1) === 1 ? '1' : '0';
        $extNewTabAttr  = (int) $this->params->get('ext_links_newtab', 1) === 1 ? '1' : '0';
        $extraBodyAttrs = ' data-pg-article-toc="' . $tocModeAttr . '" data-pg-toc-title="' . $tocTitleAttr . '" data-pg-toc-open="' . $tocOpenAttr . '" data-pg-uname-auto="' . $uNameAutoAttr . '" data-pg-ext-links="' . $extLinksOnAttr . '" data-pg-ext-scope="' . $extScopeAttr . '" data-pg-ext-icon="' . $extIconAttr . '" data-pg-ext-newtab="' . $extNewTabAttr . '"';

        $body = (string) preg_replace_callback('#<body\b([^>]*)>#i', static function (array $matches) use ($clStr, $extraBodyAttrs): string {
            $a = $matches[1];
            if (preg_match('#\bclass=(["\'])(.*?)\1#i', $a, $classMatch) === 1) {
                $newClassAttr = 'class=' . $classMatch[1] . trim($classMatch[2] . ' ' . $clStr) . $classMatch[1];
                return '<body' . preg_replace('#\bclass=(["\'])(.*?)\1#i', $newClassAttr, $a, 1) . $extraBodyAttrs . '>';
            }
            return '<body' . $a . ' class="' . $clStr . '"' . $extraBodyAttrs . '>';
        }, $body, 1);

        if ((int) $this->params->get('body_preloader', 0) === 1) {
            $preloaderHtml = '<div id="pg-preloader" class="pg-preloader" aria-hidden="true"><div class="pg-preloader__spinner"></div></div>';
            $body = (string) preg_replace('#(<body\b[^>]*>)#i', '$1' . $preloaderHtml, $body, 1);
        }

        if ((int) $this->params->get('footer_copyright_enable', 1) === 1) {
            $rawCopy  = (string) $this->params->get('footer_copyright_text', '© {year} Todos los derechos reservados.');
            $copyHtml = str_replace('{year}', date('Y'), $rawCopy);
            $body     = str_replace('{pg_copyright}', $copyHtml, $body);
        }

        $logoType      = (string) $this->params->get('logo_type', 'image');
        $customLogoUrl = trim((string) $this->params->get('logo_image', ''));
        $mobileLogoUrl = trim((string) $this->params->get('logo_mobile', ''));
        $customText    = trim((string) $this->params->get('logo_text', ''));
        $sloganText    = trim((string) $this->params->get('logo_slogan', ''));
        $showSlogan    = (int) $this->params->get('logo_show_slogan', 0) === 1;

        $logoTextFontOn = (int) $this->params->get('logo_text_font_enable', 0) === 1;
        $innerLogo      = '';
        if ($customLogoUrl === '' && $logoType === 'image') {
            $fallbackLogo = JPATH_ROOT . '/media/plg_system_pg_framework/images/pg-logo.svg';
            if (is_file($fallbackLogo)) {
                $customLogoUrl = rtrim(Uri::root(true), '/') . '/media/plg_system_pg_framework/images/pg-logo.svg';
            }
        }
        if (($logoType === 'image' && $customLogoUrl !== '') || $logoType === 'text' || $customText !== '' || $logoTextFontOn || ($showSlogan && $sloganText !== '')) {
            $siteTitle = htmlspecialchars($customText !== '' ? $customText : (string) Factory::getApplication()->get('sitename'), ENT_QUOTES, 'UTF-8');
            $sloganTag = ($showSlogan && $sloganText !== '')
                ? '<span class="pg-brand-slogan">' . htmlspecialchars($sloganText, ENT_QUOTES, 'UTF-8') . '</span>'
                : '';

            if ($logoType === 'image' && $customLogoUrl !== '') {
                $logoSrc = (str_starts_with($customLogoUrl, 'http') || str_starts_with($customLogoUrl, '/'))
                    ? $customLogoUrl
                    : rtrim(Uri::root(true), '/') . '/' . ltrim($customLogoUrl, '/');
                $desktopImg = '<img src="' . htmlspecialchars($logoSrc, ENT_QUOTES, 'UTF-8') . '" alt="' . $siteTitle . '" class="pg-custom-logo-img pg-logo-desktop" />';
                if ($mobileLogoUrl !== '') {
                    $mobSrc = (str_starts_with($mobileLogoUrl, 'http') || str_starts_with($mobileLogoUrl, '/'))
                        ? $mobileLogoUrl
                        : rtrim(Uri::root(true), '/') . '/' . ltrim($mobileLogoUrl, '/');
                    $innerLogo = $desktopImg . '<img src="' . htmlspecialchars($mobSrc, ENT_QUOTES, 'UTF-8') . '" alt="' . $siteTitle . '" class="pg-custom-logo-img pg-logo-mobile" />' . $sloganTag;
                } else {
                    $innerLogo = $desktopImg . $sloganTag;
                }
            } else {
                $innerLogo = '<span class="pg-brand-text">' . $siteTitle . '</span>' . $sloganTag;
            }

            $replaced = 0;
            $homeHref = htmlspecialchars(rtrim(Uri::root(true), '/') . '/', ENT_QUOTES, 'UTF-8');
            $body = (string) preg_replace_callback(
                '#<a\b([^>]*\bclass=(["\']))([^"\']*\b(?:brand-logo|navbar-brand|logo|pg-header-logo|pg-brand-logo)\b[^"\']*)(\2[^>]*)>.*?</a>#is',
                static fn (array $m): string => '<a' . $m[1] . trim($m[3] . ' pg-brand-anchor') . $m[4] . '>' . $innerLogo . '</a>',
                $body,
                -1,
                $replaced
            );
            if ($replaced === 0) {
                $body = (string) preg_replace_callback(
                    '#<div\b([^>]*\bclass=(["\'])[^"\']*\bnavbar-brand\b[^"\']*\2[^>]*)>.*?</div>#is',
                    static fn (array $m): string => '<div' . $m[1] . '><a class="brand-logo pg-brand-logo" href="' . $homeHref . '">' . $innerLogo . '</a></div>',
                    $body,
                    -1,
                    $replaced
                );
            }
            if ($replaced === 0) {
                $body = (string) preg_replace_callback(
                    '#(<header\b[^>]*(?:\bclass=(["\'])[^"\']*\b(?:header|container-header|sp-header|navbar)\b[^"\']*\2|\bid=(["\'])(?:header|sp-header)\3)[^>]*>(?:(?!</header>).)*?<a\b(?![^>]*visually-hidden)[^>]*>)(.*?)(</a>)#is',
                    static fn (array $m): string => $m[1] . $innerLogo . $m[5],
                    $body,
                    1,
                    $replaced
                );
            }
        }

        $errCode       = $app->getInput()->getInt('error', 0);
        $httpCode      = function_exists('http_response_code') ? (int) http_response_code() : 200;
        $isErrorPage   = ($errCode === 404)
            || ($httpCode === 404)
            || (preg_match('#<body\b[^>]*\bclass=(["\'])[^\"\']*\b(?:error_site|error-page|com-error)\b[^\"\']*\1#i', $body) === 1);
        $custom404On   = (int) $this->params->get('error_page_enable', 1) === 1;

        if ((!$isErrorPage || $custom404On) && (int) $this->params->get('topbar_enable', 0) === 1) {
            $tbLeftTxt = trim((string) $this->params->get('topbar_left_text', ''));
            $tbLeftPos = trim((string) $this->params->get('topbar_left_pos', ''));
            $tbRightPos = trim((string) $this->params->get('topbar_right_pos', ''));
            $tbLeftHtml = $tbLeftTxt !== '' ? '<span>' . htmlspecialchars($tbLeftTxt, ENT_QUOTES, 'UTF-8') . '</span>' : '';
            if ($tbLeftPos !== '') {
                foreach (ModuleHelper::getModules($tbLeftPos) as $tm) {
                    $tbLeftHtml .= ModuleHelper::renderModule($tm, ['style' => 'none']);
                }
            }
            $tbRightHtml = '';
            if ($tbRightPos !== '') {
                foreach (ModuleHelper::getModules($tbRightPos) as $tm) {
                    $tbRightHtml .= ModuleHelper::renderModule($tm, ['style' => 'none']);
                }
            }
            $topbarMarkup = '<div class="pg-site-topbar" id="pg-site-topbar"><div class="pg-container pg-site-topbar__inner">'
                . '<div class="pg-site-topbar__left">' . $tbLeftHtml . '</div>'
                . '<div class="pg-site-topbar__right">' . $tbRightHtml . '</div>'
                . '</div></div>';
            if (preg_match('#<header\b[^>]*(?:\bclass=(["\'])[^"\']*\b(?:header|container-header|sp-header|navbar)\b[^"\']*\1|\bid=(["\'])(?:header|sp-header)\2)[^>]*>#i', $body) === 1) {
                $body = (string) preg_replace('#(<header\b[^>]*(?:\bclass=(["\'])[^"\']*\b(?:header|container-header|sp-header|navbar)\b[^"\']*\2|\bid=(["\'])(?:header|sp-header)\3)[^>]*>)#i', $topbarMarkup . "\n$1", $body, 1);
            } elseif (preg_match('#<header\b#i', $body) === 1) {
                $body = (string) preg_replace('#(<header\b)#i', $topbarMarkup . "\n$1", $body, 1);
            } else {
                $body = (string) preg_replace('#(<body\b[^>]*>)#i', "$1\n" . $topbarMarkup, $body, 1);
            }
        }

        $headerPreset = (string) $this->params->get('header_preset', 'standard');

        if (!$isErrorPage || $custom404On) {
            $body = $this->applyHeaderPresetLayout($body, $headerPreset, $innerLogo);
        }
        if ((int) $this->params->get('offcanvas_enable', 1) === 1) {
            $footerInjections .= $this->buildOffcanvasDrawerHtml($body, $innerLogo);
        }

        if ($isErrorPage && $custom404On) {
            $rootPrefix404 = rtrim(Uri::root(true), '/');
            if (stripos($body, 'pg-framework.css') === false && stripos($body, '</head>') !== false) {
                $coreCssHref = htmlspecialchars($rootPrefix404 . '/media/plg_system_pg_framework/css/pg-framework.css?v=3.9.59', ENT_QUOTES, 'UTF-8');
                $custCssHref = htmlspecialchars($rootPrefix404 . '/media/plg_system_pg_framework/css/pg-custom.css?v=' . (@filemtime(CssCompiler::getOutputFilePath()) ?: time()), ENT_QUOTES, 'UTF-8');
                $body = (string) preg_replace('#</head>#i', '<link rel="stylesheet" href="' . $coreCssHref . '" />' . "\n" . '<link rel="stylesheet" href="' . $custCssHref . '" />' . "\n</head>", $body, 1);
            }
            if (!str_contains($body, 'pg-404-custom')) {
                $custom404Markup = $this->buildCustom404Html();
                if (preg_match('#<main\b[^>]*>.*?</main>#is', $body) === 1) {
                    $body = (string) preg_replace('#(<main\b[^>]*>)(.*?)(</main>)#is', '$1' . $custom404Markup . '$3', $body, 1);
                } elseif (($errCont = $this->extractBalancedTag($body, '#<(div)\b[^>]*\bclass=(["\'])[^"\']*\b(?:container-component|com-error)\b[^"\']*\2[^>]*>#i')) !== '') {
                    $body = str_replace($errCont, '<div class="container-component">' . $custom404Markup . '</div>', $body);
                } else {
                    $body = (string) preg_replace('#(<body\b[^>]*>)#i', '$1' . $custom404Markup, $body, 1);
                }
            }
        }

        $pgCustomPosList = $this->collectCustomGridPositions();
        if (!empty($pgCustomPosList)) {
            $posAttr = htmlspecialchars(implode(',', $pgCustomPosList), ENT_QUOTES, 'UTF-8');
            $body = (string) preg_replace('#(<body\b[^>]*)(>)#i', '$1 data-pg-layout-positions="' . $posAttr . '"$2', $body, 1);
        }
        // Rejilla propia desactivada por defecto: usar siempre la estructura de plantilla (zones) sin reescribir <main>
        if (false && (string) $this->params->get('layout_builder_mode', 'zones') === 'custom_grid') {
            $body = $this->applyCustomGridLayout($body);
            $body = preg_replace(
                '#(<header\b[^>]*class="[^"]*\bpg-header-bar\b[^"]*"[^>]*>.*?</header>)\s*(?:<div\b[^>]*class="[^"]*\bpg-header-bar\b[^"]*"[^>]*>.*?</div>\s*)*(<header\b[^>]*class="[^"]*\bpg-header-bar\b[^"]*"[^>]*>.*?</header>)#is',
                '$1',
                $body
            ) ?? $body;
        }

        $body = $this->ensureFullArticleImageVisible($body);
        $body = $this->injectArticleReaderToolbar($body);
        $body = $this->injectPgBlogImagesIntoNativeBlog($body);
        $body = $this->applyNativeTemplateBlogLayout($body);
        $body = $this->applyCategoryListLayout($body);
        $body = $this->injectRelatedArticlesBlock($body);

        $body = $this->injectSocialAndContactBlocks($body);
        $body = $this->ensureGuestLoginPresent($body);
        $body = $this->applyLoginPagePreset($body);
        $body = $this->applyAccountViewsEnhancement($body);
        $footerInjections .= $this->buildLoginLightboxModalHtml();
        $body = $this->renderUnrenderedLayoutPositions($body);

        // v3.9.59: Respaldo universal de filas/posiciones del Layout Builder SIN filtro por indice >= 10
        // Soporta filas movidas por encima del componente (anclando antes de .site-grid o <main>)
        if (is_string($body) && $body !== '' && !str_contains($body, 'pg-custom-row') && !str_contains($body, 'data-pg-row=')) {
            try {
                $lbRaw = (string) $this->params->get('layout_builder_json', '');
                if ($lbRaw === '' || $lbRaw === '[]') {
                    $db = $this->getDatabase();
                    if ($db) {
                        $pq = $db->getQuery(true)
                            ->select($db->quoteName('params'))
                            ->from($db->quoteName('#__extensions'))
                            ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                            ->where($db->quoteName('folder') . ' = ' . $db->quote('system'))
                            ->where($db->quoteName('element') . ' = ' . $db->quote('pg_framework'));
                        $db->setQuery($pq);
                        $pJson = (string) $db->loadResult();
                        if ($pJson !== '') {
                            $pArr = json_decode($pJson, true);
                            if (is_array($pArr) && !empty($pArr['layout_builder_json'])) {
                                $lbRaw = (string) $pArr['layout_builder_json'];
                            }
                        }
                    }
                }
                $lbRows = json_decode($lbRaw, true);
                if (is_array($lbRows) && !empty($lbRows)) {
                    $app = $this->getApplication();
                    $db = $this->getDatabase();
                    $user = $app->getIdentity();
                    $groups = $user ? array_map('intval', (array) $user->getAuthorisedViewLevels()) : [1];
                    $langTag = (string) $app->getLanguage()->getTag();

                    // Posiciones nativas ya presentes en el HTML o que son estructura base de Cassiopeia
                    $nativePositions = [
                        'topbar-left', 'topbar-right', 'banner', 'menu', 'breadcrumbs',
                        'top-a', 'top-b', 'top-c', 'top-d',
                        'sidebar-left', 'main-top', 'main-bottom', 'sidebar-right',
                        'bottom-a', 'bottom-b', 'bottom-c', 'bottom-d',
                        'footer-1', 'footer-2', 'footer', 'debug'
                    ];

                    $renderAnyModule = static function (object $mRow, string $forcePos = '') use ($app): string {
                        $modName = (string) ($mRow->module ?? '');
                        $title = (string) ($mRow->title ?? '');
                        $showTitle = (int) ($mRow->showtitle ?? 1) === 1;
                        $content = (string) ($mRow->content ?? '');
                        $paramsStr = (string) ($mRow->params ?? '{}');
                        $paramsArr = json_decode($paramsStr, true);
                        if (!is_array($paramsArr)) {
                            $paramsArr = [];
                        }
                        if ($modName === 'mod_custom') {
                            if (($paramsArr['prepare_content'] ?? 0) && $content !== '') {
                                try {
                                    \Joomla\CMS\Plugin\PluginHelper::importPlugin('content');
                                    $item = new \stdClass();
                                    $item->text = $content;
                                    $reg = new \Joomla\Registry\Registry($paramsStr);
                                    $app->triggerEvent('onContentPrepare', ['com_content.article', &$item, &$reg, 0]);
                                    $content = (string) $item->text;
                                } catch (\Throwable $e) {
                                }
                            }
                            $heading = $showTitle ? '<h3 class="pg-mod-title">' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</h3>' : '';
                            $cls = htmlspecialchars((string) ($paramsArr['moduleclass_sfx'] ?? ''), ENT_QUOTES, 'UTF-8');
                            return '<div class="moduletable ' . $cls . '">' . $heading . '<div id="mod-custom' . (int) ($mRow->id ?? 0) . '" class="mod-custom custom">' . $content . '</div></div>';
                        }

                        $html = '';
                        try {
                            $mObj = new \stdClass();
                            $mObj->id = (int) ($mRow->id ?? 0);
                            $mObj->title = $title;
                            $mObj->module = $modName;
                            $mObj->position = $forcePos !== '' ? $forcePos : (string) ($mRow->position ?? '');
                            $mObj->params = $paramsStr;
                            $mObj->menuid = 0;
                            $mObj->name = '';
                            $mObj->style = 'html5';
                            $mObj->showtitle = $showTitle ? 1 : 0;
                            $mObj->content = $content;
                            $html = (string) \Joomla\CMS\Helper\ModuleHelper::renderModule($mObj, ['style' => 'html5']);
                        } catch (\Throwable $e) {
                        }

                        if (trim($html) === '' && $forcePos !== '') {
                            try {
                                $doc = $app->getDocument();
                                $renderer = $doc ? $doc->loadRenderer('modules') : null;
                                if ($renderer) {
                                    $html = (string) $renderer->render($forcePos, ['style' => 'html5'], null);
                                }
                            } catch (\Throwable $e) {
                            }
                        }

                        if (trim($html) === '') {
                            $heading = $showTitle ? '<h3 class="pg-mod-title">' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</h3>' : '';
                            if ($modName === 'mod_login') {
                                $token = \Joomla\CMS\Session\Session::getFormToken();
                                $html = '<div class="moduletable">' . $heading . '<form action="/index.php?option=com_users&task=user.login" method="post" class="mod-login"><input type="text" name="username" class="form-control mb-2" placeholder="Usuario" /><input type="password" name="password" class="form-control mb-2" placeholder="Contraseña" /><input type="hidden" name="' . $token . '" value="1" /><button type="submit" class="btn btn-primary">Iniciar sesión</button></form></div>';
                            } elseif ($modName === 'mod_finder') {
                                $html = '<div class="moduletable">' . $heading . '<form action="/component/finder/search" method="get" class="mod-finder"><input type="search" name="q" class="form-control" placeholder="Buscar..." /></form></div>';
                            } elseif ($modName === 'mod_breadcrumbs') {
                                $html = '<div class="moduletable">' . $heading . '<nav aria-label="Breadcrumb"><ol class="breadcrumb"><li class="breadcrumb-item"><a href="/">Inicio</a></li></ol></nav></div>';
                            }
                        }

                        return trim($html);
                    };

                    $beforeMainChunks = [];
                    $afterMainChunks = [];
                    $seenComponentRow = false;

                    foreach ($lbRows as $rIdx => $row) {
                        if (!is_array($row) || empty($row['columns']) || !is_array($row['columns'])) {
                            continue;
                        }
                        $hasComponentCol = false;
                        $hasCustomCol = false;
                        foreach ($row['columns'] as $col) {
                            if (!is_array($col)) {
                                continue;
                            }
                            $ct = (string) ($col['contentType'] ?? 'position');
                            $pos = trim((string) ($col['position'] ?? ''));
                            if ($ct === 'component') {
                                $hasComponentCol = true;
                            }
                            if ($pos !== '' && !in_array($pos, $nativePositions, true)) {
                                $hasCustomCol = true;
                            }
                        }
                        if ($hasComponentCol) {
                            $seenComponentRow = true;
                            continue;
                        }
                        if (!$hasCustomCol) {
                            continue;
                        }

                        $colsSpec = explode('+', (string) ($row['cols'] ?? '12'));
                        $colsHtml = '';
                        $hasContent = false;
                        foreach ($row['columns'] as $cIdx => $col) {
                            if (!is_array($col)) {
                                continue;
                            }
                            try {
                                $pos = trim((string) ($col['position'] ?? ''));
                                $modId = (int) ($col['moduleId'] ?? 0);
                                $contentType = (string) ($col['contentType'] ?? 'position');
                                $inner = '';
                                $renderedIds = [];

                                if ($contentType === 'module' && $modId > 0 && $db) {
                                    $mq = $db->getQuery(true)
                                        ->select($db->quoteName(['id', 'title', 'content', 'module', 'position', 'params', 'showtitle', 'access', 'language']))
                                        ->from($db->quoteName('#__modules'))
                                        ->where($db->quoteName('id') . ' = ' . $modId)
                                        ->where($db->quoteName('client_id') . ' = 0')
                                        ->where($db->quoteName('published') . ' = 1');
                                    $db->setQuery($mq);
                                    $mRow = $db->loadObject();
                                    if ($mRow && in_array((int) ($mRow->access ?? 1), $groups, true)) {
                                        $mLang = (string) ($mRow->language ?? '*');
                                        if ($mLang === '*' || $mLang === '' || $mLang === $langTag) {
                                            $inner .= $renderAnyModule($mRow, $pos);
                                            $renderedIds[(int) $mRow->id] = true;
                                        }
                                    }
                                }

                                if (trim($inner) === '' && $pos !== '' && $db) {
                                    $pq2 = $db->getQuery(true)
                                        ->select($db->quoteName(['id', 'title', 'content', 'module', 'position', 'params', 'showtitle', 'access', 'language']))
                                        ->from($db->quoteName('#__modules'))
                                        ->where($db->quoteName('client_id') . ' = 0')
                                        ->where($db->quoteName('published') . ' = 1')
                                        ->where($db->quoteName('position') . ' = ' . $db->quote($pos))
                                        ->order($db->quoteName('ordering') . ' ASC');
                                    $db->setQuery($pq2);
                                    foreach (($db->loadObjectList() ?: []) as $mRow2) {
                                        $mid2 = (int) $mRow2->id;
                                        if (isset($renderedIds[$mid2])) {
                                            continue;
                                        }
                                        if (!in_array((int) ($mRow2->access ?? 1), $groups, true)) {
                                            continue;
                                        }
                                        $mLang2 = (string) ($mRow2->language ?? '*');
                                        if ($mLang2 !== '*' && $mLang2 !== '' && $mLang2 !== $langTag) {
                                            continue;
                                        }
                                        $r2 = $renderAnyModule($mRow2, $pos);
                                        if ($r2 !== '') {
                                            $inner .= ($inner !== '' ? "
" : '') . $r2;
                                            $renderedIds[$mid2] = true;
                                        }
                                    }
                                }

                                if (trim($inner) !== '') {
                                    $hasContent = true;
                                    $span = (int) ($colsSpec[$cIdx] ?? 12);
                                    $safePos = htmlspecialchars($pos, ENT_QUOTES, 'UTF-8');
                                    $align = preg_match('/^(left|center|right)$/i', (string) ($col['textAlign'] ?? '')) ? (string) $col['textAlign'] : 'left';
                                    $colsHtml .= '<div class="pg-col pg-col-' . $span . '" data-pg-pos="' . $safePos . '" style="text-align:' . $align . '">' . $inner . '</div>';
                                }
                            } catch (\Throwable $colErr) {
                                continue;
                            }
                        }

                        if ($hasContent && $colsHtml !== '') {
                            $tag = preg_match('/^[a-z0-9]+$/i', (string) ($row['htmlTag'] ?? 'section')) ? (string) $row['htmlTag'] : 'section';
                            $container = htmlspecialchars((string) ($row['container'] ?? 'container'), ENT_QUOTES, 'UTF-8');
                            $rowName = htmlspecialchars((string) ($row['name'] ?? 'Custom Row'), ENT_QUOTES, 'UTF-8');
                            $padTop = (int) ($row['padTop'] ?? 24);
                            $padBottom = (int) ($row['padBottom'] ?? 24);
                            $bg = preg_match('/^#[0-9a-fA-F]{3,8}$/', (string) ($row['bg'] ?? '')) ? (string) $row['bg'] : 'transparent';
                            $txtCol = preg_match('/^#[0-9a-fA-F]{3,8}$/', (string) ($row['textColor'] ?? '')) ? (string) $row['textColor'] : 'inherit';
                            $styleAttr = 'padding-top:' . $padTop . 'px;padding-bottom:' . $padBottom . 'px;background:' . $bg . ';color:' . $txtCol . ';';
                            $block = '<' . $tag . ' class="pg-section pg-custom-row" data-pg-custom-rows-rendered="1" data-pg-row-name="' . $rowName . '" style="' . $styleAttr . '"><div class="' . $container . '"><div class="pg-row">' . $colsHtml . '</div></div></' . $tag . '>';
                            if (!$seenComponentRow) {
                                $beforeMainChunks[] = $block;
                            } else {
                                $afterMainChunks[] = $block;
                            }
                        }
                    }

                    $cssFix = '<style>.pg-custom-row .pg-row{display:flex;flex-wrap:wrap;gap:24px;align-items:flex-start}.pg-custom-row .pg-col{flex:1 1 0;min-width:260px}.pg-custom-row .pg-mod-title{margin:0 0 .75rem}</style>';

                    if (!empty($beforeMainChunks)) {
                        $injectBefore = "\n" . $cssFix . "\n" . implode("\n", $beforeMainChunks) . "\n";
                        if (preg_match("#(<div\b[^>]*class=\"[^\"]*site-grid[^\"]*\"[^>]*>)#i", $body) === 1) {
                            $rep = preg_replace("#(<div\b[^>]*class=\"[^\"]*site-grid[^\"]*\"[^>]*>)#i", $injectBefore . '$1', $body, 1);
                            if (is_string($rep) && $rep !== '') {
                                $body = $rep;
                            }
                        }
                    }

                    if (!empty($afterMainChunks)) {
                        $injectAfter = "\n" . $cssFix . "\n" . implode("\n", $afterMainChunks) . "\n";
                        if (preg_match("#<footer\b[^>]*id=\"pg-site-footer\"[^>]*>#i", $body) === 1) {
                            $replaced = preg_replace("#(<footer\b[^>]*id=\"pg-site-footer\"[^>]*>)#i", $injectAfter . '$1', $body, 1);
                            if (is_string($replaced) && $replaced !== '') {
                                $body = $replaced;
                            }
                        } elseif (stripos($body, '</body>') !== false) {
                            $body = str_ireplace('</body>', $injectAfter . '</body>', $body);
                        }
                    }
                }
            } catch (\Throwable $e) {
            }
        }




        $ftrEnabled = (int) $this->params->get('footer_enable', 0) === 1;
        $showCopy   = (int) $this->params->get('footer_copyright_enable', 1) === 1;
        $copyPos    = trim((string) $this->params->get('footer_copyright_position', 'footer-1')) ?: 'footer-1';
        $fPos1      = trim((string) $this->params->get('footer_slot_1_pos', 'footer-1'));
        $fPos2      = trim((string) $this->params->get('footer_slot_2_pos', 'footer-2'));

        $rawCopy     = (string) $this->params->get('footer_copyright_text', '© {year} Todos los derechos reservados.');
        $copyText    = str_replace('{year}', date('Y'), $rawCopy);
        $copyDivHtml = $showCopy ? '<div class="pg-footer-copy" id="pg-footer-copy">' . $copyText . '</div>' : '';

        if (!$showCopy) {
            $body = str_replace('{pg_copyright}', '', $body);
        }

        $fSlot1 = '';
        $fSlot2 = '';
        $fSlotC = '';
        $slot1Positions = array_unique(array_filter([$fPos1 !== '' ? $fPos1 : 'footer-1', $fPos1 === '' ? 'footer' : '']));
        foreach ($slot1Positions as $p1) {
            foreach (ModuleHelper::getModules($p1) as $fm) {
                $fSlot1 .= ModuleHelper::renderModule($fm, ['style' => 'html5']);
            }
        }
        $slot2PosResolved = $fPos2 !== '' ? $fPos2 : 'footer-2';
        foreach (ModuleHelper::getModules($slot2PosResolved) as $fm2) {
            $fSlot2 .= ModuleHelper::renderModule($fm2, ['style' => 'html5']);
        }

        if ($ftrEnabled || $fSlot1 !== '' || $fSlot2 !== '' || ($showCopy && in_array($copyPos, ['footer', 'footer-1', 'footer-2', 'footer-center'], true))) {
            if ($showCopy) {
                if ($copyPos === 'footer-2') {
                    $fSlot2 .= $copyDivHtml;
                } elseif ($copyPos === 'footer-center') {
                    $fSlotC .= $copyDivHtml;
                } elseif (in_array($copyPos, ['footer', 'footer-1'], true)) {
                    $fSlot1 .= $copyDivHtml;
                }
            }

            $footerMarkup = '<footer class="container-footer footer pg-footer pg-footer-bar" id="pg-site-footer"><div class="pg-container pg-footer-inner">'
                . ($fSlot1 !== '' ? '<div class="pg-footer-col pg-footer-col--1">' . $fSlot1 . '</div>' : '')
                . ($fSlotC !== '' ? '<div class="pg-footer-col pg-footer-col--center">' . $fSlotC . '</div>' : '')
                . ($fSlot2 !== '' ? '<div class="pg-footer-col pg-footer-col--2">' . $fSlot2 . '</div>' : '')
                . '</div></footer>';

            $guardFtr = 0;
            while ($guardFtr++ < 5 && ($origFooter = $this->extractBalancedTag($body, '#<(footer)\b[^>]*>#i')) !== '') {
                $fPos = strpos($body, $origFooter);
                if ($fPos === false) {
                    break;
                }
                $body = substr_replace($body, '', $fPos, strlen($origFooter));
            }
            if (stripos($body, '</body>') !== false) {
                $body = (string) preg_replace('#</body>#i', $footerMarkup . "\n</body>", $body, 1);
            } else {
                $body .= "\n" . $footerMarkup;
            }
        }

        if ($showCopy && !in_array($copyPos, ['footer', 'footer-1', 'footer-2', 'footer-center'], true)) {
            $body = $this->injectHtmlIntoPosition($body, $copyPos, $copyDivHtml);
        }

        if ((int) $this->params->get('back_to_top', 1) === 1) {
            $ariaLabel = htmlspecialchars(Text::_('PLG_SYSTEM_PG_FRAMEWORK_BACK_TO_TOP_ARIA'), ENT_QUOTES, 'UTF-8');
            $footerInjections .= '<button type="button" class="pg-back-to-top" id="pg-back-to-top" aria-label="' . $ariaLabel . '" hidden>'
                . '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="18 15 12 9 6 15"></polyline></svg>'
                . '</button>';
        }

        $customJs = trim((string) $this->params->get('custom_js', ''));
        if ($customJs !== '') {
            $footerInjections .= "\n<script>\n" . $customJs . "\n</script>";
        }

        $beforeBody = trim((string) $this->params->get('code_before_body', ''));
        if ($beforeBody !== '') {
            if (!str_contains($beforeBody, '<')) {
                $beforeBody = "<script>\n" . $beforeBody . "\n</script>";
            }
            $footerInjections .= "\n" . $beforeBody;
        }

        $isPreviewOnly = $app->getInput()->getInt('pg_preview_only', 0) === 1 || $app->getInput()->get->getInt('pg_preview_only', 0) === 1;
        if ($auth && !$isPreviewOnly) {
            $rootBase = htmlspecialchars(rtrim(Uri::root(true), '/'), ENT_QUOTES, 'UTF-8');
            $menuData = $this->resolveDefaultMenuData();
            $editorPayload = json_encode([
                'params'            => $this->params->toArray(),
                'activeTemplate'    => $tpl,
                'positions'         => SiteInspectorHelper::getTemplatePositions($tpl),
                'siteModules'       => SiteInspectorHelper::getSiteModules(),
                'menus'             => $menuData['menus'],
                'selectedMenu'      => $menuData['selectedMenu'],
                'menuItems'         => $menuData['menuItems'],
                'allMenuItems'      => $menuData['allMenuItems'],
                'installedFonts'    => FontManagerHelper::getInstalledFonts(),
                'commentExtensions' => SiteInspectorHelper::getInstalledCommentExtensions(),
                'ajaxUrl'           => rtrim(Uri::root(true), '/') . '/index.php?option=com_ajax&plugin=pg_framework&group=system&format=json',
                'adminMenusUrl'     => rtrim(Uri::root(true), '/') . '/administrator/index.php?option=com_menus&view=items',
                'adminMediaUrl'     => rtrim(Uri::root(true), '/') . '/administrator/index.php?option=com_media',
                'token'             => Session::getFormToken(),
                'rootUrl'           => rtrim(Uri::root(true), '/') . '/',
            ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
            $edCssVer = '3.9.59.' . (string) (@filemtime(JPATH_ROOT . '/media/plg_system_pg_framework/css/pg-editor.css') ?: time());
            $edJsVer  = '3.9.59.' . (string) (@filemtime(JPATH_ROOT . '/media/plg_system_pg_framework/js/pg-editor.js') ?: time());
            $editorAssetsHtml = '<script type="application/json" id="pg-editor-options">' . ($editorPayload ?: '{}') . '</script>'
                . '<link rel="stylesheet" href="' . $rootBase . '/media/plg_system_pg_framework/css/pg-editor.css?v=' . $edCssVer . '" />'
                . "\n" . $this->getVisualEditorHtml($tpl)
                . "\n" . '<script src="' . $rootBase . '/media/plg_system_pg_framework/js/pg-editor.js?v=' . $edJsVer . '"></script>';
            $footerInjections .= "\n" . $editorAssetsHtml;
        }

        $rawCustomCss = \PacoGuio\Plugin\System\PgFramework\Helper\CssCompiler::sanitizeCustomCss((string) $this->params->get('custom_css', ''));
        if (stripos($body, '</head>') !== false) {
            $rootPrefixCss = rtrim(Uri::root(true), '/');
            $coreCssPath   = JPATH_ROOT . '/media/plg_system_pg_framework/css/pg-framework.css';
            if (is_file($coreCssPath)) {
                $coreVer = '3.9.59.' . (string) (@filemtime($coreCssPath) ?: time());
                $body = (string) preg_replace_callback(
                    '#(<link\b[^>]*href=(["\']))([^"\']*pg-framework\.css)(?:\?[^"\']*)?(\2[^>]*>)#i',
                    static fn (array $m): string => $m[1] . $m[3] . '?v=' . $coreVer . $m[4],
                    $body
                );
            }
            $customCssFile = CssCompiler::getOutputFilePath();
            if (is_file($customCssFile)) {
                $custVer = (string) (@filemtime($customCssFile) ?: time());
                $custUrl = htmlspecialchars($rootPrefixCss . '/media/plg_system_pg_framework/css/pg-custom.css?v=' . $custVer, ENT_QUOTES, 'UTF-8');
                $body = (string) preg_replace('#<link\b[^>]*href=(["\'])[^"\']*pg-custom\.css[^"\']*\1[^>]*/?>\s*#i', '', $body);
                $body = (string) preg_replace('#</head>#i', '<link rel="stylesheet" href="' . $custUrl . '" />' . "\n</head>", $body, 1);
            }
            $hBgNow    = trim((string) $this->params->get('header_bg_color', '#ffffff'));
            $uNameMode = (string) $this->params->get('header_user_name_mode', 'auto');
            if ($uNameMode === 'custom') {
                $uNameResolved = trim((string) $this->params->get('header_user_name_color', '#1e293b')) ?: '#1e293b';
            } elseif ((int) $this->params->get('custom_style_enable', 0) !== 1 && (string) $this->params->get('header_preset', 'standard') === 'standard') {
                $uNameResolved = '#1e293b';
            } else {
                $hx = ltrim($hBgNow, '#');
                if (strlen($hx) === 3) {
                    $hx = $hx[0] . $hx[0] . $hx[1] . $hx[1] . $hx[2] . $hx[2];
                }
                if (strlen($hx) === 6 && ctype_xdigit($hx)) {
                    $lumNow        = (0.299 * hexdec(substr($hx, 0, 2)) + 0.587 * hexdec(substr($hx, 2, 2)) + 0.114 * hexdec(substr($hx, 4, 2))) / 255;
                    $uNameResolved = $lumNow > 0.62 ? '#1e293b' : '#ffffff';
                } else {
                    $uNameResolved = '#1e293b';
                }
            }
            $body = (string) preg_replace('#</head>#i', '<style id="pg-user-contrast-runtime">:root{--pg-user-name-color:' . htmlspecialchars($uNameResolved, ENT_QUOTES, 'UTF-8') . ';}</style>' . "\n</head>", $body, 1);
            if ($rawCustomCss !== '') {
                $body = (string) preg_replace('#</head>#i', '<style id="pg-custom-css-final">' . "\n" . $rawCustomCss . "\n</style>\n</head>", $body, 1);
            }
            $beforeHeadCode = trim((string) $this->params->get('code_before_head', ''));
            if ($beforeHeadCode !== '') {
                if (!str_contains($beforeHeadCode, '<')) {
                    $beforeHeadCode = "<script>\n" . $beforeHeadCode . "\n</script>";
                }
                $body = (string) preg_replace('#</head>#i', $beforeHeadCode . "\n</head>", $body, 1);
            }
        }

        if ($uNameAutoAttr === '1') {
            $footerInjections .= "\n<script>(function(){var b=document.body,btn=document.getElementById('pg-user-avatar-btn');if(!b||!btn||b.dataset.pgUnameAuto!=='1')return;var el=btn.parentElement,col='';while(el&&el!==document.documentElement){var st=getComputedStyle(el),bg=st.backgroundColor,m=bg&&bg.match(/rgba?\((\d+),\s*(\d+),\s*(\d+)(?:,\s*([\d.]+))?\)/);if(m&&(m[4]===undefined||parseFloat(m[4])>0.25)){var lum=(0.299*+m[1]+0.587*+m[2]+0.114*+m[3])/255;col=lum>0.62?'#1e293b':'#ffffff';break;}var bi=st.backgroundImage;if(bi&&bi!=='none'){var gm=bi.match(/rgba?\((\d+),\s*(\d+),\s*(\d+)/);if(gm){var lumG=(0.299*+gm[1]+0.587*+gm[2]+0.114*+gm[3])/255;col=lumG>0.62?'#1e293b':'#ffffff';break;}}el=el.parentElement;}if(!col)col='#1e293b';document.documentElement.style.setProperty('--pg-user-name-color',col);var nm=btn.querySelector('.pg-user-avatar-name');if(nm)nm.style.setProperty('color',col,'important');var t=document.getElementById('pg-user-contrast-runtime');if(t)t.textContent=':root{--pg-user-name-color:'+col+' !important;}';})();</script>";
        }
        $coreJsPath = JPATH_ROOT . '/media/plg_system_pg_framework/js/pg-framework.js';
        if (is_file($coreJsPath)) {
            $jsVer = '3.9.59.' . (string) (@filemtime($coreJsPath) ?: time());
            $jsUrl = htmlspecialchars(rtrim(Uri::root(true), '/') . '/media/plg_system_pg_framework/js/pg-framework.js?v=' . $jsVer, ENT_QUOTES, 'UTF-8');
            $body  = (string) preg_replace('#<script\b[^>]*src=(["\'])[^"\']*pg-framework\.js[^"\']*\1[^>]*>\s*</script>\s*#i', '', $body);
            $footerInjections .= "\n" . '<script src="' . $jsUrl . '" defer></script>';
        }
        if ($footerInjections !== '') {
            if (stripos($body, '</body>') !== false) {
                $body = (string) preg_replace('#</body>#i', $footerInjections . "\n</body>", $body, 1);
            } else {
                $body .= "\n" . $footerInjections;
            }
        }

        
        $body = preg_replace(
            '#(<header\b[^>]*class="[^"]*\bpg-header-bar\b[^"]*"[^>]*>.*?</header>)\s*\1#is',
            '$1',
            $body
        ) ?? $body;
$app->setBody($body);
        } catch (\Throwable $e) {
            // Evitar error 500 en renderizado
        }
    }


    private function buildGuestAccessWidgetHtml(): string
    {
        $loginMode    = (string) $this->params->get('header_login_display', 'icon');
        $loginIconKey = (string) $this->params->get('header_login_icon', 'user');
        $loginBtnSty  = (string) $this->params->get('header_login_btn_style', 'solid');
        $lTxtRaw      = trim((string) $this->params->get('header_btn_login_text', 'Acceso')) ?: 'Acceso';
        $lTxt         = htmlspecialchars($lTxtRaw, ENT_QUOTES, 'UTF-8');
        $lUrlCustom   = trim((string) $this->params->get('header_btn_login_url', ''));
        $loginHref    = htmlspecialchars($lUrlCustom !== '' ? $lUrlCustom : Route::_('index.php?option=com_users&view=login'), ENT_QUOTES, 'UTF-8');
        $registerHref = htmlspecialchars($this->resolveRegistrationUrl(), ENT_QUOTES, 'UTF-8');
        $showRegDrop  = (int) $this->params->get('header_login_show_dropdown', 1) === 1;

        $loginIcons = [
            'user'  => '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>',
            'lock'  => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>',
            'key'   => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#ffffff" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3m-3.5 3.5L19 4"/></svg>',
            'login' => '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><polyline points="10 17 15 12 10 7"/><line x1="15" y1="12" x2="3" y2="12"/></svg>',
            'none'  => '',
        ];
        $pickedSvg = $loginIcons[$loginIconKey] ?? $loginIcons['user'];
        if ($loginMode === 'icon' && $pickedSvg === '') {
            $pickedSvg = $loginIcons['user'];
        }

        if ($loginMode === 'link' || $loginMode === 'button') {
            $modeCls = $loginMode === 'button'
                ? ('pg-guest-access-btn pg-guest-btn--' . preg_replace('/[^a-z0-9_-]/i', '', $loginBtnSty))
                : 'pg-guest-access-link';
            $innerTrigger = ($pickedSvg !== '' ? '<span class="pg-guest-access__icon">' . $pickedSvg . '</span>' : '')
                . '<span class="pg-guest-access__label">' . $lTxt . '</span>';
            if ($showRegDrop) {
                return '<div class="pg-header-user pg-header-user--guest pg-guest-mode--' . htmlspecialchars($loginMode, ENT_QUOTES, 'UTF-8') . '">'
                    . '<button type="button" class="' . $modeCls . '" id="pg-user-avatar-btn" aria-label="' . $lTxt . '" aria-expanded="false">' . $innerTrigger . '</button>'
                    . '<div class="pg-user-dropdown" id="pg-user-dropdown" hidden>'
                    . '<div class="pg-user-dropdown__head">Cuenta de usuario</div>'
                    . '<ul>'
                    . '<li><a href="' . $loginHref . '">Iniciar sesión</a></li>'
                    . '<li><a href="' . $registerHref . '">Registrarse</a></li>'
                    . '</ul>'
                    . '</div>'
                    . '</div>';
            }
            return '<div class="pg-header-user pg-header-user--guest pg-guest-mode--' . htmlspecialchars($loginMode, ENT_QUOTES, 'UTF-8') . '">'
                . '<a href="' . $loginHref . '" class="' . $modeCls . '">' . $innerTrigger . '</a>'
                . '</div>';
        }

        if ($showRegDrop) {
            return '<div class="pg-header-user pg-header-user--guest pg-guest-mode--icon">'
                . '<button type="button" class="pg-user-avatar-btn pg-user-guest-btn" id="pg-user-avatar-btn" aria-label="' . $lTxt . '" title="' . $lTxt . '" aria-expanded="false">' . $pickedSvg . '</button>'
                . '<div class="pg-user-dropdown" id="pg-user-dropdown" hidden>'
                . '<div class="pg-user-dropdown__head">Cuenta de usuario</div>'
                . '<ul>'
                . '<li><a href="' . $loginHref . '">Iniciar sesión</a></li>'
                . '<li><a href="' . $registerHref . '">Registrarse</a></li>'
                . '</ul>'
                . '</div>'
                . '</div>';
        }
        return '<div class="pg-header-user pg-header-user--guest pg-guest-mode--icon">'
            . '<a href="' . $loginHref . '" class="pg-user-avatar-btn pg-user-guest-btn" aria-label="' . $lTxt . '" title="' . $lTxt . '">' . $pickedSvg . '</a>'
            . '</div>';
    }

    private function ensureGuestLoginPresent(string $body): string
    {
        $app      = $this->getApplication();
        $identity = $app ? $app->getIdentity() : null;
        if ($identity && !$identity->guest) {
            return $body;
        }
        if ((int) $this->params->get('header_guest_login_enable', 1) !== 1) {
            return $body;
        }
        if (str_contains($body, 'pg-header-user--guest')) {
            return $body;
        }
        $guestHtml = $this->buildGuestAccessWidgetHtml();
        if (str_contains($body, 'pg-header-tools')) {
            return (string) preg_replace('#(<div\b[^>]*\bclass=(["\'])[^"\']*\bpg-header-tools\b[^"\']*\2[^>]*>)#i', '$1' . $guestHtml, $body, 1);
        }
        if (str_contains($body, 'pg-sidebar-topbar__right')) {
            return (string) preg_replace('#(<div\b[^>]*\bclass=(["\'])[^"\']*\bpg-sidebar-topbar__right\b[^"\']*\2[^>]*>)#i', '$1' . $guestHtml, $body, 1);
        }
        if (str_contains($body, 'pg-site-topbar__right')) {
            return (string) preg_replace('#(<div\b[^>]*\bclass=(["\'])[^"\']*\bpg-site-topbar__right\b[^"\']*\2[^>]*>)#i', '$1' . $guestHtml, $body, 1);
        }
        $toolsWrap = '<div class="pg-header-tools">' . $guestHtml . '</div>';
        if (preg_match('#</header>#i', $body) === 1) {
            return (string) preg_replace('#(</header>)#i', $toolsWrap . '$1', $body, 1);
        }
        return (string) preg_replace('#(<body\b[^>]*>)#i', '$1<div class="pg-guest-fallback-bar">' . $guestHtml . '</div>', $body, 1);
    }

    private function getJoomlaExtraLoginButtonsHtml(): string
    {
        try {
            $app = $this->getApplication();
            if (!$app) {
                return '';
            }
            $results = $app->triggerEvent('onUserLoginButtons', ['com_users.login']);
            if (!is_array($results) || empty($results)) {
                return '';
            }
            $html = '';
            foreach ($results as $buttons) {
                if (!is_array($buttons)) {
                    continue;
                }
                foreach ($buttons as $btn) {
                    if (!is_array($btn)) {
                        continue;
                    }
                    $label = htmlspecialchars(Text::_((string) ($btn['label'] ?? 'Iniciar sesión con Passkey')), ENT_QUOTES, 'UTF-8');
                    $id    = !empty($btn['id']) ? ' id="' . htmlspecialchars((string) $btn['id'], ENT_QUOTES, 'UTF-8') . '"' : '';
                    $dataAttrs = '';
                    foreach ($btn as $k => $v) {
                        if (str_starts_with((string) $k, 'data-') && is_scalar($v)) {
                            $dataAttrs .= ' ' . htmlspecialchars((string) $k, ENT_QUOTES, 'UTF-8') . '="' . htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8') . '"';
                        }
                    }
                    $svgKey = '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="#ffffff" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3m-3.5 3.5L19 4"/></svg>';
                    $html .= '<button type="button"' . $id . $dataAttrs . ' class="pg-auth-passkey-btn">' . $svgKey . '<span>' . $label . '</span></button>';
                }
            }
            return $html !== '' ? '<div class="pg-auth-extra-buttons">' . $html . '</div>' : '';
        } catch (\Throwable $e) {
            return '';
        }
    }

    private function buildCustomLoginFormInnerHtml(string $idPrefix = 'pg-login', string $variantClass = ''): string
    {
        $app         = $this->getApplication();
        $actionUrl   = htmlspecialchars(Route::_('index.php?option=com_users&task=user.login'), ENT_QUOTES, 'UTF-8');
        $token       = htmlspecialchars(Session::getFormToken(), ENT_QUOTES, 'UTF-8');
        $regUrl      = htmlspecialchars($this->resolveRegistrationUrl(), ENT_QUOTES, 'UTF-8');
        $resetUrl    = htmlspecialchars(Route::_('index.php?option=com_users&view=reset'), ENT_QUOTES, 'UTF-8');
        $remindUrl   = htmlspecialchars(Route::_('index.php?option=com_users&view=remind'), ENT_QUOTES, 'UTF-8');

        $title       = htmlspecialchars(trim((string) $this->params->get('login_title', 'Iniciar sesión')) ?: 'Iniciar sesión', ENT_QUOTES, 'UTF-8');
        $subtitle    = trim((string) $this->params->get('login_subtitle', 'Accede con tu cuenta para continuar'));
        $showLogo    = (int) $this->params->get('login_show_logo', 1) === 1;
        $logoRaw     = trim((string) $this->params->get('login_logo_image', '')) ?: trim((string) $this->params->get('logo_image', ''));
        $logoUrl     = $logoRaw !== '' ? $this->normalizeSiteAssetUrl($logoRaw) : '';
        $userLbl     = htmlspecialchars(trim((string) $this->params->get('login_user_label', 'Usuario o correo electrónico')) ?: 'Usuario o correo electrónico', ENT_QUOTES, 'UTF-8');
        $userPh      = htmlspecialchars(trim((string) $this->params->get('login_user_ph', 'Introduce tu usuario o email')) ?: 'Introduce tu usuario o email', ENT_QUOTES, 'UTF-8');
        $passLbl     = htmlspecialchars(trim((string) $this->params->get('login_pass_label', 'Contraseña')) ?: 'Contraseña', ENT_QUOTES, 'UTF-8');
        $passPh      = htmlspecialchars(trim((string) $this->params->get('login_pass_ph', '••••••••')) ?: '••••••••', ENT_QUOTES, 'UTF-8');
        $btnTxt      = htmlspecialchars(trim((string) $this->params->get('login_btn_text', 'Entrar')) ?: 'Entrar', ENT_QUOTES, 'UTF-8');
        $showRem     = (int) $this->params->get('login_show_remember', 1) === 1;
        $showLinks   = (int) $this->params->get('login_show_links', 1) === 1;
        $allowReg    = \Joomla\CMS\Component\ComponentHelper::getParams('com_users')->get('allowUserRegistration', 0);

        $logoHtml = ($showLogo && $logoUrl !== '')
            ? '<div class="pg-auth-box__logo"><img src="' . htmlspecialchars($logoUrl, ENT_QUOTES, 'UTF-8') . '" alt="' . htmlspecialchars((string) $app->get('sitename', ''), ENT_QUOTES, 'UTF-8') . '" /></div>'
            : '';
        $subHtml  = $subtitle !== ''
            ? '<p class="pg-auth-box__subtitle">' . htmlspecialchars($subtitle, ENT_QUOTES, 'UTF-8') . '</p>'
            : '';

        $remHtml = $showRem
            ? '<label class="pg-auth-remember"><input type="checkbox" name="remember" value="yes" /><span>Recordarme en este equipo</span></label>'
            : '';

        $passkeyHtml = $this->getJoomlaExtraLoginButtonsHtml();

        $linksHtml = '';
        if ($showLinks) {
            $linksHtml = '<div class="pg-auth-links">'
                . '<a href="' . $resetUrl . '">¿Olvidaste tu contraseña?</a>'
                . '<a href="' . $remindUrl . '">¿Olvidaste tu usuario?</a>'
                . ($allowReg ? '<a href="' . $regUrl . '" class="pg-auth-links__reg">Crear una cuenta nueva</a>' : '')
                . '</div>';
        }

        $eyeSvg = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>';
        $boxCls = 'pg-auth-box' . ($variantClass !== '' ? ' ' . $variantClass : '');

        return '<div class="' . $boxCls . '">'
            . $logoHtml
            . '<h2 class="pg-auth-box__title">' . $title . '</h2>'
            . $subHtml
            . '<form action="' . $actionUrl . '" method="post" class="pg-auth-form">'
            . '<div class="pg-auth-field">'
            . '<label for="' . $idPrefix . '-username">' . $userLbl . '</label>'
            . '<input type="text" name="username" id="' . $idPrefix . '-username" autocomplete="username" required placeholder="' . $userPh . '" />'
            . '</div>'
            . '<div class="pg-auth-field">'
            . '<label for="' . $idPrefix . '-password">' . $passLbl . '</label>'
            . '<div class="pg-auth-pass-wrap">'
            . '<input type="password" name="password" id="' . $idPrefix . '-password" autocomplete="current-password" required placeholder="' . $passPh . '" />'
            . '<button type="button" class="pg-auth-pass-toggle" aria-label="Mostrar u ocultar contraseña" title="Mostrar/ocultar contraseña">' . $eyeSvg . '</button>'
            . '</div>'
            . '</div>'
            . $remHtml
            . '<button type="submit" class="pg-auth-submit btn btn-primary">' . $btnTxt . '</button>'
            . $passkeyHtml
            . '<input type="hidden" name="' . $token . '" value="1" />'
            . '</form>'
            . $linksHtml
            . '</div>';
    }


    private function resolveRegistrationUrl(): string
    {
        $custom = trim((string) $this->params->get('register_custom_url', ''));
        if ($custom !== '') {
            return $custom;
        }
        try {
            $db = $this->getDatabase();
            if ($db) {
                $q = $db->getQuery(true)
                    ->select('id')
                    ->from('#__menu')
                    ->where('client_id = 0')
                    ->where('published = 1')
                    ->where('link LIKE ' . $db->quote('%option=com_users&view=registration%'))
                    ->order('id ASC');
                $db->setQuery($q, 0, 1);
                $itemId = (int) ($db->loadResult() ?: 0);
                if ($itemId > 0) {
                    return Route::_('index.php?Itemid=' . $itemId);
                }
            }
        } catch (\Throwable $e) {
        }
        $rawReg = 'index.php?option=com_users&view=registration';
        return Route::_($rawReg);
    }

    private function applyAccountViewsEnhancement(string $body): string
    {
        try {
            if ((int) $this->params->get('account_views_enhance', 1) !== 1) {
                return $body;
            }
            $app    = $this->getApplication();
            $input  = $app->getInput();
            $option = $input->getCmd('option', '');
            $view   = $input->getCmd('view', '');
            $layout = $input->getCmd('layout', '');

            if ($option !== 'com_users' || !in_array($view, ['registration', 'profile', 'reset', 'remind'], true)) {
                return $body;
            }
            if (str_contains($body, 'pg-account-page-wrap')) {
                return $body;
            }

            $showLogo = (int) $this->params->get('login_show_logo', 1) === 1;
            $logoRaw  = trim((string) $this->params->get('login_logo_image', '')) ?: trim((string) $this->params->get('logo_image', ''));
            $logoUrl  = $logoRaw !== '' ? $this->normalizeSiteAssetUrl($logoRaw) : '';
            $logoHtml = ($showLogo && $logoUrl !== '')
                ? '<div class="pg-auth-box__logo"><img src="' . htmlspecialchars($logoUrl, ENT_QUOTES, 'UTF-8') . '" alt="" /></div>'
                : '';

            // A) PÁGINA DE REGISTRO (com_users&view=registration)
            if ($view === 'registration') {
                $regBlock = $this->extractBalancedTag($body, '#<(div)\b[^>]*\bclass=(["\'])[^"\']*\bcom-users-registration\b[^"\']*\2[^>]*>#i');
                if ($regBlock === '' || ($pos = strpos($body, $regBlock)) === false) {
                    return $body;
                }
                $regTitle = htmlspecialchars(trim((string) $this->params->get('register_title', 'Crear una cuenta')) ?: 'Crear una cuenta', ENT_QUOTES, 'UTF-8');
                $regSub   = htmlspecialchars(trim((string) $this->params->get('register_subtitle', 'Únete en menos de un minuto para acceder a todos los recursos y descargas')), ENT_QUOTES, 'UTF-8');
                $loginUrl = htmlspecialchars(Route::_('index.php?option=com_users&view=login'), ENT_QUOTES, 'UTF-8');

                $cleanReg = (string) preg_replace('#<div\b[^>]*\bclass=(["\'])[^"\']*\bpage-header\b[^"\']*\1[^>]*>.*?</div>#is', '', $regBlock, 1);

                $replacement = '<div class="pg-auth-page-wrap pg-account-page-wrap pg-account-view--register">'
                    . '<div class="pg-auth-box pg-auth-box--joomla pg-account-card pg-account-card--register">'
                    . $logoHtml
                    . '<div class="pg-account-badge">Registro gratuito</div>'
                    . '<h1 class="pg-auth-box__title">' . $regTitle . '</h1>'
                    . ($regSub !== '' ? '<p class="pg-auth-box__subtitle">' . $regSub . '</p>' : '')
                    . $cleanReg
                    . '<div class="pg-auth-links">'
                    . '<span>¿Ya tienes una cuenta? <a href="' . $loginUrl . '">Inicia sesión aquí</a></span>'
                    . '</div>'
                    . '</div>'
                    . '</div>';

                return substr_replace($body, $replacement, $pos, strlen($regBlock));
            }

            // B) RECUPERACIÓN DE CONTRASEÑA O USUARIO (reset / remind)
            if ($view === 'reset' || $view === 'remind') {
                $clsTarget = $view === 'reset' ? 'com-users-reset' : 'com-users-remind';
                $recBlock  = $this->extractBalancedTag($body, '#<(div)\b[^>]*\bclass=(["\'])[^"\']*\b' . $clsTarget . '\b[^"\']*\2[^>]*>#i');
                if ($recBlock === '' || ($pos = strpos($body, $recBlock)) === false) {
                    return $body;
                }
                $recTitle = $view === 'reset' ? 'Restablecer contraseña' : 'Recordar nombre de usuario';
                $recSub   = $view === 'reset'
                    ? 'Introduce el correo asociado a tu cuenta y te enviaremos un código de verificación.'
                    : 'Introduce tu correo electrónico y te enviaremos tu nombre de usuario.';
                $loginUrl = htmlspecialchars(Route::_('index.php?option=com_users&view=login'), ENT_QUOTES, 'UTF-8');

                $cleanRec = (string) preg_replace('#<div\b[^>]*\bclass=(["\'])[^"\']*\bpage-header\b[^"\']*\1[^>]*>.*?</div>#is', '', $recBlock, 1);

                $replacement = '<div class="pg-auth-page-wrap pg-account-page-wrap pg-account-view--recovery">'
                    . '<div class="pg-auth-box pg-auth-box--joomla pg-account-card pg-account-card--recovery">'
                    . $logoHtml
                    . '<h1 class="pg-auth-box__title">' . $recTitle . '</h1>'
                    . '<p class="pg-auth-box__subtitle">' . $recSub . '</p>'
                    . $cleanRec
                    . '<div class="pg-auth-links">'
                    . '<a href="' . $loginUrl . '">← Volver al inicio de sesión</a>'
                    . '</div>'
                    . '</div>'
                    . '</div>';

                return substr_replace($body, $replacement, $pos, strlen($recBlock));
            }

            // C) PÁGINA DE PERFIL DE USUARIO Y EDICIÓN (com_users&view=profile y layout=edit)
            if ($view === 'profile') {
                $profBlock = $this->extractBalancedTag($body, '#<(div)\b[^>]*\bclass=(["\'])[^"\']*\b(?:com-users-profile|com-users-profile__edit|profile-edit)\b[^"\']*\2[^>]*>#i');
                if ($profBlock === '' || ($pos = strpos($body, $profBlock)) === false) {
                    return $body;
                }

                $identity  = $app->getIdentity();
                $uid       = ($identity && !$identity->guest) ? (int) $identity->id : 0;
                $fullName  = ($identity && !$identity->guest) ? trim((string) ($identity->name ?? 'Usuario')) : 'Usuario';
                $username  = ($identity && !$identity->guest) ? trim((string) ($identity->username ?? '')) : '';
                $email     = ($identity && !$identity->guest) ? trim((string) ($identity->email ?? '')) : '';
                $nameParts = preg_split('/\s+/', $fullName);
                $initials  = strtoupper(mb_substr((string) ($nameParts[0] ?? 'U'), 0, 1) . (isset($nameParts[1]) ? mb_substr((string) $nameParts[1], 0, 1) : ''));

                $avatarUrl = $uid > 0 ? SiteInspectorHelper::getUserAvatarUrl($uid) : '';
                $pastelHue = ($uid * 53) % 360;
                $avStyle   = $avatarUrl === '' ? ' style="background-color:hsl(' . $pastelHue . ',72%,84%);color:#1e293b"' : '';
                $avInner   = $avatarUrl !== ''
                    ? '<img src="' . htmlspecialchars($avatarUrl, ENT_QUOTES, 'UTF-8') . '" alt="' . htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8') . '" class="pg-profile-hero__avatar-img" id="pg-profile-hero-avatar-img" />'
                    : '<span id="pg-profile-hero-avatar-init">' . htmlspecialchars($initials, ENT_QUOTES, 'UTF-8') . '</span>';

                // Imagen de cabecera / portada: primero la personalizada del usuario, si no la global configurada en Studio
                $userCover   = $uid > 0 ? SiteInspectorHelper::getUserCoverUrl($uid) : '';
                $globalCover = trim((string) $this->params->get('profile_default_cover', ''));
                $coverUrl    = $userCover !== '' ? $userCover : ($globalCover !== '' ? $this->normalizeSiteAssetUrl($globalCover) : '');
                $coverStyle  = $coverUrl !== ''
                    ? ' style="background-image:url(\'' . htmlspecialchars($coverUrl, ENT_QUOTES, 'UTF-8') . '\');background-size:cover;background-position:center;"'
                    : '';

                $ajaxUrl     = htmlspecialchars(rtrim(Uri::root(true), '/') . '/index.php?option=com_ajax&plugin=pg_framework&group=system&format=json', ENT_QUOTES, 'UTF-8');
                $tokenRaw    = Session::getFormToken();
                $tokenEsc    = htmlspecialchars($tokenRaw, ENT_QUOTES, 'UTF-8');
                $viewProfUrl = htmlspecialchars(Route::_('index.php?option=com_users&view=profile'), ENT_QUOTES, 'UTF-8');
                $rawEditUrl  = Route::_('index.php?option=com_users&view=profile&layout=edit');
                $editProfUrl = htmlspecialchars($rawEditUrl, ENT_QUOTES, 'UTF-8');
                $logoutAct   = htmlspecialchars(rtrim(Uri::root(true), '/') . '/index.php?option=com_users&task=user.logout', ENT_QUOTES, 'UTF-8');

                $isEditLayout = ($layout === 'edit') || preg_match('#<(?:div|form)\b[^>]*\b(?:class=(["\'])[^"\']*\bprofile-edit\b[^"\']*\1|id=(["\'])member-profile\2)#i', $profBlock) === 1;

                // Eliminar el botón nativo duplicado "Editar perfil" de Joomla si vamos a poner nuestra cabecera moderna
                $cleanProf = (string) preg_replace('#<ul\b[^>]*\bclass=(["\'])[^"\']*\bcom-users-profile__edit\b[^"\']*\1[^>]*>.*?</ul>#is', '', $profBlock, 1);
                $cleanProf = (string) preg_replace('#<div\b[^>]*\bclass=(["\'])[^"\']*\bpage-header\b[^"\']*\1[^>]*>.*?</div>#is', '', $cleanProf, 1);

                $camSvg  = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg>';
                $editSvg = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>';
                $userSvg = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>';
                $outSvg  = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>';

                $heroHtml = '<div class="pg-profile-hero">'
                    . '<div class="pg-profile-hero__cover" id="pg-profile-hero-cover"' . $coverStyle . '>'
                    . '<label class="pg-profile-hero__cover-edit" title="Cambiar imagen de cabecera" aria-label="Cambiar imagen de cabecera">' . $camSvg . '<span>Cambiar portada</span>'
                    . '<input type="file" accept="image/jpeg,image/png,image/webp" class="js-pg-cover-upload-input" data-ajax="' . $ajaxUrl . '" data-token="' . $tokenEsc . '" hidden />'
                    . '</label>'
                    . '</div>'
                    . '<div class="pg-profile-hero__bar">'
                    . '<div class="pg-profile-hero__id">'
                    . '<div class="pg-profile-hero__avatar-wrap">'
                    . '<div class="pg-profile-hero__avatar" id="pg-profile-hero-avatar"' . $avStyle . '>' . $avInner . '</div>'
                    . '<label class="pg-profile-hero__avatar-edit" title="Cambiar foto de perfil" aria-label="Cambiar foto de perfil">' . $camSvg
                    . '<input type="file" accept="image/jpeg,image/png,image/webp" class="js-pg-avatar-upload-input" data-ajax="' . $ajaxUrl . '" data-token="' . $tokenEsc . '" hidden />'
                    . '</label>'
                    . '</div>'
                    . '<div class="pg-profile-hero__meta">'
                    . '<h1 class="pg-profile-hero__name">' . htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8') . '</h1>'
                    . '<div class="pg-profile-hero__sub">'
                    . ($username !== '' ? '<span class="pg-profile-pill">@' . htmlspecialchars($username, ENT_QUOTES, 'UTF-8') . '</span>' : '')
                    . ($email !== '' ? '<span class="pg-profile-email">' . htmlspecialchars($email, ENT_QUOTES, 'UTF-8') . '</span>' : '')
                    . '</div>'
                    . '</div>'
                    . '</div>'
                    . '<div class="pg-profile-hero__actions">'
                    . ($isEditLayout
                        ? '<a href="' . $viewProfUrl . '" class="pg-profile-btn pg-profile-btn--ghost">' . $userSvg . '<span>Ver ficha de perfil</span></a>'
                        : '<a href="' . $editProfUrl . '" class="pg-profile-btn pg-profile-btn--primary">' . $editSvg . '<span>Editar perfil</span></a>')
                    . '<form action="' . $logoutAct . '" method="post" class="pg-profile-logout-form">'
                    . '<input type="hidden" name="' . $tokenEsc . '" value="1" />'
                    . '<button type="submit" class="pg-profile-btn pg-profile-btn--danger">' . $outSvg . '<span>Cerrar sesión</span></button>'
                    . '</form>'
                    . '</div>'
                    . '</div>'
                    . '</div>';

                $replacement = '<div class="pg-account-page-wrap pg-account-view--profile ' . ($isEditLayout ? 'is-edit-mode' : 'is-view-mode') . '">'
                    . '<div class="pg-profile-shell">'
                    . $heroHtml
                    . '<div class="pg-profile-content">'
                    . $cleanProf
                    . '</div>'
                    . '</div>'
                    . '</div>';

                return substr_replace($body, $replacement, $pos, strlen($profBlock));
            }
        } catch (\Throwable $e) {
        }
        return $body;
    }

    private function applyLoginPagePreset(string $body): string
    {
        try {
            $app    = $this->getApplication();
            $input  = $app->getInput();
            $option = $input->getCmd('option', '');
            $view   = $input->getCmd('view', '');

            if ($option !== 'com_users' || $view !== 'login') {
                return $body;
            }
            $preset = (string) $this->params->get('login_preset', 'card');
            if ($preset === 'native') {
                return $body;
            }
            if (str_contains($body, 'pg-auth-page-wrap')) {
                return $body;
            }

            $loginBlock = $this->extractBalancedTag($body, '#<(div)\b[^>]*\bclass=(["\'])[^"\']*\bcom-users-login\b[^"\']*\2[^>]*>#i');
            if ($loginBlock === '' || ($pos = strpos($body, $loginBlock)) === false) {
                return $body;
            }

            if ($preset === 'split') {
                $splitImgRaw = trim((string) $this->params->get('login_split_image', ''));
                $splitImgUrl = $splitImgRaw !== '' ? $this->normalizeSiteAssetUrl($splitImgRaw) : '';
                $splitTitle  = htmlspecialchars(trim((string) $this->params->get('login_split_title', '')), ENT_QUOTES, 'UTF-8');
                $splitText   = trim((string) $this->params->get('login_split_text', ''));
                $mediaStyle  = $splitImgUrl !== ''
                    ? ' style="background-image:url(\'' . htmlspecialchars($splitImgUrl, ENT_QUOTES, 'UTF-8') . '\')"'
                    : '';
                $overlayHtml = ($splitTitle !== '' || $splitText !== '')
                    ? '<div class="pg-auth-split__caption">'
                      . ($splitTitle !== '' ? '<h3>' . $splitTitle . '</h3>' : '')
                      . ($splitText !== '' ? '<p>' . htmlspecialchars($splitText, ENT_QUOTES, 'UTF-8') . '</p>' : '')
                      . '</div>'
                    : '';

                $replacement = '<div class="pg-auth-page-wrap pg-auth-preset--split">'
                    . '<div class="pg-auth-split">'
                    . '<div class="pg-auth-split__media"' . $mediaStyle . '>' . $overlayHtml . '</div>'
                    . '<div class="pg-auth-split__form">' . $this->buildCustomLoginFormInnerHtml('pg-page-login', 'pg-auth-box--split') . '</div>'
                    . '</div>'
                    . '</div>';
            } else {
                $showLogo = (int) $this->params->get('login_show_logo', 1) === 1;
                $logoRaw  = trim((string) $this->params->get('login_logo_image', '')) ?: trim((string) $this->params->get('logo_image', ''));
                $logoUrl  = $logoRaw !== '' ? $this->normalizeSiteAssetUrl($logoRaw) : '';
                $title    = htmlspecialchars(trim((string) $this->params->get('login_title', 'Iniciar sesión')) ?: 'Iniciar sesión', ENT_QUOTES, 'UTF-8');
                $subtitle = trim((string) $this->params->get('login_subtitle', 'Accede con tu cuenta para continuar'));

                $logoHtml = ($showLogo && $logoUrl !== '')
                    ? '<div class="pg-auth-box__logo"><img src="' . htmlspecialchars($logoUrl, ENT_QUOTES, 'UTF-8') . '" alt="" /></div>'
                    : '';
                $subHtml  = $subtitle !== ''
                    ? '<p class="pg-auth-box__subtitle">' . htmlspecialchars($subtitle, ENT_QUOTES, 'UTF-8') . '</p>'
                    : '';

                $cleanNative = (string) preg_replace('#<div\b[^>]*\bclass=(["\'])[^"\']*\bpage-header\b[^"\']*\1[^>]*>.*?</div>#is', '', $loginBlock, 1);

                $replacement = '<div class="pg-auth-page-wrap pg-auth-preset--card">'
                    . '<div class="pg-auth-box pg-auth-box--joomla">'
                    . $logoHtml
                    . '<h1 class="pg-auth-box__title">' . $title . '</h1>'
                    . $subHtml
                    . $cleanNative
                    . '</div>'
                    . '</div>';
            }

            return substr_replace($body, $replacement, $pos, strlen($loginBlock));
        } catch (\Throwable $e) {
        }
        return $body;
    }

    private function buildLoginLightboxModalHtml(): string
    {
        $app      = $this->getApplication();
        $identity = $app ? $app->getIdentity() : null;
        $isStudioAuth = ((int) $this->params->get('enable_visual_editor', 1) === 1) && EditorAuthHelper::authorizeFrontendEditor($app);
        if ($identity && !$identity->guest && !$isStudioAuth) {
            return '';
        }
        if ((string) $this->params->get('login_preset', 'card') !== 'lightbox') {
            return '';
        }
        return "
" . '<div class="pg-login-lightbox" id="pg-login-lightbox" role="dialog" aria-modal="true" aria-label="Iniciar sesión" hidden>'
            . '<div class="pg-login-lightbox__backdrop" id="pg-login-lightbox-backdrop"></div>'
            . '<div class="pg-login-lightbox__dialog">'
            . '<button type="button" class="pg-login-lightbox__close" id="pg-login-lightbox-close" aria-label="Cerrar ventana de acceso">✕</button>'
            . $this->buildCustomLoginFormInnerHtml('pg-modal-login', 'pg-auth-box--lightbox')
            . '</div>'
            . '</div>';
    }

    private function injectHtmlIntoPosition(string $body, string $pos, string $snippet): string
    {
        if ($snippet === '' || $pos === '') {
            return $body;
        }
        // 1. Posiciones integradas de PG Framework (topbar-left, topbar-right, footer, footer-1, footer-2, header-tools)
        if ($pos === 'topbar-left' && str_contains($body, 'pg-site-topbar__left')) {
            return (string) preg_replace('#(<div\b[^>]*\bclass=(["\'])[^"\']*\bpg-site-topbar__left\b[^"\']*\2[^>]*>)#i', '$1' . $snippet, $body, 1);
        }
        if ($pos === 'topbar-right' && str_contains($body, 'pg-site-topbar__right')) {
            return (string) preg_replace('#(<div\b[^>]*\bclass=(["\'])[^"\']*\bpg-site-topbar__right\b[^"\']*\2[^>]*>)#i', '$1' . $snippet, $body, 1);
        }
        if ($pos === 'footer-1' && str_contains($body, 'pg-footer-col--1')) {
            return (string) preg_replace('#(<div\b[^>]*\bclass=(["\'])[^"\']*\bpg-footer-col--1\b[^"\']*\2[^>]*>)#i', '$1' . $snippet, $body, 1);
        }
        if ($pos === 'footer-2' && str_contains($body, 'pg-footer-col--2')) {
            return (string) preg_replace('#(<div\b[^>]*\bclass=(["\'])[^"\']*\bpg-footer-col--2\b[^"\']*\2[^>]*>)#i', '$1' . $snippet, $body, 1);
        }
        if (in_array($pos, ['footer', 'footer-1', 'footer-2'], true) && str_contains($body, 'pg-footer-inner')) {
            return (string) preg_replace('#(<div\b[^>]*\bclass=(["\'])[^"\']*\bpg-footer-inner\b[^"\']*\2[^>]*>)#i', '$1' . $snippet, $body, 1);
        }

        // 2. Contenedores de posición estándar en Cassiopeia, Helix, Astroid, Bootstrap 5 (excluyendo tarjetas de terceros como .pgd-wrapper / .pgd-card)
        $qPos = preg_quote($pos, '#');
        $patterns = [
            '#(<(?:div|section|aside|header|footer|nav)\b(?![^>]*\b(?:pgd-wrapper|pgd-card|com-pgdownloads|com-pgbuilder|pgb-section|pgb-block|sppb-addon)\b)[^>]*\bid=(["\'])(?:sp-|pg-|mod-)?' . $qPos . '\2[^>]*>)#i',
            '#(<(?:div|section|aside|header|footer|nav)\b(?![^>]*\b(?:pgd-wrapper|pgd-card|com-pgdownloads|com-pgbuilder|pgb-section|pgb-block|sppb-addon)\b)[^>]*\bclass=(["\'])[^"\']*\b(?:position-' . $qPos . '|container-' . $qPos . '|grid-child\s+' . $qPos . ')\b[^"\']*\2[^>]*>)#i',
        ];
        foreach ($patterns as $pat) {
            $count = 0;
            $body  = (string) preg_replace($pat, '$1' . $snippet, $body, 1, $count);
            if ($count > 0) {
                return $body;
            }
        }

        // 3. Fallback seguro solo si el usuario eligió explícitamente topbar o footer y aún no existía su contenedor
        if (str_starts_with($pos, 'topbar') && str_contains($body, 'pg-site-topbar__right')) {
            return (string) preg_replace('#(<div\b[^>]*\bclass=(["\'])[^"\']*\bpg-site-topbar__right\b[^"\']*\2[^>]*>)#i', '$1' . $snippet, $body, 1);
        }
        if (str_starts_with($pos, 'footer') && str_contains($body, 'pg-footer-inner')) {
            return (string) preg_replace('#(<div\b[^>]*\bclass=(["\'])[^"\']*\bpg-footer-inner\b[^"\']*\2[^>]*>)#i', '$1' . $snippet, $body, 1);
        }
        return $body;
    }

    private function injectSocialAndContactBlocks(string $body): string
    {
        // 1A. Redes Sociales de Perfil / Marca (módulo en Topbar, Footer o posición de plantilla configurada)
        if ((int) $this->params->get('social_enable', 0) === 1 && !str_contains($body, 'id="pg-social-bar"')) {
            $stdSvgs = [
                'facebook'  => '<svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M18 2h-3a5 5 0 0 0-5 5v3H7v4h3v8h4v-8h3l1-4h-4V7a1 1 0 0 1 1-1h3z"/></svg>',
                'x'         => '<svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/></svg>',
                'instagram' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="2" width="20" height="20" rx="5"/><path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z"/><line x1="17.5" y1="6.5" x2="17.51" y2="6.5"/></svg>',
                'youtube'   => '<svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M23.498 6.186a3.016 3.016 0 0 0-2.122-2.136C19.505 3.545 12 3.545 12 3.545s-7.505 0-9.377.505A3.017 3.017 0 0 0 .502 6.186C0 8.07 0 12 0 12s0 3.93.502 5.814a3.016 3.016 0 0 0 2.122 2.136c1.871.505 9.376.505 9.376.505s7.505 0 9.377-.505a3.015 3.015 0 0 0 2.122-2.136C24 15.93 24 12 24 12s0-3.93-.502-5.814zM9.545 15.568V8.432L15.818 12l-6.273 3.568z"/></svg>',
                'linkedin'  => '<svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M16 8a6 6 0 0 1 6 6v7h-4v-7a2 2 0 0 0-2-2 2 2 0 0 0-2 2v7h-4v-7a6 6 0 0 1 6-6zM2 9h4v12H2z"/><circle cx="4" cy="4" r="2"/></svg>',
                'tiktok'    => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 12a4 4 0 1 0 4 4V4a5 5 0 0 0 5 5"/></svg>',
                'whatsapp'  => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>',
                'telegram'  => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>',
                'globe'     => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>',
            ];
            $linksHtml = '';
            $stdMap    = json_decode((string) $this->params->get('social_links_json', '{}'), true);
            if (is_array($stdMap)) {
                foreach ($stdMap as $netKey => $netUrl) {
                    $u = trim((string) $netUrl);
                    if ($u !== '') {
                        $svg = $stdSvgs[$netKey] ?? $stdSvgs['globe'];
                        $lbl = htmlspecialchars(ucfirst((string) $netKey), ENT_QUOTES, 'UTF-8');
                        $linksHtml .= '<a href="' . htmlspecialchars($u, ENT_QUOTES, 'UTF-8') . '" class="pg-social-link" target="_blank" rel="noopener noreferrer" aria-label="' . $lbl . '" title="' . $lbl . '">' . $svg . '</a>';
                    }
                }
            }
            $custArr = json_decode((string) $this->params->get('social_custom_json', '[]'), true);
            if (is_array($custArr)) {
                $prefix = rtrim(Uri::root(true), '/');
                foreach ($custArr as $cItem) {
                    $cu = trim((string) ($cItem['url'] ?? ''));
                    if ($cu === '') {
                        continue;
                    }
                    $cn  = htmlspecialchars(trim((string) ($cItem['name'] ?? 'Social')) ?: 'Social', ENT_QUOTES, 'UTF-8');
                    $ci  = trim((string) ($cItem['customImage'] ?? ''));
                    $ik  = (string) ($cItem['icon'] ?? 'globe');
                    $vis = $ci !== ''
                        ? '<img src="' . htmlspecialchars((str_starts_with($ci, 'http') || str_starts_with($ci, '/')) ? $ci : ($prefix . '/' . ltrim($ci, '/')), ENT_QUOTES, 'UTF-8') . '" alt="' . $cn . '" width="16" height="16" />'
                        : ($stdSvgs[$ik] ?? $stdSvgs['globe']);
                    $linksHtml .= '<a href="' . htmlspecialchars($cu, ENT_QUOTES, 'UTF-8') . '" class="pg-social-link" target="_blank" rel="noopener noreferrer" aria-label="' . $cn . '" title="' . $cn . '">' . $vis . '</a>';
                }
            }
            $socPos = trim((string) $this->params->get('social_position', ''));
            if ($linksHtml !== '' && $socPos !== '') {
                $socBlock = '<div class="pg-social-bar" id="pg-social-bar">' . $linksHtml . '</div>';
                $body     = $this->injectHtmlIntoPosition($body, $socPos, $socBlock);
            }
        }

        // 1B. Redes Sociales para COMPARTIR el artículo (exclusivamente en com_content & view=article cuando el usuario lo active)
        $body = $this->injectArticleShareBar($body);

        // 2. Información de Contacto
        if ((int) $this->params->get('contact_enable', 0) === 1) {
            $cItems = [];
            $ph     = trim((string) $this->params->get('contact_phone', ''));
            $mob    = trim((string) $this->params->get('contact_mobile', ''));
            $em     = trim((string) $this->params->get('contact_email', ''));
            $hr     = trim((string) $this->params->get('contact_hours', ''));
            $svgPhone = '<svg class="pg-contact-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>';
            $svgMobile = '<svg class="pg-contact-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="2" width="14" height="20" rx="2" ry="2"/><line x1="12" y1="18" x2="12.01" y2="18"/></svg>';
            $svgMail = '<svg class="pg-contact-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>';
            $svgClock = '<svg class="pg-contact-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>';
            if ($ph !== '') {
                $cItems[] = '<a href="tel:' . htmlspecialchars(preg_replace('/[^0-9+]/', '', $ph) ?? $ph, ENT_QUOTES, 'UTF-8') . '" class="pg-contact-item">' . $svgPhone . '<span>' . htmlspecialchars($ph, ENT_QUOTES, 'UTF-8') . '</span></a>';
            }
            if ($mob !== '') {
                $cItems[] = '<a href="tel:' . htmlspecialchars(preg_replace('/[^0-9+]/', '', $mob) ?? $mob, ENT_QUOTES, 'UTF-8') . '" class="pg-contact-item">' . $svgMobile . '<span>' . htmlspecialchars($mob, ENT_QUOTES, 'UTF-8') . '</span></a>';
            }
            if ($em !== '') {
                $cItems[] = '<a href="mailto:' . htmlspecialchars($em, ENT_QUOTES, 'UTF-8') . '" class="pg-contact-item">' . $svgMail . '<span>' . htmlspecialchars($em, ENT_QUOTES, 'UTF-8') . '</span></a>';
            }
            if ($hr !== '') {
                $cItems[] = '<span class="pg-contact-item">' . $svgClock . '<span>' . htmlspecialchars($hr, ENT_QUOTES, 'UTF-8') . '</span></span>';
            }
            if (!empty($cItems)) {
                $contactBlock = '<div class="pg-contact-bar" id="pg-contact-bar">' . implode('', $cItems) . '</div>';
                $contactPos   = trim((string) $this->params->get('contact_position', 'topbar-left')) ?: 'topbar-left';
                $body         = $this->injectHtmlIntoPosition($body, $contactPos, $contactBlock);
            }
        }

        return $body;
    }

    private function injectArticleShareBar(string $body): string
    {
        try {
            if ((int) $this->params->get('blog_social_share', 0) !== 1) {
                return $body;
            }
            if (str_contains($body, 'id="pg-article-share-bar"')) {
                return $body;
            }
            $app = $this->getApplication();
            if (!$app || !$app->isClient('site') || $this->isEmbedOrModalRequest()) {
                return $body;
            }
            $input  = $app->getInput();
            $option = $input->getCmd('option', '');
            $view   = $input->getCmd('view', '');

            // Restringir estrictamente a com_content y view=article
            if ($option !== 'com_content' || $view !== 'article') {
                return $body;
            }
            if (preg_match('#<body\b[^>]*\bclass=(["\'])[^"\']*\b(?:com-pgdownloads|com-pgbuilder|com-sppagebuilder|view-category|view-featured)\b[^"\']*\1#i', $body) === 1) {
                return $body;
            }

            $artBlock = $this->extractBalancedTag($body, '#<(div|article)\b(?![^>]*\b(?:pgd-wrapper|pgd-card|com-pgdownloads)\b)[^>]*\bclass=(["\'])[^"\']*\b(?:com-content-article|item-page)\b[^"\']*\2[^>]*>#i');
            if ($artBlock === '' || ($artPos = strpos($body, $artBlock)) === false) {
                return $body;
            }
            if (preg_match('#\b(?:pgd-wrapper|pgd-card|com-pgdownloads)\b#i', $artBlock) === 1) {
                return $body;
            }

            $curUrl   = Uri::getInstance()->toString();
            $encUrl   = rawurlencode($curUrl);
            $pageTit  = '';
            if (preg_match('#<h1\b[^>]*>(.*?)</h1>#is', $artBlock, $hm) === 1) {
                $pageTit = trim(html_entity_decode(strip_tags($hm[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            }
            if ($pageTit === '' && preg_match('#<title\b[^>]*>(.*?)</title>#is', $body, $tm) === 1) {
                $pageTit = trim(html_entity_decode(strip_tags($tm[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            }
            $encTit   = rawurlencode($pageTit);
            $shareLbl = htmlspecialchars(trim((string) $this->params->get('blog_social_share_label', 'Compartir este artículo:')) ?: 'Compartir este artículo:', ENT_QUOTES, 'UTF-8');

            $nets = [
                'x' => [
                    'label' => 'Compartir en X',
                    'href'  => 'https://x.com/intent/tweet?url=' . $encUrl . '&text=' . $encTit,
                    'svg'   => '<svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/></svg>',
                ],
                'facebook' => [
                    'label' => 'Compartir en Facebook',
                    'href'  => 'https://www.facebook.com/sharer/sharer.php?u=' . $encUrl,
                    'svg'   => '<svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M18 2h-3a5 5 0 0 0-5 5v3H7v4h3v8h4v-8h3l1-4h-4V7a1 1 0 0 1 1-1h3z"/></svg>',
                ],
                'linkedin' => [
                    'label' => 'Compartir en LinkedIn',
                    'href'  => 'https://www.linkedin.com/sharing/share-offsite/?url=' . $encUrl,
                    'svg'   => '<svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M16 8a6 6 0 0 1 6 6v7h-4v-7a2 2 0 0 0-2-2 2 2 0 0 0-2 2v7h-4v-7a6 6 0 0 1 6-6zM2 9h4v12H2z"/><circle cx="4" cy="4" r="2"/></svg>',
                ],
                'whatsapp' => [
                    'label' => 'Compartir en WhatsApp',
                    'href'  => 'https://api.whatsapp.com/send?text=' . rawurlencode(($pageTit !== '' ? $pageTit . ' ' : '') . $curUrl),
                    'svg'   => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>',
                ],
                'telegram' => [
                    'label' => 'Compartir en Telegram',
                    'href'  => 'https://t.me/share/url?url=' . $encUrl . '&text=' . $encTit,
                    'svg'   => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>',
                ],
            ];

            $btnsHtml = '';
            foreach ($nets as $nk => $nCfg) {
                $btnsHtml .= '<a href="' . htmlspecialchars($nCfg['href'], ENT_QUOTES, 'UTF-8') . '" class="pg-share-btn pg-share-btn--' . $nk . '" target="_blank" rel="noopener noreferrer" aria-label="' . htmlspecialchars($nCfg['label'], ENT_QUOTES, 'UTF-8') . '" title="' . htmlspecialchars($nCfg['label'], ENT_QUOTES, 'UTF-8') . '">' . $nCfg['svg'] . '</a>';
            }
            $btnsHtml .= '<button type="button" class="pg-share-btn pg-share-btn--copy" data-copy-url="' . htmlspecialchars($curUrl, ENT_QUOTES, 'UTF-8') . '" aria-label="Copiar enlace" title="Copiar enlace"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg></button>';

            $shareBar = '<div class="pg-article-share-bar" id="pg-article-share-bar" role="region" aria-label="' . $shareLbl . '">'
                . '<span class="pg-article-share-bar__label">' . $shareLbl . '</span>'
                . '<div class="pg-article-share-bar__links">' . $btnsHtml . '</div>'
                . '</div>';

            $sharePos = (string) $this->params->get('blog_social_share_pos', 'bottom');
            $updatedArt = $artBlock;
            if ($sharePos === 'top' || $sharePos === 'both') {
                $pageHdr = $this->extractBalancedTag($updatedArt, '#<(div|header)\b[^>]*\bclass=(["\'])[^"\']*\bpage-header\b[^"\']*\2[^>]*>#i');
                if ($pageHdr !== '') {
                    $updatedArt = str_replace($pageHdr, $pageHdr . "
" . $shareBar, $updatedArt);
                } else {
                    $updatedArt = (string) preg_replace('#^(<(?:div|article)\b[^>]*>)#i', '$1' . "
" . $shareBar, $updatedArt, 1);
                }
            }
            if ($sharePos !== 'top') {
                $barBottom = ($sharePos === 'both')
                    ? str_replace('id="pg-article-share-bar"', 'id="pg-article-share-bar-bottom"', $shareBar)
                    : $shareBar;
                if (str_contains($updatedArt, 'id="pg-related-articles"')) {
                    $updatedArt = str_replace('<section class="pg-related-section" id="pg-related-articles"', $barBottom . "
" . '<section class="pg-related-section" id="pg-related-articles"', $updatedArt);
                } else {
                    $updatedArt = (string) preg_replace('#(</(?:div|article)>\s*)$#i', "
" . $barBottom . "
$1", $updatedArt, 1);
                }
            }

            return substr_replace($body, $updatedArt, $artPos, strlen($artBlock));
        } catch (\Throwable $e) {
        }
        return $body;
    }

    private function extractBalancedTag(string $html, string $tagPattern): string
    {
        if (preg_match($tagPattern, $html, $m, PREG_OFFSET_CAPTURE) !== 1) {
            return '';
        }
        $startPos = (int) $m[0][1];
        $tagName  = strtolower((string) $m[1][0]);
        $offset   = $startPos + strlen((string) $m[0][0]);
        $depth    = 1;
        $len      = strlen($html);

        while ($depth > 0 && $offset < $len) {
            if (preg_match('#<(/?)' . preg_quote($tagName, '#') . '\b[^>]*>#i', $html, $tm, PREG_OFFSET_CAPTURE, $offset) !== 1) {
                break;
            }
            $isClose = ($tm[1][0] === '/');
            $offset  = (int) $tm[0][1] + strlen((string) $tm[0][0]);
            if ($isClose) {
                $depth--;
            } else {
                $depth++;
            }
        }
        return $depth === 0 ? substr($html, $startPos, $offset - $startPos) : '';
    }

    private function applyHeaderPresetLayout(string $body, string $preset, string $innerLogo): string
    {
        $app            = $this->getApplication();
        $siteName       = htmlspecialchars((string) $app->get('sitename', 'Site'), ENT_QUOTES, 'UTF-8');
        $homeHref       = htmlspecialchars(rtrim(Uri::root(true), '/') . '/', ENT_QUOTES, 'UTF-8');
        $logoType       = (string) $this->params->get('logo_type', 'image');
        $customText     = trim((string) $this->params->get('logo_text', ''));
        $logoTextFontOn = (int) $this->params->get('logo_text_font_enable', 0) === 1;

        $origHeader = $this->extractBalancedTag($body, '#<(header)\b[^>]*(?:\bclass=(["\'])[^"\']*\b(?:header|container-header|sp-header|navbar)\b[^"\']*\2|\bid=(["\'])(?:header|sp-header)\3)[^>]*>#i');
        if ($origHeader === '') {
            $mainPosCheck = stripos($body, '<main');
            $candHeader   = $this->extractBalancedTag($body, '#<(header)\b[^>]*>#i');
            if ($candHeader !== '' && ($mainPosCheck === false || (int) strpos($body, $candHeader) < $mainPosCheck)) {
                $origHeader = $candHeader;
            }
        }
        if ($origHeader === '') {
            if ((int) $this->params->get('header_guest_login_enable', 1) === 1) {
                $idFb = $app->getIdentity();
                if (!$idFb || $idFb->guest) {
                    $lTxtFb  = htmlspecialchars(trim((string) $this->params->get('header_btn_login_text', 'Acceso')) ?: 'Acceso', ENT_QUOTES, 'UTF-8');
                    $lUrlFb  = trim((string) $this->params->get('header_btn_login_url', ''));
                    $lHrefFb = htmlspecialchars($lUrlFb !== '' ? $lUrlFb : Route::_('index.php?option=com_users&view=login'), ENT_QUOTES, 'UTF-8');
                    $fbBar   = '<div class="pg-guest-fallback-bar"><a href="' . $lHrefFb . '" class="pg-guest-access-link">' . $lTxtFb . '</a></div>';
                    $body    = (string) preg_replace('#(<body\b[^>]*>)#i', '$1' . $fbBar, $body, 1);
                }
            }
            return $body;
        }
        if (preg_match('#^(<header\b[^>]*>)(.*)(</header>)$#is', $origHeader, $hdrParts) !== 1) {
            return $body;
        }
        $origHeaderOpen  = $hdrParts[1];
        $origHeaderInner = $hdrParts[2];
        $origHeaderClose = $hdrParts[3];

        if ($innerLogo === '' && $logoType !== 'text' && $customText === '' && !$logoTextFontOn) {
            if (preg_match('#<a\b[^>]*\bclass=(["\'])[^"\']*\b(?:brand-logo|navbar-brand|logo|pg-brand-logo)\b[^"\']*\1[^>]*>.*?</a>#is', $origHeaderInner, $origLogoMatch) === 1) {
                $logoBlock = '<div class="pg-header-logo-wrap">' . $origLogoMatch[0] . '</div>';
            } elseif (preg_match('#<div\b[^>]*\bclass=(["\'])[^"\']*\bnavbar-brand\b[^"\']*\1[^>]*>(.*?)</div>#is', $origHeaderInner, $divBrandMatch) === 1) {
                $logoBlock = '<div class="pg-header-logo-wrap">' . $divBrandMatch[2] . '</div>';
            } else {
                $logoBlock = '<a class="pg-header-logo" href="' . $homeHref . '"><span class="pg-brand-text">' . $siteName . '</span></a>';
            }
        } else {
            $logoBlock = '<a class="pg-header-logo" href="' . $homeHref . '">' . $innerLogo . '</a>';
        }

        // Extraer el <ul class="...mod-menu|navbar-nav..."> balanceado del menú principal (excluyendo pg-toc-nav y cualquier TOC/sidebar)
        $menuUl = $this->extractBalancedTag($origHeaderInner, '#<(ul)\b(?![^>]*\b(?:pg-toc-nav|pg-doc|pg-docs|nav-pills|nav-tabs|pg-article-toc)\b)[^>]*\bclass=(["\'])[^"\']*\b(?:mod-menu|navbar-nav)\b[^"\']*\2[^>]*>#i');
        if ($menuUl === '') {
            $menuUl = $this->extractBalancedTag($body, '#<(ul)\b(?![^>]*\b(?:pg-toc-nav|pg-doc|pg-docs|nav-pills|nav-tabs|pg-article-toc)\b)[^>]*\bclass=(["\'])[^"\']*\b(?:mod-menu|navbar-nav)\b[^"\']*\2[^>]*>#i');
        }
        if ($menuUl === '') {
            $mainStartPos = stripos($body, '<main');
            $topRegion    = $mainStartPos !== false ? substr($body, 0, $mainStartPos) : $origHeaderInner;
            $menuUl       = $this->extractBalancedTag($topRegion, '#<(ul)\b(?![^>]*\b(?:pg-toc-nav|pg-doc|pg-docs|nav-pills|nav-tabs|pg-article-toc)\b)[^>]*\bclass=(["\'])[^"\']*\bnav\b[^"\']*\2[^>]*>#i');
        }
        $navBlock = '';
        if ($menuUl !== '') {
            $menuUl   = (string) preg_replace('#<a\b[^>]*\bclass=(["\'])[^"\']*\bjmodedit\b[^"\']*\1[^>]*>.*?</a>#is', '', $menuUl);
            $menuUl   = (string) preg_replace('#<button\b[^>]*\bclass=(["\'])[^"\']*\b(?:mm-toggler|mod-menu__toggle|dropdown-toggle-split)\b[^"\']*\1[^>]*>.*?</button>#is', '', $menuUl);
            $menuUl   = (string) preg_replace('#<span\b[^>]*\bclass=(["\'])[^"\']*\bicon-chevron-[a-z]+\b[^"\']*\1[^>]*>.*?</span>#is', '', $menuUl);
            $navBlock = '<nav class="pg-header-nav-wrap" aria-label="Menú principal">' . $menuUl . '</nav>';
        } else {
            $navTag = $this->extractBalancedTag($origHeaderInner, '#<(nav)\b[^>]*>#i');
            if ($navTag !== '') {
                $navBlock = '<div class="pg-header-nav-wrap">' . $navTag . '</div>';
            }
        }

        $searchHtml = '';
        if ((int) $this->params->get('header_search_enable', 0) === 1) {
            $srchTheme    = (string) $this->params->get('header_search_theme', 'light');
            $srchStyle    = (string) $this->params->get('header_search_style', 'popover');
            $srchThemeCls = $srchTheme === 'dark' ? ' pg-search-toggle--dark' : ($srchTheme === 'light' ? ' pg-search-toggle--light' : '');
            $srchStyleCls = ' pg-search-mode--' . preg_replace('/[^a-z0-9_-]/i', '', $srchStyle);
            $srchColor    = $srchTheme === 'dark' ? '#0f172a' : ($srchTheme === 'light' ? '#ffffff' : htmlspecialchars((string) $this->params->get('header_search_color', '#ffffff'), ENT_QUOTES, 'UTF-8'));
            $srchStroke   = htmlspecialchars((string) ($this->params->get('header_search_stroke', '2.4')), ENT_QUOTES, 'UTF-8');
            $searchAction = htmlspecialchars(Route::_('index.php?option=com_finder&view=search'), ENT_QUOTES, 'UTF-8');
            $closeBtnHtml = $srchStyle === 'lightbox'
                ? '<button type="button" class="pg-search-close" id="pg-header-search-close" aria-label="Cerrar búsqueda">✕</button>'
                : '';
            $searchHtml   = '<div class="pg-header-search pg-header-search--right' . $srchStyleCls . '" data-search-style="' . htmlspecialchars($srchStyle, ENT_QUOTES, 'UTF-8') . '">'
                . '<button type="button" class="pg-search-toggle' . $srchThemeCls . '" id="pg-header-search-btn" aria-label="Buscar" aria-expanded="false" style="color:' . $srchColor . ';border-color:' . $srchColor . '">'
                . '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="' . $srchStroke . '" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>'
                . '</button>'
                . '<div class="pg-search-overlay' . $srchStyleCls . '" id="pg-header-search-overlay" hidden>'
                . '<form class="pg-search-popover' . $srchStyleCls . '" id="pg-header-search-form" action="' . $searchAction . '" method="get">'
                . '<svg class="pg-search-form-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>'
                . '<input type="search" name="q" placeholder="Buscar en el sitio..." aria-label="Buscar" />'
                . '<button type="submit" class="pg-search-submit">Buscar</button>'
                . $closeBtnHtml
                . '</form>'
                . '</div>'
                . '</div>';
        }

        $userHtml     = '';
        $identity     = $app->getIdentity();
        $isGuestNow   = (!$identity || $identity->guest);
        $userBlockOn  = (int) $this->params->get('header_user_menu_enable', 1) === 1;
        $guestLoginOn = (int) $this->params->get('header_guest_login_enable', 1) === 1;

        if (($userBlockOn && !$isGuestNow) || ($guestLoginOn && $isGuestNow)) {
            if (!$isGuestNow) {
                $uid        = (int) $identity->id;
                $fullName   = trim((string) ($identity->name ?? 'Usuario'));
                $nameParts  = preg_split('/\s+/', $fullName);
                $initials   = strtoupper(mb_substr((string) ($nameParts[0] ?? 'U'), 0, 1) . (isset($nameParts[1]) ? mb_substr((string) $nameParts[1], 0, 1) : ''));
                $showName   = (int) $this->params->get('header_user_show_name', 1) === 1;
                $showProf   = (int) $this->params->get('header_user_show_profile', 1) === 1;
                $showEdit   = (int) $this->params->get('header_user_show_edit_profile', 1) === 1;
                $showAvUp   = (int) $this->params->get('header_user_show_avatar_upload', 1) === 1;
                $showLogout = (int) $this->params->get('header_user_show_logout', 1) === 1;

                $profLabel   = trim((string) $this->params->get('header_user_profile_text', 'Mi Perfil')) ?: 'Mi Perfil';
                $profCustom  = trim((string) $this->params->get('header_user_profile_url', ''));
                $profHref    = $profCustom !== '' ? $profCustom : Route::_('index.php?option=com_users&view=profile');

                $editLabel   = trim((string) $this->params->get('header_user_edit_profile_text', 'Editar perfil')) ?: 'Editar perfil';
                $editHref    = Route::_('index.php?option=com_users&view=profile&layout=edit');

                $logoutLabel  = trim((string) $this->params->get('header_user_logout_text', 'Cerrar sesión')) ?: 'Cerrar sesión';
                $tokenRaw     = Session::getFormToken();
                $logoutAction = htmlspecialchars(rtrim(Uri::root(true), '/') . '/index.php?option=com_users&task=user.logout', ENT_QUOTES, 'UTF-8');

                $itemsLi = '';
                if ($showProf) {
                    $itemsLi .= '<li><a href="' . htmlspecialchars($profHref, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($profLabel, ENT_QUOTES, 'UTF-8') . '</a></li>';
                }
                if ($showEdit) {
                    $itemsLi .= '<li><a href="' . htmlspecialchars($editHref, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($editLabel, ENT_QUOTES, 'UTF-8') . '</a></li>';
                }

                $customUserLinks = json_decode((string) $this->params->get('header_user_custom_links_json', '[]'), true);
                if (is_array($customUserLinks)) {
                    foreach ($customUserLinks as $cul) {
                        $cTitle = trim((string) ($cul['title'] ?? ''));
                        $cUrl   = trim((string) ($cul['url'] ?? ''));
                        if ($cTitle !== '' && $cUrl !== '') {
                            $itemsLi .= '<li><a href="' . htmlspecialchars($cUrl, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($cTitle, ENT_QUOTES, 'UTF-8') . '</a></li>';
                        }
                    }
                }

                $uMenuType = trim((string) $this->params->get('header_user_menu_type', ''));
                if ($uMenuType !== '') {
                    foreach (SiteInspectorHelper::renderDropdownMenuLinks($uMenuType) as $lk) {
                        $itemsLi .= '<li><a href="' . htmlspecialchars($lk['href'], ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($lk['title'], ENT_QUOTES, 'UTF-8') . '</a></li>';
                    }
                }

                $uModId   = (int) $this->params->get('header_user_module_id', 0);
                $uModHtml = $uModId > 0 ? trim(SiteInspectorHelper::renderModuleById($uModId)) : '';
                if ($uModHtml !== '') {
                    $itemsLi .= '<li class="pg-user-dropdown__module" style="padding:.5rem .85rem;border-top:1px solid #e2e8f0;">' . $uModHtml . '</li>';
                }

                if ($showLogout) {
                    $itemsLi .= '<li class="pg-user-dropdown__logout">'
                        . '<form action="' . $logoutAction . '" method="post" class="pg-user-logout-form" id="pg-user-logout-form">'
                        . '<input type="hidden" name="' . htmlspecialchars($tokenRaw, ENT_QUOTES, 'UTF-8') . '" value="1" class="pg-csrf-token-input" />'
                        . '<button type="submit" class="pg-user-logout-btn" id="pg-user-logout-btn">' . htmlspecialchars($logoutLabel, ENT_QUOTES, 'UTF-8') . '</button>'
                        . '</form>'
                        . '</li>';
                }

                $avatarUrl = SiteInspectorHelper::getUserAvatarUrl($uid);
                $randomBg  = (int) $this->params->get('header_user_avatar_random', 1) === 1;
                $pastelHue = ($uid * 53) % 360;
                $bgStyle   = (!$avatarUrl && $randomBg) ? ' style="background-color:hsl(' . $pastelHue . ',72%,84%);color:#1e293b"' : '';

                $circleContent = $avatarUrl !== ''
                    ? '<img src="' . htmlspecialchars($avatarUrl, ENT_QUOTES, 'UTF-8') . '" alt="' . htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8') . '" class="pg-user-avatar-img" />'
                    : '<span>' . htmlspecialchars($initials, ENT_QUOTES, 'UTF-8') . '</span>';

                $nameTag = $showName
                    ? '<span class="pg-user-avatar-name">' . htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8') . '</span>'
                    : '';

                $ajaxUrl = htmlspecialchars(rtrim(Uri::root(true), '/') . '/index.php?option=com_ajax&plugin=pg_framework&group=system&format=json', ENT_QUOTES, 'UTF-8');
                $token   = htmlspecialchars($tokenRaw, ENT_QUOTES, 'UTF-8');
                $uploadFooter = $showAvUp
                    ? '<label class="pg-avatar-upload-link">Subir / cambiar avatar <input type="file" accept="image/jpeg,image/png,image/webp" id="pg-user-avatar-file" data-ajax="' . $ajaxUrl . '" data-token="' . $token . '" hidden /></label>'
                    : '';

                $userHtml = '<div class="pg-header-user">'
                    . '<button type="button" class="pg-user-avatar-btn' . ($showName ? ' has-name' : '') . '" id="pg-user-avatar-btn" aria-expanded="false">'
                    . '<span class="pg-user-avatar-circle"' . $bgStyle . '>' . $circleContent . '</span>'
                    . $nameTag
                    . '</button>'
                    . '<div class="pg-user-dropdown" id="pg-user-dropdown" hidden>'
                    . '<div class="pg-user-dropdown__head">' . htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8') . '</div>'
                    . '<ul>' . $itemsLi . '</ul>'
                    . $uploadFooter
                    . '</div>'
                    . '</div>';
            } else {
                $loginMode    = (string) $this->params->get('header_login_display', 'icon');
                $loginIconKey = (string) $this->params->get('header_login_icon', 'user');
                $loginBtnSty  = (string) $this->params->get('header_login_btn_style', 'solid');
                $lTxtRaw      = trim((string) $this->params->get('header_btn_login_text', 'Acceso')) ?: 'Acceso';
                $lTxt         = htmlspecialchars($lTxtRaw, ENT_QUOTES, 'UTF-8');
                $lUrlCustom   = trim((string) $this->params->get('header_btn_login_url', ''));
                $loginHref    = htmlspecialchars($lUrlCustom !== '' ? $lUrlCustom : Route::_('index.php?option=com_users&view=login'), ENT_QUOTES, 'UTF-8');
                $registerHref = htmlspecialchars($this->resolveRegistrationUrl(), ENT_QUOTES, 'UTF-8');
                $showRegDrop  = (int) $this->params->get('header_login_show_dropdown', 1) === 1;

                $loginIcons = [
                    'user'  => '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>',
                    'lock'  => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>',
                    'key'   => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#ffffff" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3m-3.5 3.5L19 4"/></svg>',
                    'login' => '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><polyline points="10 17 15 12 10 7"/><line x1="15" y1="12" x2="3" y2="12"/></svg>',
                    'none'  => '',
                ];
                $pickedSvg = $loginIcons[$loginIconKey] ?? $loginIcons['user'];
                if ($loginMode === 'icon' && $pickedSvg === '') {
                    $pickedSvg = $loginIcons['user'];
                }

                if ($loginMode === 'link' || $loginMode === 'button') {
                    $modeCls = $loginMode === 'button'
                        ? ('pg-guest-access-btn pg-guest-btn--' . preg_replace('/[^a-z0-9_-]/i', '', $loginBtnSty))
                        : 'pg-guest-access-link';
                    $innerTrigger = ($pickedSvg !== '' ? '<span class="pg-guest-access__icon">' . $pickedSvg . '</span>' : '')
                        . '<span class="pg-guest-access__label">' . $lTxt . '</span>';
                    if ($showRegDrop) {
                        $userHtml = '<div class="pg-header-user pg-header-user--guest pg-guest-mode--' . htmlspecialchars($loginMode, ENT_QUOTES, 'UTF-8') . '">'
                            . '<button type="button" class="' . $modeCls . '" id="pg-user-avatar-btn" aria-label="' . $lTxt . '" aria-expanded="false">' . $innerTrigger . '</button>'
                            . '<div class="pg-user-dropdown" id="pg-user-dropdown" hidden>'
                            . '<div class="pg-user-dropdown__head">Cuenta de usuario</div>'
                            . '<ul>'
                            . '<li><a href="' . $loginHref . '">Iniciar sesión</a></li>'
                            . '<li><a href="' . $registerHref . '">Registrarse</a></li>'
                            . '</ul>'
                            . '</div>'
                            . '</div>';
                    } else {
                        $userHtml = '<div class="pg-header-user pg-header-user--guest pg-guest-mode--' . htmlspecialchars($loginMode, ENT_QUOTES, 'UTF-8') . '">'
                            . '<a href="' . $loginHref . '" class="' . $modeCls . '">' . $innerTrigger . '</a>'
                            . '</div>';
                    }
                } else {
                    if ($showRegDrop) {
                        $userHtml = '<div class="pg-header-user pg-header-user--guest pg-guest-mode--icon">'
                            . '<button type="button" class="pg-user-avatar-btn pg-user-guest-btn" id="pg-user-avatar-btn" aria-label="' . $lTxt . '" title="' . $lTxt . '" aria-expanded="false">' . $pickedSvg . '</button>'
                            . '<div class="pg-user-dropdown" id="pg-user-dropdown" hidden>'
                            . '<div class="pg-user-dropdown__head">Cuenta de usuario</div>'
                            . '<ul>'
                            . '<li><a href="' . $loginHref . '">Iniciar sesión</a></li>'
                            . '<li><a href="' . $registerHref . '">Registrarse</a></li>'
                            . '</ul>'
                            . '</div>'
                            . '</div>';
                    } else {
                        $userHtml = '<div class="pg-header-user pg-header-user--guest pg-guest-mode--icon">'
                            . '<a href="' . $loginHref . '" class="pg-user-avatar-btn pg-user-guest-btn" aria-label="' . $lTxt . '" title="' . $lTxt . '">' . $pickedSvg . '</a>'
                            . '</div>';
                    }
                }
            }
        }

        $btnsHtml = '';
        if ((int) $this->params->get('header_btn_cart_enable', 0) === 1) {
            $cTxt  = htmlspecialchars((string) ($this->params->get('header_btn_cart_text', 'Carrito') ?: 'Carrito'), ENT_QUOTES, 'UTF-8');
            $cUrl  = trim((string) $this->params->get('header_btn_cart_url', ''));
            $cHref = htmlspecialchars($cUrl !== '' ? $cUrl : '#', ENT_QUOTES, 'UTF-8');
            $btnsHtml .= '<a href="' . $cHref . '" class="pg-hdr-btn pg-hdr-btn--cart"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg><span>' . $cTxt . '</span></a>';
        }

        $slotsHtml = '';
        foreach (['header_slot_1_pos', 'header_slot_2_pos'] as $slotKey) {
            $posName = trim((string) $this->params->get($slotKey, ''));
            if ($posName !== '') {
                $mOut = '';
                foreach (ModuleHelper::getModules($posName) as $mod) {
                    $mOut .= ModuleHelper::renderModule($mod, ['style' => 'html5']);
                }
                if ($mOut !== '') {
                    $slotsHtml .= '<div class="pg-header-mod-slot">' . $mOut . '</div>';
                }
            }
        }

        $edgeCls    = ((int) $this->params->get('header_edge_to_edge', 0) === 1) ? ' pg-header--edge' : '';
        $presetCls  = ' pg-header-preset--' . preg_replace('/[^a-z0-9_-]/i', '', $preset);
        $offcanvasOn = (int) $this->params->get('offcanvas_enable', 1) === 1;
        $burgerBtn   = '';
        if ($offcanvasOn) {
            $burgerBtn = '<button type="button" class="pg-offcanvas-toggle" id="pg-offcanvas-open-btn" aria-label="Abrir menú" aria-controls="pg-offcanvas-drawer" aria-expanded="false">'
                . '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>'
                . '</button>';
        }

        $rightTools = ($slotsHtml !== '' || $btnsHtml !== '' || $userHtml !== '' || $searchHtml !== '' || $burgerBtn !== '')
            ? '<div class="pg-header-tools">' . $slotsHtml . $btnsHtml . $userHtml . $searchHtml . $burgerBtn . '</div>'
            : '';

        if ($preset === 'standard') {
            $origHeaderInner = (string) preg_replace('#<button\b[^>]*\bclass=(["\'])[^"\']*\b(?:mm-toggler|mod-menu__toggle|dropdown-toggle-split)\b[^"\']*\1[^>]*>.*?</button>#is', '', $origHeaderInner);
            $origHeaderInner = (string) preg_replace('#<span\b[^>]*\bclass=(["\'])[^"\']*\bicon-chevron-[a-z]+\b[^"\']*\1[^>]*>.*?</span>#is', '', $origHeaderInner);
            if ($rightTools !== '') {
                if (stripos($origHeaderInner, '</nav>') !== false) {
                    $patchedInner = (string) preg_replace('#(</nav>)#i', '$1' . $rightTools, $origHeaderInner, 1);
                } elseif (preg_match('#</div>\s*$#i', $origHeaderInner) === 1) {
                    $patchedInner = (string) preg_replace('#(</div>\s*)$#i', $rightTools . '$1', $origHeaderInner, 1);
                } else {
                    $patchedInner = '<div class="pg-header-std-row">' . $origHeaderInner . $rightTools . '</div>';
                }
                $rebuiltHeader = $origHeaderOpen . $patchedInner . $origHeaderClose;
                $body = str_replace($origHeader, $rebuiltHeader, $body);
            }
            return $body;
        }

        if ($preset === 'center-split' && $menuUl !== '') {
            $splitHtml = $this->buildSplitNavMarkup($menuUl, $logoBlock);
            $barHtml   = '<div class="pg-header-bar' . $presetCls . $edgeCls . '">'
                . '<div class="pg-header-inner">' . $splitHtml . $rightTools . '</div>'
                . '</div>';
        } else {
            $barHtml = '<div class="pg-header-bar' . $presetCls . $edgeCls . '">'
                . '<div class="pg-header-inner">' . $logoBlock . $navBlock . $rightTools . '</div>'
                . '</div>';
        }

        $sidebarTopbarHtml = '';
        if ($preset === 'sidebar-left' || $preset === 'sidebar-right') {
            $sbLeftPos  = trim((string) $this->params->get('sidebar_topbar_left_pos', 'breadcrumbs'));
            $sbRightPos = trim((string) $this->params->get('sidebar_topbar_right_pos', ''));
            $sbLeftOut  = '';
            if ($sbLeftPos !== '') {
                foreach (ModuleHelper::getModules($sbLeftPos) as $sbm) {
                    $sbLeftOut .= ModuleHelper::renderModule($sbm, ['style' => 'none']);
                }
            }
            if ($sbLeftOut === '') {
                $existingBc = $this->extractBalancedTag($body, '#<(nav|div)\b[^>]*\bclass=(["\'])[^"\']*\b(?:mod-breadcrumbs|breadcrumb)\b[^"\']*\2[^>]*>#i');
                if ($existingBc !== '') {
                    $sbLeftOut = $existingBc;
                }
            }
            $sbRightMods = '';
            if ($sbRightPos !== '') {
                foreach (ModuleHelper::getModules($sbRightPos) as $sbmR) {
                    $sbRightMods .= ModuleHelper::renderModule($sbmR, ['style' => 'none']);
                }
            }
            $sidebarTopbarHtml = '<div class="pg-sidebar-topbar" id="pg-sidebar-topbar">'
                . '<div class="pg-sidebar-topbar__inner">'
                . '<div class="pg-sidebar-topbar__left">' . $sbLeftOut . '</div>'
                . '<div class="pg-sidebar-topbar__right">' . $sbRightMods . $btnsHtml . $userHtml . $searchHtml . '</div>'
                . '</div></div>';
        }

        $rebuiltHeader = $origHeaderOpen . $barHtml . $origHeaderClose . ($sidebarTopbarHtml !== '' ? "
" . $sidebarTopbarHtml : '');
        $body          = str_replace($origHeader, $rebuiltHeader, $body);

        // Eliminar contenedores de menú duplicados de Cassiopeia (.container-nav, .navbar-collapse, .container-below-top) SOLO antes de <main> y respetando menús de documentación
        $mainBoundary = stripos($body, '<main');
        foreach (['container-nav', 'navbar-collapse', 'container-below-top'] as $dupCls) {
            $offsetDup = 0;
            $guard     = 0;
            while ($guard++ < 8 && ($dupBlock = $this->extractBalancedTag(substr($body, $offsetDup), '#<(div|nav)\b[^>]*\bclass=(["\'])[^"\']*\b' . $dupCls . '\b[^"\']*\2[^>]*>#i')) !== '') {
                $posDup = strpos($body, $dupBlock, $offsetDup);
                if ($posDup === false) {
                    break;
                }
                if ($mainBoundary !== false && $posDup >= $mainBoundary) {
                    break;
                }
                if (preg_match('#\b(?:pg-doc|pg-docs|doc-sidebar|docs-menu|com-pgdocs)\b#i', $dupBlock) === 1) {
                    $offsetDup = $posDup + strlen($dupBlock);
                    continue;
                }
                if (!str_contains($dupBlock, 'pg-header-bar') && !str_contains($dupBlock, 'pg-header-nav-wrap')) {
                    if ($dupCls !== 'container-below-top' || preg_match('#\b(?:mod-menu|navbar-nav|navbar)\b#i', $dupBlock) === 1) {
                        $body = substr_replace($body, '', $posDup, strlen($dupBlock));
                        if ($mainBoundary !== false) {
                            $mainBoundary -= strlen($dupBlock);
                        }
                        continue;
                    }
                }
                $offsetDup = $posDup + strlen($dupBlock);
            }
        }
        // Solo limpiar <nav> / <ul class="mod-menu"> duplicados dentro del propio <header>, respetando todos los módulos de sidebars y resto de la página
        if (($curHdr = $this->extractBalancedTag($body, '#<(header)\b[^>]*>#i')) !== '') {
            $hdrPos   = strpos($body, $curHdr);
            $cleanHdr = $curHdr;
            $offH     = 0;
            while (($navCand = $this->extractBalancedTag(substr($cleanHdr, $offH), '#<(nav)\b[^>]*>#i')) !== '') {
                $pH = strpos($cleanHdr, $navCand, $offH);
                if ($pH === false) {
                    break;
                }
                if (!str_contains($navCand, 'pg-header-nav-wrap') && preg_match('#\b(?:mod-menu|navbar-nav|metismenu)\b#i', $navCand) === 1) {
                    $cleanHdr = substr_replace($cleanHdr, '', $pH, strlen($navCand));
                } else {
                    $offH = $pH + strlen($navCand);
                }
            }
            if ($hdrPos !== false && $cleanHdr !== $curHdr) {
                $body = substr_replace($body, $cleanHdr, $hdrPos, strlen($curHdr));
            }
        }

        return $body;
    }

    private function buildSplitNavMarkup(string $menuUl, string $logoBlock): string
    {
        if (preg_match('#^(<ul\b[^>]*>)(.*)(</ul>)$#is', trim($menuUl), $um) !== 1) {
            return $logoBlock . '<nav class="pg-header-nav-wrap" aria-label="Menú principal">' . $menuUl . '</nav>';
        }
        $ulOpen  = $um[1];
        $ulInner = $um[2];
        $ulClose = $um[3];

        $topLis = [];
        $offset = 0;
        while (($liTag = $this->extractBalancedTag(substr($ulInner, $offset), '#<(li)\b[^>]*>#i')) !== '') {
            $pos = strpos($ulInner, $liTag, $offset);
            if ($pos === false) {
                break;
            }
            $topLis[] = $liTag;
            $offset   = $pos + strlen($liTag);
        }
        if (count($topLis) < 2) {
            return '<nav class="pg-header-nav-wrap pg-header-nav--left" aria-label="Menú izquierda">' . $menuUl . '</nav>' . $logoBlock;
        }
        $half      = (int) ceil(count($topLis) / 2);
        $leftItems = implode('', array_slice($topLis, 0, $half));
        $rightItems = implode('', array_slice($topLis, $half));

        return '<nav class="pg-header-nav-wrap pg-header-nav--left" aria-label="Menú izquierda">' . $ulOpen . $leftItems . $ulClose . '</nav>'
            . '<div class="pg-header-center-logo">' . $logoBlock . '</div>'
            . '<nav class="pg-header-nav-wrap pg-header-nav--right" aria-label="Menú derecha">' . $ulOpen . $rightItems . $ulClose . '</nav>';
    }

    private function buildOffcanvasDrawerHtml(string $body, string $innerLogo): string
    {
        $app         = $this->getApplication();
        $siteName    = htmlspecialchars((string) $app->get('sitename', 'Menú'), ENT_QUOTES, 'UTF-8');
        $homeHref    = htmlspecialchars(rtrim(Uri::root(true), '/') . '/', ENT_QUOTES, 'UTF-8');
        $ocPos       = (string) $this->params->get('offcanvas_position', 'left') === 'right' ? 'right' : 'left';
        $ocModPos    = trim((string) $this->params->get('offcanvas_module_pos', ''));
        $ocShowSrch  = (int) $this->params->get('offcanvas_show_search', 1) === 1;
        $ocShowUser  = (int) $this->params->get('offcanvas_show_user', 1) === 1;
        $hideMobHdr  = (int) $this->params->get('mobile_hide_header', 0) === 1;

        $menuUl = $this->extractBalancedTag($body, '#<(ul)\b(?![^>]*\b(?:pg-toc-nav|pg-doc|pg-docs|nav-pills|nav-tabs|pg-article-toc)\b)[^>]*\bclass=(["\'])[^"\']*\b(?:mod-menu|navbar-nav)\b[^"\']*\2[^>]*>#i');
        $menuUl = (string) preg_replace('#<a\b[^>]*\bclass=(["\'])[^"\']*\bjmodedit\b[^"\']*\1[^>]*>.*?</a>#is', '', $menuUl);
        $menuUl = (string) preg_replace('#<button\b[^>]*>.*?</button>#is', '', $menuUl);
        $menuUl = (string) preg_replace('#<(?:span|i|svg)\b[^>]*>.*?</(?:span|i|svg)>#is', '', $menuUl);
        $menuUl = (string) preg_replace('/\b(?:metismenu|mod-menu|mm-collapse|mm-show|mm-active|dropdown-toggle|dropdown-menu|dropdown|nav-link|nav-item|navbar-nav|nav|deeper|parent|has-arrow|sp-has-child)\b/i', 'pg-oc-item', $menuUl);
        $menuUl = (string) preg_replace('/\s+(?:data-bs-toggle|data-toggle|aria-haspopup|aria-expanded)=(["\']).*?\1/i', '', $menuUl);

        $modHtml = '';
        if ($ocModPos !== '') {
            foreach (ModuleHelper::getModules($ocModPos) as $om) {
                $modHtml .= ModuleHelper::renderModule($om, ['style' => 'html5']);
            }
        }

        $bottomHtml = '';
        if ($ocShowSrch) {
            $searchAct = htmlspecialchars(Route::_('index.php?option=com_finder&view=search'), ENT_QUOTES, 'UTF-8');
            $bottomHtml .= '<form class="pg-offcanvas__search" action="' . $searchAct . '" method="get" role="search">'
                . '<input type="search" name="q" placeholder="Buscar..." aria-label="Buscar" />'
                . '<button type="submit" aria-label="Buscar">'
                . '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>'
                . '</button>'
                . '</form>';
        }

        if ($ocShowUser) {
            $identity = $app->getIdentity();
            if ($identity && !$identity->guest) {
                $uid       = (int) $identity->id;
                $fullName  = htmlspecialchars(trim((string) ($identity->name ?? 'Usuario')), ENT_QUOTES, 'UTF-8');
                $profHref  = htmlspecialchars(Route::_('index.php?option=com_users&view=profile'), ENT_QUOTES, 'UTF-8');
                $tokenRaw  = Session::getFormToken();
                $logAct    = htmlspecialchars(rtrim(Uri::root(true), '/') . '/index.php?option=com_users&task=user.logout', ENT_QUOTES, 'UTF-8');
                $avUrl     = SiteInspectorHelper::getUserAvatarUrl($uid);
                $avBadge   = $avUrl !== ''
                    ? '<img src="' . htmlspecialchars($avUrl, ENT_QUOTES, 'UTF-8') . '" alt="" class="pg-offcanvas__avatar-img" />'
                    : '<span class="pg-offcanvas__avatar-init">' . htmlspecialchars(strtoupper(mb_substr((string) ($identity->name ?? 'U'), 0, 1)), ENT_QUOTES, 'UTF-8') . '</span>';
                $bottomHtml .= '<div class="pg-offcanvas__user">'
                    . '<div class="pg-offcanvas__user-info">' . $avBadge . '<strong>' . $fullName . '</strong></div>'
                    . '<div class="pg-offcanvas__user-links">'
                    . '<a href="' . $profHref . '">Mi Perfil</a>'
                    . '<form action="' . $logAct . '" method="post" class="pg-user-logout-form" style="display:inline;margin:0;"><input type="hidden" name="' . htmlspecialchars($tokenRaw, ENT_QUOTES, 'UTF-8') . '" value="1" /><button type="submit" class="is-logout pg-oc-logout-btn">Cerrar sesión</button></form>'
                    . '</div>'
                    . '</div>';
            } else {
                $loginHref = htmlspecialchars(Route::_('index.php?option=com_users&view=login'), ENT_QUOTES, 'UTF-8');
                $regHref   = htmlspecialchars($this->resolveRegistrationUrl(), ENT_QUOTES, 'UTF-8');
                $bottomHtml .= '<div class="pg-offcanvas__user pg-offcanvas__user--guest">'
                    . '<a href="' . $loginHref . '" class="pg-offcanvas__btn-login">Iniciar sesión</a>'
                    . '<a href="' . $regHref . '" class="pg-offcanvas__btn-reg">Registrarse</a>'
                    . '</div>';
            }
        }

        $brandBlock = $innerLogo !== ''
            ? '<a class="pg-offcanvas__brand" href="' . $homeHref . '">' . $innerLogo . '</a>'
            : '<a class="pg-offcanvas__brand" href="' . $homeHref . '"><span>' . $siteName . '</span></a>';

        $floatingTrigger = $hideMobHdr
            ? '<button type="button" class="pg-offcanvas-fab" id="pg-offcanvas-fab-btn" aria-label="Abrir menú" aria-controls="pg-offcanvas-drawer" aria-expanded="false">'
              . '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>'
              . '</button>'
            : '';

        return "\n" . $floatingTrigger
            . '<div class="pg-offcanvas-backdrop" id="pg-offcanvas-backdrop" hidden></div>'
            . '<aside class="pg-offcanvas pg-offcanvas--' . $ocPos . '" id="pg-offcanvas-drawer" aria-label="Menú móvil" hidden>'
            . '<div class="pg-offcanvas__head">' . $brandBlock
            . '<button type="button" class="pg-offcanvas__close" id="pg-offcanvas-close-btn" aria-label="Cerrar menú">✕</button>'
            . '</div>'
            . '<div class="pg-offcanvas__body">'
            . ($menuUl !== '' ? '<nav class="pg-offcanvas__nav" aria-label="Navegación móvil">' . $menuUl . '</nav>' : '')
            . ($modHtml !== '' ? '<div class="pg-offcanvas__module">' . $modHtml . '</div>' : '')
            . '</div>'
            . ($bottomHtml !== '' ? '<div class="pg-offcanvas__bottom">' . $bottomHtml . '</div>' : '')
            . '</aside>';
    }



    private function getDiskBlogImagesIndex(): array
    {
        static $cache = null;
        if (is_array($cache)) {
            return $cache;
        }
        $cache = ['by_stem' => [], 'entries' => []];
        $base  = JPATH_ROOT . '/images/pg_blog';
        if (!is_dir($base)) {
            return $cache;
        }
        try {
            $it = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS)
            );
            $it->setMaxDepth(4);
            $rootNorm = str_replace('\\', '/', JPATH_ROOT) . '/';
            $grouped  = [];
            foreach ($it as $fi) {
                if (!$fi->isFile()) {
                    continue;
                }
                $ext = strtolower($fi->getExtension());
                if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
                    continue;
                }
                $fn   = $fi->getFilename();
                $rel  = ltrim(str_replace($rootNorm, '', str_replace('\\', '/', $fi->getPathname())), '/');
                $stem = pathinfo($fn, PATHINFO_FILENAME);
                $stem = preg_replace('/_(small|thumbnail|medium|large)$/i', '', $stem) ?? $stem;
                $stem = preg_replace('/-\d{6}$/', '', $stem) ?? $stem;
                $key  = strtolower($stem);
                if ($key === '') {
                    continue;
                }
                if (!isset($grouped[$key]) || str_contains($fn, '_medium.')) {
                    $grouped[$key] = $rel;
                }
            }
            $cache['by_stem'] = $grouped;
            foreach ($grouped as $stemKey => $relPath) {
                $tokens = array_values(array_filter(explode('-', $stemKey), static fn (string $t): bool => strlen($t) >= 4));
                $cache['entries'][] = ['stem' => $stemKey, 'tokens' => $tokens, 'path' => $relPath];
            }
        } catch (\Throwable $e) {
        }
        return $cache;
    }

    private function matchDiskBlogImage(string $alias, string $title): string
    {
        $idx = $this->getDiskBlogImagesIndex();
        if (empty($idx['by_stem'])) {
            return '';
        }
        $aLow = strtolower(trim($alias));
        if ($aLow !== '' && !empty($idx['by_stem'][$aLow])) {
            return $idx['by_stem'][$aLow];
        }
        $slugParts = array_values(array_filter(
            explode('-', preg_replace('/[^a-z0-9]+/', '-', $aLow . '-' . strtolower($title)) ?? ''),
            static fn (string $w): bool => strlen($w) >= 4 && !in_array($w, ['para', 'como', 'con', 'los', 'las', 'del', 'una', 'por', 'que', 'the', 'and', 'for', 'with'], true)
        ));
        if (empty($slugParts)) {
            return '';
        }
        $bestPath  = '';
        $bestScore = 0;
        foreach ($idx['entries'] as $ent) {
            $score = 0;
            foreach ($ent['tokens'] as $tok) {
                if (in_array($tok, $slugParts, true)) {
                    $score += strlen($tok);
                }
            }
            if ($score > $bestScore) {
                $bestScore = $score;
                $bestPath  = $ent['path'];
            }
        }
        return $bestScore >= 4 ? $bestPath : '';
    }

    private function applyNativeTemplateBlogLayout(string $body): string
    {
        try {
            $app    = $this->getApplication();
            $input  = $app->getInput();
            $option = $input->getCmd('option', '');
            $view   = $input->getCmd('view', '');

            // Nunca alterar vistas de artículo individual ni SP Page Builder
            if ($view === 'article' || preg_match('#<body\b[^>]*\bclass=(["\'])[^"\']*\b(?:view-article|com-pgbuilder|com-sppagebuilder)\b[^"\']*\1#i', $body) === 1) {
                return $body;
            }

            $pagType = preg_replace('/[^a-z0-9_-]/i', '', (string) $this->params->get('blog_pagination_type', 'numbers')) ?: 'numbers';

            // 1. Aplicar siempre la clase de paginación elegida sobre la paginación nativa de la plantilla
            $body = (string) preg_replace_callback(
                '#<(div|nav)\b([^>]*\bclass=(["\']))([^"\']*\b(?:com-content-category-blog__pagination|pagination__wrapper|pg-blog-pagination)\b[^"\']*)(\3[^>]*)>#i',
                static function (array $m) use ($pagType): string {
                    $clsClean = preg_replace('/\bpg-blog-pag--[a-z0-9_-]+\b/i', '', $m[4]) ?? $m[4];
                    $clsClean = trim($clsClean . ' pg-blog-pagination pg-blog-pag--' . $pagType);
                    return '<' . $m[1] . $m[2] . $clsClean . $m[5] . '>';
                },
                $body
            );

            // 2. Solo aplicar el Blog Builder en vistas de listado de artículos / blog
            if ($option !== '' && $option !== 'com_content') {
                return $body;
            }
            if ($view !== '' && !in_array($view, ['category', 'featured', 'articles'], true)) {
                return $body;
            }

            $builderRows = json_decode((string) $this->params->get('blog_builder_json', '[]'), true);
            if (!is_array($builderRows) || empty($builderRows)) {
                return $body;
            }

            $nativeBlock = '';
            $nativePos   = false;
            foreach (['com-content-category-blog', 'blog-featured', 'com-content-featured', 'com-content-category', 'com-content-articles', 'blog', 'article-list'] as $blogCls) {
                $offset = 0;
                while (($cand = $this->extractBalancedTag(substr($body, $offset), '#<(div|section)\b[^>]*\bclass=(["\'])[^"\']*\b' . $blogCls . '\b[^"\']*\2[^>]*>#i')) !== '') {
                    $pos = strpos($body, $cand, $offset);
                    if ($pos === false) {
                        break;
                    }
                    if (stripos($cand, 'pg-header-bar') === false && preg_match('#<header\b[^>]*\b(?:class|id)=(?:"[^"]*\b(?:header|sp-header)\b[^"]*"|\'[^\']*\b(?:header|sp-header)\b[^\']*\')#i', $cand) !== 1) {
                        $nativeBlock = $cand;
                        $nativePos   = $pos;
                        break 2;
                    }
                    $offset = $pos + strlen($cand);
                }
            }

            if ($nativeBlock === '' || $nativePos === false) {
                return $body;
            }

            // Extraer todas las tarjetas individuales nativas dentro de $nativeBlock
            $cards   = [];
            $scanOff = 0;
            while (($cardHtml = $this->extractBalancedTag(substr($nativeBlock, $scanOff), '#<(article|div)\b[^>]*\bclass=(["\'])[^"\']*\b(?:com-content-category-blog__item|blog-item|sppb-addon-article)\b[^"\']*\2[^>]*>#i')) !== '') {
                $cPos = strpos($nativeBlock, $cardHtml, $scanOff);
                if ($cPos === false) {
                    break;
                }
                $cards[] = $cardHtml;
                $scanOff = $cPos + strlen($cardHtml);
            }

            if (empty($cards)) {
                return $body;
            }

            $badgeFilterSlug = SiteInspectorHelper::slugifyBadge($input->getString('pg_badge', ''));
            $badgeBannerHtml = '';
            if ($badgeFilterSlug !== '') {
                $filteredCards = [];
                $matchedBadgeLabel = $badgeFilterSlug;
                foreach ($cards as $cCand) {
                    if (preg_match('#data-pg-badge=(["\'])' . preg_quote($badgeFilterSlug, '#') . '\1#i', $cCand) === 1) {
                        $filteredCards[] = $cCand;
                        if (preg_match('#data-pg-badge=(["\'])' . preg_quote($badgeFilterSlug, '#') . '\1[^>]*>(?:<span[^>]*>.*?</span>)?<span class="pg-article-badge__text">(.*?)</span>#is', $cCand, $lblM) === 1) {
                            $matchedBadgeLabel = trim(html_entity_decode(strip_tags($lblM[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?: $matchedBadgeLabel;
                        }
                    }
                }
                $cards = $filteredCards;
                $clearUrl = clone Uri::getInstance();
                $clearUrl->delVar('pg_badge');
                $clearUrl->delVar('limitstart');
                $clearUrl->delVar('start');
                $badgeBannerHtml = '<div class="pg-badge-filter-banner" role="status">'
                    . '<span>Mostrando artículos con el distintivo: <strong>' . htmlspecialchars($matchedBadgeLabel, ENT_QUOTES, 'UTF-8') . '</strong> (' . count($cards) . ')</span>'
                    . '<a href="' . htmlspecialchars($clearUrl->toString(), ENT_QUOTES, 'UTF-8') . '" class="pg-badge-filter-clear">✕ Ver todos los artículos</a>'
                    . '</div>';
            }

            $showSearch    = (int) $this->params->get('blog_show_search', 1) === 1;
            $showCatFilter = (int) $this->params->get('blog_show_cat_filter', 1) === 1;
            $maxPerPage    = max(1, (int) $this->params->get('blog_items_per_page', 9));
            $cardsPool     = array_slice($cards, 0, $maxPerPage);

            $toolbarHtml = '';
            if ($showSearch || $showCatFilter) {
                $searchBox = $showSearch
                    ? '<div class="pg-blog-toolbar__search" id="pg-blog-search-wrap"><label for="pg-blog-search-input" class="visually-hidden">Buscar artículos</label><input type="search" id="pg-blog-search-input" class="pg-blog-input" placeholder="Buscar artículos por título o palabra clave..." /></div>'
                    : '';
                $catBox = '';
                if ($showCatFilter) {
                    $db   = $this->getDatabase();
                    $cats = [];
                    if ($db) {
                        $q = $db->getQuery(true)->select(['id', 'title'])->from('#__categories')
                            ->where('extension = ' . $db->quote('com_content'))->where('published = 1')->order('lft ASC');
                        $db->setQuery($q);
                        $cats = $db->loadAssocList() ?: [];
                    }
                    if (!empty($cats)) {
                        $optsHtml = '<option value="all">Todas las categorías</option>';
                        foreach ($cats as $ct) {
                            $optsHtml .= '<option value="' . (int) $ct['id'] . '">' . htmlspecialchars((string) $ct['title'], ENT_QUOTES, 'UTF-8') . '</option>';
                        }
                        $catBox = '<div class="pg-blog-toolbar__cats" id="pg-blog-cats-wrap"><label for="pg-blog-cat-select" class="visually-hidden">Filtrar por categoría</label><select id="pg-blog-cat-select" class="pg-blog-select">' . $optsHtml . '</select></div>';
                    }
                }
                if ($searchBox !== '' || $catBox !== '') {
                    $toolbarHtml = '<div class="pg-blog-toolbar" id="pg-blog-toolbar" role="search">' . $searchBox . $catBox . '</div>';
                }
            }

            $rowsHtml   = $badgeBannerHtml . $toolbarHtml . '<div id="pg-blog-rows-container" class="pg-native-blog-builder">';
            $cursor     = 0;
            $totalCards = count($cardsPool);

            foreach ($builderRows as $rowIdx => $rowCfg) {
                if (!is_array($rowCfg)) {
                    continue;
                }
                $rowType  = (string) ($rowCfg['type'] ?? 'articles');
                $rowClass = 'pg-blog-row pg-blog-row-' . ($rowIdx + 1);

                if ($rowType === 'module') {
                    $modMode = (string) ($rowCfg['moduleMode'] ?? 'id');
                    $modHtml = '';
                    if ($modMode === 'id') {
                        $modIds = !empty($rowCfg['moduleIds']) && is_array($rowCfg['moduleIds'])
                            ? array_map('intval', $rowCfg['moduleIds'])
                            : (!empty($rowCfg['moduleId']) ? [(int) $rowCfg['moduleId']] : []);
                        foreach ($modIds as $mid) {
                            if ($mid > 0) {
                                $rendered = trim(SiteInspectorHelper::renderModuleById($mid));
                                if ($rendered !== '') {
                                    $modHtml .= '<div class="pg-blog-mod-item">' . $rendered . '</div>';
                                }
                            }
                        }
                    } else {
                        $modPos = trim((string) ($rowCfg['modulePosition'] ?? ''));
                        if ($modPos !== '') {
                            foreach (ModuleHelper::getModules($modPos) as $mod) {
                                $rendered = trim((string) ModuleHelper::renderModule($mod, ['style' => 'html5']));
                                if ($rendered !== '') {
                                    $modHtml .= '<div class="pg-blog-mod-item">' . $rendered . '</div>';
                                }
                            }
                        }
                    }
                    if ($modHtml !== '') {
                        $mCols     = max(1, min(4, (int) ($rowCfg['modCols'] ?? 1)));
                        $rowsHtml .= '<div class="' . $rowClass . ' pg-blog-module-slot pg-blog-cols-' . $mCols . '">' . $modHtml . '</div>';
                    }
                    continue;
                }

                $count = max(0, min(30, (int) ($rowCfg['count'] ?? 6)));
                if ($count === 0 || $cursor >= $totalCards) {
                    continue;
                }

                $cols      = max(1, min(4, (int) ($rowCfg['cols'] ?? 3)));
                $imgPos    = in_array($rowCfg['imagePosition'] ?? 'top', ['top', 'left', 'right', 'bottom', 'cover'], true) ? $rowCfg['imagePosition'] : 'top';
                $imgSize   = (string) ($rowCfg['imageSize'] ?? 'medium');
                $showImg   = (int) ($rowCfg['showImage'] ?? 1) === 1;
                $showTitle = (int) ($rowCfg['showTitle'] ?? 1) === 1;
                $showEx    = (int) ($rowCfg['showExcerpt'] ?? 1) === 1;
                $showMeta  = (int) ($rowCfg['showMeta'] ?? 1) === 1;
                $showTags  = (int) ($rowCfg['showTags'] ?? 1) === 1;
                $showRm    = (int) ($rowCfg['showReadmore'] ?? 1) === 1;
                $rmText    = trim((string) ($rowCfg['readmoreText'] ?? ''));

                $slice  = array_slice($cardsPool, $cursor, $count);
                $cursor += count($slice);

                $rowInner = '';
                foreach ($slice as $cHtml) {
                    $cMod = (string) preg_replace_callback(
                        '#^(<(?:article|div)\b[^>]*\bclass=(["\']))([^"\']*)(\2[^>]*>)#i',
                        static fn (array $cm): string => $cm[1] . trim($cm[3] . ' pg-blog-card pg-card-img--' . $imgPos) . $cm[4],
                        $cHtml,
                        1
                    );
                    if (!$showImg) {
                        $cMod = (string) preg_replace('#<(?:figure|div)\b[^>]*\bclass=(["\'])[^"\']*\b(?:item-image|pg-injected-blog-img)\b[^"\']*\1[^>]*>.*?</(?:figure|div)>#is', '', $cMod);
                    } elseif (preg_match('#data-img-' . preg_quote($imgSize, '#') . '=(["\'])([^"\']+)\1#i', $cMod, $szM) === 1 && $szM[2] !== '') {
                        $chosenUrl = htmlspecialchars($szM[2], ENT_QUOTES, 'UTF-8');
                        $cMod = (string) preg_replace('#(<(?:figure|div)\b[^>]*\bclass=(["\'])[^"\']*\b(?:item-image|pg-injected-blog-img)\b[^"\']*\2[^>]*>.*?<img\b[^>]*\bsrc=)(["\'])[^"\']*\3#is', '$1"' . $chosenUrl . '"', $cMod, 1);
                    }
                    if (!$showTitle) {
                        $cMod = (string) preg_replace('#<div\b[^>]*\bclass=(["\'])[^"\']*\bpage-header\b[^"\']*\1[^>]*>.*?</div>#is', '', $cMod, 1);
                    }
                    if (!$showMeta) {
                        $cMod = (string) preg_replace('#<dl\b[^>]*\bclass=(["\'])[^"\']*\barticle-info\b[^"\']*\1[^>]*>.*?</dl>#is', '', $cMod, 1);
                    }
                    if (!$showTags) {
                        $cMod = (string) preg_replace('#<ul\b[^>]*\bclass=(["\'])[^"\']*\btags\b[^"\']*\1[^>]*>.*?</ul>#is', '', $cMod, 1);
                    }
                    if (!$showEx) {
                        $cMod = (string) preg_replace('#<p\b(?![^>]*\breadmore\b)[^>]*>(?:(?!</p>).)*?</p>#is', '', $cMod, 1);
                    }
                    if (!$showRm) {
                        $cMod = (string) preg_replace('#<p\b[^>]*\bclass=(["\'])[^"\']*\breadmore\b[^"\']*\1[^>]*>.*?</p>#is', '', $cMod, 1);
                    } elseif ($rmText !== '') {
                        $cMod = (string) preg_replace('#(<p\b[^>]*\bclass=(["\'])[^"\']*\breadmore\b[^"\']*\2[^>]*>.*?<a\b[^>]*>)(.*?)(</a>)#is', '$1' . htmlspecialchars($rmText, ENT_QUOTES, 'UTF-8') . '$4', $cMod, 1);
                    }
                    $rowInner .= $cMod;
                }
                $rowsHtml .= '<div class="' . $rowClass . ' pg-blog-grid pg-blog-cols-' . $cols . '">' . $rowInner . '</div>';
            }

            if ($cursor < $totalCards) {
                $restInner = '';
                foreach (array_slice($cardsPool, $cursor) as $cHtml) {
                    $restInner .= (string) preg_replace_callback(
                        '#^(<(?:article|div)\b[^>]*\bclass=(["\']))([^"\']*)(\2[^>]*>)#i',
                        static fn (array $cm): string => $cm[1] . trim($cm[3] . ' pg-blog-card pg-card-img--top') . $cm[4],
                        $cHtml,
                        1
                    );
                }
                $rowsHtml .= '<div class="pg-blog-row pg-blog-grid pg-blog-cols-3">' . $restInner . '</div>';
            }

            $rowsHtml .= '</div>';

            // Reemplazar todos los contenedores de artículos de la plantilla (.com-content-category-blog__leading / .com-content-category-blog__items / .blog-items)
            $updatedNative  = $nativeBlock;
            $replacedFirst  = false;
            $containerGuard = 0;
            while ($containerGuard++ < 10 && ($itemGroupTag = $this->extractBalancedTag($updatedNative, '#<(div)\b[^>]*\bclass=(["\'])[^"\']*\b(?:com-content-category-blog__leading|com-content-category-blog__items|items-leading|blog-items|items-row)\b[^"\']*\2[^>]*>#i')) !== '') {
                if (!$replacedFirst) {
                    $updatedNative = str_replace($itemGroupTag, $rowsHtml, $updatedNative);
                    $replacedFirst = true;
                } else {
                    $updatedNative = str_replace($itemGroupTag, '', $updatedNative);
                }
            }
            if (!$replacedFirst) {
                // Fallback seguro: eliminar todas las tarjetas individuales y colocar $rowsHtml antes de la paginación o al final
                foreach ($cards as $singleCard) {
                    $updatedNative = str_replace($singleCard, '', $updatedNative);
                }
                if (preg_match('#<(div|nav)\b[^>]*\bclass=(["\'])[^"\']*\b(?:com-content-category-blog__pagination|pagination__wrapper|pg-blog-pagination)\b[^"\']*\2[^>]*>#i', $updatedNative) === 1) {
                    $updatedNative = (string) preg_replace(
                        '#(<(div|nav)\b[^>]*\bclass=(["\'])[^"\']*\b(?:com-content-category-blog__pagination|pagination__wrapper|pg-blog-pagination)\b[^"\']*\3[^>]*>)#i',
                        $rowsHtml . "\n$1",
                        $updatedNative,
                        1
                    );
                } else {
                    $updatedNative = (string) preg_replace('#(</(?:div|section)>\s*)$#i', $rowsHtml . "\n$1", $updatedNative, 1);
                }
            }

            return substr_replace($body, $updatedNative, $nativePos, strlen($nativeBlock));
        } catch (\Throwable $e) {
        }
        return $body;
    }

    private function applyCategoryListLayout(string $body): string
    {
        try {
            if ((int) $this->params->get('catlist_enable', 0) !== 1) {
                return $body;
            }
            $app    = $this->getApplication();
            $input  = $app->getInput();
            $option = $input->getCmd('option', '');
            $view   = $input->getCmd('view', '');
            $layout = $input->getCmd('layout', '');

            // Aislamiento estricto: jamás actuar en vistas Blog, Artículos individuales ni SP Page Builder
            if ($option !== 'com_content' || $view !== 'category' || $layout === 'blog') {
                return $body;
            }
            if (preg_match('#<body\b[^>]*\bclass=(["\'])[^"\']*\b(?:view-article|com-pgbuilder|com-sppagebuilder)\b[^"\']*\1#i', $body) === 1) {
                return $body;
            }
            if (preg_match('#<(?:div|section)\b[^>]*\bclass=(["\'])[^"\']*\b(?:com-content-category-blog|blog-featured|com-content-featured)\b[^"\']*\1#i', $body) === 1) {
                return $body;
            }

            // Buscar el contenedor de categoría en vista Lista que contenga la tabla nativa de artículos
            $catBlock = '';
            $catPos   = false;
            foreach (['com-content-category', 'category-list', 'com-content-articles'] as $cCls) {
                $off = 0;
                while (($cand = $this->extractBalancedTag(substr($body, $off), '#<(div|section)\b[^>]*\bclass=(["\'])[^"\']*\b' . $cCls . '\b[^"\']*\2[^>]*>#i')) !== '') {
                    $pos = strpos($body, $cand, $off);
                    if ($pos === false) {
                        break;
                    }
                    if (stripos($cand, 'pg-header-bar') === false && preg_match('#<table\b[^>]*\bclass=(["\'])[^"\']*\b(?:com-content-category__table|category)\b[^"\']*\1#i', $cand) === 1) {
                        $catBlock = $cand;
                        $catPos   = $pos;
                        break 2;
                    }
                    $off = $pos + strlen($cand);
                }
            }
            if ($catBlock === '' || $catPos === false) {
                return $body;
            }

            $tableHtml = $this->extractBalancedTag($catBlock, '#<(table)\b[^>]*\bclass=(["\'])[^"\']*\b(?:com-content-category__table|category)\b[^"\']*\2[^>]*>#i');
            if ($tableHtml === '') {
                return $body;
            }

            $tbodyHtml = $this->extractBalancedTag($tableHtml, '#<(tbody)\b[^>]*>#i');
            if ($tbodyHtml === '') {
                return $body;
            }

            $rowsHtml = [];
            $trOff    = 0;
            while (($tr = $this->extractBalancedTag(substr($tbodyHtml, $trOff), '#<(tr)\b[^>]*>#i')) !== '') {
                $pTr = strpos($tbodyHtml, $tr, $trOff);
                if ($pTr === false) {
                    break;
                }
                $rowsHtml[] = $tr;
                $trOff      = $pTr + strlen($tr);
            }
            if (empty($rowsHtml)) {
                return $body;
            }

            // Extraer metadatos e IDs/aliases de cada fila
            $parsedItems = [];
            $idsToFetch  = [];
            foreach ($rowsHtml as $tr) {
                $href  = '';
                $title = '';
                if (preg_match('#<(?:th|td)\b[^>]*\bclass=(["\'])[^"\']*\blist-title\b[^"\']*\1[^>]*>(.*?)</(?:th|td)>#is', $tr, $titleCellM) === 1) {
                    $cellInner = $titleCellM[2];
                } else {
                    $cellInner = $tr;
                }
                if (preg_match('#<a\b[^>]*\bhref=(["\'])([^"\']+)\1[^>]*>(.*?)</a>#is', $cellInner, $aM) === 1) {
                    $href  = html_entity_decode($aM[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    $title = trim(html_entity_decode(strip_tags($aM[3]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                }
                if ($title === '' || $href === '') {
                    continue;
                }

                $artId = 0;
                $alias = '';
                if (preg_match('#/(\d+)-([a-z0-9_-]+)#i', $href, $idM) === 1) {
                    $artId = (int) $idM[1];
                    $alias = strtolower($idM[2]);
                } elseif (preg_match('#[?&]id=(\d+)#i', $href, $idM2) === 1) {
                    $artId = (int) $idM2[1];
                } else {
                    $pathOnly = (string) parse_url($href, PHP_URL_PATH);
                    $seg      = strtolower(trim(basename($pathOnly)));
                    $seg      = preg_replace('/\.html$/i', '', $seg) ?? $seg;
                    $alias    = preg_replace('/^\d+-/', '', $seg) ?? $seg;
                }
                if ($artId > 0) {
                    $idsToFetch[] = $artId;
                }

                $dateStr = '';
                if (preg_match('#<td\b[^>]*\bclass=(["\'])[^"\']*\blist-date\b[^"\']*\1[^>]*>(.*?)</td>#is', $tr, $dM) === 1) {
                    $dateStr = trim(html_entity_decode(strip_tags($dM[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                }
                $authorStr = '';
                if (preg_match('#<td\b[^>]*\bclass=(["\'])[^"\']*\blist-author\b[^"\']*\1[^>]*>(.*?)</td>#is', $tr, $auM) === 1) {
                    $authorStr = trim(html_entity_decode(strip_tags($auM[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                }
                $hitsStr = '';
                if (preg_match('#<td\b[^>]*\bclass=(["\'])[^"\']*\blist-hits\b[^"\']*\1[^>]*>(.*?)</td>#is', $tr, $hM) === 1) {
                    $hitsStr = trim(html_entity_decode(strip_tags($hM[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                }

                $parsedItems[] = [
                    'id'     => $artId,
                    'alias'  => $alias,
                    'title'  => $title,
                    'href'   => $href,
                    'date'   => $dateStr,
                    'author' => $authorStr,
                    'hits'   => $hitsStr,
                ];
            }

            if (empty($parsedItems)) {
                return $body;
            }

            // Consultar BD para obtener introtext, metadesc, attribs (badges) y categoría
            $db       = $this->getDatabase();
            $dbById   = [];
            $dbBySlug = [];
            if ($db) {
                $catIdCtx = $input->getInt('id', 0);
                $q        = $db->getQuery(true)
                    ->select(['a.id', 'a.title', 'a.alias', 'a.introtext', 'a.metadesc', 'a.attribs', 'a.publish_up', 'a.hits', 'c.title AS category_title'])
                    ->from('#__content AS a')
                    ->join('LEFT', '#__categories AS c ON c.id = a.catid')
                    ->where('a.state = 1');
                if (!empty($idsToFetch)) {
                    $q->where('(a.id IN (' . implode(',', array_unique($idsToFetch)) . ')' . ($catIdCtx > 0 ? ' OR a.catid = ' . $catIdCtx : '') . ')');
                } elseif ($catIdCtx > 0) {
                    $q->where('a.catid = ' . $catIdCtx);
                }
                $db->setQuery($q);
                foreach ($db->loadAssocList() ?: [] as $r) {
                    $rid = (int) ($r['id'] ?? 0);
                    $ral = strtolower(trim((string) ($r['alias'] ?? '')));
                    if ($rid > 0) {
                        $dbById[$rid] = $r;
                    }
                    if ($ral !== '') {
                        $dbBySlug[$ral] = $r;
                    }
                }
            }

            $preset      = in_array($this->params->get('catlist_preset'), ['table', 'cards', 'manual', 'accordion'], true) ? (string) $this->params->get('catlist_preset') : 'cards';
            $cols        = max(1, min(4, (int) $this->params->get('catlist_cols', 2)));
            $showSearch  = (int) $this->params->get('catlist_show_search', 1) === 1;
            $searchPh    = htmlspecialchars(trim((string) $this->params->get('catlist_search_placeholder', 'Filtrar documentación o artículos...')) ?: 'Filtrar documentación o artículos...', ENT_QUOTES, 'UTF-8');
            $showDesc    = (int) $this->params->get('catlist_show_desc', 1) === 1;
            $descSource  = (string) $this->params->get('catlist_desc_source', 'intro_or_meta');
            $descLen     = max(40, min(500, (int) $this->params->get('catlist_desc_length', 160)));
            $showIcon    = (int) $this->params->get('catlist_show_icon', 1) === 1;
            $iconType    = (string) $this->params->get('catlist_icon_type', 'book');
            $showBadge   = (int) $this->params->get('catlist_show_badge', 1) === 1;
            $showDate    = (int) $this->params->get('catlist_show_date', 0) === 1;
            $showAuthor  = (int) $this->params->get('catlist_show_author', 0) === 1;
            $showHits    = (int) $this->params->get('catlist_show_hits', 0) === 1;
            $showBtn     = (int) $this->params->get('catlist_show_btn', 1) === 1;
            $btnText     = htmlspecialchars(trim((string) $this->params->get('catlist_btn_text', 'Ver guía')) ?: 'Ver guía', ENT_QUOTES, 'UTF-8');
            $showIndexNo = (int) $this->params->get('catlist_show_numbers', 0) === 1;

            $iconSvgs = [
                'book'     => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>',
                'file'     => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>',
                'code'     => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="16 18 22 12 16 6"/><polyline points="8 6 2 12 8 18"/></svg>',
                'layers'   => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="12 2 2 7 12 12 22 7 12 2"/><polyline points="2 17 12 22 22 17"/><polyline points="2 12 12 17 22 12"/></svg>',
                'compass'  => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polygon points="16.24 7.76 14.12 14.12 7.76 16.24 9.88 9.88 16.24 7.76"/></svg>',
                'sparkles' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2l2.2 5.8L20 10l-5.8 2.2L12 18l-2.2-5.8L4 10l5.8-2.2L12 2z"/></svg>',
            ];
            $chosenSvg = $iconSvgs[$iconType] ?? $iconSvgs['book'];

            $searchBarHtml = '';
            if ($showSearch) {
                $searchBarHtml = '<div class="pg-catlist-toolbar" role="search">'
                    . '<div class="pg-catlist-search-wrap">'
                    . '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>'
                    . '<input type="search" id="pg-catlist-search-input" class="pg-catlist-search-input" placeholder="' . $searchPh . '" aria-label="' . $searchPh . '" />'
                    . '</div>'
                    . '<span class="pg-catlist-counter" id="pg-catlist-counter">' . count($parsedItems) . ' elementos</span>'
                    . '</div>';
            }

            $itemsOut = '';
            foreach ($parsedItems as $idx => $it) {
                $dbRow = ($it['id'] > 0 && isset($dbById[$it['id']]))
                    ? $dbById[$it['id']]
                    : ($it['alias'] !== '' && isset($dbBySlug[$it['alias']]) ? $dbBySlug[$it['alias']] : []);

                $descText = '';
                if ($showDesc && !empty($dbRow)) {
                    $rawIntro = trim(html_entity_decode(strip_tags((string) ($dbRow['introtext'] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                    $rawIntro = preg_replace('/\s+/u', ' ', $rawIntro) ?? $rawIntro;
                    $rawMeta  = trim(html_entity_decode(strip_tags((string) ($dbRow['metadesc'] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                    if ($descSource === 'meta_only') {
                        $descText = $rawMeta;
                    } elseif ($descSource === 'intro_only') {
                        $descText = $rawIntro;
                    } elseif ($descSource === 'meta_or_intro') {
                        $descText = $rawMeta !== '' ? $rawMeta : $rawIntro;
                    } else {
                        $descText = $rawIntro !== '' ? $rawIntro : $rawMeta;
                    }
                    if ($descText !== '' && mb_strlen($descText) > $descLen) {
                        $descText = rtrim(mb_substr($descText, 0, $descLen - 1)) . '…';
                    }
                }

                $badgeHtml = '';
                if ($showBadge && !empty($dbRow['attribs'])) {
                    $attArr = json_decode((string) $dbRow['attribs'], true) ?: [];
                    $bInfo  = SiteInspectorHelper::renderArticleBadgeFromAttribs($attArr);
                    if (!empty($bInfo['html'])) {
                        $badgeHtml = str_replace('pg-badge-pos--top-left', 'pg-badge-pos--inline-title', $bInfo['html']);
                    }
                }

                $titEsc    = htmlspecialchars($it['title'], ENT_QUOTES, 'UTF-8');
                $hrefEsc   = htmlspecialchars($it['href'], ENT_QUOTES, 'UTF-8');
                $descEsc   = htmlspecialchars($descText, ENT_QUOTES, 'UTF-8');
                $searchKey = htmlspecialchars(mb_strtolower($it['title'] . ' ' . $descText), ENT_QUOTES, 'UTF-8');
                $numBadge  = $showIndexNo ? '<span class="pg-catlist-num">' . str_pad((string) ($idx + 1), 2, '0', STR_PAD_LEFT) . '</span>' : '';
                $iconBox   = $showIcon ? '<span class="pg-catlist-icon" aria-hidden="true">' . $chosenSvg . '</span>' : '';

                $metaBits = [];
                if ($showDate && $it['date'] !== '') {
                    $metaBits[] = '<span>' . htmlspecialchars($it['date'], ENT_QUOTES, 'UTF-8') . '</span>';
                }
                if ($showAuthor && $it['author'] !== '') {
                    $metaBits[] = '<span>' . htmlspecialchars($it['author'], ENT_QUOTES, 'UTF-8') . '</span>';
                }
                if ($showHits && $it['hits'] !== '') {
                    $metaBits[] = '<span>' . htmlspecialchars($it['hits'], ENT_QUOTES, 'UTF-8') . '</span>';
                }
                $metaHtml = !empty($metaBits) ? '<div class="pg-catlist-meta">' . implode(' · ', $metaBits) . '</div>' : '';

                if ($preset === 'accordion') {
                    $itemsOut .= '<details class="pg-catlist-item pg-catlist-item--accordion" data-catlist-search="' . $searchKey . '">'
                        . '<summary class="pg-catlist-acc-head">'
                        . '<div class="pg-catlist-acc-left">' . $numBadge . $iconBox . '<span class="pg-catlist-title">' . $titEsc . '</span>' . $badgeHtml . '</div>'
                        . '<span class="pg-catlist-acc-chevron" aria-hidden="true">▾</span>'
                        . '</summary>'
                        . '<div class="pg-catlist-acc-body">'
                        . ($descEsc !== '' ? '<p class="pg-catlist-desc">' . $descEsc . '</p>' : '')
                        . $metaHtml
                        . '<a href="' . $hrefEsc . '" class="pg-catlist-btn">' . $btnText . ' <span aria-hidden="true">→</span></a>'
                        . '</div>'
                        . '</details>';
                } elseif ($preset === 'manual') {
                    $itemsOut .= '<article class="pg-catlist-item pg-catlist-item--manual" data-catlist-search="' . $searchKey . '">'
                        . '<div class="pg-catlist-manual-lead">' . $numBadge . $iconBox . '</div>'
                        . '<div class="pg-catlist-manual-main">'
                        . '<div class="pg-catlist-title-row"><h3 class="pg-catlist-title"><a href="' . $hrefEsc . '">' . $titEsc . '</a></h3>' . $badgeHtml . '</div>'
                        . ($descEsc !== '' ? '<p class="pg-catlist-desc">' . $descEsc . '</p>' : '')
                        . $metaHtml
                        . '</div>'
                        . ($showBtn ? '<div class="pg-catlist-manual-act"><a href="' . $hrefEsc . '" class="pg-catlist-btn">' . $btnText . ' <span aria-hidden="true">→</span></a></div>' : '')
                        . '</article>';
                } elseif ($preset === 'table') {
                    $itemsOut .= '<tr class="pg-catlist-item pg-catlist-tr" data-catlist-search="' . $searchKey . '">'
                        . '<td class="pg-catlist-td-main">'
                        . '<div class="pg-catlist-title-row">' . $numBadge . $iconBox . '<a href="' . $hrefEsc . '" class="pg-catlist-title-link">' . $titEsc . '</a>' . $badgeHtml . '</div>'
                        . ($descEsc !== '' ? '<p class="pg-catlist-desc">' . $descEsc . '</p>' : '')
                        . '</td>'
                        . ($showDate ? '<td class="pg-catlist-td-meta">' . htmlspecialchars($it['date'], ENT_QUOTES, 'UTF-8') . '</td>' : '')
                        . ($showAuthor ? '<td class="pg-catlist-td-meta">' . htmlspecialchars($it['author'], ENT_QUOTES, 'UTF-8') . '</td>' : '')
                        . ($showHits ? '<td class="pg-catlist-td-meta">' . htmlspecialchars($it['hits'], ENT_QUOTES, 'UTF-8') . '</td>' : '')
                        . ($showBtn ? '<td class="pg-catlist-td-act"><a href="' . $hrefEsc . '" class="pg-catlist-btn">' . $btnText . ' →</a></td>' : '')
                        . '</tr>';
                } else {
                    // Preset 'cards' (Tarjetas de documentación)
                    $itemsOut .= '<article class="pg-catlist-item pg-catlist-card" data-catlist-search="' . $searchKey . '">'
                        . '<div class="pg-catlist-card__top">' . $numBadge . $iconBox . $badgeHtml . '</div>'
                        . '<h3 class="pg-catlist-title"><a href="' . $hrefEsc . '">' . $titEsc . '</a></h3>'
                        . ($descEsc !== '' ? '<p class="pg-catlist-desc">' . $descEsc . '</p>' : '')
                        . $metaHtml
                        . ($showBtn ? '<div class="pg-catlist-card__foot"><a href="' . $hrefEsc . '" class="pg-catlist-btn">' . $btnText . ' <span aria-hidden="true">→</span></a></div>' : '')
                        . '</article>';
                }
            }

            if ($preset === 'table') {
                $bodyContainer = '<div class="pg-catlist-table-wrap"><table class="pg-catlist-table"><thead><tr>'
                    . '<th>Título / Descripción</th>'
                    . ($showDate ? '<th>Fecha</th>' : '')
                    . ($showAuthor ? '<th>Autor</th>' : '')
                    . ($showHits ? '<th>Visitas</th>' : '')
                    . ($showBtn ? '<th></th>' : '')
                    . '</tr></thead><tbody>' . $itemsOut . '</tbody></table></div>';
            } elseif ($preset === 'cards') {
                $bodyContainer = '<div class="pg-catlist-grid pg-catlist-cols-' . $cols . '">' . $itemsOut . '</div>';
            } else {
                $bodyContainer = '<div class="pg-catlist-stack">' . $itemsOut . '</div>';
            }

            $wrapperHtml = '<div class="pg-catlist-wrapper pg-catlist-preset--' . $preset . '" id="pg-catlist-root">'
                . $searchBarHtml
                . $bodyContainer
                . '</div>';

            $updatedCat = str_replace($tableHtml, $wrapperHtml, $catBlock);
            return substr_replace($body, $updatedCat, $catPos, strlen($catBlock));
        } catch (\Throwable $e) {
        }
        return $body;
    }

    private function normalizeSiteAssetUrl(string $raw): string
    {
        $raw = trim(html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($raw === '') {
            return '';
        }
        $raw   = str_replace('\\/', '/', $raw);
        $clean = preg_replace('/#joomlaImage:.*$/i', '', $raw) ?? $raw;
        $clean = trim(explode('#', $clean)[0], " \t\n\r\"'");
        if ($clean === '') {
            return '';
        }
        if (str_starts_with($clean, 'http://') || str_starts_with($clean, 'https://') || str_starts_with($clean, '//') || str_starts_with($clean, 'data:')) {
            return $clean;
        }
        while (str_starts_with($clean, './')) {
            $clean = substr($clean, 2);
        }
        $prefix = rtrim(Uri::root(true), '/');
        if (str_starts_with($clean, '/')) {
            if ($prefix !== '' && !str_starts_with($clean, $prefix . '/')) {
                return $prefix . $clean;
            }
            return $clean;
        }
        return ($prefix !== '' ? $prefix . '/' : '/') . ltrim($clean, '/');
    }

    private function extractImagePathFromAnyValue(mixed $val): string
    {
        if (is_string($val)) {
            $trim = trim($val);
            if ($trim === '') {
                return '';
            }
            if (($trim[0] === '{' || $trim[0] === '[') && ($dec = json_decode($trim, true)) && is_array($dec)) {
                return $this->extractImagePathFromAnyValue($dec);
            }
            if (preg_match('#(?:^|/|[a-z0-9_-])[^"\'\s<>]+\.(?:jpg|jpeg|png|webp|gif|svg|avif)(?:[#?][^"\'\s<>]*)?$#i', $trim) === 1) {
                return $this->normalizeSiteAssetUrl($trim);
            }
            return '';
        }
        if (is_array($val)) {
            foreach (['medium', 'large', 'small', 'thumbnail', 'original', 'imagefile', 'image', 'url', 'src', 'path'] as $prefK) {
                if (!empty($val[$prefK])) {
                    $found = $this->extractImagePathFromAnyValue($val[$prefK]);
                    if ($found !== '') {
                        return $found;
                    }
                }
            }
            foreach ($val as $subV) {
                $found = $this->extractImagePathFromAnyValue($subV);
                if ($found !== '') {
                    return $found;
                }
            }
        }
        return '';
    }

    private function getCustomFieldImagesByArticleId(): array
    {
        static $cfMap = null;
        if (is_array($cfMap)) {
            return $cfMap;
        }
        $cfMap = [];
        try {
            $db = $this->getDatabase();
            if (!$db) {
                return $cfMap;
            }
            $q = $db->getQuery(true)
                ->select(['v.item_id', 'v.value'])
                ->from('#__fields_values AS v')
                ->join('INNER', '#__fields AS f ON f.id = v.field_id')
                ->where('f.context = ' . $db->quote('com_content.article'))
                ->where('f.state = 1');
            $db->setQuery($q);
            $rows = $db->loadAssocList() ?: [];
            foreach ($rows as $r) {
                $iid = (int) ($r['item_id'] ?? 0);
                if ($iid <= 0 || !empty($cfMap[$iid])) {
                    continue;
                }
                $img = $this->extractImagePathFromAnyValue((string) ($r['value'] ?? ''));
                if ($img !== '') {
                    $cfMap[$iid] = $img;
                }
            }
        } catch (\Throwable $e) {
        }
        return $cfMap;
    }

    private function resolveArticleImageSet(array $r): array
    {
        $id    = (int) ($r['id'] ?? 0);
        $alias = trim((string) ($r['alias'] ?? ''));
        $title = trim((string) ($r['title'] ?? ''));
        $att   = json_decode((string) ($r['attribs'] ?? '{}'), true) ?: [];
        $imgs  = json_decode((string) ($r['images'] ?? '{}'), true) ?: [];
        $pgVal = $att['pg_blog_images'] ?? null;
        if (is_string($pgVal) && $pgVal !== '') {
            $pgVal = json_decode($pgVal, true) ?: [];
        }

        $variants = ['small' => '', 'thumbnail' => '', 'medium' => '', 'large' => '', 'fallback' => ''];
        if (is_array($pgVal) && !empty($pgVal)) {
            foreach (['small', 'thumbnail', 'medium', 'large', 'original'] as $vk) {
                if (!empty($pgVal[$vk])) {
                    $norm = $this->normalizeSiteAssetUrl((string) $pgVal[$vk]);
                    if ($norm !== '') {
                        if ($vk === 'original') {
                            $variants['fallback'] = $norm;
                        } else {
                            $variants[$vk] = $norm;
                        }
                    }
                }
            }
        }

        $primaryRaw = $variants['medium'] ?: ($variants['large'] ?: ($variants['small'] ?: $variants['fallback']));

        // 2. Campos estándar de Joomla (#__content.images) y atributos de plantilla (#__content.attribs)
        if ($primaryRaw === '') {
            $stdCandidates = [
                (string) ($imgs['image_intro'] ?? ''),
                (string) ($imgs['image_fulltext'] ?? ''),
                (string) ($att['helix_ultimate_image'] ?? ''),
            ];
            foreach ($stdCandidates as $cand) {
                $norm = $this->normalizeSiteAssetUrl($cand);
                if ($norm !== '') {
                    $primaryRaw = $norm;
                    break;
                }
            }
        }
        if ($primaryRaw === '' && is_array($att)) {
            $primaryRaw = $this->extractImagePathFromAnyValue($att);
        }

        // 3. Campos personalizados de Joomla (#__fields_values)
        if ($primaryRaw === '' && $id > 0) {
            $cfImages = $this->getCustomFieldImagesByArticleId();
            if (!empty($cfImages[$id])) {
                $primaryRaw = $cfImages[$id];
            }
        }

        // 4. Primera imagen incrustada en introtext / fulltext (src, data-src, srcset)
        if ($primaryRaw === '') {
            $htmlBody = (string) ($r['introtext'] ?? '') . ' ' . (string) ($r['fulltext'] ?? '');
            if (preg_match('#<img\b[^>]*\b(?:src|data-src|data-lazy-src)=(["\'])(?!data:)(.*?)\1#i', $htmlBody, $mBodyImg) === 1) {
                $primaryRaw = $this->normalizeSiteAssetUrl((string) $mBodyImg[2]);
            }
        }

        // 5. Búsqueda en carpeta images/pg_blog por alias/título
        if ($primaryRaw === '') {
            $diskRel = $this->matchDiskBlogImage($alias, $title);
            if ($diskRel !== '') {
                $primaryRaw = $this->normalizeSiteAssetUrl($diskRel);
            }
        }

        if ($primaryRaw !== '') {
            if ($variants['fallback'] === '') {
                $variants['fallback'] = $primaryRaw;
            }
            foreach (['small', 'thumbnail', 'medium', 'large'] as $vk) {
                if ($variants[$vk] === '') {
                    $variants[$vk] = $variants['fallback'];
                }
            }
        }

        $fullRaw = $variants['large'] ?: $this->normalizeSiteAssetUrl((string) ($imgs['image_fulltext'] ?? ''));
        if ($fullRaw === '') {
            $fullRaw = $primaryRaw;
        }
        $variants['full_article'] = $fullRaw;

        return $variants;
    }

    private function buildSlidingPanelHtml(bool $isAdmin = false, bool $isEditorOpen = false): string
    {
        $curUri     = Uri::getInstance();
        $curUri->setVar('pg_studio_open', '1');
        $studioHref = htmlspecialchars($curUri->toString(), ENT_QUOTES, 'UTF-8');
        $logoUrl    = htmlspecialchars(rtrim(Uri::root(true), '/') . '/media/plg_system_pg_framework/images/pg-logo.svg', ENT_QUOTES, 'UTF-8');

        $side       = (string) $this->params->get('sliding_panel_side', 'right') === 'left' ? 'left' : 'right';
        $topPct     = max(10, min(90, (int) $this->params->get('sliding_panel_top', 46)));
        $handleBg   = htmlspecialchars((string) ($this->params->get('sliding_panel_handle_color', '#43658B') ?: '#43658B'), ENT_QUOTES, 'UTF-8');
        $panelBg    = htmlspecialchars((string) ($this->params->get('sliding_panel_bg_color', '#0f172a') ?: '#0f172a'), ENT_QUOTES, 'UTF-8');
        $panelTxt   = htmlspecialchars((string) ($this->params->get('sliding_panel_text_color', '#f8fafc') ?: '#f8fafc'), ENT_QUOTES, 'UTF-8');
        $accentCol  = htmlspecialchars((string) ($this->params->get('sliding_panel_accent_color', '#43658B') ?: '#43658B'), ENT_QUOTES, 'UTF-8');
        $panelTitle = htmlspecialchars(trim((string) $this->params->get('sliding_panel_title', 'Panel Deslizante')) ?: 'Panel Deslizante', ENT_QUOTES, 'UTF-8');

        $itemsHtml = '';
        if ($isAdmin && (int) $this->params->get('sliding_panel_show_studio', 1) === 1 && (int) $this->params->get('enable_visual_editor', 1) === 1) {
            $itemsHtml .= '<a href="' . $studioHref . '" class="pg-sliding-item">'
                . '<span class="pg-sliding-item__badge" style="background:' . $accentCol . '"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true" class="pg-sliding-badge-svg"><rect width="24" height="24" rx="6" fill="#43658B"/><text x="12" y="16.5" text-anchor="middle" fill="#ffffff" font-family="system-ui,-apple-system,Segoe UI,sans-serif" font-size="11.5" font-weight="900" letter-spacing="-0.5">PG</text></svg></span>'
                . '<span>' . ($isEditorOpen ? 'PG Studio (Activo)' : 'PG Studio') . '</span>'
                . '</a>';
        }

        $modPositions = ['pg-panel-deslizante'];
        $extraPos     = trim((string) $this->params->get('sliding_panel_module_pos', ''));
        if ($extraPos !== '' && $extraPos !== 'pg-panel-deslizante') {
            $modPositions[] = $extraPos;
        }
        $modulesHtml = '';
        foreach ($modPositions as $mPos) {
            foreach (ModuleHelper::getModules($mPos) as $sMod) {
                $modulesHtml .= ModuleHelper::renderModule($sMod, ['style' => 'html5']);
            }
        }
        if ($modulesHtml !== '') {
            $itemsHtml .= '<div class="pg-sliding-modules">' . $modulesHtml . '</div>';
        }

        if ($itemsHtml === '') {
            return '';
        }

        $styleVars = '--pg-slide-top:' . $topPct . '%;--pg-slide-handle-bg:' . $handleBg . ';--pg-slide-bg:' . $panelBg . ';--pg-slide-text:' . $panelTxt . ';--pg-slide-accent:' . $accentCol . ';';
        return "
" . '<aside class="pg-sliding-dock pg-sliding-dock--' . $side . '" id="pg-sliding-dock" style="' . $styleVars . '" aria-label="Panel deslizante">'
            . '<div class="pg-sliding-tray" id="pg-sliding-tray">'
            . '<div class="pg-sliding-tray__title">' . $panelTitle . '</div>'
            . $itemsHtml
            . '</div>'
            . '<button type="button" class="pg-sliding-handle" id="pg-sliding-handle" aria-label="Abrir panel deslizante" aria-expanded="false"></button>'
            . '</aside>';
    }


    private function injectRelatedArticlesBlock(string $body): string
    {
        try {
            if ((int) $this->params->get('blog_related_enable', 0) !== 1) {
                return $body;
            }
            $app    = $this->getApplication();
            $input  = $app->getInput();
            $option = $input->getCmd('option', '');
            $view   = $input->getCmd('view', '');

            $layout = $input->getCmd('layout', '');
            $isArticleView = ($option === 'com_content' && $view === 'article')
                || (preg_match('#<body\b[^>]*\bclass=(["\'])[^"\']*\bview-article\b[^"\']*\1#i', $body) === 1);

            $hasListTable = (preg_match('#<table\b[^>]*\bclass=(["\'])[^"\']*\b(?:com-content-category__table|category)\b[^"\']*\1#i', $body) === 1)
                || str_contains($body, 'id="pg-catlist-root"');
            $hasBlogMarkup = (preg_match('#<(?:div|section)\b[^>]*\bclass=(["\'])[^"\']*\b(?:com-content-category-blog|blog-featured|com-content-featured)\b[^"\']*\1#i', $body) === 1)
                || str_contains($body, 'id="pg-blog-rows-container"');

            $isListView = !$isArticleView && $option === 'com_content' && $view === 'category' && $layout !== 'blog' && ($hasListTable || !$hasBlogMarkup);
            $isBlogView = !$isArticleView && !$isListView && (
                ($option === 'com_content' && ($view === 'featured' || $view === 'articles' || ($view === 'category' && ($layout === 'blog' || $hasBlogMarkup))))
                || $hasBlogMarkup
            );

            $showInArt  = (int) $this->params->get('blog_related_in_article', 1) === 1;
            $showInBlog = (int) $this->params->get('blog_related_in_blog', 0) === 1;
            $showInList = (int) $this->params->get('blog_related_in_list', 0) === 1;

            if (($isArticleView && !$showInArt)
                || ($isBlogView && !$showInBlog)
                || ($isListView && !$showInList)
                || (!$isArticleView && !$isBlogView && !$isListView)
            ) {
                return $body;
            }

            $db = $this->getDatabase();
            if (!$db) {
                return $body;
            }

            $source = (string) $this->params->get('blog_related_source', 'related_cat');
            $count  = max(1, min(12, (int) $this->params->get('blog_related_count', 3)));
            $cols   = max(1, min(4, (int) $this->params->get('blog_related_cols', 3)));
            $title  = trim((string) $this->params->get('blog_related_title', '')) ?: match ($source) {
                'featured' => 'Artículos Destacados',
                'popular'  => 'Artículos Más Leídos',
                'latest'   => 'Últimas Publicaciones',
                default    => 'Artículos Relacionados',
            };
            $showImg     = (int) $this->params->get('blog_related_show_img', 1) === 1;
            $showDate    = (int) $this->params->get('blog_related_show_date', 1) === 1;
            $showExcerpt = (int) $this->params->get('blog_related_show_excerpt', 0) === 1;

            $curArtId = $isArticleView ? $input->getInt('id', 0) : 0;
            $curCatId = 0;
            if ($curArtId > 0) {
                $qc = $db->getQuery(true)->select('catid')->from('#__content')->where('id = ' . $curArtId);
                $db->setQuery($qc);
                $curCatId = (int) ($db->loadResult() ?: 0);
            } elseif ($isBlogView) {
                $curCatId = $input->getInt('id', 0);
            }

            $q = $db->getQuery(true)
                ->select(['a.id', 'a.title', 'a.alias', 'a.catid', 'a.language', 'a.images', 'a.attribs', 'a.introtext', 'a.fulltext', 'a.publish_up', 'a.hits', 'a.featured', 'c.title AS category_title'])
                ->from('#__content AS a')
                ->join('LEFT', '#__categories AS c ON c.id = a.catid')
                ->where('a.state = 1');

            if ($curArtId > 0) {
                $q->where('a.id != ' . $curArtId);
            }

            if ($source === 'featured') {
                $q->where('a.featured = 1')->order('a.publish_up DESC, a.id DESC');
            } elseif ($source === 'popular') {
                $q->order('a.hits DESC, a.publish_up DESC');
            } elseif ($source === 'related_cat' && $curCatId > 0) {
                $q->where('a.catid = ' . $curCatId)->order('a.publish_up DESC, a.id DESC');
            } elseif ($source === 'related_tags' && $curArtId > 0) {
                $qt = $db->getQuery(true)->select('tag_id')->from('#__contentitem_tag_map')
                    ->where('type_alias = ' . $db->quote('com_content.article'))
                    ->where('content_item_id = ' . $curArtId);
                $db->setQuery($qt);
                $tagIds = array_map('intval', $db->loadColumn() ?: []);
                if (!empty($tagIds)) {
                    $q->join('INNER', '#__contentitem_tag_map AS tm ON tm.content_item_id = a.id AND tm.type_alias = ' . $db->quote('com_content.article'))
                        ->where('tm.tag_id IN (' . implode(',', $tagIds) . ')')
                        ->group('a.id')
                        ->order('COUNT(tm.tag_id) DESC, a.publish_up DESC');
                } elseif ($curCatId > 0) {
                    $q->where('a.catid = ' . $curCatId)->order('a.publish_up DESC, a.id DESC');
                } else {
                    $q->order('a.publish_up DESC, a.id DESC');
                }
            } else {
                $q->order('a.publish_up DESC, a.id DESC');
            }

            $db->setQuery($q, 0, $count);
            $items = $db->loadAssocList() ?: [];

            // Fallback si no hay suficientes resultados en categoría/destacados
            if (empty($items)) {
                $qFb = $db->getQuery(true)
                    ->select(['a.id', 'a.title', 'a.alias', 'a.catid', 'a.language', 'a.images', 'a.attribs', 'a.introtext', 'a.fulltext', 'a.publish_up', 'c.title AS category_title'])
                    ->from('#__content AS a')
                    ->join('LEFT', '#__categories AS c ON c.id = a.catid')
                    ->where('a.state = 1')
                    ->order('a.publish_up DESC, a.id DESC');
                if ($curArtId > 0) {
                    $qFb->where('a.id != ' . $curArtId);
                }
                $db->setQuery($qFb, 0, $count);
                $items = $db->loadAssocList() ?: [];
            }

            if (empty($items)) {
                return $body;
            }

            $cardsHtml = '';
            foreach ($items as $it) {
                $slug   = (int) $it['id'] . ':' . (string) ($it['alias'] ?? '');
                $href   = Route::_(\Joomla\Component\Content\Site\Helper\RouteHelper::getArticleRoute($slug, (int) ($it['catid'] ?? 0), (string) ($it['language'] ?? '*')));
                $titEsc = htmlspecialchars((string) ($it['title'] ?? ''), ENT_QUOTES, 'UTF-8');
                $catEsc = htmlspecialchars((string) ($it['category_title'] ?? ''), ENT_QUOTES, 'UTF-8');
                $imgSet = $this->resolveArticleImageSet($it);
                $imgSrc = (string) ($imgSet['medium'] ?: ($imgSet['small'] ?: $imgSet['fallback']));

                $relAttribs  = json_decode((string) ($it['attribs'] ?? '{}'), true) ?: [];
                $relBadgeCfg = SiteInspectorHelper::renderArticleBadgeFromAttribs($relAttribs);
                $relBadgeImg = (!empty($relBadgeCfg['html']) && in_array($relBadgeCfg['position'], ['top-left', 'top-right', 'bottom-left', 'bottom-right'], true)) ? $relBadgeCfg['html'] : '';
                $relBadgeTit = (!empty($relBadgeCfg['html']) && $relBadgeImg === '') ? $relBadgeCfg['html'] : '';
                $mediaHtml = ($showImg && $imgSrc !== '')
                    ? '<div class="pg-related-card__media-wrap" style="position:relative">' . $relBadgeImg . '<a href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '" class="pg-related-card__media"><img src="' . htmlspecialchars($imgSrc, ENT_QUOTES, 'UTF-8') . '" alt="' . $titEsc . '" loading="lazy" /></a></div>'
                    : $relBadgeImg;

                $metaParts = [];
                if ($catEsc !== '') {
                    $metaParts[] = '<span class="pg-related-card__cat">' . $catEsc . '</span>';
                }
                if ($showDate && !empty($it['publish_up'])) {
                    $metaParts[] = '<time>' . \Joomla\CMS\HTML\HTMLHelper::_('date', (string) $it['publish_up'], Text::_('DATE_FORMAT_LC3')) . '</time>';
                }
                $metaHtml = !empty($metaParts) ? '<div class="pg-related-card__meta">' . implode('', $metaParts) . '</div>' : '';

                $exHtml = '';
                if ($showExcerpt) {
                    $rawEx = trim(html_entity_decode(strip_tags((string) ($it['introtext'] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                    if (mb_strlen($rawEx) > 110) {
                        $rawEx = mb_substr($rawEx, 0, 107) . '…';
                    }
                    if ($rawEx !== '') {
                        $exHtml = '<p class="pg-related-card__excerpt">' . htmlspecialchars($rawEx, ENT_QUOTES, 'UTF-8') . '</p>';
                    }
                }

                $cardsHtml .= '<article class="pg-related-card">'
                    . $mediaHtml
                    . '<div class="pg-related-card__body">'
                    . $metaHtml
                    . $relBadgeTit . '<h3 class="pg-related-card__title"><a href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '">' . $titEsc . '</a></h3>'
                    . $exHtml
                    . '</div>'
                    . '</article>';
            }

            $sectionHtml = '<section class="pg-related-section" id="pg-related-articles" aria-label="' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '">'
                . '<div class="pg-related-section__head"><h2 class="pg-related-section__title">' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</h2></div>'
                . '<div class="pg-related-grid pg-related-cols-' . $cols . '">' . $cardsHtml . '</div>'
                . '</section>';

            if ($isArticleView) {
                $artBlock = $this->extractBalancedTag($body, '#<(div|article)\b[^>]*\bclass=(["\'])[^"\']*\b(?:com-content-article|item-page)\b[^"\']*\2[^>]*>#i');
                if ($artBlock !== '' && ($aPos = strpos($body, $artBlock)) !== false) {
                    $updatedArt = (string) preg_replace('#(</(?:div|article)>\s*)$#i', "
" . $sectionHtml . "
$1", $artBlock, 1);
                    return substr_replace($body, $updatedArt, $aPos, strlen($artBlock));
                }
            }

            if ($isBlogView || $isListView) {
                foreach (['com-content-category-blog', 'blog-featured', 'com-content-featured', 'com-content-category', 'com-content-articles', 'blog'] as $bCls) {
                    $candB = $this->extractBalancedTag($body, '#<(div|section)\b[^>]*\bclass=(["\'])[^"\']*\b' . $bCls . '\b[^"\']*\2[^>]*>#i');
                    if ($candB !== '' && stripos($candB, 'pg-header-bar') === false && ($bPos = strpos($body, $candB)) !== false) {
                        $updatedB = (string) preg_replace('#(</(?:div|section)>\s*)$#i', "
" . $sectionHtml . "
$1", $candB, 1);
                        return substr_replace($body, $updatedB, $bPos, strlen($candB));
                    }
                }
            }

            if (preg_match('#</main>#i', $body) === 1) {
                return (string) preg_replace('#(</main>)#i', "
" . $sectionHtml . "
$1", $body, 1);
            }
        } catch (\Throwable $e) {
        }
        return $body;
    }

    private function injectArticleReaderToolbar(string $body): string
    {
        try {
            if ((int) $this->params->get('article_reader_tools', 1) !== 1) {
                return $body;
            }
            $app    = $this->getApplication();
            $input  = $app->getInput();
            $option = $input->getCmd('option', '');
            $view   = $input->getCmd('view', '');
            $isArticleView = ($option === 'com_content' && $view === 'article')
                || (preg_match('#<body\b[^>]*\bclass=(["\'])[^"\']*\bview-article\b[^"\']*\1#i', $body) === 1);
            if (!$isArticleView || str_contains($body, 'id="pg-reader-toolbar"')) {
                return $body;
            }
            $artBlock = $this->extractBalancedTag($body, '#<(div|article)\b[^>]*\bclass=(["\'])[^"\']*\b(?:com-content-article|item-page)\b[^"\']*\2[^>]*>#i');
            if ($artBlock === '') {
                return $body;
            }
            $artPos = strpos($body, $artBlock);
            if ($artPos === false) {
                return $body;
            }

            $toolbarHtml = '<div class="pg-reader-toolbar" id="pg-reader-toolbar" role="region" aria-label="Opciones de lectura">'
                . '<span class="pg-reader-toolbar__label"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg><span>Lectura</span></span>'
                . '<div class="pg-reader-toolbar__controls">'
                . '<div class="pg-reader-group" role="group" aria-label="Tamaño de letra">'
                . '<button type="button" class="pg-reader-btn" data-r-size="sm" title="Letra pequeña">A-</button>'
                . '<button type="button" class="pg-reader-btn is-active" data-r-size="default" title="Letra normal">A</button>'
                . '<button type="button" class="pg-reader-btn" data-r-size="lg" title="Letra grande">A+</button>'
                . '<button type="button" class="pg-reader-btn" data-r-size="xl" title="Letra muy grande">A++</button>'
                . '</div>'
                . '<div class="pg-reader-group" role="group" aria-label="Grosor de letra">'
                . '<button type="button" class="pg-reader-btn is-active" data-r-weight="400" title="Peso normal">Normal</button>'
                . '<button type="button" class="pg-reader-btn" data-r-weight="500" title="Peso medio">Medio</button>'
                . '<button type="button" class="pg-reader-btn" data-r-weight="600" title="Negrita suave">Negrita</button>'
                . '</div>'
                . '<div class="pg-reader-group" role="group" aria-label="Modo de contraste">'
                . '<button type="button" class="pg-reader-btn is-active" data-r-theme="light" title="Fondo claro">Claro</button>'
                . '<button type="button" class="pg-reader-btn" data-r-theme="sepia" title="Fondo sepia">Sepia</button>'
                . '<button type="button" class="pg-reader-btn" data-r-theme="dark" title="Modo oscuro">Oscuro</button>'
                . '</div>'
                . '</div>'
                . '</div>';

            $updatedArt = preg_replace_callback(
                '#^(<(?:div|article)\b[^>]*\bclass=(["\']))([^"\']*)(\2[^>]*>)#i',
                static fn (array $m): string => $m[1] . trim($m[3] . ' pg-reader-scope') . $m[4],
                $artBlock,
                1
            ) ?? $artBlock;

            $pageHdr = $this->extractBalancedTag($updatedArt, '#<(div|header)\b[^>]*\bclass=(["\'])[^"\']*\bpage-header\b[^"\']*\2[^>]*>#i');
            if ($pageHdr !== '') {
                $updatedArt = str_replace($pageHdr, $pageHdr . "\n" . $toolbarHtml, $updatedArt);
            } else {
                $updatedArt = (string) preg_replace('#^(<(?:div|article)\b[^>]*>)#i', '$1' . "\n" . $toolbarHtml, $updatedArt, 1);
            }
            return substr_replace($body, $updatedArt, $artPos, strlen($artBlock));
        } catch (\Throwable $e) {
        }
        return $body;
    }

    private function ensureFullArticleImageVisible(string $body): string
    {
        try {
            $app    = $this->getApplication();
            $input  = $app->getInput();
            $option = $input->getCmd('option', '');
            $view   = $input->getCmd('view', '');

            $prefix        = rtrim(Uri::root(true), '/');
            $isArticleView = ($option === 'com_content' && $view === 'article')
                || (preg_match('#<body\b[^>]*\bclass=(["\'])[^"\']*\bview-article\b[^"\']*\1#i', $body) === 1);
            if (!$isArticleView) {
                return $body;
            }

            $db = $this->getDatabase();
            if (!$db) {
                return $body;
            }

            $artId = $input->getInt('id', 0);
            $row   = null;
            if ($artId > 0) {
                $q = $db->getQuery(true)
                    ->select($db->quoteName(['id', 'title', 'alias', 'images', 'attribs', 'introtext', 'fulltext']))
                    ->from('#__content')
                    ->where($db->quoteName('id') . ' = ' . (int) $artId);
                $db->setQuery($q);
                $row = $db->loadAssoc();
            }
            if (!is_array($row)) {
                $pathOnly = (string) parse_url(Uri::getInstance()->toString(), PHP_URL_PATH);
                $slugSeg  = preg_replace('/^\d+-/', '', preg_replace('/\.html$/i', '', basename($pathOnly)) ?? '') ?? '';
                if ($slugSeg !== '') {
                    $q2 = $db->getQuery(true)
                        ->select($db->quoteName(['id', 'title', 'alias', 'images', 'attribs', 'introtext', 'fulltext']))
                        ->from('#__content')
                        ->where($db->quoteName('alias') . ' = ' . $db->quote($slugSeg));
                    $db->setQuery($q2);
                    $row = $db->loadAssoc();
                }
            }
            if (!is_array($row)) {
                return $body;
            }

            $imgSet   = $this->resolveArticleImageSet($row);
            $resolved = (string) ($imgSet['full_article'] ?? '');
            if ($resolved === '') {
                return $body;
            }

            $artBlock = $this->extractBalancedTag($body, '#<(div|article)\b[^>]*\bclass=(["\'])[^"\']*\b(?:com-content-article|item-page)\b[^"\']*\2[^>]*>#i');
            if ($artBlock === '') {
                return $body;
            }
            $artPos = strpos($body, $artBlock);
            if ($artPos === false) {
                return $body;
            }

            // Si ya existe .item-image, asegurarse de que su <img> apunta a una URL válida
            if (preg_match('#<(?:figure|div)\b[^>]*\bclass=(["\'])[^"\']*\b(?:item-image|article-full-image)\b[^"\']*\1[^>]*>.*?</(?:figure|div)>#is', $artBlock, $figM) === 1) {
                $figHtml  = $figM[0];
                $needsFix = true;
                if (preg_match('#<img\b[^>]*\bsrc=(["\'])([^"\']+)\\1#i', $figHtml, $imgM) === 1) {
                    $curSrc = trim($imgM[2]);
                    if ($curSrc !== '' && !str_starts_with($curSrc, 'data:')) {
                        $relCheck = rawurldecode(ltrim((string) parse_url($curSrc, PHP_URL_PATH), '/'));
                        if ($prefix !== '' && str_starts_with('/' . $relCheck, $prefix . '/')) {
                            $relCheck = ltrim(substr('/' . $relCheck, strlen($prefix)), '/');
                        }
                        if (str_starts_with($curSrc, 'http') || is_file(JPATH_ROOT . '/' . $relCheck)) {
                            $needsFix = false;
                        }
                    }
                }
                if ($needsFix) {
                    $fixedFig   = (string) preg_replace('#(<img\b[^>]*\bsrc=)(["\'])[^"\']*\2#i', '$1"' . htmlspecialchars($resolved, ENT_QUOTES, 'UTF-8') . '"', $figHtml, 1);
                    $updatedArt = str_replace($figHtml, $fixedFig, $artBlock);
                    return substr_replace($body, $updatedArt, $artPos, strlen($artBlock));
                }
                return $body;
            }

            // Si el artículo completo no tiene aún ninguna imagen principal renderizada, inyectarla tras .page-header
            $altEsc  = htmlspecialchars((string) ($row['title'] ?? ''), ENT_QUOTES, 'UTF-8');
            $srcEsc  = htmlspecialchars($resolved, ENT_QUOTES, 'UTF-8');
            $figHtml = '<figure class="item-image pg-injected-article-img"><img src="' . $srcEsc . '" alt="' . $altEsc . '" loading="eager" /></figure>';

            $pageHdr = $this->extractBalancedTag($artBlock, '#<(div|header)\b[^>]*\bclass=(["\'])[^"\']*\bpage-header\b[^"\']*\2[^>]*>#i');
            if ($pageHdr !== '') {
                $updatedArt = str_replace($pageHdr, $pageHdr . "\n" . $figHtml, $artBlock);
            } else {
                $updatedArt = (string) preg_replace('#^(<(?:div|article)\b[^>]*>)#i', '$1' . "\n" . $figHtml, $artBlock, 1);
            }
            return substr_replace($body, $updatedArt, $artPos, strlen($artBlock));
        } catch (\Throwable $e) {
        }
        return $body;
    }

    private function injectPgBlogImagesIntoNativeBlog(string $body): string
    {
        try {
            $app  = $this->getApplication();
            $view = $app->getInput()->getCmd('view', '');
            if (preg_match('#<body\b[^>]*\bclass=(["\'])[^"\']*\b(?:com-pgbuilder|com-sppagebuilder|com-pgdownloads)\b[^"\']*\1#i', $body) === 1) {
                return $body;
            }
            if ($view === 'article' || preg_match('#<body\b[^>]*\bclass=(["\'])[^"\']*\bview-article\b[^"\']*\1#i', $body) === 1) {
                $artIdB = $app->getInput()->getInt('id', 0);
                if ($artIdB > 0 && ($dbB = $this->getDatabase())) {
                    $qB = $dbB->getQuery(true)->select('attribs')->from('#__content')->where('id = ' . $artIdB);
                    $dbB->setQuery($qB);
                    $attB  = json_decode((string) ($dbB->loadResult() ?: '{}'), true) ?: [];
                    $bArt  = SiteInspectorHelper::renderArticleBadgeFromAttribs($attB);
                    if (!empty($bArt['html']) && !str_contains($body, 'pg-article-badge')) {
                        $bH   = $bArt['html'];
                        $bP   = (string) ($bArt['position'] ?? 'top-left');
                        $artB = $this->extractBalancedTag($body, '#<(div|article)\b[^>]*\bclass=(["\'])[^"\']*\b(?:com-content-article|item-page)\b[^"\']*\2[^>]*>#i');
                        if ($artB !== '' && ($pArt = strpos($body, $artB)) !== false) {
                            $updArtB = $artB;
                            if (in_array($bP, ['top-left', 'top-right', 'bottom-left', 'bottom-right'], true)
                                && preg_match('#<(?:figure|div)\b[^>]*\bclass=(["\'])[^"\']*\b(?:item-image|pg-injected-article-img)\b[^"\']*\1[^>]*>#i', $updArtB) === 1
                            ) {
                                $updArtB = (string) preg_replace('#(<(?:figure|div)\b[^>]*\bclass=(["\'])[^"\']*\b(?:item-image|pg-injected-article-img)\b[^"\']*\2[^>]*>)#i', '$1' . $bH, $updArtB, 1);
                            } elseif ($bP === 'inline-title') {
                                $updArtB = (string) preg_replace('#(</h1\s*>)#i', ' ' . $bH . '$1', $updArtB, 1);
                            } elseif ($bP === 'below-title') {
                                $updArtB = (string) preg_replace('#(</h1\s*>)#i', '$1' . $bH, $updArtB, 1);
                            } else {
                                $updArtB = (string) preg_replace('#(<h1\b[^>]*>)#i', $bH . '$1', $updArtB, 1);
                            }
                            $body = substr_replace($body, $updArtB, $pArt, strlen($artB));
                        }
                    }
                }
                return $body;
            }
            $db = $this->getDatabase();
            if (!$db) {
                return $body;
            }
            $q = $db->getQuery(true)
                ->select($db->quoteName(['id', 'title', 'alias', 'images', 'attribs', 'introtext', 'fulltext']))
                ->from('#__content')
                ->order($db->quoteName('id') . ' DESC');
            $db->setQuery($q);
            $rows = $db->loadAssocList() ?: [];
            if (empty($rows)) {
                return $body;
            }

            $imgById        = [];
            $imgByAlias     = [];
            $imgByTitle     = [];
            $variantsById   = [];
            $variantsBySlug = [];
            $badgeById      = [];
            $badgeByAlias   = [];
            $badgeByTitle   = [];

            foreach ($rows as $r) {
                $id       = (int) ($r['id'] ?? 0);
                $alias    = strtolower(trim((string) ($r['alias'] ?? '')));
                $title    = trim((string) ($r['title'] ?? ''));
                $vSet     = $this->resolveArticleImageSet($r);
                $attR     = json_decode((string) ($r['attribs'] ?? '{}'), true) ?: [];
                $bInfo    = SiteInspectorHelper::renderArticleBadgeFromAttribs($attR);
                if (!empty($bInfo['html'])) {
                    if ($id > 0) { $badgeById[$id] = $bInfo; }
                    if ($alias !== '') { $badgeByAlias[$alias] = $bInfo; }
                    if ($title !== '') { $cleanTitB = preg_replace('/\s+/u', ' ', mb_strtolower($title)) ?? mb_strtolower($title); $badgeByTitle[$cleanTitB] = $bInfo; }
                }
                $resolved = (string) ($vSet['fallback'] ?? '');

                if ($resolved !== '') {
                    if ($id > 0) {
                        $imgById[$id]      = $resolved;
                        $variantsById[$id] = $vSet;
                    }
                    if ($alias !== '') {
                        $imgByAlias[$alias]      = $resolved;
                        $variantsBySlug[$alias]  = $vSet;
                    }
                    if ($title !== '') {
                        $cleanTit = preg_replace('/\s+/u', ' ', mb_strtolower($title)) ?? mb_strtolower($title);
                        $imgByTitle[$cleanTit] = $resolved;
                    }
                }
            }
            if (empty($imgById) && empty($imgByAlias) && empty($imgByTitle) && empty($badgeById) && empty($badgeByAlias) && empty($badgeByTitle)) {
                return $body;
            }

            $scanCardOff = 0;
            $cardGuard   = 0;
            while ($cardGuard++ < 150 && ($cardFull = $this->extractBalancedTag(substr($body, $scanCardOff), '#<(article|div|li)\b[^>]*\bclass=(["\'])[^"\']*\b(?:com-content-category-blog__item|com-content-featured__item|blog-item|leading-\d+|sppb-addon-article|mod-articles-category-item|mod-articles-item|article-item|post-item)\b[^"\']*\2[^>]*>#i')) !== '') {
                $cardPos = strpos($body, $cardFull, $scanCardOff);
                if ($cardPos === false) {
                    break;
                }
                if (preg_match('#^(<(?:article|div|li)\b[^>]*>)(.*)(</(?:article|div|li)>)$#is', $cardFull, $cParts) !== 1) {
                    $scanCardOff = $cardPos + strlen($cardFull);
                    continue;
                }
                $openTag   = $cParts[1];
                $itemInner = $cParts[2];
                $closeTag  = $cParts[3];

                $hasImg = (preg_match('#<img\b[^>]*\bsrc=(["\'])(?!data:)(?!\s*\1)[^"\']+\1#i', $itemInner) === 1 && stripos($itemInner, 'avatar') === false);
                $matchedImg  = '';
                $matchedAid  = 0;
                $matchedSlug = '';

                if (preg_match('#/(\d+)-[a-z0-9_-]+#i', $itemInner, $idM) === 1 || preg_match('#[?&]id=(\d+)#i', $itemInner, $idM) === 1) {
                    $aid = (int) $idM[1];
                    if (!empty($imgById[$aid])) {
                        $matchedImg = $imgById[$aid];
                        $matchedAid = $aid;
                    }
                }
                if ($matchedImg === '' && preg_match_all('#href=(["\'])([^"\']+)\1#i', $itemInner, $hrefAll)) {
                    foreach ($hrefAll[2] as $candHref) {
                        $pathOnly = (string) parse_url($candHref, PHP_URL_PATH);
                        $lastSeg  = strtolower(trim(basename($pathOnly)));
                        $lastSeg  = preg_replace('/\.html$/i', '', $lastSeg) ?? $lastSeg;
                        $noIdSeg  = preg_replace('/^\d+-/', '', $lastSeg) ?? $lastSeg;
                        if ($lastSeg !== '' && !empty($imgByAlias[$lastSeg])) {
                            $matchedImg  = $imgByAlias[$lastSeg];
                            $matchedSlug = $lastSeg;
                            break;
                        }
                        if ($noIdSeg !== '' && !empty($imgByAlias[$noIdSeg])) {
                            $matchedImg  = $imgByAlias[$noIdSeg];
                            $matchedSlug = $noIdSeg;
                            break;
                        }
                    }
                }
                $cleanH = '';
                if (preg_match('#<h[1-6]\b[^>]*>(.*?)</h[1-6]>#is', $itemInner, $hMatch) === 1) {
                    $cleanH = preg_replace('/\s+/u', ' ', mb_strtolower(trim(html_entity_decode(strip_tags($hMatch[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8')))) ?? '';
                    if ($matchedImg === '' && $cleanH !== '' && !empty($imgByTitle[$cleanH])) {
                        $matchedImg = $imgByTitle[$cleanH];
                    }
                }
                $matchedBadge = ($matchedAid > 0 && !empty($badgeById[$matchedAid]))
                    ? $badgeById[$matchedAid]
                    : (($matchedSlug !== '' && !empty($badgeByAlias[$matchedSlug]))
                        ? $badgeByAlias[$matchedSlug]
                        : (($cleanH !== '' && !empty($badgeByTitle[$cleanH])) ? $badgeByTitle[$cleanH] : null));

                if ($matchedImg === '' && empty($matchedBadge)) {
                    $scanCardOff = $cardPos + strlen($cardFull);
                    continue;
                }
                if ($matchedImg !== '' && !$hasImg) {
                    $articleHref = '';
                    if (preg_match('#<h[1-4]\b[^>]*>\s*<a\b[^>]*href=(["\'])(.*?)\1#is', $itemInner, $hHrefM) === 1) {
                        $articleHref = (string) $hHrefM[2];
                    } elseif (preg_match('#<a\b[^>]*href=(["\'])(.*?)\1#i', $itemInner, $hrefM) === 1) {
                        $articleHref = (string) $hrefM[2];
                    }
                    $imgTag    = '<img src="' . htmlspecialchars($matchedImg, ENT_QUOTES, 'UTF-8') . '" alt="" loading="lazy" />';
                    $fig       = '<figure class="item-image pg-injected-blog-img">'
                        . ($articleHref !== '' ? '<a href="' . htmlspecialchars($articleHref, ENT_QUOTES, 'UTF-8') . '">' . $imgTag . '</a>' : $imgTag)
                        . '</figure>';
                    $itemInner = $fig . $itemInner;
                }

                if (is_array($matchedBadge) && !empty($matchedBadge['html']) && !str_contains($itemInner, 'pg-article-badge')) {
                    $bHtml = $matchedBadge['html'];
                    $bPos  = (string) ($matchedBadge['position'] ?? 'top-left');
                    if (in_array($bPos, ['top-left', 'top-right', 'bottom-left', 'bottom-right'], true)) {
                        if (preg_match('#<(?:figure|div)\b[^>]*\bclass=(["\'])[^"\']*\b(?:item-image|pg-injected-blog-img)\b[^"\']*\1[^>]*>#i', $itemInner) === 1) {
                            $itemInner = (string) preg_replace(
                                '#(<(?:figure|div)\b[^>]*\bclass=(["\'])[^"\']*\b(?:item-image|pg-injected-blog-img)\b[^"\']*\2[^>]*>)#i',
                                '$1' . $bHtml,
                                $itemInner,
                                1
                            );
                        } else {
                            $itemInner = $bHtml . $itemInner;
                        }
                    } elseif ($bPos === 'above-title') {
                        if (preg_match('#<div\b[^>]*\bclass=(["\'])[^"\']*\bpage-header\b[^"\']*\1[^>]*>#i', $itemInner) === 1) {
                            $itemInner = (string) preg_replace('#(<div\b[^>]*\bclass=(["\'])[^"\']*\bpage-header\b[^"\']*\2[^>]*>)#i', $bHtml . '$1', $itemInner, 1);
                        } else {
                            $itemInner = (string) preg_replace('#(<h[1-4]\b[^>]*>)#i', $bHtml . '$1', $itemInner, 1);
                        }
                    } elseif ($bPos === 'inline-title') {
                        $itemInner = (string) preg_replace('#(</h[1-4]>)#i', ' ' . $bHtml . '$1', $itemInner, 1);
                    } else {
                        if (preg_match('#<div\b[^>]*\bclass=(["\'])[^"\']*\bpage-header\b[^"\']*\1[^>]*>.*?</div>#is', $itemInner) === 1) {
                            $itemInner = (string) preg_replace('#(<div\b[^>]*\bclass=(["\'])[^"\']*\bpage-header\b[^"\']*\2[^>]*>.*?</div>)#is', '$1' . $bHtml, $itemInner, 1);
                        } else {
                            $itemInner = (string) preg_replace('#(</h[1-4]>)#i', '$1' . $bHtml, $itemInner, 1);
                        }
                    }
                }

                if ($matchedImg !== '') {
                    $vData = ($matchedAid > 0 && !empty($variantsById[$matchedAid]))
                        ? $variantsById[$matchedAid]
                        : (($matchedSlug !== '' && !empty($variantsBySlug[$matchedSlug])) ? $variantsBySlug[$matchedSlug] : ['fallback' => $matchedImg]);
                    $dataAttrs = '';
                    foreach (['small', 'thumbnail', 'medium', 'large', 'fallback'] as $dk) {
                        $dVal = $vData[$dk] ?? ($vData['fallback'] ?? $matchedImg);
                        if ($dVal !== '') {
                            $dataAttrs .= ' data-img-' . $dk . '="' . htmlspecialchars($dVal, ENT_QUOTES, 'UTF-8') . '"';
                        }
                    }
                    if ($dataAttrs !== '' && !str_contains($openTag, 'data-img-fallback=')) {
                        $openTag = rtrim(substr($openTag, 0, -1)) . $dataAttrs . '>';
                    }
                }
                $rebuiltCard = $openTag . $itemInner . $closeTag;
                $body        = substr_replace($body, $rebuiltCard, $cardPos, strlen($cardFull));
                $scanCardOff = $cardPos + strlen($rebuiltCard);
            }
        } catch (\Throwable $e) {
        }
        return $body;
    }

    
    
    private function renderUnrenderedLayoutPositions(string $body): string
    {
        $raw = (string) $this->params->get('layout_builder_json', '[]');
        $db = $this->getDatabase();
        if (($raw === '' || $raw === '[]') && $db) {
            try {
                $pq = $db->getQuery(true)
                    ->select($db->quoteName('params'))
                    ->from($db->quoteName('#__extensions'))
                    ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                    ->where($db->quoteName('folder') . ' = ' . $db->quote('system'))
                    ->where($db->quoteName('element') . ' = ' . $db->quote('pg_framework'));
                $db->setQuery($pq);
                $paramsJson = (string) $db->loadResult();
                if ($paramsJson !== '') {
                    $pArr = json_decode($paramsJson, true);
                    if (is_array($pArr) && !empty($pArr['layout_builder_json'])) {
                        $raw = (string) $pArr['layout_builder_json'];
                    }
                }
            } catch (\Throwable $e) {
            }
        }
        $rows = json_decode($raw, true);
        if (!is_array($rows)) {
            $rows = [];
        }
        $positions = $this->collectCustomGridPositions();
        if (empty($positions) && !empty($rows)) {
            foreach ($rows as $row) {
                if (!is_array($row) || empty($row['columns']) || !is_array($row['columns'])) {
                    continue;
                }
                foreach ($row['columns'] as $col) {
                    if (!is_array($col)) {
                        continue;
                    }
                    $pos = trim((string) ($col['position'] ?? ''));
                    if ($pos !== '' && !in_array($pos, $positions, true)) {
                        $positions[] = $pos;
                    }
                }
            }
        }
        if (empty($positions) && preg_match('#data-pg-layout-positions="([^"]+)"#i', $body, $pm)) {
            $positions = array_filter(array_map('trim', explode(',', html_entity_decode($pm[1], ENT_QUOTES, 'UTF-8'))));
        }
        $corePositions = [
            'component', 'debug', 'banner', 'menu', 'search', 'footer',
            'topbar-left', 'topbar-right', 'footer-1', 'footer-2',
            'breadcrumbs', 'sidebar-left', 'sidebar-right',
            'top-a', 'top-b', 'top-c', 'top-d',
            'bottom-a', 'bottom-b', 'bottom-c', 'bottom-d',
            'main-top', 'main-bottom', 'pg-panel-deslizante',
        ];
        $bodyOnly = preg_match('#<body\b[^>]*>(.*)</body>#is', $body, $bm) ? (string) $bm[1] : $body;
        $renderedChunks = [];
        $seenPositions = [];
        try {
            $app = Factory::getApplication();
            $doc = method_exists($app, 'getDocument') ? $app->getDocument() : null;
            $docRenderer = ($doc && method_exists($doc, 'loadRenderer')) ? $doc->loadRenderer('modules') : null;
            $user = method_exists($app, 'getIdentity') ? $app->getIdentity() : null;
            $levels = ($user && method_exists($user, 'getAuthorisedViewLevels')) ? $user->getAuthorisedViewLevels() : [1];
            $langTag = method_exists($app, 'getLanguage') ? (string) $app->getLanguage()->getTag() : '*';

            $renderPosHtml = function (string $clean, int $preferredModId = 0) use ($corePositions, $bodyOnly, $db, $docRenderer, $levels, $langTag): string {
                if ($clean === '' || in_array($clean, $corePositions, true)) {
                    return '';
                }
                if (str_contains($bodyOnly, 'data-pg-pos="' . $clean . '"')) {
                    return '';
                }
                $inner = '';
                if ($docRenderer) {
                    $rendered = (string) $docRenderer->render($clean, ['style' => 'html5'], null);
                    if (trim($rendered) !== '') {
                        $inner = $rendered;
                    }
                }
                if (trim($inner) === '') {
                    $mods = \Joomla\CMS\Helper\ModuleHelper::getModules($clean);
                    if (!empty($mods)) {
                        foreach ($mods as $mod) {
                            $inner .= \Joomla\CMS\Helper\ModuleHelper::renderModule($mod, ['style' => 'html5']);
                        }
                    }
                }
                if (trim($inner) === '' && $db) {
                    $q = $db->getQuery(true)
                        ->select($db->quoteName(['id', 'title', 'note', 'content', 'module', 'position', 'params', 'showtitle', 'access', 'language']))
                        ->from($db->quoteName('#__modules'))
                        ->where($db->quoteName('client_id') . ' = 0')
                        ->where($db->quoteName('published') . ' = 1')
                        ->where($db->quoteName('position') . ' = ' . $db->quote($clean))
                        ->order($db->quoteName('ordering') . ' ASC');
                    $db->setQuery($q);
                    $rowsMod = $db->loadObjectList() ?: [];
                    foreach ($rowsMod as $rowMod) {
                        $modLang = (string) ($rowMod->language ?? '*');
                        if ($modLang !== '*' && $langTag !== '*' && $modLang !== $langTag) {
                            continue;
                        }
                        if (!empty($levels) && !in_array((int) ($rowMod->access ?? 1), $levels, true)) {
                            continue;
                        }
                        $modObj = new \stdClass();
                        $modObj->id = (int) $rowMod->id;
                        $modObj->title = (string) $rowMod->title;
                        $modObj->note = (string) ($rowMod->note ?? '');
                        $modObj->content = (string) ($rowMod->content ?? '');
                        $modObj->module = (string) $rowMod->module;
                        $modObj->position = (string) $rowMod->position;
                        $modObj->params = (string) $rowMod->params;
                        $modObj->menuid = 0;
                        $modObj->name = '';
                        $modObj->style = 'html5';
                        $modObj->showtitle = (int) ($rowMod->showtitle ?? 1);
                        $renderedMod = (string) \Joomla\CMS\Helper\ModuleHelper::renderModule($modObj, ['style' => 'html5']);
                        if (trim($renderedMod) === '' && (string) $rowMod->module === 'mod_custom') {
                            $titleHtml = ((int) $rowMod->showtitle === 1) ? '<h3 class="pg-mod-title">' . htmlspecialchars((string) $rowMod->title, ENT_QUOTES, 'UTF-8') . '</h3>' : '';
                            $renderedMod = '<div class="mod-custom custom">' . $titleHtml . (string) $rowMod->content . '</div>';
                        }
                        $inner .= $renderedMod;
                    }
                }
                if (trim($inner) === '' && $preferredModId > 0 && $db) {
                    $q = $db->getQuery(true)
                        ->select($db->quoteName(['id', 'title', 'note', 'content', 'module', 'position', 'params', 'showtitle']))
                        ->from($db->quoteName('#__modules'))
                        ->where($db->quoteName('client_id') . ' = 0')
                        ->where($db->quoteName('published') . ' = 1')
                        ->where($db->quoteName('id') . ' = ' . (int) $preferredModId);
                    $db->setQuery($q);
                    $rowMod = $db->loadObject();
                    if ($rowMod) {
                        $modObj = new \stdClass();
                        $modObj->id = (int) $rowMod->id;
                        $modObj->title = (string) $rowMod->title;
                        $modObj->note = (string) ($rowMod->note ?? '');
                        $modObj->content = (string) ($rowMod->content ?? '');
                        $modObj->module = (string) $rowMod->module;
                        $modObj->position = (string) $rowMod->position;
                        $modObj->params = (string) $rowMod->params;
                        $modObj->menuid = 0;
                        $modObj->name = '';
                        $modObj->style = 'html5';
                        $modObj->showtitle = (int) ($rowMod->showtitle ?? 1);
                        $renderedMod = (string) \Joomla\CMS\Helper\ModuleHelper::renderModule($modObj, ['style' => 'html5']);
                        if (trim($renderedMod) === '' && (string) $rowMod->module === 'mod_custom') {
                            $titleHtml = ((int) $rowMod->showtitle === 1) ? '<h3 class="pg-mod-title">' . htmlspecialchars((string) $rowMod->title, ENT_QUOTES, 'UTF-8') . '</h3>' : '';
                            $renderedMod = '<div class="mod-custom custom">' . $titleHtml . (string) $rowMod->content . '</div>';
                        }
                        $inner = $renderedMod;
                    }
                }
                return trim($inner);
            };

            foreach ($rows as $rIdx => $row) {
                if (!is_array($row) || (int) $rIdx < 10 || empty($row['columns']) || !is_array($row['columns'])) {
                    continue;
                }
                $colsHtml = '';
                $hasAnyCustom = false;
                $colsSpec = explode('+', (string) ($row['cols'] ?? '12'));
                foreach ($row['columns'] as $cIdx => $col) {
                    if (!is_array($col)) {
                        continue;
                    }
                    $rawPos = trim((string) ($col['position'] ?? ''));
                    $cleanPos = preg_replace('/[^a-zA-Z0-9_-]/', '', $rawPos);
                    if ($cleanPos === '' || in_array($cleanPos, $corePositions, true)) {
                        continue;
                    }
                    $prefModId = (int) ($col['moduleId'] ?? 0);
                    $innerCol = $renderPosHtml($cleanPos, $prefModId);
                    if ($innerCol === '') {
                        continue;
                    }
                    $hasAnyCustom = true;
                    $seenPositions[] = $cleanPos;
                    $span = (int) ($colsSpec[$cIdx] ?? 12);
                    $span = max(1, min(12, $span));
                    $align = htmlspecialchars((string) ($col['textAlign'] ?? 'left'), ENT_QUOTES, 'UTF-8');
                    $safePos = htmlspecialchars($cleanPos, ENT_QUOTES, 'UTF-8');
                    $colsHtml .= '<div class="pg-col pg-col-' . $span . ' pg-pos-' . $safePos . '" data-pg-pos="' . $safePos . '" style="text-align:' . $align . '">' . $innerCol . '</div>';
                }
                if ($hasAnyCustom && $colsHtml !== '') {
                    $rowName = htmlspecialchars((string) ($row['name'] ?? 'Custom Row'), ENT_QUOTES, 'UTF-8');
                    $containerCls = ((string) ($row['container'] ?? 'container') === 'container-fluid') ? 'container-fluid' : 'pg-container';
                    $bg = htmlspecialchars((string) ($row['bg'] ?? '#ffffff'), ENT_QUOTES, 'UTF-8');
                    $txt = htmlspecialchars((string) ($row['textColor'] ?? '#1e293b'), ENT_QUOTES, 'UTF-8');
                    $pt = (int) ($row['padTop'] ?? 24);
                    $pb = (int) ($row['padBottom'] ?? 24);
                    $renderedChunks[] = '<section class="pg-section pg-custom-row" data-pg-row="' . $rowName . '" style="background:' . $bg . ';color:' . $txt . ';padding:' . $pt . 'px 0 ' . $pb . 'px 0"><div class="' . $containerCls . '"><div class="pg-row">' . $colsHtml . '</div></div></section>';
                }
            }

            foreach ($positions as $pos) {
                $clean = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $pos);
                if ($clean === '' || in_array($clean, $corePositions, true) || in_array($clean, $seenPositions, true)) {
                    continue;
                }
                $seenPositions[] = $clean;
                $inner = $renderPosHtml($clean, 0);
                if ($inner !== '') {
                    $safe = htmlspecialchars($clean, ENT_QUOTES, 'UTF-8');
                    $renderedChunks[] = '<section class="pg-section pg-custom-pos pg-pos-' . $safe . '" data-pg-pos="' . $safe . '"><div class="pg-container">' . $inner . '</div></section>';
                }
            }
        } catch (\Throwable $e) {
            return $body;
        }
        if (empty($renderedChunks)) {
            return $body;
        }
        $cssFix = '<style>.pg-custom-row .pg-row{display:flex;flex-wrap:wrap;gap:24px;align-items:flex-start}.pg-custom-row .pg-col{flex:1 1 0;min-width:260px}</style>';
        $injection = "\n" . $cssFix . "\n" . implode("\n", $renderedChunks) . "\n";
        if (preg_match('#<footer\b[^>]*id="pg-site-footer"[^>]*>#i', $body) === 1) {
            $body = (string) preg_replace('#(<footer\b[^>]*id="pg-site-footer"[^>]*>)#i', $injection . '$1', $body, 1);
        } elseif (stripos($body, '</body>') !== false) {
            $body = (string) preg_replace('#(</body>)#i', $injection . '$1', $body, 1);
        }
        return $body;
    }

    
    private function syncPositionsToChildTemplate(array $positions): void
    {
        if (empty($positions)) {
            return;
        }
        try {
            $tpl = method_exists($this, 'getActiveSiteTemplate') ? (string) $this->getActiveSiteTemplate() : '';
            if ($tpl === '') {
                $app = Factory::getApplication();
                $tpl = (string) $app->getTemplate();
            }
            if ($tpl === '' || strtolower($tpl) === 'cassiopeia' || strtolower($tpl) === 'atum') {
                return;
            }
            $tplDir = JPATH_SITE . '/templates/' . basename($tpl);
            $xmlFile = $tplDir . '/templateDetails.xml';
            if (!is_file($xmlFile) || !is_writable($xmlFile)) {
                return;
            }
            $xmlRaw = (string) file_get_contents($xmlFile);
            $dom = new \DOMDocument('1.0', 'utf-8');
            $dom->preserveWhiteSpace = false;
            $dom->formatOutput = true;
            if (@$dom->loadXML($xmlRaw) === false) {
                return;
            }
            $root = $dom->documentElement;
            if (!$root) {
                return;
            }
            $parentNodes = $root->getElementsByTagName('parent');
            $isChild = ($parentNodes->length > 0) || str_contains(strtolower($tpl), 'child');
            if (!$isChild) {
                return;
            }
            $posNodes = $root->getElementsByTagName('positions');
            $positionsEl = $posNodes->length > 0 ? $posNodes->item(0) : null;
            if (!$positionsEl) {
                $positionsEl = $dom->createElement('positions');
                $root->appendChild($positionsEl);
            }
            $existing = [];
            foreach ($positionsEl->getElementsByTagName('position') as $pNode) {
                $existing[] = trim((string) $pNode->textContent);
            }
            $added = false;
            foreach ($positions as $pos) {
                $clean = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $pos);
                if ($clean === '' || in_array($clean, ['component', 'debug'], true) || in_array($clean, $existing, true)) {
                    continue;
                }
                $el = $dom->createElement('position', $clean);
                $positionsEl->appendChild($el);
                $existing[] = $clean;
                $added = true;
            }
            if ($added) {
                $bakXml = $xmlFile . '.pg-bak';
                if (!is_file($bakXml)) {
                    @copy($xmlFile, $bakXml);
                }
                $savedXml = $dom->saveXML();
                if (is_string($savedXml) && $savedXml !== '') {
                    @file_put_contents($xmlFile, $savedXml, LOCK_EX);
                }
            }
            $indexFile = $tplDir . '/index.php';
            if (is_file($indexFile) && is_writable($indexFile)) {
                $idxContent = (string) file_get_contents($indexFile);
                $startTag = '<!-- PG_FRAMEWORK_POSITIONS_START -->';
                $endTag   = '<!-- PG_FRAMEWORK_POSITIONS_END -->';
                $lines = [];
                foreach ($existing as $clean) {
                    if ($clean === '' || in_array($clean, ['component', 'debug', 'banner', 'menu', 'search', 'footer', 'topbar-left', 'topbar-right', 'footer-1', 'footer-2', 'breadcrumbs', 'sidebar-left', 'sidebar-right', 'top-a', 'top-b', 'bottom-a', 'bottom-b', 'main-top', 'main-bottom', 'pg-panel-deslizante'], true)) {
                        continue;
                    }
                    $lines[] = '<?php if ($this->countModules(\'' . $clean . '\', true)) : ?><div class="pg-auto-pos pg-pos-' . $clean . '"><jdoc:include type="modules" name="' . $clean . '" style="html5" /></div><?php endif; ?>';
                }
                if (!empty($lines)) {
                    $block = $startTag . "\n" . implode("\n", $lines) . "\n" . $endTag;
                    if (str_contains($idxContent, $startTag) && str_contains($idxContent, $endTag)) {
                        $newIdx = (string) preg_replace(
                            '#' . preg_quote($startTag, '#') . '.*?' . preg_quote($endTag, '#') . '#s',
                            $block,
                            $idxContent,
                            1
                        );
                    } elseif (stripos($idxContent, '</body>') !== false) {
                        $newIdx = (string) preg_replace('#</body>#i', $block . "\n</body>", $idxContent, 1);
                    } else {
                        $newIdx = $idxContent;
                    }
                    if ($newIdx !== $idxContent) {
                        $bakIdx = $indexFile . '.pg-bak';
                        if (!is_file($bakIdx)) {
                            @copy($indexFile, $bakIdx);
                        }
                        @file_put_contents($indexFile, $newIdx, LOCK_EX);
                    }
                }
            }
        } catch (\Throwable $e) {
        }
    }

    private function collectCustomGridPositions(): array
    {
        $raw = (string) $this->params->get('layout_builder_json', '[]');
        $rows = json_decode($raw, true);
        if (!is_array($rows)) {
            return [];
        }
        $positions = [];
        foreach ($rows as $row) {
            if (!is_array($row) || empty($row['columns']) || !is_array($row['columns'])) {
                continue;
            }
            foreach ($row['columns'] as $col) {
                if (!is_array($col)) {
                    continue;
                }
                $pos = trim((string) ($col['position'] ?? ''));
                if ($pos !== '' && !in_array($pos, $positions, true)) {
                    $positions[] = $pos;
                }
                $bpos = trim((string) ($col['bottomPosition'] ?? ''));
                if ($bpos !== '' && !in_array($bpos, $positions, true)) {
                    $positions[] = $bpos;
                }
            }
        }
        return $positions;
    }

    
    private function getCustomLayoutPositionsJson(): string
    {
        return (string) json_encode($this->collectCustomGridPositions(), JSON_UNESCAPED_UNICODE);
    }

    private function applyCustomGridLayout(string $body): string
    {
        $rows = json_decode((string) $this->params->get('layout_builder_json', '[]'), true);
        if (!is_array($rows) || empty($rows)) {
            return $body;
        }
        $componentHtml = '';
        if (preg_match('#<main\b[^>]*>.*?</main>#is', $body, $mainMatch) === 1) {
            $componentHtml = $mainMatch[0];
        } else {
            return $body;
        }

        $sectionsHtml = '';
        foreach ($rows as $idx => $row) {
            if (!is_array($row)) {
                continue;
            }
            $tag      = in_array($row['htmlTag'] ?? 'section', ['section', 'header', 'main', 'footer', 'div'], true) ? $row['htmlTag'] : 'section';
            $secClass = 'pg-section pg-section-' . ($idx + 1) . (!empty($row['cssClass']) ? ' ' . htmlspecialchars((string) $row['cssClass'], ENT_QUOTES, 'UTF-8') : '');
            $idAttr   = !empty($row['cssId']) ? ' id="' . htmlspecialchars((string) $row['cssId'], ENT_QUOTES, 'UTF-8') . '"' : '';
            $contMode = (string) ($row['container'] ?? 'container');
            $contCls  = $contMode === 'container' ? 'pg-container' : ($contMode === 'container-fluid' ? 'container-fluid' : 'pg-raw-wrap');
            $fracs    = explode('+', (string) ($row['cols'] ?? '12'));
            $cols     = is_array($row['columns'] ?? null) ? $row['columns'] : [];

            $colsMarkup = '';
            foreach ($fracs as $cIdx => $fr) {
                $colCfg   = $cols[$cIdx] ?? ['contentType' => 'position', 'position' => 'top-a'];
                $colClass = 'pg-col pg-section-' . ($idx + 1) . '-col-' . ($cIdx + 1) . ' pg-span-' . max(1, min(12, (int) $fr));
                if (!empty($colCfg['cssClass'])) {
                    $colClass .= ' ' . htmlspecialchars((string) $colCfg['cssClass'], ENT_QUOTES, 'UTF-8');
                }
                $cType    = (string) ($colCfg['contentType'] ?? 'position');
                $innerCol = '';
                if ($cType === 'component') {
                    $topPos = trim((string) ($colCfg['position'] ?? ''));
                    $botPos = trim((string) ($colCfg['bottomPosition'] ?? ''));
                    $topOut = '';
                    $botOut = '';
                    if ($topPos !== '') {
                        foreach (ModuleHelper::getModules($topPos) as $tMod) {
                            $topOut .= ModuleHelper::renderModule($tMod, ['style' => 'html5']);
                        }
                    }
                    if ($botPos !== '') {
                        foreach (ModuleHelper::getModules($botPos) as $bMod) {
                            $botOut .= ModuleHelper::renderModule($bMod, ['style' => 'html5']);
                        }
                    }
                    $innerCol = ($topOut !== '' ? '<div class="pg-main-top">' . $topOut . '</div>' : '')
                        . $componentHtml
                        . ($botOut !== '' ? '<div class="pg-main-bottom">' . $botOut . '</div>' : '');
                } elseif ($cType === 'module_id' && !empty($colCfg['moduleId'])) {
                    $innerCol = SiteInspectorHelper::renderModuleById((int) $colCfg['moduleId']);
                } elseif ($cType === 'logo') {
                    $siteName = htmlspecialchars((string) $this->getApplication()->get('sitename', 'Site'), ENT_QUOTES, 'UTF-8');
                    $homeHref = htmlspecialchars(rtrim(Uri::root(true), '/') . '/', ENT_QUOTES, 'UTF-8');
                    $lImg     = trim((string) $this->params->get('logo_image', ''));
                    $lTxt     = trim((string) $this->params->get('logo_text', ''));
                    if ((string) $this->params->get('logo_type', 'image') === 'image' && $lImg !== '') {
                        $lSrc     = (str_starts_with($lImg, 'http') || str_starts_with($lImg, '/')) ? $lImg : (rtrim(Uri::root(true), '/') . '/' . ltrim($lImg, '/'));
                        $innerCol = '<a class="pg-header-logo" href="' . $homeHref . '"><img src="' . htmlspecialchars($lSrc, ENT_QUOTES, 'UTF-8') . '" alt="' . $siteName . '" class="pg-custom-logo-img" /></a>';
                    } else {
                        $innerCol = '<a class="pg-header-logo" href="' . $homeHref . '"><span class="pg-brand-text">' . htmlspecialchars($lTxt !== '' ? $lTxt : $siteName, ENT_QUOTES, 'UTF-8') . '</span></a>';
                    }
                } elseif ($cType === 'menu') {
                    $menuUl = $this->extractBalancedTag($body, '#<(ul)\b(?![^>]*\b(?:pg-toc-nav|pg-doc|pg-docs|nav-pills|nav-tabs|pg-article-toc)\b)[^>]*\bclass=(["\'])[^"\']*\b(?:mod-menu|navbar-nav)\b[^"\']*\2[^>]*>#i');
                    $innerCol = $menuUl !== '' ? ('<nav class="pg-header-nav-wrap" aria-label="Menú">' . $menuUl . '</nav>') : '';
                } elseif ($cType === 'copyright') {
                    $rawCopy  = (string) $this->params->get('footer_copyright_text', '© {year} Todos los derechos reservados.');
                    $innerCol = '<div class="pg-copyright-block">' . str_replace('{year}', date('Y'), $rawCopy) . '</div>';
                } elseif ($cType === 'contact') {
                    $parts = [];
                    if ($ph = trim((string) $this->params->get('contact_phone', ''))) {
                        $parts[] = '<span>' . htmlspecialchars($ph, ENT_QUOTES, 'UTF-8') . '</span>';
                    }
                    if ($em = trim((string) $this->params->get('contact_email', ''))) {
                        $parts[] = '<a href="mailto:' . htmlspecialchars($em, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($em, ENT_QUOTES, 'UTF-8') . '</a>';
                    }
                    $innerCol = '<div class="pg-contact-block">' . implode(' · ', $parts) . '</div>';
                } else {
                    $pos = trim((string) ($colCfg['position'] ?? ''));
                    if ($pos !== '') {
                        foreach (ModuleHelper::getModules($pos) as $mod) {
                            $innerCol .= ModuleHelper::renderModule($mod, ['style' => 'html5']);
                        }
                    }
                }
                $colsMarkup .= "<div class=\"{$colClass}\">{$innerCol}</div>";
            }
            $sectionsHtml .= "<{$tag}{$idAttr} class=\"{$secClass}\"><div class=\"{$contCls}\"><div class=\"pg-12-grid pg-section-" . ($idx + 1) . "-grid\">{$colsMarkup}</div></div></{$tag}>\n";
        }
        foreach (['container-sidebar-left', 'container-sidebar-right'] as $sbDupCls) {
            if (($sbBlock = $this->extractBalancedTag($body, '#<(div|aside)\b[^>]*\bclass=(["\'])[^"\']*\b' . $sbDupCls . '\b[^"\']*\2[^>]*>#i')) !== '') {
                $body = str_replace($sbBlock, '', $body);
            }
        }
        
        $hasCustomHeader = false;
        $hasCustomFooter = false;
        foreach ($rows as $rCheck) {
            if (!is_array($rCheck)) continue;
            $tChk = strtolower((string) ($rCheck['htmlTag'] ?? 'section'));
            $nChk = strtolower((string) ($rCheck['name'] ?? ''));
            if ($tChk === 'header' || str_contains($nChk, 'header')) $hasCustomHeader = true;
            if ($tChk === 'footer' || str_contains($nChk, 'footer')) $hasCustomFooter = true;
        }
        $sectionsHtml = (string) preg_replace(
            '#(<header\b[^>]*>.*?</header>)\s*<header\b[^>]*>.*?</header>#is',
            '$1',
            $sectionsHtml
        );
        $body = (string) preg_replace('#<main\b[^>]*>.*?</main>#is', $sectionsHtml, $body, 1);
        if ($hasCustomHeader) {
            // Eliminar cabeceras previas de plantilla/barra inyectada fuera de las filas de la rejilla
            $body = (string) preg_replace(
                '#<header\b(?![^>]*\b(?:pg-topbar|pg-section)\b)[^>]*>.*?</header>#is',
                '',
                $body
            );
            $body = (string) preg_replace(
                '#<div\b[^>]*class="[^"]*\bpg-header-bar\b[^"]*"[^>]*>.*?</div>\s*(?=<(?:section|div|main|footer)\b[^>]*class="[^"]*\bpg-section\b)#is',
                '',
                $body
            );
            // En las filas <header class="pg-section ..."> de la rejilla, conservar solo el primer bloque interno
            $body = (string) preg_replace_callback(
                '#(<header\b[^>]*class="[^"]*\bpg-section\b[^"]*"[^>]*>)(.*?)(</header>)#is',
                static function (array $m): string {
                    $inner = $m[2];
                    if (preg_match('#<div\b[^>]*class="[^"]*\bpg-header-bar\b[^"]*"[^>]*>.*?</div>#is', $inner, $barM) === 1) {
                        return $m[1] . $barM[0] . $m[3];
                    }
                    return $m[0];
                },
                $body
            );
        }
        if ($hasCustomFooter) {
            // Si la rejilla ya incluye filas de footer/copyright, eliminar el pie inyectado duplicado al final
            $body = (string) preg_replace(
                '#<footer\b[^>]*id="pg-site-footer"[^>]*>.*?</footer>#is',
                '',
                $body
            );
        }
        // Evitar que el bloque de copyright de la rejilla duplique a #pg-site-footer si ambos existen
        if (str_contains($body, 'id="pg-site-footer"') && preg_match('#<div\b[^>]*class="[^"]*\bpg-section-9\b[^"]*"[^>]*>.*?</div>#is', $body)) {
            $body = (string) preg_replace(
                '#<div\b[^>]*class="[^"]*\bpg-section-9\b[^"]*"[^>]*>.*?</div>\s*#is',
                '',
                $body,
                1
            );
        }
        return $body;
    }

    private function renderComingSoonPage(): string
    {
        $preset    = in_array($this->params->get('coming_soon_preset'), ['card', 'split', 'minimal', 'hero'], true)
            ? (string) $this->params->get('coming_soon_preset') : 'card';
        $t         = htmlspecialchars((string) $this->params->get('coming_soon_title', 'Próximamente'), ENT_QUOTES, 'UTF-8');
        $badge     = htmlspecialchars(trim((string) $this->params->get('coming_soon_badge', 'MUY PRONTO')), ENT_QUOTES, 'UTF-8');
        $c         = (string) $this->params->get('coming_soon_content', '<p>Estamos preparando la web.</p>');
        $d         = htmlspecialchars((string) $this->params->get('coming_soon_date', ''), ENT_QUOTES, 'UTF-8');
        $l         = trim((string) $this->params->get('coming_soon_logo', ''));
        $ls        = $l !== '' ? $this->normalizeSiteAssetUrl($l) : (rtrim(Uri::root(true), '/') . '/media/plg_system_pg_framework/images/pg-logo.svg');
        $b         = trim((string) $this->params->get('coming_soon_bg', ''));
        $bgImgUrl  = ($b !== '' && !str_starts_with($b, '#')) ? $this->normalizeSiteAssetUrl($b) : '';
        $pageBgCol = htmlspecialchars((string) ($this->params->get('coming_soon_page_bg', '#0f172a') ?: '#0f172a'), ENT_QUOTES, 'UTF-8');
        $cardBgCol = htmlspecialchars((string) ($this->params->get('coming_soon_card_bg', '#ffffff') ?: '#ffffff'), ENT_QUOTES, 'UTF-8');
        $txtCol    = htmlspecialchars((string) ($this->params->get('coming_soon_text_color', '#1e293b') ?: '#1e293b'), ENT_QUOTES, 'UTF-8');
        $accCol    = htmlspecialchars((string) ($this->params->get('coming_soon_accent_color', '') ?: $this->params->get('color_primary', '#43658B')), ENT_QUOTES, 'UTF-8');
        $radius    = max(0, min(48, (int) $this->params->get('coming_soon_radius', 18)));
        $overlayOp = max(0, min(90, (int) $this->params->get('coming_soon_overlay_opacity', 55))) / 100;

        $showLogo  = (int) $this->params->get('coming_soon_show_logo', 1) === 1;
        $showTitle = (int) $this->params->get('coming_soon_show_title', 1) === 1;
        $showCont  = (int) $this->params->get('coming_soon_show_content', 1) === 1;
        $showCount = (int) $this->params->get('coming_soon_show_countdown', 1) === 1 && $d !== '';
        $showSoc   = (int) $this->params->get('coming_soon_show_social', 0) === 1;

        $logoTag   = $showLogo ? '<img src="' . htmlspecialchars($ls, ENT_QUOTES, 'UTF-8') . '" alt="Logo" class="pg-cs-logo" />' : '';
        $badgeTag  = $badge !== '' ? '<span class="pg-cs-badge">' . $badge . '</span>' : '';
        $titleTag  = $showTitle ? '<h1>' . $t . '</h1>' : '';
        $contTag   = $showCont ? '<div class="pg-cs-text">' . $c . '</div>' : '';
        $countTag  = $showCount ? '<div id="pg-cs-countdown" class="pg-cs-countdown" data-target="' . $d . '"></div>' : '';

        $socHtml = '';
        if ($showSoc) {
            $stdMap = json_decode((string) $this->params->get('social_links_json', '{}'), true);
            if (is_array($stdMap)) {
                $links = [];
                foreach ($stdMap as $nk => $nu) {
                    $u = trim((string) $nu);
                    if ($u !== '' && $u !== '#') {
                        $links[] = '<a href="' . htmlspecialchars($u, ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener noreferrer">' . htmlspecialchars(ucfirst((string) $nk), ENT_QUOTES, 'UTF-8') . '</a>';
                    }
                }
                if (!empty($links)) {
                    $socHtml = '<div class="pg-cs-social">' . implode('', $links) . '</div>';
                }
            }
        }

        $bgCss = $bgImgUrl !== ''
            ? "background-color:{$pageBgCol};background-image:linear-gradient(rgba(15,23,42,{$overlayOp}),rgba(15,23,42,{$overlayOp})),url('" . htmlspecialchars($bgImgUrl, ENT_QUOTES, 'UTF-8') . "');background-size:cover;background-position:center;"
            : "background-color:{$pageBgCol};";

        $innerHtml = $logoTag . $badgeTag . $titleTag . $contTag . $countTag . $socHtml;

        if ($preset === 'split') {
            $splitImgCss = $bgImgUrl !== ''
                ? "background-image:url('" . htmlspecialchars($bgImgUrl, ENT_QUOTES, 'UTF-8') . "');"
                : "background:linear-gradient(135deg,{$accCol},#0f172a);";
            $bodyHtml = '<div class="pg-cs-split">'
                . '<div class="pg-cs-split__left">' . $innerHtml . '</div>'
                . '<div class="pg-cs-split__right" style="' . $splitImgCss . '"></div>'
                . '</div>';
        } elseif ($preset === 'hero') {
            $bodyHtml = '<main class="pg-cs-hero">' . $innerHtml . '</main>';
        } elseif ($preset === 'minimal') {
            $bodyHtml = '<main class="pg-cs-minimal">' . $innerHtml . '</main>';
        } else {
            $bodyHtml = '<main class="pg-cs-box">' . $innerHtml . '</main>';
        }

        return <<<HTML
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>{$t}</title>
<style>
*{box-sizing:border-box}
body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;font-family:system-ui,-apple-system,sans-serif;color:{$txtCol};{$bgCss}}
.pg-cs-logo{max-height:68px;width:auto;margin-bottom:1.25rem}
.pg-cs-badge{display:inline-block;padding:.3rem .85rem;border-radius:999px;background:color-mix(in srgb,{$accCol} 14%,transparent);color:{$accCol};font-size:.75rem;font-weight:800;letter-spacing:.08em;margin-bottom:.75rem}
h1{margin:0 0 1rem;font-size:clamp(1.85rem,4vw,2.75rem);line-height:1.15;color:{$txtCol}}
.pg-cs-text{font-size:1.06rem;line-height:1.65;opacity:.88;margin-bottom:1.75rem}
.pg-cs-countdown{display:flex;flex-wrap:wrap;justify-content:center;gap:.85rem;font-weight:800;font-size:1.45rem;color:{$accCol}}
.pg-cs-countdown span{background:color-mix(in srgb,{$accCol} 10%,{$cardBgCol});border:1px solid color-mix(in srgb,{$accCol} 22%,transparent);padding:.8rem 1.1rem;border-radius:calc({$radius}px * 0.65);min-width:74px;display:flex;flex-direction:column;align-items:center;gap:.2rem}
.pg-cs-countdown small{font-size:.68rem;text-transform:uppercase;letter-spacing:.06em;opacity:.75;font-weight:700}
.pg-cs-social{display:flex;flex-wrap:wrap;justify-content:center;gap:.65rem;margin-top:1.75rem}
.pg-cs-social a{padding:.45rem .9rem;border-radius:999px;border:1px solid color-mix(in srgb,{$txtCol} 22%,transparent);color:{$txtCol};text-decoration:none;font-size:.85rem;font-weight:600}
/* Preset 1: Card */
.pg-cs-box{max-width:640px;width:92%;background:{$cardBgCol};padding:3.25rem 2.25rem;border-radius:{$radius}px;text-align:center;box-shadow:0 24px 54px rgba(15,23,42,.22);border-top:4px solid {$accCol}}
/* Preset 2: Hero Fullscreen sin tarjeta */
.pg-cs-hero{max-width:780px;width:92%;padding:3rem 1.5rem;text-align:center;color:#ffffff}
.pg-cs-hero h1,.pg-cs-hero .pg-cs-text{color:#ffffff}
.pg-cs-hero .pg-cs-badge{background:rgba(255,255,255,.16);color:#ffffff}
.pg-cs-hero .pg-cs-countdown span{background:rgba(255,255,255,.12);backdrop-filter:blur(8px);border-color:rgba(255,255,255,.25);color:#ffffff}
/* Preset 3: Minimal Editorial */
.pg-cs-minimal{max-width:680px;width:92%;padding:3rem 1.5rem;text-align:left;border-left:5px solid {$accCol};padding-left:2rem}
.pg-cs-minimal .pg-cs-countdown,.pg-cs-minimal .pg-cs-social{justify-content:flex-start}
/* Preset 4: Split 50/50 */
.pg-cs-split{display:grid;grid-template-columns:1fr 1fr;width:100%;min-height:100vh;background:{$cardBgCol}}
.pg-cs-split__left{display:flex;flex-direction:column;justify-content:center;align-items:flex-start;text-align:left;padding:4rem clamp(2rem,6vw,5rem)}
.pg-cs-split__left .pg-cs-countdown,.pg-cs-split__left .pg-cs-social{justify-content:flex-start}
.pg-cs-split__right{background-size:cover;background-position:center;min-height:320px}
@media(max-width:860px){.pg-cs-split{grid-template-columns:1fr}.pg-cs-split__right{order:-1;min-height:240px}}
</style>
</head>
<body>
{$bodyHtml}
<script>
const el=document.getElementById('pg-cs-countdown');
if(el&&el.dataset.target){const t=new Date(el.dataset.target).getTime();const u=()=>{const d=t-Date.now();if(d<=0){el.innerHTML='<span>00<small>Días</small></span><span>00<small>Horas</small></span><span>00<small>Min</small></span><span>00<small>Seg</small></span>';return;}const days=Math.floor(d/86400000),hrs=Math.floor((d%86400000)/3600000),mins=Math.floor((d%3600000)/60000),secs=Math.floor((d%60000)/1000);el.innerHTML='<span>'+String(days).padStart(2,'0')+'<small>Días</small></span><span>'+String(hrs).padStart(2,'0')+'<small>Horas</small></span><span>'+String(mins).padStart(2,'0')+'<small>Min</small></span><span>'+String(secs).padStart(2,'0')+'<small>Seg</small></span>';};u();setInterval(u,1000);}
</script>
</body>
</html>
HTML;
    }

    private function renderMediaPicker(string $id, string $name, string $lbl, string $def): string
    {
        return '<div class="pg-field"><label data-i18n="' . $lbl . '">' . $def . '</label><div class="pg-media-picker" data-target-id="' . $id . '"><div class="pg-media-thumb-wrap"><img class="pg-media-preview" id="' . $id . '-preview" alt="" /><span class="pg-media-empty" data-i18n="no_image">Sin imagen</span></div><div class="pg-media-actions"><button type="button" class="pg-btn-media-open" data-open-media="' . $id . '" data-i18n="btn_pick_image">Elegir / Subir</button><button type="button" class="pg-btn-media-clear" data-clear-media="' . $id . '" data-i18n="btn_clear">Quitar</button></div><input type="hidden" name="params[' . $name . ']" id="' . $id . '" /></div></div>';
    }

    private function getVisualEditorHtml(string $tpl): string
    {
        $st = htmlspecialchars($tpl, ENT_QUOTES, 'UTF-8');
        $lu = htmlspecialchars(rtrim(Uri::root(true), '/') . '/media/plg_system_pg_framework/images/pg-logo.svg', ENT_QUOTES, 'UTF-8');
        $ph       = '<option value="">-- Ninguna --</option>';
        $phCopy   = '';
        foreach (SiteInspectorHelper::getTemplatePositions($tpl) as $p) {
            $cp = htmlspecialchars($p, ENT_QUOTES, 'UTF-8');
            $ph .= '<option value="' . $cp . '">' . $cp . '</option>';
            if (!in_array($p, ['footer', 'footer-1', 'footer-2', 'footer-center'], true)) {
                $phCopy .= '<option value="' . $cp . '">' . $cp . '</option>';
            }
        }
        $menuDataEditor  = $this->resolveDefaultMenuData();
        $selectedMenuEd  = (string) ($menuDataEditor['selectedMenu'] ?? 'mainmenu');
        $allMenuItemsEd  = (array) ($menuDataEditor['allMenuItems'] ?? []);
        $mh              = '';
        foreach ((array) ($menuDataEditor['menus'] ?? []) as $m) {
            $mt        = (string) ($m['menutype'] ?? '');
            $mtEsc     = htmlspecialchars($mt, ENT_QUOTES, 'UTF-8');
            $mlEsc     = htmlspecialchars((string) ($m['title'] ?? $mt), ENT_QUOTES, 'UTF-8');
            $selAttr   = ($mt === $selectedMenuEd) ? ' selected="selected"' : '';
            $itemsJson = htmlspecialchars(json_encode($allMenuItemsEd[$mt] ?? [], JSON_UNESCAPED_UNICODE) ?: '[]', ENT_QUOTES, 'UTF-8');
            $mh       .= '<option value="' . $mtEsc . '" data-items="' . $itemsJson . '"' . $selAttr . '>' . $mlEsc . '</option>';
        }
        $initialMenuTreeHtml = '';
        foreach ((array) ($menuDataEditor['menuItems'] ?? []) as $itEd) {
            $itId    = (int) ($itEd['id'] ?? 0);
            $itLvl   = (int) ($itEd['level'] ?? 1);
            $itTitle = htmlspecialchars((string) ($itEd['title'] ?? ''), ENT_QUOTES, 'UTF-8');
            $unpub   = ((string) ($itEd['published'] ?? '1') === '0') ? ' is-unpublished' : '';
            $initialMenuTreeHtml .= '<div class="pg-menu-node" draggable="true" data-item-id="' . $itId . '" data-level="' . $itLvl . '">'
                . '<span class="pg-menu-node__grip" title="Arrastrar">⋮⋮</span>'
                . '<span class="pg-menu-node__title' . $unpub . '">' . $itTitle . '</span>'
                . '<div class="pg-menu-node__btns">'
                . '<button type="button" class="pg-icon-mini" data-op="move_up" title="Subir">↑</button>'
                . '<button type="button" class="pg-icon-mini" data-op="move_down" title="Bajar">↓</button>'
                . '<button type="button" class="pg-icon-mini" data-op="outdent" title="Desanidar">←</button>'
                . '<button type="button" class="pg-icon-mini" data-op="indent" title="Subnivel">→</button>'
                . '</div></div>';
        }
        $modUserOpts = '<option value="0">-- Ningún módulo --</option>';
        foreach (SiteInspectorHelper::getSiteModules() as $smRow) {
            $smId  = (int) ($smRow['id'] ?? 0);
            $smTit = htmlspecialchars((string) ($smRow['title'] ?? ''), ENT_QUOTES, 'UTF-8');
            $smMod = htmlspecialchars((string) ($smRow['module'] ?? ''), ENT_QUOTES, 'UTF-8');
            $modUserOpts .= '<option value="' . $smId . '">' . $smTit . ' (' . $smMod . ')</option>';
        }

        $ch = '<option value="">-- Ninguna --</option>';
        foreach (SiteInspectorHelper::getInstalledCommentExtensions() as $c) {
            $ce = htmlspecialchars((string) ($c['element'] ?? ''), ENT_QUOTES, 'UTF-8');
            $cn = htmlspecialchars((string) ($c['name'] ?? $ce), ENT_QUOTES, 'UTF-8');
            $ch .= '<option value="' . $ce . '">' . $cn . ' (' . $ce . ')</option>';
        }

        $pLogo   = $this->renderMediaPicker('pg-logo-image', 'logo_image', 'lbl_logo_normal', 'Logo Normal');
        $pLogoM  = $this->renderMediaPicker('pg-logo-mobile', 'logo_mobile', 'lbl_logo_mobile', 'Logo Móvil');
        $pFav    = $this->renderMediaPicker('pg-favicon-url', 'favicon_url', 'lbl_favicon', 'Favicon');
        $pCsLogo = $this->renderMediaPicker('pg-cs-logo', 'coming_soon_logo', 'lbl_cs_logo', 'Logo Coming Soon');
        $pCsBg   = $this->renderMediaPicker('pg-cs-bg', 'coming_soon_bg', 'lbl_cs_bg', 'Imagen Fondo');
        $pErr      = $this->renderMediaPicker('pg-err-img', 'error_page_image', 'lbl_err_img', 'Imagen 404');
        $pLoginLogo  = $this->renderMediaPicker('pg-login-logo', 'login_logo_image', 'lbl_login_logo', 'Logo en Formulario Login (opcional)');
        $pLoginSplit = $this->renderMediaPicker('pg-login-split-img', 'login_split_image', 'lbl_login_split_img', 'Imagen Lateral (Modelo Pantalla Dividida)');
        $pProfCover = $this->renderMediaPicker('pg-profile-default-cover', 'profile_default_cover', 'lbl_prof_cover', 'Imagen Portada por Defecto en Perfil');
        $pPwa      = $this->renderMediaPicker('pg-pwa-icon', 'pwa_icon_url', 'lbl_pwa_icon', 'Icono App (512x512)');

        return <<<HTML
<div id="pg-fw-studio" class="pg-studio" data-open-section="">
    <header id="pg-fw-topbar" class="pg-topbar" aria-label="Barra superior PG Framework">
        <div class="pg-topbar__left">
            <img src="{$lu}" width="22" height="22" alt="PG Framework" class="pg-topbar__logo" />
            <span class="pg-topbar__name">PG Framework</span>
            <span class="pg-topbar__ver" id="pg-topbar-version" title="Versión instalada de PG Framework">v3.9.59</span>
            <span class="pg-topbar__tpl">{$st}</span>
            <span class="pg-topbar__links">
                <a href="https://pacoguio.com/ayuda/documentacion/documentacion-pg-framework" target="_blank" rel="noopener noreferrer" class="pg-topbar__link" title="Documentación oficial">Documentación</a>
                <a href="https://pacoguio.com" target="_blank" rel="noopener noreferrer" class="pg-topbar__link" title="Web oficial Paco Guio">pacoguio.com</a>
            </span>
        </div>
        <div class="pg-topbar__center">
            <div class="pg-vp-switcher" role="group" aria-label="Vista responsiva">
                <button type="button" class="pg-vp-btn is-active" data-vp="desktop" title="Escritorio">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="3" width="20" height="14" rx="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/></svg>
                </button>
                <button type="button" class="pg-vp-btn" data-vp="tablet" title="Tablet (768px)">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="4" y="2" width="16" height="20" rx="2"/><line x1="12" y1="18" x2="12.01" y2="18"/></svg>
                </button>
                <button type="button" class="pg-vp-btn" data-vp="mobile" title="Móvil (390px)">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="6" y="2" width="12" height="20" rx="2"/><line x1="12" y1="18" x2="12.01" y2="18"/></svg>
                </button>
                <button type="button" id="pg-vp-rotate" class="pg-vp-rotate" hidden title="Girar orientación">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg>
                </button>
            </div>
        </div>
        <div class="pg-topbar__right">
            <span id="pg-editor-status" class="pg-topbar__status" role="status" aria-live="polite"></span>
            <button type="button" id="pg-btn-undo" class="pg-tb-btn" disabled title="Deshacer">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 7v6h6"/><path d="M21 17a9 9 0 0 0-9-9 9 9 0 0 0-6 2.3L3 13"/></svg>
                <span class="pg-tb-label" data-i18n="btn_undo">Deshacer</span>
            </button>
            <button type="button" id="pg-btn-redo" class="pg-tb-btn" disabled title="Rehacer">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 7v6h-6"/><path d="M3 17a9 9 0 0 1 9-9 9 9 0 0 1 6 2.3L21 13"/></svg>
                <span class="pg-tb-label" data-i18n="btn_redo">Rehacer</span>
            </button>
            <button type="button" id="pg-btn-reset" class="pg-tb-btn" title="Restaurar últimos cambios guardados">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="1 4 1 10 7 10"/><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/></svg>
                <span class="pg-tb-label" data-i18n="btn_reset">Restaurar</span>
            </button>
            <select id="pg-lang-selector" class="pg-topbar__lang" aria-label="Idioma">
                <option value="es-ES">ES</option>
                <option value="en-GB">EN</option>
            </select>
            <button type="button" id="pg-editor-save" class="pg-tb-save" data-i18n="save_btn">Guardar y Compilar</button>
            <button type="button" id="pg-topbar-hide" class="pg-tb-close" title="Ocultar barra de edición">✕</button>
        </div>
    </header>

    <div id="pg-device-stage" class="pg-device-stage" hidden>
        <div id="pg-device-shell" class="pg-device-shell">
            <div class="pg-device-notch"><span id="pg-device-label">Tablet · 768 × 920 px</span></div>
            <div id="pg-device-iframe-host" style="width:100%;height:100%;"></div>
        </div>
    </div>

    <nav id="pg-fw-dock" class="pg-dock" aria-label="Secciones PG Framework">
        <div id="pg-fw-drag-handle" class="pg-dock__drag" title="Arrastrar barra">
            <span class="pg-dock__grip">⋮⋮</span>
        </div>
        <button type="button" class="pg-dock__item" data-section="basic">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
            <span data-i18n="nav_basic">Básico</span>
        </button>
        <button type="button" class="pg-dock__item" data-section="presets">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 2C6.5 2 2 6.5 2 12s4.5 10 10 10c.926 0 1.648-.746 1.648-1.688 0-.437-.18-.835-.437-1.125-.29-.289-.438-.652-.438-1.125a1.64 1.64 0 0 1 1.668-1.668h1.996c3.051 0 5.555-2.503 5.555-5.554C21.965 6.012 17.461 2 12 2z"/></svg>
            <span data-i18n="nav_presets">Estilos</span>
        </button>
        <button type="button" class="pg-dock__item" data-section="layout">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="3" width="18" height="18" rx="2"/><line x1="3" y1="9" x2="21" y2="9"/><line x1="9" y1="21" x2="9" y2="9"/></svg>
            <span data-i18n="nav_layout">Estructura</span>
        </button>
        <button type="button" class="pg-dock__item" data-section="navigation">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/></svg>
            <span data-i18n="nav_navigation">Menús</span>
        </button>
        <button type="button" class="pg-dock__item" data-section="typography">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><polyline points="4 7 4 4 20 4 20 7"/><line x1="9" y1="20" x2="15" y2="20"/><line x1="12" y1="4" x2="12" y2="20"/></svg>
            <span data-i18n="nav_typography">Fuentes</span>
        </button>
        <button type="button" class="pg-dock__item" data-section="blog">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
            <span data-i18n="nav_blog">Blog</span>
        </button>
        <button type="button" class="pg-dock__item" data-section="updates">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><polyline points="23 4 23 10 17 10"/><polyline points="1 20 1 14 7 14"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/></svg>
            <span data-i18n="nav_updates">Licencia</span>
        </button>
        <button type="button" class="pg-dock__item" data-section="customcode">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><polyline points="16 18 22 12 16 6"/><polyline points="8 6 2 12 8 18"/></svg>
            <span data-i18n="nav_code">Código</span>
        </button>
        <button type="button" class="pg-dock__item" data-section="users">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
            <span data-i18n="nav_users">Usuarios</span>
        </button>
        <button type="button" class="pg-dock__item" data-section="pages404">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="4" width="18" height="16" rx="2"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
            <span data-i18n="nav_pages404">404</span>
        </button>
        <button type="button" class="pg-dock__item" data-section="advanced">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 2L2 7l10 5 10-5-10-5z"/><path d="M2 17l10 5 10-5"/><path d="M2 12l10 5 10-5"/></svg>
            <span data-i18n="nav_advanced">Avanzado</span>
        </button>
        <div class="pg-dock__footer" aria-label="Información de versión y enlaces">
            <span class="pg-dock__ver">v3.9.59</span>
            <div class="pg-dock__ext-links">
                <a href="https://pacoguio.com/ayuda/documentacion/documentacion-pg-framework" target="_blank" rel="noopener noreferrer" title="Documentación">Docs</a>
                <span>·</span>
                <a href="https://pacoguio.com" target="_blank" rel="noopener noreferrer" title="pacoguio.com">Web</a>
            </div>
        </div>
    </nav>

    <aside id="pg-fw-drawer" class="pg-drawer" hidden aria-label="Panel PG Framework">
        <div class="pg-drawer__header">
            <h2 id="pg-drawer-title" class="pg-drawer__title">Básico</h2>
            <button type="button" id="pg-drawer-close" class="pg-drawer__close" aria-label="Cerrar panel" title="Cerrar panel">✕</button>
        </div>
        <div class="pg-studio-search-bar">
            <div class="pg-studio-search-input-wrap">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                <input type="search" id="pg-studio-search-input" placeholder="Buscar opción en el estudio (ej: índice, 404, paginación, enlaces...)" aria-label="Buscar en PG Studio" />
                <button type="button" id="pg-studio-search-clear" title="Limpiar búsqueda" hidden>✕</button>
            </div>
        </div>

        <form id="pg-editor-form" class="pg-drawer__body">
            <input type="hidden" name="params[editor_language]" id="pg-editor-lang-val" value="es-ES" />

            <!-- ==================== 1. BÁSICO ==================== -->
            <div class="pg-pane" data-pane="basic">
                <details class="pg-acc">
                    <summary class="pg-acc__head" data-i18n="acc_logo">Logotipo</summary>
                    <div class="pg-acc__body">
                        <div class="pg-field">
                            <label data-i18n="lbl_logo_type">Tipo de Logotipo</label>
                            <select name="params[logo_type]" id="pg-logo-type">
                                <option value="image" data-i18n="opt_image">Imagen</option>
                                <option value="text" data-i18n="opt_text">Texto</option>
                            </select>
                        </div>
                        {$pLogo}{$pLogoM}
                        <div class="pg-field"><label data-i18n="lbl_logo_text">Texto del Logotipo</label><input type="text" name="params[logo_text]" id="pg-logo-text" placeholder="Nombre de tu sitio" /></div>
                        <label class="pg-switch"><input type="checkbox" name="params[logo_text_underline]" id="pg-logo-underline" value="1" /><span>Subrayar texto del logotipo</span></label>
                        <label class="pg-switch"><input type="checkbox" name="params[logo_show_slogan]" id="pg-logo-show-slogan" value="1" /><span data-i18n="lbl_show_slogan">Mostrar eslogan junto al logo</span></label>
                        <div class="pg-field"><label data-i18n="lbl_slogan">Eslogan</label><input type="text" name="params[logo_slogan]" id="pg-logo-slogan" placeholder="Tu lema o descripción corta" /></div>
                        <div class="pg-field"><label data-i18n="lbl_logo_height">Altura del Logo (px)</label><input type="number" name="params[logo_height]" id="pg-logo-height" min="20" max="220" step="1" /></div>
                    </div>
                </details>

                <details class="pg-acc">
                    <summary class="pg-acc__head">Estilo del Texto del Logo (Fuente, Tamaño, Peso, Color)</summary>
                    <div class="pg-acc__body">
                        <label class="pg-switch"><input type="checkbox" name="params[logo_text_font_enable]" id="pg-logo-text-font-on" value="1" /><span>Personalizar tipografía del texto del logo</span></label>
                        <div class="pg-field">
                            <label>Familia Tipográfica</label>
                            <select name="params[font_stack_logo_text]" id="pg-font-logo-text" class="pg-font-selector">
                                <option value="inherit-body">Igual que el Cuerpo</option>
                                <option value="system-ui">System UI</option>
                                <option value="humanist">Humanista Limpia</option>
                                <option value="geometric">Geométrica Moderna</option>
                                <option value="editorial">Editorial (Serif)</option>
                            </select>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Tamaño Texto Logo (px)</label><input type="number" name="params[logo_text_size]" id="pg-logo-text-size" min="14" max="64" /></div>
                            <div class="pg-field"><label>Peso</label>
                                <select name="params[logo_text_weight]" id="pg-logo-text-weight">
                                    <option value="400">400 (Regular)</option>
                                    <option value="500">500 (Medium)</option>
                                    <option value="600">600 (Semi-Bold)</option>
                                    <option value="700">700 (Bold)</option>
                                    <option value="800">800 (Extra-Bold)</option>
                                </select>
                            </div>
                        </div>
                        <label class="pg-color-item"><span>Color Texto Logo</span><input type="color" name="params[logo_text_color]" id="pg-logo-text-color" /></label>
                    </div>
                </details>

                <details class="pg-acc">
                    <summary class="pg-acc__head">Estilo del Eslogan (Fuente, Tamaño, Peso, Color)</summary>
                    <div class="pg-acc__body">
                        <label class="pg-switch"><input type="checkbox" name="params[slogan_font_enable]" id="pg-slogan-font-on" value="1" /><span>Personalizar tipografía del eslogan</span></label>
                        <div class="pg-field">
                            <label>Familia Tipográfica</label>
                            <select name="params[font_stack_slogan]" id="pg-font-slogan" class="pg-font-selector">
                                <option value="inherit-body">Igual que el Cuerpo</option>
                                <option value="system-ui">System UI</option>
                                <option value="humanist">Humanista Limpia</option>
                                <option value="geometric">Geométrica Moderna</option>
                                <option value="editorial">Editorial (Serif)</option>
                            </select>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Tamaño Eslogan (px)</label><input type="number" name="params[slogan_font_size]" id="pg-slogan-size" min="10" max="36" /></div>
                            <div class="pg-field"><label>Peso</label>
                                <select name="params[slogan_font_weight]" id="pg-slogan-weight">
                                    <option value="300">300 (Light)</option>
                                    <option value="400">400 (Regular)</option>
                                    <option value="500">500 (Medium)</option>
                                    <option value="600">600 (Semi-Bold)</option>
                                    <option value="700">700 (Bold)</option>
                                </select>
                            </div>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Estilo</label>
                                <select name="params[slogan_style]" id="pg-slogan-style">
                                    <option value="normal">Normal</option>
                                    <option value="italic">Cursiva</option>
                                </select>
                            </div>
                            <div class="pg-field"><label>Transformación</label>
                                <select name="params[slogan_transform]" id="pg-slogan-transform">
                                    <option value="none">Normal</option>
                                    <option value="uppercase">MAYÚSCULAS</option>
                                    <option value="capitalize">Capitalizar</option>
                                    <option value="lowercase">minúsculas</option>
                                </select>
                            </div>
                        </div>
                        <label class="pg-color-item"><span>Color Eslogan</span><input type="color" name="params[slogan_color]" id="pg-slogan-color" /></label>
                    </div>
                </details>

                                <details class="pg-acc">
                    <summary class="pg-acc__head">Barra Superior (Topbar)</summary>
                    <div class="pg-acc__body">
                        <label class="pg-switch"><input type="checkbox" name="params[topbar_enable]" id="pg-topbar-enable" value="1" /><span>Activar barra superior (Topbar)</span></label>
                        <div class="pg-field"><label>Texto rápido Topbar (teléfono, aviso, email…)</label><input type="text" name="params[topbar_left_text]" id="pg-topbar-left-text" placeholder="Ej: Atención al cliente: 900 000 000" /></div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Módulo Izquierda</label><select name="params[topbar_left_pos]" id="pg-topbar-left-pos">{$ph}</select></div>
                            <div class="pg-field"><label>Módulo Derecha</label><select name="params[topbar_right_pos]" id="pg-topbar-right-pos">{$ph}</select></div>
                        </div>
                        <div class="pg-color-grid">
                            <label class="pg-color-item"><span>Fondo Topbar</span><input type="color" name="params[topbar_bg_color]" id="pg-topbar-bg" /></label>
                            <label class="pg-color-item"><span>Texto Topbar</span><input type="color" name="params[topbar_text_color]" id="pg-topbar-txt" /></label>
                            <label class="pg-color-item"><span>Enlaces Topbar</span><input type="color" name="params[topbar_link_color]" id="pg-topbar-link" /></label>
                            <label class="pg-color-item"><span>Enlaces Hover</span><input type="color" name="params[topbar_link_hover]" id="pg-topbar-link-hover" /></label>
                        </div>
                    </div>
                </details>

                <details class="pg-acc">
                    <summary class="pg-acc__head" data-i18n="acc_header">Cabecera (Distribución de Logo y Menú)</summary>
                    <div class="pg-acc__body">
                        <p class="pg-help">Elige cómo se colocan el logotipo y el menú principal dentro de la barra de cabecera (izquierda, centro, dividido o menú lateral vertical).</p>
                        <div class="pg-field">
                            <label>Distribución de Logo y Menú</label>
                            <select name="params[header_preset]" id="pg-header-preset">
                                <option value="standard">Plantilla nativa (Sin alterar estructura)</option>
                                <option value="left-right">Logo izquierda · Menú derecha</option>
                                <option value="left-center">Logo izquierda · Menú al centro real (absoluto)</option>
                                <option value="left-left">Logo izquierda · Menú izquierda (con aire)</option>
                                <option value="center-split">Logo centrado · Menú izquierda y derecha</option>
                                <option value="center-bottom">Logo centrado · Menú debajo</option>
                                <option value="sidebar-left">Menú lateral fijo izquierda (Vertical)</option>
                                <option value="sidebar-right">Menú lateral fijo derecha (Vertical)</option>
                                <option value="edge-left">Logo pegado izquierda · Menú izquierda</option>
                                <option value="edge-center">Logo pegado izquierda · Menú centro</option>
                                <option value="edge-right">Logo pegado izquierda · Menú derecha</option>
                            </select>
                        </div>
                        <label class="pg-switch"><input type="checkbox" name="params[header_edge_to_edge]" id="pg-header-edge" value="1" /><span>Ancho total al borde de la pantalla (Edge-to-edge)</span></label>
                        <div class="pg-field"><label data-i18n="lbl_header_height">Altura de Cabecera (px)</label><input type="number" name="params[header_height]" id="pg-header-height" min="40" max="260" step="2" /></div>
                        <label class="pg-switch"><input type="checkbox" name="params[sticky_header]" id="pg-sticky-header" value="1" /><span data-i18n="lbl_sticky_header">Cabecera fija (Sticky)</span></label>
                        <label class="pg-switch"><input type="checkbox" name="params[header_search_enable]" id="pg-header-search" value="1" /><span>Mostrar lupa de búsqueda en cabecera</span></label>
                        <div class="pg-field">
                            <label>Estilo y ancho del buscador al abrirse</label>
                            <select name="params[header_search_style]" id="pg-header-search-style">
                                <option value="popover">Compacto junto a la lupa</option>
                                <option value="medium">Ancho medio (520px)</option>
                                <option value="full">Ancho completo de cabecera (100%)</option>
                                <option value="lightbox">Modal centrado con fondo oscuro (Lightbox)</option>
                            </select>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field">
                                <label>Contraste de la lupa</label>
                                <select name="params[header_search_theme]" id="pg-header-search-theme">
                                    <option value="light">Blanca (para fondos oscuros)</option>
                                    <option value="dark">Oscura (para fondos claros)</option>
                                    <option value="custom">Color personalizado</option>
                                </select>
                            </div>
                            <div class="pg-field"><label>Grosor trazo</label><input type="number" name="params[header_search_stroke]" id="pg-header-search-stroke" min="1" max="4.5" step="0.2" /></div>
                        </div>
                        <label class="pg-color-item"><span>Color lupa personalizado</span><input type="color" name="params[header_search_color]" id="pg-header-search-color" /></label>
                        <hr style="border:none;border-top:1px solid #e2e8f0;margin:4px 0;" />
                        <p class="pg-help"><strong>Acceso de Invitados (Icono, Enlace o Botón):</strong></p>
                        <label class="pg-switch"><input type="checkbox" name="params[header_guest_login_enable]" id="pg-hdr-guest-login-on" value="1" /><span>Mostrar Acceso / Login en cabecera cuando no hay sesión iniciada</span></label>
                        <div class="pg-field-row">
                            <div class="pg-field">
                                <label>Formato de visualización</label>
                                <select name="params[header_login_display]" id="pg-hdr-login-display">
                                    <option value="icon">1. Solo Icono circular</option>
                                    <option value="link">2. Enlace de texto (Link)</option>
                                    <option value="button">3. Botón personalizable (Button)</option>
                                </select>
                            </div>
                            <div class="pg-field">
                                <label>Icono opcional</label>
                                <select name="params[header_login_icon]" id="pg-hdr-login-icon">
                                    <option value="user">Usuario (Silueta)</option>
                                    <option value="login">Puerta / Entrar</option>
                                    <option value="lock">Candado</option>
                                    <option value="key">Llave</option>
                                    <option value="none">Sin icono (Solo texto)</option>
                                </select>
                            </div>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Texto del enlace / botón</label><input type="text" name="params[header_btn_login_text]" id="pg-hdr-login-txt" placeholder="Acceso" /></div>
                            <div class="pg-field"><label>URL destino (vacío = Login Joomla)</label><input type="text" name="params[header_btn_login_url]" id="pg-hdr-login-url" placeholder="Por defecto: Login Joomla" /></div>
                        </div>
                        <label class="pg-switch"><input type="checkbox" name="params[header_login_show_dropdown]" id="pg-hdr-login-drop" value="1" /><span>Abrir desplegable (Iniciar sesión / Registrarse) al hacer clic</span></label>
                        <div id="pg-hdr-login-style-box" style="display:flex;flex-direction:column;gap:.5rem;padding:.55rem;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;">
                            <div class="pg-field" id="pg-hdr-login-btnstyle-wrap">
                                <label>Estilo del Botón</label>
                                <select name="params[header_login_btn_style]" id="pg-hdr-login-btnstyle">
                                    <option value="solid">Sólido (Color fondo + texto)</option>
                                    <option value="pill">Cápsula redondeada (Pill)</option>
                                    <option value="outline">Contorno transparente (Outline)</option>
                                    <option value="soft">Suave translúcido (Glass)</option>
                                </select>
                            </div>
                            <div class="pg-color-grid">
                                <label class="pg-color-item" id="pg-hdr-login-bg-wrap"><span>Color Fondo</span><input type="color" name="params[header_login_bg]" id="pg-hdr-login-bg" /></label>
                                <label class="pg-color-item"><span>Color Texto / Icono</span><input type="color" name="params[header_login_text_color]" id="pg-hdr-login-txtcol" /></label>
                                <label class="pg-color-item" id="pg-hdr-login-bc-wrap"><span>Color Borde</span><input type="color" name="params[header_login_border_color]" id="pg-hdr-login-bc" /></label>
                                <label class="pg-color-item" id="pg-hdr-login-bghov-wrap"><span>Fondo Hover</span><input type="color" name="params[header_login_bg_hover]" id="pg-hdr-login-bghov" /></label>
                                <label class="pg-color-item"><span>Texto Hover</span><input type="color" name="params[header_login_text_hover]" id="pg-hdr-login-txthov" /></label>
                            </div>
                            <div class="pg-field-row" id="pg-hdr-login-dims-wrap">
                                <div class="pg-field"><label>Radio Bordes (px)</label><input type="number" name="params[header_login_radius]" id="pg-hdr-login-rad" min="0" max="50" /></div>
                                <div class="pg-field"><label>Padding Hor. (px)</label><input type="number" name="params[header_login_pad_x]" id="pg-hdr-login-px" min="4" max="44" /></div>
                            </div>
                            <div class="pg-field-row">
                                <div class="pg-field"><label>Tamaño Texto (px)</label><input type="number" name="params[header_login_font_size]" id="pg-hdr-login-sz" min="11" max="22" /></div>
                                <div class="pg-field"><label>Peso</label>
                                    <select name="params[header_login_font_weight]" id="pg-hdr-login-w">
                                        <option value="400">400 (Regular)</option>
                                        <option value="500">500 (Medium)</option>
                                        <option value="600">600 (Semi-Bold)</option>
                                        <option value="700">700 (Bold)</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Posición Módulo Extra 1</label><select name="params[header_slot_1_pos]" id="pg-hdr-slot-1">{$ph}</select></div>
                            <div class="pg-field"><label>Posición Módulo Extra 2</label><select name="params[header_slot_2_pos]" id="pg-hdr-slot-2">{$ph}</select></div>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Barra Menú Lateral · Izq. (Breadcrumb / Mód.)</label><select name="params[sidebar_topbar_left_pos]" id="pg-sb-tb-left">{$ph}</select></div>
                            <div class="pg-field"><label>Barra Menú Lateral · Der. (Módulos extra)</label><select name="params[sidebar_topbar_right_pos]" id="pg-sb-tb-right">{$ph}</select></div>
                        </div>
                        <hr style="border:none;border-top:1px solid #e2e8f0;margin:4px 0;" />
                        <p class="pg-help"><strong>Borde, Sombra, Transparencia y Reducción al hacer Scroll:</strong></p>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Opacidad Fondo Cabecera (%)</label><input type="number" name="params[header_bg_opacity]" id="pg-header-opacity" min="10" max="100" step="5" /></div>
                            <div class="pg-field"><label>Sombra Cabecera</label>
                                <select name="params[header_shadow]" id="pg-header-shadow">
                                    <option value="none">Sin sombra</option>
                                    <option value="sm">Suave (SM)</option>
                                    <option value="md">Media (MD)</option>
                                    <option value="lg">Intensa (LG)</option>
                                </select>
                            </div>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Grosor Borde Inferior (px)</label><input type="number" name="params[header_border_bottom_width]" id="pg-header-bb-w" min="0" max="12" /></div>
                            <label class="pg-color-item"><span>Color Borde Inferior</span><input type="color" name="params[header_border_bottom_color]" id="pg-header-bb-c" /></label>
                        </div>
                        <label class="pg-switch"><input type="checkbox" name="params[header_shrink_enable]" id="pg-header-shrink-on" value="1" /><span>Reducir altura de cabecera al hacer scroll (Shrink)</span></label>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Altura Cabecera Scroll (px)</label><input type="number" name="params[header_shrink_height]" id="pg-header-shrink-h" min="36" max="180" /></div>
                            <div class="pg-field"><label>Altura Logo Scroll (px)</label><input type="number" name="params[header_shrink_logo_height]" id="pg-header-shrink-lh" min="18" max="140" /></div>
                        </div>
                        <label class="pg-switch"><input type="checkbox" name="params[header_shrink_hide_logo]" id="pg-header-shrink-hidelogo" value="1" /><span>Ocultar logotipo al reducirse la cabecera en scroll</span></label>
                        {$pFav}
                    </div>
                </details>

                <details class="pg-acc">
                    <summary class="pg-acc__head">Menú Offcanvas (Tablet y Móvil)</summary>
                    <div class="pg-acc__body">
                        <p class="pg-help">En tablet y móvil se oculta el menú horizontal y aparece el botón hamburguesa que despliega este panel lateral.</p>
                        <label class="pg-switch"><input type="checkbox" name="params[offcanvas_enable]" id="pg-offcanvas-enable" value="1" /><span>Activar menú hamburguesa y panel Offcanvas en tablet/móvil</span></label>
                        <label class="pg-switch"><input type="checkbox" name="params[mobile_hide_header]" id="pg-mobile-hide-header" value="1" /><span>Ocultar cabecera completa en móvil para ganar espacio</span></label>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Posición del panel</label>
                                <select name="params[offcanvas_position]" id="pg-offcanvas-pos">
                                    <option value="left">Izquierda</option>
                                    <option value="right">Derecha</option>
                                </select>
                            </div>
                            <div class="pg-field"><label>Ancho panel (px)</label><input type="number" name="params[offcanvas_width]" id="pg-offcanvas-width" min="240" max="460" /></div>
                        </div>
                        <div class="pg-field"><label>Posición de Módulo dentro del Offcanvas</label><select name="params[offcanvas_module_pos]" id="pg-offcanvas-mod-pos">{$ph}</select></div>
                        <div class="pg-field-row">
                            <label class="pg-switch"><input type="checkbox" name="params[offcanvas_show_search]" id="pg-offcanvas-search" value="1" /><span>Buscador abajo</span></label>
                            <label class="pg-switch"><input type="checkbox" name="params[offcanvas_show_user]" id="pg-offcanvas-user" value="1" /><span>Perfil abajo</span></label>
                        </div>
                        <div class="pg-color-grid">
                            <label class="pg-color-item"><span>Fondo Offcanvas</span><input type="color" name="params[offcanvas_bg_color]" id="pg-offcanvas-bg" /></label>
                            <label class="pg-color-item"><span>Texto Offcanvas</span><input type="color" name="params[offcanvas_text_color]" id="pg-offcanvas-txt" /></label>
                            <label class="pg-color-item"><span>Color Hamburguesa</span><input type="color" name="params[offcanvas_burger_color]" id="pg-offcanvas-burger" /></label>
                        </div>
                    </div>
                </details>

                <details class="pg-acc">
                    <summary class="pg-acc__head">Avatar, Nombre y Menú Desplegable de Usuario</summary>
                    <div class="pg-acc__body">
                        <div class="pg-upload-box pg-mb-sm">
                            <input type="file" id="pg-studio-avatar-file" accept="image/jpeg,image/png,image/webp" />
                            <button type="button" id="pg-studio-avatar-btn" class="pg-btn-primary-soft">Subir mi Avatar</button>
                        </div>
                        <label class="pg-switch"><input type="checkbox" name="params[header_user_menu_enable]" id="pg-user-menu-on" value="1" /><span>Mostrar bloque de usuario en cabecera</span></label>
                        <label class="pg-switch"><input type="checkbox" name="params[header_user_show_name]" id="pg-user-show-name" value="1" /><span>Mostrar nombre del usuario junto al avatar</span></label>
                        <div class="pg-field-row">
                            <div class="pg-field">
                                <label>Color del nombre en cabecera</label>
                                <select name="params[header_user_name_mode]" id="pg-user-name-mode">
                                    <option value="auto">Automático (según fondo de cabecera)</option>
                                    <option value="custom">Color personalizado</option>
                                </select>
                            </div>
                            <label class="pg-color-item" id="pg-user-name-col-wrap"><span>Color Manual</span><input type="color" name="params[header_user_name_color]" id="pg-user-name-col" /></label>
                        </div>
                        <label class="pg-switch"><input type="checkbox" name="params[header_user_avatar_random]" id="pg-avatar-random" value="1" /><span>Color pastel automático distinto por usuario</span></label>
                        <hr style="border:none;border-top:1px solid #e2e8f0;margin:4px 0;" />
                        <p class="pg-help"><strong>Elementos del desplegable de usuario:</strong></p>
                        <div class="pg-field-row">
                            <label class="pg-switch"><input type="checkbox" name="params[header_user_show_profile]" id="pg-user-show-prof" value="1" /><span>Enlace Mi Perfil</span></label>
                            <div class="pg-field"><label>Texto Perfil</label><input type="text" name="params[header_user_profile_text]" id="pg-user-prof-txt" placeholder="Mi Perfil" /></div>
                        </div>
                        <div class="pg-field"><label>URL Perfil personalizada (vacío = Perfil Joomla)</label><input type="text" name="params[header_user_profile_url]" id="pg-user-prof-url" placeholder="index.php?option=com_users&view=profile" /></div>
                        <div class="pg-field-row">
                            <label class="pg-switch"><input type="checkbox" name="params[header_user_show_edit_profile]" id="pg-user-show-edit" value="1" /><span>Editar Perfil</span></label>
                            <div class="pg-field"><label>Texto Editar</label><input type="text" name="params[header_user_edit_profile_text]" id="pg-user-edit-txt" placeholder="Editar perfil" /></div>
                        </div>
                        <div class="pg-field-row">
                            <label class="pg-switch"><input type="checkbox" name="params[header_user_show_logout]" id="pg-user-show-logout" value="1" /><span>Cerrar sesión</span></label>
                            <div class="pg-field"><label>Texto Cerrar sesión</label><input type="text" name="params[header_user_logout_text]" id="pg-user-logout-txt" placeholder="Cerrar sesión" /></div>
                        </div>
                        <label class="pg-switch"><input type="checkbox" name="params[header_user_show_avatar_upload]" id="pg-user-show-avup" value="1" /><span>Mostrar botón Subir / cambiar avatar</span></label>
                        <div class="pg-field"><label>Menú Joomla extra (opcional)</label><select name="params[header_user_menu_type]" id="pg-user-menu-type"><option value="">-- Ninguno (Solo opciones de usuario) --</option>{$mh}</select></div>
                        <div class="pg-field"><label>Módulo Joomla dentro del desplegable (opcional)</label><select name="params[header_user_module_id]" id="pg-user-mod-id">{$modUserOpts}</select></div>
                        <div class="pg-field"><label>Enlaces personalizados de usuario (Texto + URL)</label><div id="pg-user-custom-links-list"></div><button type="button" id="pg-add-user-custom-link" class="pg-btn-secondary">+ Añadir enlace personalizado</button><input type="hidden" name="params[header_user_custom_links_json]" id="pg-user-custom-links-json" /></div>
                        <div class="pg-color-grid">
                            <label class="pg-color-item"><span>Fondo Avatar</span><input type="color" name="params[header_user_avatar_bg]" id="pg-avatar-bg" /></label>
                            <label class="pg-color-item"><span>Texto Iniciales</span><input type="color" name="params[header_user_avatar_text]" id="pg-avatar-txt" /></label>
                            <label class="pg-color-item"><span>Fondo Menú</span><input type="color" name="params[header_user_dropdown_bg]" id="pg-udrop-bg" /></label>
                            <label class="pg-color-item"><span>Texto Menú</span><input type="color" name="params[header_user_dropdown_text]" id="pg-udrop-txt" /></label>
                        </div>
                    </div>
                </details>

                <details class="pg-acc">
                    <summary class="pg-acc__head" data-i18n="acc_body">Cuerpo</summary>
                    <div class="pg-acc__body">
                        <label class="pg-switch"><input type="checkbox" name="params[body_preloader]" id="pg-body-preloader" value="1" /><span data-i18n="lbl_preloader">Activar Preloader</span></label>
                        <label class="pg-switch"><input type="checkbox" name="params[body_boxed]" id="pg-body-boxed" value="1" /><span data-i18n="lbl_boxed">Diseño en caja (Boxed)</span></label>
                        <div class="pg-field"><label data-i18n="lbl_container_width">Ancho máximo contenedor (px)</label><input type="number" name="params[container_max_width]" id="pg-container-width" min="960" max="1920" step="10" /></div>
                    </div>
                </details>

                <details class="pg-acc">
                    <summary class="pg-acc__head" data-i18n="acc_footer">Pie de Página (Footer)</summary>
                    <div class="pg-acc__body">
                        <label class="pg-switch"><input type="checkbox" name="params[footer_enable]" id="pg-footer-enable" value="1" /><span>Activar barra Footer PG Framework</span></label>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Altura mínima Footer (px)</label><input type="number" name="params[footer_height]" id="pg-footer-height" min="40" max="500" step="4" /></div>
                            <div class="pg-field"><label>Disposición de Menú en Footer</label>
                                <select name="params[footer_menu_layout]" id="pg-footer-menu-layout">
                                    <option value="horizontal">Horizontal (en línea)</option>
                                    <option value="vertical">Vertical (columna)</option>
                                </select>
                            </div>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Padding Vertical Footer (px)</label><input type="number" name="params[footer_pad_y]" id="pg-footer-pad-y" min="0" max="160" step="2" /></div>
                            <div class="pg-field"><label>Padding Horizontal Footer (px)</label><input type="number" name="params[footer_pad_x]" id="pg-footer-pad-x" min="0" max="160" step="2" /></div>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Posición Módulo Footer 1 (Por defecto: footer-1)</label><select name="params[footer_slot_1_pos]" id="pg-footer-slot-1">{$ph}</select></div>
                            <div class="pg-field"><label>Posición Módulo Footer 2 (Por defecto: footer-2)</label><select name="params[footer_slot_2_pos]" id="pg-footer-slot-2">{$ph}</select></div>
                        </div>
                        <div class="pg-color-grid">
                            <label class="pg-color-item"><span>Fondo Footer</span><input type="color" name="params[footer_bg_color]" id="pg-footer-bg-basic" /></label>
                            <label class="pg-color-item"><span>Texto Footer</span><input type="color" name="params[footer_text_color]" id="pg-footer-text-basic" /></label>
                            <label class="pg-color-item"><span>Enlaces Footer</span><input type="color" name="params[footer_link_color]" id="pg-footer-link-basic" /></label>
                            <label class="pg-color-item"><span>Enlaces Hover</span><input type="color" name="params[footer_link_hover]" id="pg-footer-link-hover-basic" /></label>
                        </div>
                        <label class="pg-switch"><input type="checkbox" name="params[typo_footer_enable]" id="pg-typo-footer-on" value="1" /><span>Personalizar tipografía del Footer</span></label>
                        <div class="pg-field">
                            <label>Familia Tipográfica Footer</label>
                            <select name="params[font_stack_footer]" id="pg-font-footer" class="pg-font-selector">
                                <option value="inherit-body">Igual que el Cuerpo</option>
                                <option value="system-ui">System UI</option>
                                <option value="humanist">Humanista Limpia</option>
                                <option value="geometric">Geométrica Moderna</option>
                                <option value="editorial">Editorial (Serif)</option>
                            </select>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Tamaño Texto Footer (px)</label><input type="number" name="params[footer_font_size]" id="pg-footer-size" min="11" max="24" /></div>
                            <div class="pg-field"><label>Peso</label>
                                <select name="params[footer_font_weight]" id="pg-footer-weight">
                                    <option value="300">300 (Light)</option>
                                    <option value="400">400 (Regular)</option>
                                    <option value="500">500 (Medium)</option>
                                    <option value="600">600 (Semi-Bold)</option>
                                    <option value="700">700 (Bold)</option>
                                </select>
                            </div>
                        </div>
                        <label class="pg-switch"><input type="checkbox" name="params[footer_copyright_enable]" id="pg-footer-copy-enable" value="1" /><span data-i18n="lbl_show_copy">Mostrar Copyright</span></label>
                        <div class="pg-field"><label>Posición del Copyright</label><select name="params[footer_copyright_position]" id="pg-footer-copy-pos"><option value="footer-1">Footer 1 · Izquierda (Por defecto)</option><option value="footer-2">Footer 2 · Derecha</option><option value="footer-center">Footer · Centrado</option>{$phCopy}</select></div>
                        <div class="pg-field"><label data-i18n="lbl_copy_text">Texto Copyright ({year})</label><textarea name="params[footer_copyright_text]" id="pg-footer-copy-text" rows="3"></textarea></div>
                        <label class="pg-switch"><input type="checkbox" name="params[back_to_top]" id="pg-back-to-top-opt" value="1" /><span data-i18n="lbl_back_to_top">Botón volver arriba</span></label>
                    </div>
                </details>

                <details class="pg-acc">
                    <summary class="pg-acc__head" data-i18n="acc_social">Redes Sociales de Perfil (Topbar / Footer / Módulo)</summary>
                    <div class="pg-acc__body">
                        <p class="pg-help">Enlaces a tus perfiles sociales corporativos o personales en Topbar, Footer o una posición de módulo de la plantilla.</p>
                        <label class="pg-switch"><input type="checkbox" name="params[social_enable]" id="pg-social-enable" value="1" /><span data-i18n="lbl_show_social">Mostrar redes sociales de perfil</span></label>
                        <div class="pg-field"><label data-i18n="lbl_mod_pos">Posición donde insertar (Topbar, Footer o posición de módulo)</label><select name="params[social_position]" id="pg-social-pos">{$ph}</select></div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Facebook</label><input type="url" data-social="facebook" id="pg-soc-facebook" placeholder="https://facebook.com/..." /></div>
                            <div class="pg-field"><label>X (Twitter)</label><input type="url" data-social="x" id="pg-soc-x" placeholder="https://x.com/..." /></div>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Instagram</label><input type="url" data-social="instagram" id="pg-soc-instagram" placeholder="https://instagram.com/..." /></div>
                            <div class="pg-field"><label>YouTube</label><input type="url" data-social="youtube" id="pg-soc-youtube" placeholder="https://youtube.com/..." /></div>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>LinkedIn</label><input type="url" data-social="linkedin" id="pg-soc-linkedin" placeholder="https://linkedin.com/..." /></div>
                            <div class="pg-field"><label>TikTok</label><input type="url" data-social="tiktok" id="pg-soc-tiktok" placeholder="https://tiktok.com/@..." /></div>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>WhatsApp</label><input type="text" data-social="whatsapp" id="pg-soc-whatsapp" placeholder="https://wa.me/34600000000" /></div>
                            <div class="pg-field"><label>Telegram</label><input type="url" data-social="telegram" id="pg-soc-telegram" placeholder="https://t.me/..." /></div>
                        </div>
                        <hr style="border:none;border-top:1px solid #e2e8f0;margin:4px 0;" />
                        <p class="pg-help"><strong>Redes / Clubes con icono propio:</strong></p>
                        <input type="hidden" name="params[social_links_json]" id="pg-social-links-json" />
                        <input type="hidden" name="params[social_custom_json]" id="pg-social-custom-json" />
                        <div id="pg-social-custom-list"></div>
                        <button type="button" id="pg-add-custom-social" class="pg-btn-secondary" data-i18n="btn_add_social">+ Añadir red / icono personalizado</button>
                    </div>
                </details>

                <details class="pg-acc">
                    <summary class="pg-acc__head" data-i18n="acc_contact">Información de Contacto</summary>
                    <div class="pg-acc__body">
                        <label class="pg-switch"><input type="checkbox" name="params[contact_enable]" id="pg-contact-enable" value="1" /><span data-i18n="lbl_show_contact">Mostrar datos de contacto</span></label>
                        <div class="pg-field"><label data-i18n="lbl_mod_pos">Posición del Módulo</label><select name="params[contact_position]" id="pg-contact-pos">{$ph}</select></div>
                        <div class="pg-field"><label data-i18n="lbl_phone">Teléfono</label><input type="text" name="params[contact_phone]" id="pg-contact-phone" /></div>
                        <div class="pg-field"><label data-i18n="lbl_mobile">Móvil</label><input type="text" name="params[contact_mobile]" id="pg-contact-mobile" /></div>
                        <div class="pg-field"><label>Email</label><input type="email" name="params[contact_email]" id="pg-contact-email" /></div>
                        <div class="pg-field"><label data-i18n="lbl_hours">Horario</label><input type="text" name="params[contact_hours]" id="pg-contact-hours" /></div>
                    </div>
                </details>

                <details class="pg-acc">
                    <summary class="pg-acc__head">Panel Deslizante Lateral (Posición de Módulo)</summary>
                    <div class="pg-acc__body">
                        <p class="pg-help">Pestaña lateral deslizante para administradores. Publica tus módulos de botones (ej. Copia + Nube) en la posición <code>pg-panel-deslizante</code> de Joomla o elige aquí una posición adicional.</p>
                        <label class="pg-switch"><input type="checkbox" name="params[sliding_panel_enable]" id="pg-slide-enable" value="1" /><span>Activar Panel Deslizante lateral</span></label>
                        <label class="pg-switch"><input type="checkbox" name="params[sliding_panel_show_studio]" id="pg-slide-show-studio" value="1" /><span>Mostrar botón de acceso a PG Studio</span></label>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Borde de pantalla</label>
                                <select name="params[sliding_panel_side]" id="pg-slide-side">
                                    <option value="right">Derecha (Recomendado)</option>
                                    <option value="left">Izquierda</option>
                                </select>
                            </div>
                            <div class="pg-field"><label>Altura vertical (%)</label><input type="number" name="params[sliding_panel_top]" id="pg-slide-top" min="10" max="90" /></div>
                        </div>
                        <div class="pg-field"><label>Título del Panel Deslizante</label><input type="text" name="params[sliding_panel_title]" id="pg-slide-title" placeholder="Panel Deslizante" /></div>
                        <div class="pg-field"><label>Posición de Módulo extra (además de pg-panel-deslizante)</label><select name="params[sliding_panel_module_pos]" id="pg-slide-mod-pos">{$ph}</select></div>
                        <div class="pg-color-grid">
                            <label class="pg-color-item"><span>Color Pestaña</span><input type="color" name="params[sliding_panel_handle_color]" id="pg-slide-handle-col" /></label>
                            <label class="pg-color-item"><span>Fondo Panel</span><input type="color" name="params[sliding_panel_bg_color]" id="pg-slide-bg-col" /></label>
                            <label class="pg-color-item"><span>Texto Panel</span><input type="color" name="params[sliding_panel_text_color]" id="pg-slide-txt-col" /></label>
                            <label class="pg-color-item"><span>Color Icono PG</span><input type="color" name="params[sliding_panel_accent_color]" id="pg-slide-acc-col" /></label>
                        </div>
                    </div>
                </details>

            </div>

            <!-- ==================== PÁGINA 404, COMING SOON Y FORMULARIO DE LOGIN ==================== -->
            <div class="pg-pane" data-pane="pages404" hidden>
                <details class="pg-acc" open>
                    <summary class="pg-acc__head" data-i18n="acc_error_page">Página de Error 404 (Diseños y Personalización)</summary>
                    <div class="pg-acc__body">
                        <div class="pg-field">
                            <label>Modo de Página 404</label>
                            <select name="params[error_page_enable]" id="pg-err-enable">
                                <option value="1">1. Personalizada con PG Framework (Cabecera + Footer + Diseño 404)</option>
                                <option value="0">2. Original de la plantilla (Cassiopeia / Nativa)</option>
                            </select>
                        </div>
                        <div class="pg-field">
                            <label>Modelo de Diseño 404</label>
                            <select name="params[error_page_layout]" id="pg-err-layout">
                                <option value="card">1. Tarjeta Centrada (Clásica)</option>
                                <option value="split">2. Dividida 2 Columnas (Imagen izq. + Texto der.)</option>
                                <option value="minimal">3. Minimalista sin tarjeta (Integrada en fondo)</option>
                                <option value="hero">4. Hero Banner Amplio (Ancho completo)</option>
                                <option value="glass">5. Cristal Translúcido (Glassmorphism)</option>
                            </select>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Etiqueta Superior (Badge)</label><input type="text" name="params[error_page_badge]" id="pg-err-badge" placeholder="ERROR 404" /></div>
                            <label class="pg-switch"><input type="checkbox" name="params[error_page_show_badge]" id="pg-err-show-badge" value="1" /><span>Mostrar etiqueta</span></label>
                        </div>
                        <div class="pg-field"><label>Título 404</label><input type="text" name="params[error_page_title]" id="pg-err-title" /></div>
                        <div class="pg-field"><label>Contenido 404 (Soporta HTML: &lt;p&gt;, &lt;a href="..."&gt;)</label><textarea name="params[error_page_content]" id="pg-err-content" rows="3"></textarea></div>
                        <label class="pg-switch"><input type="checkbox" name="params[error_page_show_image]" id="pg-err-show-img" value="1" /><span>Mostrar ilustración / imagen 404</span></label>
                        {$pErr}
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Ancho Máximo (px)</label><input type="number" name="params[error_page_max_width]" id="pg-err-maxw" min="420" max="1400" step="10" /></div>
                            <div class="pg-field"><label>Ancho Imagen (px)</label><input type="number" name="params[error_page_img_width]" id="pg-err-imgw" min="80" max="640" step="10" /></div>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Alineación Texto</label>
                                <select name="params[error_page_align]" id="pg-err-align">
                                    <option value="center">Centrado</option>
                                    <option value="left">Izquierda</option>
                                    <option value="right">Derecha</option>
                                </select>
                            </div>
                            <div class="pg-field"><label>Sombra</label>
                                <select name="params[error_page_shadow]" id="pg-err-shadow">
                                    <option value="none">Sin sombra</option>
                                    <option value="sm">Suave (SM)</option>
                                    <option value="md">Media (MD)</option>
                                    <option value="lg">Intensa (LG)</option>
                                </select>
                            </div>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Radio Bordes (px)</label><input type="number" name="params[error_page_radius]" id="pg-err-radius" min="0" max="60" /></div>
                            <div class="pg-field"><label>Grosor Borde (px)</label><input type="number" name="params[error_page_border_width]" id="pg-err-bw" min="0" max="10" /></div>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Padding Vertical (px)</label><input type="number" name="params[error_page_pad_y]" id="pg-err-py" min="12" max="120" /></div>
                            <div class="pg-field"><label>Padding Horizontal (px)</label><input type="number" name="params[error_page_pad_x]" id="pg-err-px" min="12" max="120" /></div>
                        </div>
                        <div class="pg-color-grid">
                            <label class="pg-color-item"><span>Fondo Bloque</span><input type="color" name="params[error_page_bg]" id="pg-err-bg" /></label>
                            <label class="pg-color-item"><span>Color Borde</span><input type="color" name="params[error_page_border_color]" id="pg-err-bc" /></label>
                            <label class="pg-color-item"><span>Color Título</span><input type="color" name="params[error_page_title_color]" id="pg-err-tit-col" /></label>
                            <label class="pg-color-item"><span>Color Texto</span><input type="color" name="params[error_page_text_color]" id="pg-err-txt-col" /></label>
                            <label class="pg-color-item"><span>Fondo Botón</span><input type="color" name="params[error_page_btn_bg]" id="pg-err-btn-bg" /></label>
                            <label class="pg-color-item"><span>Texto Botón</span><input type="color" name="params[error_page_btn_text]" id="pg-err-btn-txt" /></label>
                        </div>
                        <hr style="border:none;border-top:1px solid #e2e8f0;margin:4px 0;" />
                        <label class="pg-switch"><input type="checkbox" name="params[error_page_show_search]" id="pg-err-show-search" value="1" /><span>Mostrar buscador dentro del 404</span></label>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Placeholder buscador</label><input type="text" name="params[error_page_search_ph]" id="pg-err-search-ph" /></div>
                            <div class="pg-field"><label>Texto botón buscar</label><input type="text" name="params[error_page_search_btn]" id="pg-err-search-btn" /></div>
                        </div>
                        <label class="pg-switch"><input type="checkbox" name="params[error_page_show_home]" id="pg-err-show-home" value="1" /><span>Mostrar botón principal (Inicio)</span></label>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Texto botón Inicio</label><input type="text" name="params[error_page_home_text]" id="pg-err-home-txt" /></div>
                            <div class="pg-field"><label>URL destino (vacío = Inicio)</label><input type="text" name="params[error_page_home_url]" id="pg-err-home-url" placeholder="/" /></div>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Botón secundario (opcional)</label><input type="text" name="params[error_page_sec_text]" id="pg-err-sec-txt" placeholder="Ej: Contactar soporte" /></div>
                            <div class="pg-field"><label>URL botón secundario</label><input type="text" name="params[error_page_sec_url]" id="pg-err-sec-url" placeholder="/contacto" /></div>
                        </div>
                    </div>
                </details>

                <details class="pg-acc">
                    <summary class="pg-acc__head" data-i18n="acc_coming_soon">Próximamente / Mantenimiento (4 Modelos + Estilo)</summary>
                    <div class="pg-acc__body">
                        <label class="pg-switch"><input type="checkbox" name="params[coming_soon_enable]" id="pg-cs-enable" value="1" /><span data-i18n="lbl_cs_enable">Activar modo Próximamente</span></label>
                        <div class="pg-field">
                            <label>Modelo de Página Próximamente</label>
                            <select name="params[coming_soon_preset]" id="pg-cs-preset">
                                <option value="card">1. Tarjeta Centrada (Clásica)</option>
                                <option value="hero">2. Pantalla Completa sin tarjeta (Hero Fullscreen)</option>
                                <option value="minimal">3. Editorial Minimalista (Izquierda con línea)</option>
                                <option value="split">4. Pantalla Dividida 50/50 (Texto izq. + Imagen der.)</option>
                            </select>
                        </div>
                        <div class="pg-field"><label>Etiqueta Superior (Badge)</label><input type="text" name="params[coming_soon_badge]" id="pg-cs-badge" placeholder="MUY PRONTO" /></div>
                        <div class="pg-field"><label data-i18n="lbl_title">Título</label><input type="text" name="params[coming_soon_title]" id="pg-cs-title" /></div>
                        <div class="pg-field"><label>Mensaje (Soporta HTML: &lt;p&gt;, &lt;a&gt;, &lt;strong&gt;)</label><textarea name="params[coming_soon_content]" id="pg-cs-content" rows="3"></textarea></div>
                        <div class="pg-field"><label data-i18n="lbl_date">Fecha y hora cuenta atrás</label><input type="datetime-local" name="params[coming_soon_date]" id="pg-cs-date" /></div>
                        <div class="pg-toggle-pills">
                            <label class="pg-pill-check"><input type="checkbox" name="params[coming_soon_show_logo]" id="pg-cs-show-logo" value="1" /> Logo</label>
                            <label class="pg-pill-check"><input type="checkbox" name="params[coming_soon_show_title]" id="pg-cs-show-title" value="1" /> Título</label>
                            <label class="pg-pill-check"><input type="checkbox" name="params[coming_soon_show_content]" id="pg-cs-show-content" value="1" /> Mensaje</label>
                            <label class="pg-pill-check"><input type="checkbox" name="params[coming_soon_show_countdown]" id="pg-cs-show-cd" value="1" /> Contador</label>
                            <label class="pg-pill-check"><input type="checkbox" name="params[coming_soon_show_social]" id="pg-cs-show-soc" value="1" /> Redes</label>
                        </div>
                        {$pCsLogo}{$pCsBg}
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Radio Bordes (px)</label><input type="number" name="params[coming_soon_radius]" id="pg-cs-radius" min="0" max="48" /></div>
                            <div class="pg-field"><label>Oscurecer Fondo (%)</label><input type="number" name="params[coming_soon_overlay_opacity]" id="pg-cs-overlay" min="0" max="90" step="5" /></div>
                        </div>
                        <div class="pg-color-grid">
                            <label class="pg-color-item"><span>Fondo Página</span><input type="color" name="params[coming_soon_page_bg]" id="pg-cs-page-bg" /></label>
                            <label class="pg-color-item"><span>Fondo Tarjeta</span><input type="color" name="params[coming_soon_card_bg]" id="pg-cs-card-bg" /></label>
                            <label class="pg-color-item"><span>Color Texto</span><input type="color" name="params[coming_soon_text_color]" id="pg-cs-txt-col" /></label>
                            <label class="pg-color-item"><span>Color Acento</span><input type="color" name="params[coming_soon_accent_color]" id="pg-cs-acc-col" /></label>
                        </div>
                    </div>
                </details>

            </div>

            <!-- ==================== PESTAÑA DEDICADA: USUARIOS (PERFIL, REGISTRO Y LOGIN) ==================== -->
            <div class="pg-pane" data-pane="users" hidden>
                <details class="pg-acc" open>
                    <summary class="pg-acc__head">Páginas de Registro, Perfil y Recuperación (Personalización Total)</summary>
                    <div class="pg-acc__body">
                        <p class="pg-help">Activa, desactiva o personaliza los colores, anchos, portada y textos de las páginas de Registro, Perfil de usuario y Recuperación.</p>
                        <label class="pg-switch"><input type="checkbox" name="params[account_views_enhance]" id="pg-account-enhance" value="1" /><span>Activar diseño moderno en Registro, Perfil y Recuperación</span></label>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Título Página Registro</label><input type="text" name="params[register_title]" id="pg-register-title" placeholder="Crear una cuenta" /></div>
                            <div class="pg-field"><label>Subtítulo Registro</label><input type="text" name="params[register_subtitle]" id="pg-register-subtitle" placeholder="Únete en menos de un minuto..." /></div>
                        </div>
                        <div class="pg-field"><label>URL Personalizada de Registro (opcional, si creaste un ítem de menú propio)</label><input type="text" name="params[register_custom_url]" id="pg-register-custom-url" placeholder="Ej: /registro (vacío = ruta automática de Joomla)" /></div>
                        {$pProfCover}
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Ancho Ficha Perfil (px)</label><input type="number" name="params[profile_max_width]" id="pg-profile-maxw" min="680" max="1400" step="20" /></div>
                            <div class="pg-field"><label>Ancho Tarjeta Registro (px)</label><input type="number" name="params[register_max_width]" id="pg-register-maxw" min="480" max="1100" step="20" /></div>
                        </div>
                        <div class="pg-color-grid">
                            <label class="pg-color-item"><span>Portada Inicio (Degradado)</span><input type="color" name="params[profile_cover_color1]" id="pg-prof-cov-c1" /></label>
                            <label class="pg-color-item"><span>Portada Fin (Degradado)</span><input type="color" name="params[profile_cover_color2]" id="pg-prof-cov-c2" /></label>
                            <label class="pg-color-item"><span>Fondo Tarjeta Cuenta</span><input type="color" name="params[account_card_bg]" id="pg-acc-card-bg" /></label>
                            <label class="pg-color-item"><span>Fondo Bloques Internos</span><input type="color" name="params[account_fieldset_bg]" id="pg-acc-fs-bg" /></label>
                        </div>
                    </div>
                </details>

                <details class="pg-acc" open>
                    <summary class="pg-acc__head">Formulario de Acceso / Login (3 Modelos + Estilo Total)</summary>
                    <div class="pg-acc__body">
                        <p class="pg-help">Personaliza tanto la página de acceso de Joomla como la apertura desde el icono de usuario de la cabecera.</p>
                        <div class="pg-field">
                            <label>Modelo de Formulario de Login</label>
                            <select name="params[login_preset]" id="pg-login-preset">
                                <option value="card">1. Tarjeta Limpia Centrada (Formulario Joomla estilizado)</option>
                                <option value="lightbox">2. Lightbox Emergente con Fondo Blur (Al pulsar icono usuario)</option>
                                <option value="split">3. Pantalla Dividida 50/50 (Imagen izq. + Formulario der.)</option>
                                <option value="native">4. Original de Joomla sin modificar</option>
                            </select>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Título del Acceso</label><input type="text" name="params[login_title]" id="pg-login-title" placeholder="Iniciar sesión" /></div>
                            <div class="pg-field"><label>Subtítulo</label><input type="text" name="params[login_subtitle]" id="pg-login-subtitle" placeholder="Accede con tu cuenta para continuar" /></div>
                        </div>
                        <label class="pg-switch"><input type="checkbox" name="params[login_show_logo]" id="pg-login-show-logo" value="1" /><span>Mostrar logotipo encima del formulario</span></label>
                        {$pLoginLogo}
                        {$pLoginSplit}
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Título sobre Imagen Split</label><input type="text" name="params[login_split_title]" id="pg-login-split-title" placeholder="Bienvenido de nuevo" /></div>
                            <div class="pg-field"><label>Texto sobre Imagen Split</label><input type="text" name="params[login_split_text]" id="pg-login-split-text" placeholder="Gestiona tus descargas y soporte" /></div>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Etiqueta Usuario</label><input type="text" name="params[login_user_label]" id="pg-login-user-lbl" /></div>
                            <div class="pg-field"><label>Placeholder Usuario</label><input type="text" name="params[login_user_ph]" id="pg-login-user-ph" /></div>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Etiqueta Contraseña</label><input type="text" name="params[login_pass_label]" id="pg-login-pass-lbl" /></div>
                            <div class="pg-field"><label>Texto Botón Entrar</label><input type="text" name="params[login_btn_text]" id="pg-login-btn-txt" /></div>
                        </div>
                        <div class="pg-field-row">
                            <label class="pg-switch"><input type="checkbox" name="params[login_show_remember]" id="pg-login-show-rem" value="1" /><span>Checkbox Recordarme</span></label>
                            <label class="pg-switch"><input type="checkbox" name="params[login_show_links]" id="pg-login-show-links" value="1" /><span>Enlaces recuperación / registro</span></label>
                        </div>
                        <hr style="border:none;border-top:1px solid #e2e8f0;margin:4px 0;" />
                        <p class="pg-help"><strong>Dimensiones, Bordes, Radios y Colores del Login:</strong></p>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Ancho Máximo Tarjeta (px)</label><input type="number" name="params[login_max_width]" id="pg-login-maxw" min="320" max="760" step="10" /></div>
                            <div class="pg-field"><label>Padding Interno (px)</label><input type="number" name="params[login_padding]" id="pg-login-pad" min="16" max="72" /></div>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Radio Bordes Tarjeta (px)</label><input type="number" name="params[login_radius]" id="pg-login-radius" min="0" max="48" /></div>
                            <div class="pg-field"><label>Radio Campos / Botón (px)</label><input type="number" name="params[login_input_radius]" id="pg-login-in-rad" min="0" max="40" /></div>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Grosor Borde Tarjeta (px)</label><input type="number" name="params[login_border_width]" id="pg-login-bw" min="0" max="8" /></div>
                            <div class="pg-field"><label>Desenfoque Lightbox (px)</label><input type="number" name="params[login_backdrop_blur]" id="pg-login-blur" min="0" max="24" /></div>
                        </div>
                        <div class="pg-color-grid">
                            <label class="pg-color-item"><span>Fondo Tarjeta</span><input type="color" name="params[login_card_bg]" id="pg-login-card-bg" /></label>
                            <label class="pg-color-item"><span>Borde Tarjeta</span><input type="color" name="params[login_border_color]" id="pg-login-bc" /></label>
                            <label class="pg-color-item"><span>Color Título</span><input type="color" name="params[login_title_color]" id="pg-login-tit-col" /></label>
                            <label class="pg-color-item"><span>Color Texto</span><input type="color" name="params[login_text_color]" id="pg-login-txt-col" /></label>
                            <label class="pg-color-item"><span>Fondo Campos</span><input type="color" name="params[login_input_bg]" id="pg-login-in-bg" /></label>
                            <label class="pg-color-item"><span>Borde Campos</span><input type="color" name="params[login_input_border]" id="pg-login-in-bc" /></label>
                            <label class="pg-color-item"><span>Fondo Botón</span><input type="color" name="params[login_btn_bg]" id="pg-login-btn-bg" /></label>
                            <label class="pg-color-item"><span>Texto Botón</span><input type="color" name="params[login_btn_text_color]" id="pg-login-btn-txtcol" /></label>
                            <label class="pg-color-item"><span>Hover Botón</span><input type="color" name="params[login_btn_hover_bg]" id="pg-login-btn-hov" /></label>
                        </div>
                    </div>
                </details>
            </div>

            <!-- ==================== 2. ESTILOS Y HOVER ==================== -->
            <div class="pg-pane" data-pane="presets" hidden>
                <div class="pg-presets-grid">
                    <button type="button" class="pg-preset-card" data-preset="preset1"><span class="pg-preset-swatch" style="background:#43658B"></span><span>Preset 1</span></button>
                    <button type="button" class="pg-preset-card" data-preset="preset2"><span class="pg-preset-swatch" style="background:#881337"></span><span>Preset 2</span></button>
                    <button type="button" class="pg-preset-card" data-preset="preset3"><span class="pg-preset-swatch" style="background:#18181b"></span><span>Preset 3</span></button>
                    <button type="button" class="pg-preset-card" data-preset="preset4"><span class="pg-preset-swatch" style="background:#047857"></span><span>Preset 4</span></button>
                </div>
                <label class="pg-switch pg-mt-sm"><input type="checkbox" name="params[custom_style_enable]" id="pg-custom-style-enable" value="1" /><span data-i18n="lbl_custom_style">Personalizar colores y Hover por áreas</span></label>
                <details class="pg-acc">
                    <summary class="pg-acc__head" data-i18n="acc_body">Cuerpo, Botones y Enlaces (Normal + Hover)</summary>
                    <div class="pg-acc__body pg-color-grid">
                        <label class="pg-color-item"><span data-i18n="col_primary">Primario</span><input type="color" name="params[color_primary]" id="pg-color-primary" /></label>
                        <label class="pg-color-item"><span>Primario Hover</span><input type="color" name="params[color_primary_hover]" id="pg-color-primary-hover" /></label>
                        <label class="pg-color-item"><span data-i18n="col_secondary">Secundario</span><input type="color" name="params[color_secondary]" id="pg-color-secondary" /></label>
                        <label class="pg-color-item"><span>Secundario Hover</span><input type="color" name="params[color_secondary_hover]" id="pg-color-secondary-hover" /></label>
                        <label class="pg-color-item"><span>Enlaces</span><input type="color" name="params[color_link]" id="pg-color-link" /></label>
                        <label class="pg-color-item"><span>Enlaces Hover</span><input type="color" name="params[color_link_hover]" id="pg-color-link-hover" /></label>
                        <label class="pg-color-item"><span data-i18n="col_bg">Fondo Página</span><input type="color" name="params[color_bg]" id="pg-color-bg" /></label>
                        <label class="pg-color-item"><span data-i18n="col_surface">Superficies</span><input type="color" name="params[color_surface]" id="pg-color-surface" /></label>
                        <label class="pg-color-item"><span data-i18n="col_text">Texto Base</span><input type="color" name="params[color_text]" id="pg-color-text" /></label>
                        <label class="pg-color-item"><span data-i18n="col_heading">Títulos</span><input type="color" name="params[color_heading]" id="pg-color-heading" /></label>
                    </div>
                </details>
                <details class="pg-acc">
                    <summary class="pg-acc__head" data-i18n="acc_header">Cabecera (Plano o Difuminado) y Barra Superior</summary>
                    <div class="pg-acc__body">
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Estilo Fondo Cabecera</label>
                                <select name="params[header_bg_mode]" id="pg-header-bg-mode">
                                    <option value="flat">Color Plano Sólido</option>
                                    <option value="gradient">Difuminado / Degradado</option>
                                </select>
                            </div>
                            <label class="pg-color-item"><span>Color Difuminado</span><input type="color" name="params[header_grad_color]" id="pg-header-grad-color" /></label>
                        </div>
                        <div class="pg-color-grid">
                            <label class="pg-color-item"><span data-i18n="col_hdr_bg">Fondo Cabecera</span><input type="color" name="params[header_bg_color]" id="pg-header-bg-color" /></label>
                            <label class="pg-color-item"><span data-i18n="col_hdr_txt">Texto Cabecera</span><input type="color" name="params[header_text_color]" id="pg-header-text-color" /></label>
                            <label class="pg-color-item"><span>Cabecera Hover</span><input type="color" name="params[header_link_hover]" id="pg-header-link-hover" /></label>
                            <label class="pg-color-item"><span>Fondo Top Bar</span><input type="color" name="params[topbar_bg_color]" id="pg-topbar-bg-2" /></label>
                        </div>
                    </div>
                </details>
                <details class="pg-acc">
                    <summary class="pg-acc__head">Menú y Submenús (Normal + Hover)</summary>
                    <div class="pg-acc__body pg-color-grid">
                        <label class="pg-color-item"><span>Enlace Menú</span><input type="color" name="params[menu_link_color]" id="pg-menu-link" /></label>
                        <label class="pg-color-item"><span>Menú Hover</span><input type="color" name="params[menu_hover_color]" id="pg-menu-hover" /></label>
                        <label class="pg-color-item"><span>Menú Activo</span><input type="color" name="params[menu_active_color]" id="pg-menu-active" /></label>
                        <label class="pg-color-item"><span>Fondo Submenú</span><input type="color" name="params[submenu_bg_color]" id="pg-submenu-bg" /></label>
                        <label class="pg-color-item"><span>Submenú Hover</span><input type="color" name="params[submenu_hover_color]" id="pg-submenu-hover" /></label>
                    </div>
                </details>
                <details class="pg-acc">
                    <summary class="pg-acc__head">Enlaces Externos (Icono y Subrayado)</summary>
                    <div class="pg-acc__body">
                        <p class="pg-help">Resalta automáticamente los enlaces que apuntan fuera de tu dominio con subrayado y el icono clásico de cuadrado con flecha.</p>
                        <label class="pg-switch"><input type="checkbox" name="params[ext_links_enable]" id="pg-ext-links-on" value="1" /><span>Activar estilo de enlaces externos</span></label>
                        <div class="pg-field">
                            <label>¿Dónde aplicar el marcado de enlaces externos?</label>
                            <select name="params[ext_links_scope]" id="pg-ext-links-scope">
                                <option value="article">Solo dentro de los artículos (Recomendado)</option>
                                <option value="main">En todo el contenido principal y módulos</option>
                                <option value="all">En toda la web (excepto menú y pie)</option>
                            </select>
                        </div>
                        <div class="pg-field-row">
                            <label class="pg-switch"><input type="checkbox" name="params[ext_links_underline]" id="pg-ext-links-ul" value="1" /><span>Subrayado</span></label>
                            <label class="pg-switch"><input type="checkbox" name="params[ext_links_icon]" id="pg-ext-links-icon" value="1" /><span>Icono cuadrado + flecha</span></label>
                        </div>
                        <label class="pg-switch"><input type="checkbox" name="params[ext_links_newtab]" id="pg-ext-links-newtab" value="1" /><span>Abrir en pestaña nueva (target="_blank")</span></label>
                        <div class="pg-color-grid">
                            <label class="pg-color-item"><span>Color Enlace Externo</span><input type="color" name="params[ext_links_color]" id="pg-ext-links-col" /></label>
                            <label class="pg-color-item"><span>Hover Enlace Externo</span><input type="color" name="params[ext_links_hover_color]" id="pg-ext-links-hov" /></label>
                        </div>
                    </div>
                </details>

                <details class="pg-acc">
                    <summary class="pg-acc__head" data-i18n="acc_footer">Pie de Página (Normal + Hover)</summary>
                    <div class="pg-acc__body pg-color-grid">
                        <label class="pg-color-item"><span data-i18n="col_ftr_bg">Fondo Footer</span><input type="color" name="params[footer_bg_color]" id="pg-footer-bg" /></label>
                        <label class="pg-color-item"><span data-i18n="col_ftr_txt">Texto Footer</span><input type="color" name="params[footer_text_color]" id="pg-footer-text" /></label>
                        <label class="pg-color-item"><span>Enlaces Footer</span><input type="color" name="params[footer_link_color]" id="pg-footer-link" /></label>
                        <label class="pg-color-item"><span>Enlaces Hover</span><input type="color" name="params[footer_link_hover]" id="pg-footer-link-hover" /></label>
                    </div>
                </details>
            </div>

            <!-- ==================== 3. ESTRUCTURA (ESTILO HELIX LIMPIO) ==================== -->
            <div class="pg-pane" data-pane="layout" hidden>
                <div class="pg-layout-guide pg-mb-sm">
                    <div class="pg-layout-guide__title">Cómo crear y usar posiciones nuevas</div>
                    <ol class="pg-layout-guide__steps">
                        <li>Ve a <strong>Contenido → Módulos</strong>, escribe el nombre de tu posición nueva y pulsa <strong>Enter</strong>.</li>
                        <li>Aquí en <strong>Estructura</strong>, abre la columna y elige esa posición.</li>
                        <li>Guarda y limpia la caché para ver el módulo en la web.</li>
                    </ol>
                    <div class="pg-layout-guide__warn"><strong>Aviso:</strong> Si tu hosting bloquea la edición de archivos de la plantilla, el módulo se verá igual en la web, pero puede que no aparezca en los desplegables de Joomla hasta que el hosting dé permisos.</div>
                </div>
                <div id="pg-layout-rows-list" class="pg-lb-canvas"></div>
                <button type="button" id="pg-add-layout-row" class="pg-btn-primary-soft pg-w-full" data-i18n="btn_add_row">+ Añadir Nueva Fila</button>
                <div class="pg-field-row pg-mt-sm">
                    <button type="button" id="pg-export-layout-json" class="pg-btn-secondary">Exportar Estructura</button>
                    <label class="pg-btn-secondary pg-file-label" style="cursor:pointer;text-align:center;">
                        <span>Importar Estructura</span>
                        <input type="file" id="pg-import-layout-json" accept="application/json" hidden />
                    </label>
                </div>
                <input type="hidden" name="params[layout_builder_json]" id="pg-layout-builder-json" />
            </div>

            <!-- ==================== 4. MENÚS ==================== -->
            <div class="pg-pane" data-pane="navigation" hidden>
                <details class="pg-acc" open>
                    <summary class="pg-acc__head" data-i18n="acc_menus">Gestor de Menús</summary>
                    <div class="pg-acc__body">
                        <div class="pg-field-row-action">
                            <div class="pg-field"><label data-i18n="lbl_active_menu">Menú activo</label><select name="params[nav_selected_menu]" id="pg-nav-menu-select">{$mh}</select></div>
                            <a id="pg-open-backend-menu" href="#" target="_blank" rel="noopener noreferrer" class="pg-btn-secondary" data-i18n="btn_open_joomla">Abrir en Joomla</a>
                        </div>
                        <div class="pg-quick-add-menu">
                            <input type="text" id="pg-new-menu-title" data-i18n-ph="ph_new_menu" placeholder="Nuevo enlace de menú..." />
                            <button type="button" id="pg-btn-create-menu-item" class="pg-btn-primary-soft" data-i18n="btn_add">+ Añadir</button>
                        </div>
                        <div id="pg-menu-items-tree" class="pg-menu-tree">{$initialMenuTreeHtml}</div>
                    </div>
                </details>

                <details class="pg-acc" open>
                    <summary class="pg-acc__head">Indicador en Ítems de Menú (Punto / Raya)</summary>
                    <div class="pg-acc__body">
                        <p class="pg-help">Añade un punto o raya debajo o encima del ítem activo (y opcionalmente al pasar el ratón) sin escribir CSS.</p>
                        <label class="pg-switch"><input type="checkbox" name="params[menu_indicator_enable]" id="pg-mind-enable" value="1" /><span>Activar indicador (punto o raya) en el menú</span></label>
                        <div class="pg-field-row">
                            <div class="pg-field">
                                <label>Forma rápida</label>
                                <select name="params[menu_indicator_shape]" id="pg-mind-shape">
                                    <option value="dot">Punto redondo (6×6 px)</option>
                                    <option value="line">Raya centrada (24×3 px)</option>
                                    <option value="full">Raya ancho del ítem (100%)</option>
                                    <option value="custom">Personalizado (Medidas libres)</option>
                                </select>
                            </div>
                            <div class="pg-field">
                                <label>Posición respecto al texto</label>
                                <select name="params[menu_indicator_pos]" id="pg-mind-pos">
                                    <option value="bottom">Debajo del ítem</option>
                                    <option value="top">Encima del ítem</option>
                                </select>
                            </div>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Ancho (ej: 6px, 28px o 100%)</label><input type="text" name="params[menu_indicator_width]" id="pg-mind-width" placeholder="6px" /></div>
                            <div class="pg-field"><label>Grosor / Alto (px)</label><input type="number" name="params[menu_indicator_height]" id="pg-mind-height" min="1" max="24" /></div>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Distancia desde el ítem (px)</label><input type="number" name="params[menu_indicator_offset]" id="pg-mind-offset" min="-10" max="40" /></div>
                            <div class="pg-field"><label>Radio esquinas (px)</label><input type="number" name="params[menu_indicator_radius]" id="pg-mind-radius" min="0" max="50" /></div>
                        </div>
                        <div class="pg-color-grid">
                            <label class="pg-color-item"><span>Color Indicador Activo</span><input type="color" name="params[menu_indicator_color]" id="pg-mind-color" /></label>
                            <label class="pg-color-item"><span>Color en Hover</span><input type="color" name="params[menu_indicator_hover_color]" id="pg-mind-hover-color" /></label>
                        </div>
                        <label class="pg-switch"><input type="checkbox" name="params[menu_indicator_show_hover]" id="pg-mind-show-hover" value="1" /><span>Mostrar también al pasar el ratón (Hover)</span></label>
                    </div>
                </details>
            </div>

            <!-- ==================== 5. FUENTES ==================== -->
            <div class="pg-pane" data-pane="typography" hidden>
                <details class="pg-acc">
                    <summary class="pg-acc__head">Google Fonts (Opcional)</summary>
                    <div class="pg-acc__body">
                        <p class="pg-help">Por defecto PG Framework usa pilas nativas (0 KB) y fuentes locales. Si deseas usar <strong>Google Fonts</strong>, selecciónalas directamente en cualquier desplegable de fuente o añade aquí nombres adicionales separados por coma (ej: <code>Outfit, Raleway</code>).</p>
                        <div class="pg-field"><label>Familias Google Fonts extra (opcional)</label><input type="text" name="params[google_fonts_custom]" id="pg-google-fonts-custom" placeholder="Ej: Outfit, Raleway, Nunito" /></div>
                    </div>
                </details>
                <details class="pg-acc">
                    <summary class="pg-acc__head" data-i18n="acc_local_fonts">Gestor de Fuentes Locales</summary>
                    <div class="pg-acc__body">
                        <div class="pg-field"><label data-i18n="lbl_font_name">Nombre de fuente</label><input type="text" id="pg-upload-font-name" placeholder="Inter Variable" /></div>
                        <div class="pg-upload-box">
                            <input type="file" id="pg-upload-font-file" accept=".woff2,.woff,.ttf,.otf" />
                            <button type="button" id="pg-btn-upload-font" class="pg-btn-primary-soft" data-i18n="btn_upload_font">Subir e Instalar Fuente</button>
                        </div>
                        <button type="button" id="pg-refresh-fonts" class="pg-btn-secondary" data-i18n="btn_sync_fonts">Sincronizar fuentes</button>
                        <div id="pg-installed-fonts-list" class="pg-fonts-chips"></div>
                    </div>
                </details>

                <details class="pg-acc">
                    <summary class="pg-acc__head">Texto Base (Body)</summary>
                    <div class="pg-acc__body">
                        <label class="pg-switch"><input type="checkbox" name="params[typo_body_enable]" id="pg-typo-body-on" value="1" /><span>Personalizar tipografía del cuerpo</span></label>
                        <div class="pg-field">
                            <label>Familia Tipográfica</label>
                            <select name="params[font_stack_body]" id="pg-font-body" class="pg-font-selector">
                                <option value="system-ui">System UI (Nativa 0 KB)</option>
                                <option value="humanist">Humanista Limpia</option>
                                <option value="geometric">Geométrica Moderna</option>
                                <option value="editorial">Editorial (Serif)</option>
                                <option value="mono">Monoespaciada Técnica</option>
                            </select>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Tamaño Base (px)</label><input type="number" name="params[font_size_base]" id="pg-font-size" min="12" max="26" /></div>
                            <div class="pg-field"><label>Peso (Font Weight)</label>
                                <select name="params[body_font_weight]" id="pg-body-weight">
                                    <option value="300">300 (Light)</option>
                                    <option value="400">400 (Regular)</option>
                                    <option value="500">500 (Medium)</option>
                                    <option value="600">600 (Semi-Bold)</option>
                                </select>
                            </div>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Interlineado (Line Height)</label><input type="number" name="params[line_height_base]" id="pg-line-height" min="1.1" max="2.4" step="0.05" /></div>
                            <div class="pg-field"><label>Espaciado Letras (em)</label><input type="number" name="params[body_letter_spacing]" id="pg-body-ls" min="-0.05" max="0.25" step="0.01" /></div>
                        </div>
                    </div>
                </details>

                <details class="pg-acc">
                    <summary class="pg-acc__head">Encabezados (H1 – H6)</summary>
                    <div class="pg-acc__body">
                        <label class="pg-switch"><input type="checkbox" name="params[typo_heading_enable]" id="pg-typo-head-on" value="1" /><span>Personalizar tipografía de títulos</span></label>
                        <div class="pg-field">
                            <label>Familia Tipográfica</label>
                            <select name="params[font_stack_heading]" id="pg-font-heading" class="pg-font-selector">
                                <option value="inherit-body">Igual que el Cuerpo</option>
                                <option value="system-ui">System UI (Nativa 0 KB)</option>
                                <option value="humanist">Humanista Limpia</option>
                                <option value="geometric">Geométrica Moderna</option>
                                <option value="editorial">Editorial (Serif)</option>
                                <option value="mono">Monoespaciada Técnica</option>
                            </select>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Peso (Font Weight)</label>
                                <select name="params[heading_weight]" id="pg-heading-weight">
                                    <option value="400">400 (Regular)</option>
                                    <option value="500">500 (Medium)</option>
                                    <option value="600">600 (Semi-Bold)</option>
                                    <option value="700">700 (Bold)</option>
                                    <option value="800">800 (Extra-Bold)</option>
                                    <option value="900">900 (Black)</option>
                                </select>
                            </div>
                            <div class="pg-field"><label>Transformación</label>
                                <select name="params[heading_transform]" id="pg-heading-transform">
                                    <option value="none">Normal</option>
                                    <option value="uppercase">MAYÚSCULAS</option>
                                    <option value="capitalize">Capitalizar Palabras</option>
                                    <option value="lowercase">minúsculas</option>
                                </select>
                            </div>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Interlineado Títulos</label><input type="number" name="params[heading_line_height]" id="pg-heading-lh" min="1.0" max="2.0" step="0.05" /></div>
                            <div class="pg-field"><label>Espaciado Letras (em)</label><input type="number" name="params[heading_letter_spacing]" id="pg-heading-ls" min="-0.06" max="0.3" step="0.01" /></div>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Estilo</label>
                                <select name="params[heading_style]" id="pg-heading-style">
                                    <option value="normal">Normal</option>
                                    <option value="italic">Cursiva (Italic)</option>
                                </select>
                            </div>
                            <div class="pg-field"><label>Tamaño H1 (px)</label><input type="number" name="params[h1_font_size]" id="pg-h1-size" min="20" max="80" /></div>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Tamaño H2 (px)</label><input type="number" name="params[h2_font_size]" id="pg-h2-size" min="18" max="64" /></div>
                            <div class="pg-field"><label>Tamaño H3 (px)</label><input type="number" name="params[h3_font_size]" id="pg-h3-size" min="16" max="48" /></div>
                        </div>
                    </div>
                </details>

                <details class="pg-acc">
                    <summary class="pg-acc__head">Menú y Navegación</summary>
                    <div class="pg-acc__body">
                        <label class="pg-switch"><input type="checkbox" name="params[typo_nav_enable]" id="pg-typo-nav-on" value="1" /><span>Personalizar tipografía del menú</span></label>
                        <div class="pg-field">
                            <label>Familia Tipográfica</label>
                            <select name="params[font_stack_nav]" id="pg-font-nav" class="pg-font-selector">
                                <option value="inherit-body">Igual que el Cuerpo</option>
                                <option value="system-ui">System UI</option>
                                <option value="humanist">Humanista Limpia</option>
                                <option value="geometric">Geométrica Moderna</option>
                                <option value="editorial">Editorial (Serif)</option>
                            </select>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Tamaño Menú (px)</label><input type="number" name="params[nav_font_size]" id="pg-nav-size" min="11" max="26" /></div>
                            <div class="pg-field"><label>Peso</label>
                                <select name="params[nav_font_weight]" id="pg-nav-weight">
                                    <option value="400">400 (Regular)</option>
                                    <option value="500">500 (Medium)</option>
                                    <option value="600">600 (Semi-Bold)</option>
                                    <option value="700">700 (Bold)</option>
                                </select>
                            </div>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Transformación</label>
                                <select name="params[nav_transform]" id="pg-nav-transform">
                                    <option value="none">Normal</option>
                                    <option value="uppercase">MAYÚSCULAS</option>
                                    <option value="capitalize">Capitalizar</option>
                                </select>
                            </div>
                            <div class="pg-field"><label>Espaciado Letras (em)</label><input type="number" name="params[nav_letter_spacing]" id="pg-nav-ls" min="-0.04" max="0.25" step="0.01" /></div>
                        </div>
                    </div>
                </details>

                <details class="pg-acc">
                    <summary class="pg-acc__head">Botones (Buttons)</summary>
                    <div class="pg-acc__body">
                        <label class="pg-switch"><input type="checkbox" name="params[typo_btn_enable]" id="pg-typo-btn-on" value="1" /><span>Personalizar tipografía de botones</span></label>
                        <div class="pg-field">
                            <label>Familia Tipográfica</label>
                            <select name="params[font_stack_btn]" id="pg-font-btn" class="pg-font-selector">
                                <option value="inherit-body">Igual que el Cuerpo</option>
                                <option value="system-ui">System UI</option>
                                <option value="humanist">Humanista Limpia</option>
                                <option value="geometric">Geométrica Moderna</option>
                            </select>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Tamaño Botón (px)</label><input type="number" name="params[btn_font_size]" id="pg-btn-size" min="11" max="24" /></div>
                            <div class="pg-field"><label>Peso</label>
                                <select name="params[btn_font_weight]" id="pg-btn-weight">
                                    <option value="500">500 (Medium)</option>
                                    <option value="600">600 (Semi-Bold)</option>
                                    <option value="700">700 (Bold)</option>
                                </select>
                            </div>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Transformación</label>
                                <select name="params[btn_transform]" id="pg-btn-transform">
                                    <option value="none">Normal</option>
                                    <option value="uppercase">MAYÚSCULAS</option>
                                    <option value="capitalize">Capitalizar</option>
                                </select>
                            </div>
                            <div class="pg-field"><label>Espaciado Letras (em)</label><input type="number" name="params[btn_letter_spacing]" id="pg-btn-ls" min="-0.04" max="0.25" step="0.01" /></div>
                        </div>
                    </div>
                </details>

                <details class="pg-acc">
                    <summary class="pg-acc__head">Pie de Página (Footer)</summary>
                    <div class="pg-acc__body">
                        <p class="pg-help">Configura fuente, tamaño y peso del pie de página (sincronizado con <strong>Básico → Pie de Página</strong>).</p>
                        <div class="pg-field">
                            <label>Familia Tipográfica Footer</label>
                            <select id="pg-font-footer-mirror" class="pg-font-selector">
                                <option value="inherit-body">Igual que el Cuerpo</option>
                                <option value="system-ui">System UI</option>
                                <option value="humanist">Humanista Limpia</option>
                                <option value="geometric">Geométrica Moderna</option>
                                <option value="editorial">Editorial (Serif)</option>
                            </select>
                        </div>
                    </div>
                </details>

                <details class="pg-acc">
                    <summary class="pg-acc__head">Selector CSS Personalizado</summary>
                    <div class="pg-acc__body">
                        <label class="pg-switch"><input type="checkbox" name="params[typo_custom_enable]" id="pg-typo-custom-on" value="1" /><span>Activar regla tipográfica a medida</span></label>
                        <div class="pg-field"><label>Selector CSS (ej: .hero-title, blockquote, .card-title)</label><input type="text" name="params[typo_custom_selector]" id="pg-typo-custom-sel" placeholder=".hero-title, blockquote" /></div>
                        <div class="pg-field">
                            <label>Familia Tipográfica</label>
                            <select name="params[typo_custom_font]" id="pg-typo-custom-font" class="pg-font-selector">
                                <option value="editorial">Editorial (Serif)</option>
                                <option value="geometric">Geométrica Moderna</option>
                                <option value="humanist">Humanista Limpia</option>
                                <option value="system-ui">System UI</option>
                            </select>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Tamaño (px)</label><input type="number" name="params[typo_custom_size]" id="pg-typo-custom-size" min="10" max="96" /></div>
                            <div class="pg-field"><label>Peso</label>
                                <select name="params[typo_custom_weight]" id="pg-typo-custom-weight">
                                    <option value="400">400 (Regular)</option>
                                    <option value="600">600 (Semi-Bold)</option>
                                    <option value="700">700 (Bold)</option>
                                    <option value="800">800 (Extra-Bold)</option>
                                </select>
                            </div>
                        </div>
                        <div class="pg-field"><label>Transformación</label>
                            <select name="params[typo_custom_transform]" id="pg-typo-custom-transform">
                                <option value="none">Normal</option>
                                <option value="uppercase">MAYÚSCULAS</option>
                                <option value="capitalize">Capitalizar</option>
                            </select>
                        </div>
                    </div>
                </details>
            </div>

            <!-- ==================== 6. BLOG VISUAL BUILDER ==================== -->
            <div class="pg-pane" data-pane="blog" hidden>
                <details class="pg-acc">
                    <summary class="pg-acc__head" data-i18n="acc_blog_mode">Motor y Diseño del Blog</summary>
                    <div class="pg-acc__body">
                        <div class="pg-field">
                            <label>Nº total de artículos por página</label>
                            <input type="number" name="params[blog_items_per_page]" id="pg-blog-items-per-page" min="1" max="60" placeholder="Ej: 9" />
                        </div>
                        <div class="pg-field">
                            <label>Navegación inferior (Paginación)</label>
                            <select name="params[blog_pagination_type]" id="pg-blog-pagination-type">
                                <option value="numbers">Números y Flechas (Estándar)</option>
                                <option value="pills">Botones Cápsula (Pills)</option>
                                <option value="minimal">Minimalista (Anterior / Siguiente)</option>
                                <option value="compact">Compacta (Sin bordes)</option>
                            </select>
                        </div>
                        <div class="pg-color-grid">
                            <label class="pg-color-item"><span>Fondo Paginación</span><input type="color" name="params[blog_pag_bg]" id="pg-blog-pag-bg" /></label>
                            <label class="pg-color-item"><span>Texto Paginación</span><input type="color" name="params[blog_pag_text]" id="pg-blog-pag-text" /></label>
                            <label class="pg-color-item"><span>Borde Paginación</span><input type="color" name="params[blog_pag_border_color]" id="pg-blog-pag-bc" /></label>
                            <label class="pg-color-item"><span>Fondo Página Activa</span><input type="color" name="params[blog_pag_active_bg]" id="pg-blog-pag-act-bg" /></label>
                            <label class="pg-color-item"><span>Texto Página Activa</span><input type="color" name="params[blog_pag_active_text]" id="pg-blog-pag-act-txt" /></label>
                            <label class="pg-color-item"><span>Borde Página Activa</span><input type="color" name="params[blog_pag_active_border]" id="pg-blog-pag-act-bc" /></label>
                            <label class="pg-color-item"><span>Fondo Hover</span><input type="color" name="params[blog_pag_hover_bg]" id="pg-blog-pag-hov-bg" /></label>
                            <label class="pg-color-item"><span>Texto Hover</span><input type="color" name="params[blog_pag_hover_text]" id="pg-blog-pag-hov-txt" /></label>
                        </div>
                        <div class="pg-field-row">
                            <label class="pg-switch"><input type="checkbox" name="params[blog_show_search]" id="pg-blog-show-search" value="1" /><span data-i18n="lbl_blog_search">Mostrar buscador</span></label>
                            <label class="pg-switch"><input type="checkbox" name="params[blog_show_cat_filter]" id="pg-blog-show-cats" value="1" /><span data-i18n="lbl_blog_cats">Selector categorías</span></label>
                        </div>
                    </div>
                </details>

                <details class="pg-acc">
                    <summary class="pg-acc__head" data-i18n="acc_blog_builder">Filas, Columnas y Módulos del Blog</summary>
                    <div class="pg-acc__body">
                        <p class="pg-help" data-i18n="help_blog_builder">Pon 0 artículos si no quieres destacado, elige módulos desde el desplegable o añade varios módulos por fila.</p>
                        <div id="pg-blog-rows-list" class="pg-rows-list"></div>
                        <div class="pg-field-row">
                            <button type="button" id="pg-add-blog-articles-row" class="pg-btn-primary-soft" data-i18n="btn_add_blog_row">+ Fila Artículos</button>
                            <button type="button" id="pg-add-blog-module-row" class="pg-btn-secondary" data-i18n="btn_add_blog_mod">+ Fila Módulos / Banners</button>
                        </div>
                        <input type="hidden" name="params[blog_builder_json]" id="pg-blog-builder-json" />
                    </div>
                </details>

                <details class="pg-acc">
                    <summary class="pg-acc__head">Artículo Completo (Vista, Lectura, Imagen y Título)</summary>
                    <div class="pg-acc__body">
                        <div class="pg-field">
                            <label>Vista / Diseño del Artículo Completo</label>
                            <select name="params[article_full_layout]" id="pg-art-full-layout">
                                <option value="default">Default (Ancho estándar de plantilla)</option>
                                <option value="boxed">Compacto tipo Box (Tarjeta centrada 840px)</option>
                                <option value="fullwidth">Ancho Completo (Imagen 100% pantalla)</option>
                            </select>
                        </div>
                        <label class="pg-switch"><input type="checkbox" name="params[article_reader_tools]" id="pg-art-reader-tools" value="1" /><span>Barra de lectura para el visitante (Tamaño, Peso y Modo Oscuro/Sepia)</span></label>
                        <label class="pg-switch"><input type="checkbox" name="params[blog_social_share]" id="pg-blog-social-share" value="1" /><span>Botones para compartir el post en redes sociales (solo en artículos)</span></label>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Texto compartir</label><input type="text" name="params[blog_social_share_label]" id="pg-blog-share-label" placeholder="Compartir este artículo:" /></div>
                            <div class="pg-field"><label>Ubicación en el artículo</label>
                                <select name="params[blog_social_share_pos]" id="pg-blog-share-pos">
                                    <option value="bottom">Al final del artículo</option>
                                    <option value="top">Debajo del título</option>
                                    <option value="both">Arriba y abajo</option>
                                </select>
                            </div>
                        </div>
                        <div class="pg-field">
                            <label>Índice desplegable automático (Tabla de contenidos global)</label>
                            <select name="params[article_toc_position]" id="pg-art-toc-pos">
                                <option value="off">Desactivado</option>
                                <option value="top">Al principio del artículo</option>
                                <option value="after_first_p">Después del primer párrafo</option>
                            </select>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Título del Índice</label><input type="text" name="params[article_toc_title]" id="pg-art-toc-title" placeholder="Índice de contenidos" /></div>
                            <label class="pg-switch"><input type="checkbox" name="params[article_toc_open]" id="pg-art-toc-open" value="1" /><span>Abierto por defecto</span></label>
                        </div>
                        <hr style="border:none;border-top:1px solid #e2e8f0;margin:4px 0;" />
                        <p class="pg-help"><strong>Imagen Principal del Artículo:</strong></p>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Posición respecto al título</label>
                                <select name="params[article_image_position]" id="pg-art-img-pos">
                                    <option value="above">Encima del título</option>
                                    <option value="below">Debajo del título</option>
                                </select>
                            </div>
                            <div class="pg-field"><label>Alineación horizontal</label>
                                <select name="params[article_image_align]" id="pg-art-img-align">
                                    <option value="center">Centro (Ancho completo)</option>
                                    <option value="left">Izquierda</option>
                                    <option value="right">Derecha</option>
                                </select>
                            </div>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Margen Superior (px)</label><input type="number" name="params[article_image_mt]" id="pg-art-img-mt" min="0" max="120" /></div>
                            <div class="pg-field"><label>Margen Inferior (px)</label><input type="number" name="params[article_image_mb]" id="pg-art-img-mb" min="0" max="120" /></div>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Padding Interno (px)</label><input type="number" name="params[article_image_padding]" id="pg-art-img-pad" min="0" max="64" /></div>
                            <div class="pg-field"><label>Radio Esquinas (px)</label><input type="number" name="params[article_image_radius]" id="pg-art-img-rad" min="0" max="64" /></div>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Grosor Borde (px)</label><input type="number" name="params[article_image_border_width]" id="pg-art-img-bw" min="0" max="12" /></div>
                            <label class="pg-color-item"><span>Color Borde</span><input type="color" name="params[article_image_border_color]" id="pg-art-img-bc" /></label>
                        </div>
                        <div class="pg-field"><label>Sombra Imagen</label>
                            <select name="params[article_image_shadow]" id="pg-art-img-sh">
                                <option value="none">Sin sombra</option>
                                <option value="sm">Suave (SM)</option>
                                <option value="md">Media (MD)</option>
                                <option value="lg">Intensa (LG)</option>
                            </select>
                        </div>
                        <hr style="border:none;border-top:1px solid #e2e8f0;margin:4px 0;" />
                        <p class="pg-help"><strong>Título del Artículo:</strong></p>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Alineación Título</label>
                                <select name="params[article_title_align]" id="pg-art-tit-align">
                                    <option value="left">Izquierda</option>
                                    <option value="center">Centro</option>
                                    <option value="right">Derecha</option>
                                </select>
                            </div>
                            <div class="pg-field"><label>Sombra Título</label>
                                <select name="params[article_title_shadow]" id="pg-art-tit-sh">
                                    <option value="none">Sin sombra</option>
                                    <option value="sm">Suave (SM)</option>
                                    <option value="md">Media (MD)</option>
                                    <option value="lg">Intensa (LG)</option>
                                </select>
                            </div>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Margen Superior (px)</label><input type="number" name="params[article_title_mt]" id="pg-art-tit-mt" min="0" max="120" /></div>
                            <div class="pg-field"><label>Margen Inferior (px)</label><input type="number" name="params[article_title_mb]" id="pg-art-tit-mb" min="0" max="120" /></div>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Padding Interno (px)</label><input type="number" name="params[article_title_padding]" id="pg-art-tit-pad" min="0" max="64" /></div>
                            <div class="pg-field"><label>Radio Esquinas (px)</label><input type="number" name="params[article_title_radius]" id="pg-art-tit-rad" min="0" max="48" /></div>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Grosor Borde (px)</label><input type="number" name="params[article_title_border_width]" id="pg-art-tit-bw" min="0" max="12" /></div>
                            <label class="pg-color-item"><span>Color Borde</span><input type="color" name="params[article_title_border_color]" id="pg-art-tit-bc" /></label>
                        </div>
                        <div class="pg-field"><label>Fondo Título (opcional, ej: #f8fafc)</label><input type="text" name="params[article_title_bg]" id="pg-art-tit-bg" placeholder="Transparente si está vacío" /></div>
                    </div>
                </details>

                <details class="pg-acc">
                    <summary class="pg-acc__head">Botón "Leer más" (Alternativas y Personalizado)</summary>
                    <div class="pg-acc__body">
                        <div class="pg-field">
                            <label>Estilo del botón Leer más</label>
                            <select name="params[blog_readmore_style]" id="pg-blog-rm-style">
                                <option value="solid">1. Sólido clásico (Color primario)</option>
                                <option value="pill">2. Cápsula moderna (Pill redondeada)</option>
                                <option value="outline">3. Contorno (Borde primario transparente)</option>
                                <option value="soft">4. Suave tintado (Fondo pastel moderno)</option>
                                <option value="link">5. Enlace limpio sin caja</option>
                                <option value="gradient">6. Degradado moderno</option>
                                <option value="custom">7. Personalizado (Custom total)</option>
                            </select>
                        </div>
                        <label class="pg-switch"><input type="checkbox" name="params[blog_rm_arrow]" id="pg-blog-rm-arrow" value="1" /><span>Añadir flecha animada (→) al botón</span></label>
                        <div id="pg-blog-rm-custom-box" style="display:flex;flex-direction:column;gap:.55rem;padding-top:.45rem;border-top:1px solid #e2e8f0;">
                            <p class="pg-help"><strong>Ajustes Personalizados (Custom):</strong></p>
                            <div class="pg-color-grid">
                                <label class="pg-color-item"><span>Fondo</span><input type="color" name="params[blog_rm_bg]" id="pg-blog-rm-bg" /></label>
                                <label class="pg-color-item"><span>Texto</span><input type="color" name="params[blog_rm_text]" id="pg-blog-rm-text" /></label>
                                <label class="pg-color-item"><span>Borde</span><input type="color" name="params[blog_rm_border_color]" id="pg-blog-rm-bc" /></label>
                                <label class="pg-color-item"><span>Fondo Hover</span><input type="color" name="params[blog_rm_bg_hover]" id="pg-blog-rm-bg-hov" /></label>
                                <label class="pg-color-item"><span>Texto Hover</span><input type="color" name="params[blog_rm_text_hover]" id="pg-blog-rm-text-hov" /></label>
                                <label class="pg-color-item"><span>Borde Hover</span><input type="color" name="params[blog_rm_border_hover]" id="pg-blog-rm-bc-hov" /></label>
                            </div>
                            <div class="pg-field-row">
                                <div class="pg-field"><label>Grosor Borde (px)</label><input type="number" name="params[blog_rm_border_width]" id="pg-blog-rm-bw" min="0" max="8" /></div>
                                <div class="pg-field"><label>Radio Esquinas (px)</label><input type="number" name="params[blog_rm_radius]" id="pg-blog-rm-rad" min="0" max="50" /></div>
                            </div>
                            <div class="pg-field-row">
                                <div class="pg-field"><label>Padding Vertical (px)</label><input type="number" name="params[blog_rm_pad_y]" id="pg-blog-rm-py" min="2" max="28" /></div>
                                <div class="pg-field"><label>Padding Horizontal (px)</label><input type="number" name="params[blog_rm_pad_x]" id="pg-blog-rm-px" min="6" max="48" /></div>
                            </div>
                            <div class="pg-field-row">
                                <div class="pg-field"><label>Tamaño Texto (px)</label><input type="number" name="params[blog_rm_font_size]" id="pg-blog-rm-size" min="11" max="24" /></div>
                                <div class="pg-field"><label>Peso</label>
                                    <select name="params[blog_rm_font_weight]" id="pg-blog-rm-weight">
                                        <option value="400">400 (Regular)</option>
                                        <option value="500">500 (Medium)</option>
                                        <option value="600">600 (Semi-Bold)</option>
                                        <option value="700">700 (Bold)</option>
                                    </select>
                                </div>
                            </div>
                            <div class="pg-field"><label>Transformación de texto</label>
                                <select name="params[blog_rm_transform]" id="pg-blog-rm-transform">
                                    <option value="none">Normal</option>
                                    <option value="uppercase">MAYÚSCULAS</option>
                                    <option value="capitalize">Capitalizar</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </details>

                <details class="pg-acc">
                    <summary class="pg-acc__head">Etiquetas (Tags) de los Artículos</summary>
                    <div class="pg-acc__body">
                        <p class="pg-help">Personaliza el aspecto de las etiquetas (tags) tanto en el listado del Blog como dentro del artículo completo.</p>
                        <div class="pg-field">
                            <label>Estilo visual de las etiquetas</label>
                            <select name="params[tags_style]" id="pg-tags-style">
                                <option value="pill">1. Cápsula redondeada (Pill)</option>
                                <option value="badge">2. Etiqueta rectangular suave (Badge)</option>
                                <option value="outline">3. Contorno (Borde fino)</option>
                                <option value="hash">4. Minimalista con almohadilla (#tag)</option>
                            </select>
                        </div>
                        <div class="pg-color-grid">
                            <label class="pg-color-item"><span>Fondo Etiqueta</span><input type="color" name="params[tags_bg]" id="pg-tags-bg" /></label>
                            <label class="pg-color-item"><span>Texto Etiqueta</span><input type="color" name="params[tags_text]" id="pg-tags-text" /></label>
                            <label class="pg-color-item"><span>Color Borde</span><input type="color" name="params[tags_border_color]" id="pg-tags-bc" /></label>
                            <label class="pg-color-item"><span>Fondo Hover</span><input type="color" name="params[tags_bg_hover]" id="pg-tags-bg-hov" /></label>
                            <label class="pg-color-item"><span>Texto Hover</span><input type="color" name="params[tags_text_hover]" id="pg-tags-text-hov" /></label>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Grosor Borde (px)</label><input type="number" name="params[tags_border_width]" id="pg-tags-bw" min="0" max="6" /></div>
                            <div class="pg-field"><label>Radio Esquinas (px)</label><input type="number" name="params[tags_radius]" id="pg-tags-rad" min="0" max="50" /></div>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Padding Vertical (px)</label><input type="number" name="params[tags_pad_y]" id="pg-tags-py" min="1" max="20" /></div>
                            <div class="pg-field"><label>Padding Horizontal (px)</label><input type="number" name="params[tags_pad_x]" id="pg-tags-px" min="4" max="32" /></div>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Tamaño Texto (px)</label><input type="number" name="params[tags_font_size]" id="pg-tags-size" min="10" max="20" /></div>
                            <div class="pg-field"><label>Peso</label>
                                <select name="params[tags_font_weight]" id="pg-tags-weight">
                                    <option value="400">400 (Regular)</option>
                                    <option value="500">500 (Medium)</option>
                                    <option value="600">600 (Semi-Bold)</option>
                                    <option value="700">700 (Bold)</option>
                                </select>
                            </div>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Separación entre tags (px)</label><input type="number" name="params[tags_gap]" id="pg-tags-gap" min="2" max="24" /></div>
                            <div class="pg-field"><label>Transformación</label>
                                <select name="params[tags_transform]" id="pg-tags-transform">
                                    <option value="none">Normal</option>
                                    <option value="uppercase">MAYÚSCULAS</option>
                                    <option value="capitalize">Capitalizar</option>
                                    <option value="lowercase">minúsculas</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </details>

                <details class="pg-acc">
                    <summary class="pg-acc__head" data-i18n="acc_blog_cards">Estilo Global de Tarjetas de Artículo</summary>
                    <div class="pg-acc__body">
                        <p class="pg-help"><strong>Títulos de los artículos en vista Blog (independientes de los enlaces):</strong></p>
                        <div class="pg-color-grid">
                            <label class="pg-color-item"><span>Color Título Blog</span><input type="color" name="params[blog_title_color]" id="pg-blog-title-col" /></label>
                            <label class="pg-color-item"><span>Color Título Hover</span><input type="color" name="params[blog_title_hover_color]" id="pg-blog-title-hov" /></label>
                        </div>
                        <label class="pg-switch"><input type="checkbox" name="params[blog_title_underline]" id="pg-blog-title-ul" value="1" /><span>Subrayar títulos de artículos en vista Blog</span></label>
                        <hr style="border:none;border-top:1px solid #e2e8f0;margin:4px 0;" />
                        <div class="pg-color-grid">
                            <label class="pg-color-item"><span data-i18n="col_card_bg">Fondo Tarjeta</span><input type="color" name="params[blog_card_bg]" id="pg-blog-card-bg" /></label>
                            <label class="pg-color-item"><span data-i18n="col_card_bc">Color Borde</span><input type="color" name="params[blog_card_border_color]" id="pg-blog-card-bc" /></label>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label data-i18n="lbl_border_w">Grosor Borde (px)</label><input type="number" name="params[blog_card_border_width]" id="pg-blog-card-bw" min="0" max="10" /></div>
                            <div class="pg-field"><label data-i18n="lbl_radius">Radio Bordes (px)</label><input type="number" name="params[blog_card_radius]" id="pg-blog-card-rad" min="0" max="48" /></div>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label data-i18n="lbl_padding">Padding Interno (px)</label><input type="number" name="params[blog_card_padding]" id="pg-blog-card-pad" min="0" max="64" /></div>
                            <div class="pg-field"><label data-i18n="lbl_gap">Separación Columnas (px)</label><input type="number" name="params[blog_grid_gap]" id="pg-blog-grid-gap" min="0" max="64" /></div>
                        </div>
                    </div>
                </details>

                <details class="pg-acc">
                    <summary class="pg-acc__head" data-i18n="acc_blog_sizes">Tamaños de las 4 Copias de Imagen</summary>
                    <div class="pg-acc__body">
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Small (px)</label><input type="text" name="params[blog_img_small_size]" id="pg-blog-img-small-sz" /></div>
                            <div class="pg-field"><label>Thumbnail (px)</label><input type="text" name="params[blog_img_thumb_size]" id="pg-blog-img-thumb-sz" /></div>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Medium (px)</label><input type="text" name="params[blog_img_medium_size]" id="pg-blog-img-medium-sz" /></div>
                            <div class="pg-field"><label>Large (px)</label><input type="text" name="params[blog_img_large_size]" id="pg-blog-img-large-sz" /></div>
                        </div>
                        <div class="pg-field"><label data-i18n="lbl_crop_q">Calidad recorte (50-100)</label><input type="number" name="params[blog_crop_quality]" id="pg-blog-crop" min="50" max="100" /></div>
                    </div>
                </details>

                <details class="pg-acc">
                    <summary class="pg-acc__head">Artículos Relacionados / Destacados (Blog y Artículo)</summary>
                    <div class="pg-acc__body">
                        <label class="pg-switch"><input type="checkbox" name="params[blog_related_enable]" id="pg-blog-rel-enable" value="1" /><span>Activar bloque de artículos relacionados / destacados</span></label>
                        <div class="pg-field">
                            <label>¿Dónde mostrar este bloque?</label>
                            <div class="pg-toggle-pills">
                                <label class="pg-pill-check"><input type="checkbox" name="params[blog_related_in_article]" id="pg-blog-rel-in-art" value="1" /> En Artículo Completo</label>
                                <label class="pg-pill-check"><input type="checkbox" name="params[blog_related_in_blog]" id="pg-blog-rel-in-blog" value="1" /> En Vista Blog</label>
                                <label class="pg-pill-check"><input type="checkbox" name="params[blog_related_in_list]" id="pg-blog-rel-in-list" value="1" /> En Vista Lista</label>
                            </div>
                        </div>
                        <div class="pg-field">
                            <label>Criterio de selección de artículos</label>
                            <select name="params[blog_related_source]" id="pg-blog-rel-source">
                                <option value="related_cat">Relacionados (Misma categoría)</option>
                                <option value="related_tags">Relacionados (Por etiquetas compartidas)</option>
                                <option value="featured">Artículos Destacados</option>
                                <option value="latest">Últimos artículos publicados</option>
                                <option value="popular">Artículos más leídos</option>
                            </select>
                        </div>
                        <div class="pg-field"><label>Título de la sección</label><input type="text" name="params[blog_related_title]" id="pg-blog-rel-title" placeholder="Artículos Relacionados" /></div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Nº de artículos</label><input type="number" name="params[blog_related_count]" id="pg-blog-rel-count" min="1" max="12" /></div>
                            <div class="pg-field"><label>Columnas</label>
                                <select name="params[blog_related_cols]" id="pg-blog-rel-cols">
                                    <option value="2">2 Columnas</option>
                                    <option value="3">3 Columnas</option>
                                    <option value="4">4 Columnas</option>
                                </select>
                            </div>
                        </div>
                        <div class="pg-toggle-pills">
                            <label class="pg-pill-check"><input type="checkbox" name="params[blog_related_show_img]" id="pg-blog-rel-img" value="1" /> Imagen</label>
                            <label class="pg-pill-check"><input type="checkbox" name="params[blog_related_show_date]" id="pg-blog-rel-date" value="1" /> Fecha</label>
                            <label class="pg-pill-check"><input type="checkbox" name="params[blog_related_show_excerpt]" id="pg-blog-rel-ex" value="1" /> Resumen</label>
                        </div>
                        <div class="pg-color-grid">
                            <label class="pg-color-item"><span>Fondo Bloque</span><input type="color" name="params[blog_related_bg]" id="pg-blog-rel-bg" /></label>
                            <label class="pg-color-item"><span>Fondo Tarjeta</span><input type="color" name="params[blog_related_card_bg]" id="pg-blog-rel-card-bg" /></label>
                            <label class="pg-color-item"><span>Color Borde</span><input type="color" name="params[blog_related_border_color]" id="pg-blog-rel-bc" /></label>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Radio Esquinas (px)</label><input type="number" name="params[blog_related_radius]" id="pg-blog-rel-rad" min="0" max="48" /></div>
                            <div class="pg-field"><label>Padding Bloque (px)</label><input type="number" name="params[blog_related_padding]" id="pg-blog-rel-pad" min="0" max="80" /></div>
                        </div>
                    </div>
                </details>

                <details class="pg-acc">
                    <summary class="pg-acc__head" data-i18n="acc_comments">Comentarios</summary>
                    <div class="pg-acc__body">
                        <div class="pg-field">
                            <label data-i18n="lbl_comm_engine">Sistema de Comentarios</label>
                            <select name="params[blog_comments_engine]" id="pg-blog-comm-engine">
                                <option value="disabled">Desactivado</option>
                                <option value="installed">Extensión Joomla instalada</option>
                                <option value="pg_comments">PG Comments (Nativo ligero)</option>
                                <option value="disqus">Disqus</option>
                            </select>
                        </div>
                        <div class="pg-field"><label data-i18n="lbl_comm_ext">Extensión detectada</label><select name="params[blog_comments_extension]" id="pg-blog-comm-ext">{$ch}</select></div>
                    </div>
                </details>

                <details class="pg-acc">
                    <summary class="pg-acc__head">Vista Lista / Documentación (Categoría Lista)</summary>
                    <div class="pg-acc__body">
                        <p class="pg-help">Personaliza las categorías configuradas en formato <strong>Lista</strong> (como Documentación o Guías) sin afectar ni entrar en conflicto con la vista Blog.</p>
                        <label class="pg-switch"><input type="checkbox" name="params[catlist_enable]" id="pg-catlist-enable" value="1" /><span>Activar diseño enriquecido en Vista Lista</span></label>
                        <div class="pg-field-row">
                            <div class="pg-field">
                                <label>Diseño prediseñado (Preset)</label>
                                <select name="params[catlist_preset]" id="pg-catlist-preset">
                                    <option value="cards">1. Tarjetas de Documentación (Cards Grid)</option>
                                    <option value="manual">2. Índice de Manual / Guía vertical</option>
                                    <option value="accordion">3. Acordeón desplegable con resumen</option>
                                    <option value="table">4. Tabla limpia enriquecida</option>
                                </select>
                            </div>
                            <div class="pg-field">
                                <label>Columnas (modo Tarjetas)</label>
                                <select name="params[catlist_cols]" id="pg-catlist-cols">
                                    <option value="1">1 Columna</option>
                                    <option value="2">2 Columnas</option>
                                    <option value="3">3 Columnas</option>
                                    <option value="4">4 Columnas</option>
                                </select>
                            </div>
                        </div>
                        <div class="pg-field-row">
                            <label class="pg-switch"><input type="checkbox" name="params[catlist_show_desc]" id="pg-catlist-show-desc" value="1" /><span>Mostrar descripción / extracto</span></label>
                            <div class="pg-field"><label>Longitud descripción (caracteres)</label><input type="number" name="params[catlist_desc_length]" id="pg-catlist-desc-len" min="40" max="500" /></div>
                        </div>
                        <div class="pg-field">
                            <label>Origen del texto descriptivo</label>
                            <select name="params[catlist_desc_source]" id="pg-catlist-desc-src">
                                <option value="intro_or_meta">Texto introductorio o Meta descripción</option>
                                <option value="meta_or_intro">Meta descripción SEO o Texto introductorio</option>
                                <option value="intro_only">Solo texto introductorio del artículo</option>
                                <option value="meta_only">Solo Meta descripción SEO</option>
                            </select>
                        </div>
                        <div class="pg-field-row">
                            <label class="pg-switch"><input type="checkbox" name="params[catlist_show_search]" id="pg-catlist-show-search" value="1" /><span>Buscador instantáneo</span></label>
                            <div class="pg-field"><label>Placeholder buscador</label><input type="text" name="params[catlist_search_placeholder]" id="pg-catlist-search-ph" placeholder="Filtrar documentación o artículos..." /></div>
                        </div>
                        <div class="pg-field-row">
                            <label class="pg-switch"><input type="checkbox" name="params[catlist_show_icon]" id="pg-catlist-show-icon" value="1" /><span>Mostrar icono de guía</span></label>
                            <div class="pg-field">
                                <label>Tipo de icono</label>
                                <select name="params[catlist_icon_type]" id="pg-catlist-icon-type">
                                    <option value="book">Libro / Documentación</option>
                                    <option value="file">Documento / Manual</option>
                                    <option value="code">Código / Técnico</option>
                                    <option value="layers">Capas / Módulos</option>
                                    <option value="compass">Brújula / Guía rápida</option>
                                    <option value="sparkles">Destellos / Destacado</option>
                                </select>
                            </div>
                        </div>
                        <div class="pg-toggle-pills">
                            <label class="pg-pill-check"><input type="checkbox" name="params[catlist_show_badge]" id="pg-catlist-show-badge" value="1" /> Distintivo (Badge)</label>
                            <label class="pg-pill-check"><input type="checkbox" name="params[catlist_show_numbers]" id="pg-catlist-show-num" value="1" /> Numeración (01, 02…)</label>
                            <label class="pg-pill-check"><input type="checkbox" name="params[catlist_show_date]" id="pg-catlist-show-date" value="1" /> Fecha</label>
                            <label class="pg-pill-check"><input type="checkbox" name="params[catlist_show_author]" id="pg-catlist-show-author" value="1" /> Autor</label>
                            <label class="pg-pill-check"><input type="checkbox" name="params[catlist_show_hits]" id="pg-catlist-show-hits" value="1" /> Visitas</label>
                        </div>
                        <div class="pg-field-row">
                            <label class="pg-switch"><input type="checkbox" name="params[catlist_show_btn]" id="pg-catlist-show-btn" value="1" /><span>Mostrar botón de acceso</span></label>
                            <div class="pg-field"><label>Texto del botón</label><input type="text" name="params[catlist_btn_text]" id="pg-catlist-btn-txt" placeholder="Ver guía" /></div>
                        </div>
                        <div class="pg-color-grid">
                            <label class="pg-color-item"><span>Fondo Tarjeta / Fila</span><input type="color" name="params[catlist_card_bg]" id="pg-catlist-card-bg" /></label>
                            <label class="pg-color-item"><span>Color Borde</span><input type="color" name="params[catlist_card_border]" id="pg-catlist-card-bc" /></label>
                            <label class="pg-color-item"><span>Color Acento / Icono</span><input type="color" name="params[catlist_accent_color]" id="pg-catlist-accent" /></label>
                            <label class="pg-color-item"><span>Fondo Icono</span><input type="color" name="params[catlist_icon_bg]" id="pg-catlist-icon-bg" /></label>
                        </div>
                        <div class="pg-field-row">
                            <div class="pg-field"><label>Radio Esquinas (px)</label><input type="number" name="params[catlist_radius]" id="pg-catlist-rad" min="0" max="40" /></div>
                            <div class="pg-field"><label>Padding Interno (px)</label><input type="number" name="params[catlist_padding]" id="pg-catlist-pad" min="8" max="48" /></div>
                        </div>
                    </div>
                </details>

                <details class="pg-acc">
                    <summary class="pg-acc__head">Importar y Exportar Diseño de Blog</summary>
                    <div class="pg-acc__body">
                        <p class="pg-help">Exporta o importa únicamente la estructura de filas, columnas, módulos y estilo de tarjetas del Blog sin sobrescribir el resto del sitio.</p>
                        <div class="pg-field-row">
                            <button type="button" id="pg-export-blog-json" class="pg-btn-secondary">Exportar Blog (.json)</button>
                            <label class="pg-btn-secondary pg-file-label" style="cursor:pointer;text-align:center;">
                                <span>Importar Blog (.json)</span>
                                <input type="file" id="pg-import-blog-json" accept="application/json" hidden />
                            </label>
                        </div>
                    </div>
                </details>
            </div>

            <!-- ==================== 7. LICENCIA ==================== -->
            <div class="pg-pane" data-pane="updates" hidden>
                <div class="pg-card-info">
                    <p><strong data-i18n="upd_title">Actualizaciones oficiales Paco Guio</strong></p>
                    <p class="pg-help" data-i18n="upd_desc">PG Framework recibe actualizaciones directas desde pacoguio.com.</p>
                </div>
                <div class="pg-field"><label data-i18n="lbl_upd_email">Correo de soporte</label><input type="email" name="params[update_email]" id="pg-upd-email" /></div>
                <div class="pg-field"><label data-i18n="lbl_upd_key">Clave de licencia</label><input type="text" name="params[update_license_key]" id="pg-upd-key" /></div>
            </div>

            <!-- ==================== 8. CÓDIGO PERSONALIZADO ==================== -->
            <div class="pg-pane" data-pane="customcode" hidden>
                <div class="pg-code-toolbar">
                    <span data-i18n="lbl_vars">Variables rápidas:</span>
                    <button type="button" class="pg-var-chip" data-insert-var="var(--pg-primary)">--pg-primary</button>
                    <button type="button" class="pg-var-chip" data-insert-var="var(--pg-surface)">--pg-surface</button>
                    <button type="button" class="pg-var-chip" data-insert-var="var(--pg-radius)">--pg-radius</button>
                </div>
                <div class="pg-field pg-field-code"><label>Custom CSS</label><textarea name="params[custom_css]" id="pg-custom-css" rows="12" spellcheck="false"></textarea></div>
                <div class="pg-field pg-field-code"><label>Before &lt;/head&gt;</label><textarea name="params[code_before_head]" id="pg-code-head" rows="8" spellcheck="false"></textarea></div>
                <div class="pg-field pg-field-code"><label>Before &lt;/body&gt;</label><textarea name="params[code_before_body]" id="pg-code-body" rows="8" spellcheck="false"></textarea></div>
                <div class="pg-field pg-field-code"><label>Custom JavaScript</label><textarea name="params[custom_js]" id="pg-custom-js" rows="8" spellcheck="false"></textarea></div>
            </div>

            <!-- ==================== 9. AVANZADO Y PWA ==================== -->
            <div class="pg-pane" data-pane="advanced" hidden>
                <details class="pg-acc" open data-search-terms="anadir bloque acceso rapido widget panel estudio">
                    <summary class="pg-acc__head">Añadir bloque o acceso rápido (sin código)</summary>
                    <div class="pg-acc__body">
                        <div class="pg-field">
                            <label for="pg-custom-widget-title">Título del botón o bloque</label>
                            <input type="text" id="pg-custom-widget-title" placeholder="Ej: PG Backup + Nube o PG ClearCache" />
                        </div>
                        <div class="pg-field">
                            <label for="pg-custom-widget-url">URL o tarea Joomla (option/task/ajax)</label>
                            <input type="text" id="pg-custom-widget-url" placeholder="index.php?option=com_pgbackup&task=... o https://..." />
                        </div>
                        <div class="pg-field">
                            <label for="pg-custom-widget-mode">Modo de ejecución</label>
                            <select id="pg-custom-widget-mode">
                                <option value="ajax">Ejecutar por AJAX (sin salir del estudio)</option>
                                <option value="tab">Abrir en pestaña nueva</option>
                                <option value="same">Navegar en la misma ventana</option>
                            </select>
                        </div>
                        <button type="button" class="pg-btn-primary-soft" id="pg-add-custom-widget-btn">Añadir botón al estudio</button>
                        <div id="pg-custom-widgets-list" class="pg-custom-widgets-list"></div>
                    </div>
                </details>
                <details class="pg-acc">
                    <summary class="pg-acc__head" data-i18n="acc_compression">Compresión y Rendimiento</summary>
                    <div class="pg-acc__body">
                        <div class="pg-warn-box" data-i18n="warn_compression">Aviso: La compresión CSS/JS viene desactivada por defecto para facilitar la depuración en desarrollo. Actívala solo en producción.</div>
                        <label class="pg-switch"><input type="checkbox" name="params[minify_generated_css]" id="pg-minify-css" value="1" /><span data-i18n="lbl_minify_css">Comprimir CSS compilado</span></label>
                        <label class="pg-switch"><input type="checkbox" name="params[compress_js]" id="pg-compress-js" value="1" /><span data-i18n="lbl_compress_js">Comprimir JavaScript</span></label>
                        <div class="pg-field">
                            <label data-i18n="lbl_adapter">Adaptador de Plantilla</label>
                            <select name="params[template_adapter]" id="pg-adapter">
                                <option value="auto">Automático</option>
                                <option value="cassiopeia">Cassiopeia</option>
                                <option value="bootstrap5">Bootstrap 5</option>
                                <option value="generic">Agnóstico (--pg-*)</option>
                            </select>
                        </div>
                    </div>
                </details>

                <details class="pg-acc">
                    <summary class="pg-acc__head" data-i18n="acc_pwa">PWA Automática</summary>
                    <div class="pg-acc__body">
                        <p class="pg-help">Al activar PWA, rellenar los nombres y pulsar <strong>Guardar y Compilar</strong>, PG Framework genera automáticamente <code>manifest.webmanifest</code> y el Service Worker <code>pg-sw.js</code> en la raíz de tu web.</p>
                        <label class="pg-switch"><input type="checkbox" name="params[pwa_enable]" id="pg-pwa-enable" value="1" /><span data-i18n="lbl_pwa_enable">Activar PWA automática</span></label>
                        <div class="pg-field"><label data-i18n="lbl_pwa_name">Nombre App</label><input type="text" name="params[pwa_name]" id="pg-pwa-name" /></div>
                        <div class="pg-field"><label data-i18n="lbl_pwa_short">Nombre corto</label><input type="text" name="params[pwa_short_name]" id="pg-pwa-short" maxlength="15" /></div>
                        {$pPwa}
                    </div>
                </details>

                <details class="pg-acc">
                    <summary class="pg-acc__head" data-i18n="acc_imp_exp">Importar y Exportar</summary>
                    <div class="pg-acc__body">
                        <button type="button" id="pg-export-json" class="pg-btn-secondary" data-i18n="btn_export">Exportar configuración (.json)</button>
                        <label class="pg-btn-secondary pg-file-label">
                            <span data-i18n="btn_import">Importar configuración (.json)</span>
                            <input type="file" id="pg-import-json" accept="application/json" hidden />
                        </label>
                    </div>
                </details>
            </div>
        </form>
    </aside>

    <button type="button" id="pg-topbar-reopen" class="pg-reopen-pill" hidden title="Mostrar barra PG Framework">
        <img src="{$lu}" width="18" height="18" alt="PG" />
        <span>PG Studio</span>
    </button>

    <div id="pg-lb-grid-modal" class="pg-modal" hidden role="dialog" aria-modal="true">
        <div class="pg-modal__card" style="width:400px;">
            <div class="pg-modal__head">
                <h3 id="pg-lb-grid-modal-title">Columnas de la Fila</h3>
                <button type="button" id="pg-lb-grid-modal-close" class="pg-drawer__close">✕</button>
            </div>
            <div id="pg-lb-grid-modal-body" class="pg-inspector-body"></div>
        </div>
    </div>

    <div id="pg-lb-inspector-modal" class="pg-modal" hidden role="dialog" aria-modal="true">
        <div class="pg-modal__card pg-modal__card--inspector">
            <div class="pg-modal__head">
                <h3 id="pg-lb-modal-title">Configuración Avanzada</h3>
                <button type="button" id="pg-lb-modal-close" class="pg-drawer__close">✕</button>
            </div>
            <div class="pg-inspector-tabs" id="pg-lb-tabs">
                <button type="button" class="pg-insp-tab is-active" data-insp-tab="general">General</button>
                <button type="button" class="pg-insp-tab" data-insp-tab="style">Fondo y Colores</button>
                <button type="button" class="pg-insp-tab" data-insp-tab="spacing">Espaciado y Bordes</button>
                <button type="button" class="pg-insp-tab" data-insp-tab="responsive">Responsivo</button>
            </div>
            <div id="pg-lb-modal-body" class="pg-inspector-body"></div>
            <div class="pg-modal__foot">
                <button type="button" id="pg-lb-modal-apply" class="pg-tb-save">Aplicar Cambios</button>
            </div>
        </div>
    </div>

    <!-- Modal Explorador Visual de Imágenes (con selección directa desde Multimedia Joomla o galería) -->
    <div id="pg-media-modal" class="pg-modal" hidden role="dialog" aria-modal="true">
        <div class="pg-modal__card">
            <div class="pg-modal__head">
                <h3 data-i18n="modal_media_title">Gestor Visual de Imágenes</h3>
                <div class="pg-modal__head-actions">
                    <a href="{$mediaUrl}" target="_blank" rel="noopener noreferrer" class="pg-btn-secondary">Abrir Multimedia Joomla</a>
                    <button type="button" id="pg-media-modal-close" class="pg-drawer__close">✕</button>
                </div>
            </div>
            <div class="pg-modal__upload">
                <select id="pg-media-folder-filter" class="pg-media-folder-select" aria-label="Filtrar carpeta">
                    <option value="all">Todas las carpetas (/images)</option>
                </select>
                <div class="pg-media-upload-group">
                    <input type="file" id="pg-media-upload-input" accept="image/*,.ico,.svg,.png,.jpg,.jpeg,.webp" />
                    <button type="button" id="pg-media-upload-btn" class="pg-btn-primary-soft" data-i18n="btn_upload_new">Subir imagen nueva</button>
                </div>
                <div id="pg-media-upload-status" style="width:100%;font-size:11.5px;font-weight:700;color:#15803d;"></div>
            </div>
            <div class="pg-media-manual-bar">
                <input type="text" id="pg-media-manual-path" placeholder="O pega/escribe la ruta de Multimedia Joomla (ej: images/logo.png)..." />
                <button type="button" id="pg-media-manual-apply" class="pg-btn-primary-soft">Usar esta ruta</button>
            </div>
            <div id="pg-media-gallery" class="pg-media-gallery"></div>
        </div>
    </div>

    <div id="pg-social-icon-modal" class="pg-modal" hidden role="dialog" aria-modal="true">
        <div class="pg-modal__card">
            <div class="pg-modal__head">
                <h3 data-i18n="modal_icons_title">Seleccionar Icono Social</h3>
                <button type="button" id="pg-social-modal-close" class="pg-drawer__close">✕</button>
            </div>
            <div id="pg-social-icon-grid" class="pg-icon-picker-grid"></div>
        </div>
    </div>
</div>
HTML;
    }

    public function onExtensionAfterSave(Event $event): void
    {
        if ($event->getArgument('context') !== 'com_plugins.plugin') {
            return;
        }
        $t = $event->getArgument('subject');
        if (!is_object($t) || ($t->type ?? '') !== 'plugin' || ($t->element ?? '') !== 'pg_framework') {
            return;
        }

        $baseSave = [];
        foreach ([JPATH_ROOT . '/media/pg_framework_config.json', JPATH_ROOT . '/media/plg_system_pg_framework/pg_framework_config.json', JPATH_PLUGINS . '/system/pg_framework/pg_framework_config.json'] as $cf) {
            if (is_file($cf)) {
                $arr = json_decode((string) (@file_get_contents($cf) ?: ''), true);
                if (is_array($arr) && count($arr) > count($baseSave)) {
                    $baseSave = $arr;
                }
            }
        }
        $savedArr = json_decode((string) ($t->params ?? '{}'), true);
        if (is_array($savedArr)) {
            $baseSave = array_merge($baseSave, $savedArr);
        }
        $fullReg = new Registry($baseSave);

        $mergedJson = json_encode($fullReg->toArray(), JSON_UNESCAPED_UNICODE);
        if ($mergedJson !== false && $mergedJson !== '{}') { foreach ([JPATH_ROOT . '/media/pg_framework_config.json', JPATH_ROOT . '/media/plg_system_pg_framework/pg_framework_config.json', JPATH_PLUGINS . '/system/pg_framework/pg_framework_config.json'] as $outCfg) { @file_put_contents($outCfg, json_encode($fullReg->toArray(), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX); } }

        try {
            $db = $this->getDatabase();
            if ($db && $mergedJson !== false && $mergedJson !== '{}') {
                $uq = $db->getQuery(true)
                    ->update($db->quoteName('#__extensions'))
                    ->set($db->quoteName('params') . ' = ' . $db->quote($mergedJson))
                    ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                    ->where($db->quoteName('folder') . ' = ' . $db->quote('system'))
                    ->where($db->quoteName('element') . ' = ' . $db->quote('pg_framework'));
                $db->setQuery($uq);
                $db->execute();
            }
        } catch (\Throwable $e) {
        }

        CssCompiler::compile($fullReg, $this->getActiveSiteTemplate());
        try {
            $lbRaw = (string) ($baseSave['layout_builder_json'] ?? '[]');
            $rows  = json_decode($lbRaw, true);
            if (is_array($rows)) {
                $posList = [];
                foreach ($rows as $row) {
                    if (!is_array($row) || empty($row['columns'])) continue;
                    foreach ($row['columns'] as $col) {
                        if (!is_array($col)) continue;
                        foreach (['position', 'bottomPosition'] as $k) {
                            $p = trim((string) ($col[$k] ?? ''));
                            if ($p !== '' && !in_array($p, $posList, true)) $posList[] = $p;
                        }
                    }
                }
                if (!empty($posList)) {
                    $this->syncPositionsToChildTemplate($posList);
                }
            }
        } catch (\Throwable $e) {
        }
    }

    private function getActiveSiteTemplate(): string
    {
        try {
            $db = $this->getDatabase();
            $db->setQuery($db->getQuery(true)->select('template')->from('#__template_styles')->where('client_id=0')->where('home=1'));
            return (string) ($db->loadResult() ?: 'cassiopeia');
        } catch (\Throwable $e) {
            return 'cassiopeia';
        }
    }

    protected function injectContextualHelp(): void
    {
        try {
            $app = $this->getApplication();
            $input = $app->getInput();
            $option = $input->getCmd('option', '');
            if (!$option) {
                return;
            }

            // Buscar pg_studio_meta.json en la extensión actual (back y front)
            $candidates = [];
            if ($option === 'com_config') {
                $comp = $input->getCmd('component', '');
                if ($comp) {
                    $candidates[] = JPATH_ADMINISTRATOR . '/components/' . $comp . '/pg_studio_meta.json';
                    $candidates[] = JPATH_SITE . '/components/' . $comp . '/pg_studio_meta.json';
                }
            } else {
                $candidates[] = JPATH_ADMINISTRATOR . '/components/' . $option . '/pg_studio_meta.json';
                $candidates[] = JPATH_SITE . '/components/' . $option . '/pg_studio_meta.json';
            }

            $metaPath = null;
            foreach ($candidates as $cand) {
                if (is_file($cand)) {
                    $metaPath = $cand;
                    break;
                }
            }
            if (!$metaPath) {
                return;
            }

            $raw = @file_get_contents($metaPath);
            $meta = $raw ? json_decode($raw, true) : null;
            if (!is_array($meta) || empty($meta['contextual_help'])) {
                return;
            }

            $jsonItems = json_encode($meta['contextual_help'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $doc = $app->getDocument();
            if (!method_exists($doc, 'addScriptDeclaration')) {
                return;
            }

            $js = <<<JS
document.addEventListener('DOMContentLoaded', function() {
  const items = {$jsonItems};
  if (!Array.isArray(items) || !items.length) return;

  function toEmbed(url) {
    if (!url) return '';
    const m = url.match(/(?:youtube\.com\/watch\?v=|youtu\.be\/)([a-zA-Z0-9_-]{6,})/);
    return m ? 'https://www.youtube.com/embed/' + m[1] + '?autoplay=1' : url;
  }

  function openVideoModal(title, url) {
    let ov = document.getElementById('pg-help-modal');
    if (!ov) {
      ov = document.createElement('div');
      ov.id = 'pg-help-modal';
      ov.style.cssText = 'position:fixed;inset:0;z-index:99999;background:rgba(15,23,42,.75);display:flex;align-items:center;justify-content:center;padding:16px;';
      ov.innerHTML = '<div style="background:#fff;border-radius:12px;max-width:860px;width:100%;overflow:hidden;box-shadow:0 20px 50px rgba(0,0,0,.35);">'
        + '<div style="display:flex;justify-content:space-between;align-items:center;padding:12px 16px;border-bottom:1px solid #e2e8f0;">'
        + '<strong id="pg-help-modal-title" style="color:#0f172a;font-size:1rem;"></strong>'
        + '<button type="button" id="pg-help-modal-close" style="border:0;background:#e2e8f0;color:#0f172a;border-radius:6px;padding:4px 10px;cursor:pointer;font-weight:700;">✕</button>'
        + '</div>'
        + '<div style="position:relative;padding-top:56.25%;background:#000;">'
        + '<iframe id="pg-help-modal-iframe" style="position:absolute;inset:0;width:100%;height:100%;border:0;" allow="autoplay; fullscreen" allowfullscreen></iframe>'
        + '</div></div>';
      document.body.appendChild(ov);
      ov.addEventListener('click', function(e) { if (e.target === ov) { ov.style.display='none'; ov.querySelector('iframe').src=''; } });
      ov.querySelector('#pg-help-modal-close').addEventListener('click', function() { ov.style.display='none'; ov.querySelector('iframe').src=''; });
    }
    ov.querySelector('#pg-help-modal-title').textContent = title || 'Ayuda en vídeo';
    ov.querySelector('#pg-help-modal-iframe').src = toEmbed(url);
    ov.style.display = 'flex';
  }

  items.forEach(function(item) {
    if (!item || item.visibility === 'hidden') return;
    const rawKey = String(item.section_key || '');
    const cleanKey = rawKey.replace(/^(cfg|sec|tab|opt|view|tmpl):/, '');
    let target = null;

    if (rawKey.startsWith('cfg:')) {
      target = document.querySelector('#attrib-' + cleanKey) || document.querySelector('joomla-tab-element[id="' + cleanKey + '"]');
    } else if (rawKey.startsWith('sec:') || rawKey.startsWith('tab:')) {
      target = document.querySelector('[data-pane="' + cleanKey + '"]') || document.querySelector('#' + cleanKey);
    } else if (rawKey.startsWith('opt:')) {
      const f = document.querySelector('[name*="[' + cleanKey + ']"]') || document.querySelector('#jform_' + cleanKey);
      if (f) target = f.closest('.control-group') || f.parentElement;
    }

    if (!target || target.querySelector('.pg-contextual-help-card[data-key="' + rawKey + '"]')) return;

    const card = document.createElement('div');
    card.className = 'pg-contextual-help-card';
    card.dataset.key = rawKey;
    card.style.cssText = 'margin:0 0 14px 0;padding:12px 14px;border:1px solid #bfdbfe;background:#eff6ff;border-radius:8px;color:#1e3a8a;font-size:.92rem;line-height:1.45;';
    const titleEl = document.createElement('div');
    titleEl.style.cssText = 'font-weight:700;margin-bottom:4px;color:#1e40af;';
    titleEl.textContent = item.title || 'Ayuda contextual';
    card.appendChild(titleEl);

    if (item.description) {
      const descEl = document.createElement('div');
      descEl.style.cssText = 'color:#1e293b;margin-bottom:' + (item.video_url ? '8px' : '0') + ';';
      descEl.textContent = item.description;
      card.appendChild(descEl);
    }

    if (item.video_url && item.visibility === 'video_modal') {
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.textContent = '▶ Ver vídeo';
      btn.style.cssText = 'display:inline-flex;align-items:center;gap:6px;padding:6px 12px;border:0;border-radius:6px;background:#2563eb;color:#fff;font-weight:600;cursor:pointer;font-size:.86rem;';
      btn.addEventListener('click', function() { openVideoModal(item.title, item.video_url); });
      card.appendChild(btn);
    }

    target.insertBefore(card, target.firstChild);
  });
});
JS;
            $doc->addScriptDeclaration($js);
        } catch (\Throwable $e) {
            // Silencioso para no interferir con el renderizado de Joomla
        }
    }

}
