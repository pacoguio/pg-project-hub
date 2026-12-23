<?php

/**
 * @package     Joomla.Plugin
 * @subpackage  System.pg_framework
 *
 * @copyright   (C) 2026 Paco Guio - pacoguio.com
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace PacoGuio\Plugin\System\PgFramework\Helper;

defined('_JEXEC') or die;

use Joomla\Filesystem\Path;
use Joomla\Registry\Registry;

final class CssCompiler
{
    public static function getOutputFilePath(): string
    {
        return Path::clean(JPATH_ROOT . '/media/plg_system_pg_framework/css/pg-custom.css');
    }

    public static function getOutputRelativeUrl(): string
    {
        return 'media/plg_system_pg_framework/css/pg-custom.css';
    }

    public static function resolveAdapter(string $configuredAdapter, string $activeTemplate): string
    {
        if ($configuredAdapter !== 'auto') {
            return $configuredAdapter;
        }
        $normalized = strtolower(trim($activeTemplate));
        if ($normalized === 'cassiopeia' || str_starts_with($normalized, 'cassiopeia_')) {
            return 'cassiopeia';
        }
        return 'bootstrap5';
    }

    public static function sanitizeCustomCss(string $raw): string
    {
        $css = trim($raw);
        if ($css === '') {
            return '';
        }
        // Solo neutralizar cierres </style> o <script> para evitar escape de contexto HTML,
        // SIN usar strip_tags() para respetar combinadores CSS como `.menu > li > a` o `content: ">"`
        $css = (string) preg_replace('#</?style\b[^>]*>#i', '', $css);
        $css = (string) preg_replace('#<script\b[^>]*>.*?</script>#is', '', $css);
        $css = trim($css);
        if ($css !== '') {
            $openBraces  = substr_count($css, '{');
            $closeBraces = substr_count($css, '}');
            if ($openBraces > $closeBraces) {
                $css .= str_repeat("
}", $openBraces - $closeBraces);
            }
        }
        return $css;
    }

    public static function compile(Registry $p, string $tpl = 'cassiopeia'): bool
    {
        $a             = self::resolveAdapter((string) $p->get('template_adapter', 'auto'), $tpl);
        $customStyleOn = (int) $p->get('custom_style_enable', 0) === 1;

        $c = static function ($v, $f): string {
            $v = trim((string) $v);
            return preg_match('/^#([a-fA-F0-9]{3}|[a-fA-F0-9]{6})$/', $v) === 1 ? strtolower($v) : $f;
        };

        $r = static function (string $h): string {
            $h = ltrim($h, '#');
            if (strlen($h) === 3) {
                $h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
            }
            return hexdec(substr($h, 0, 2)) . ', ' . hexdec(substr($h, 2, 2)) . ', ' . hexdec(substr($h, 4, 2));
        };

        $primary      = $c($p->get('color_primary', '#43658B'), '#43658B');
        $primaryHover = $c($p->get('color_primary_hover', '#324e6e'), '#324e6e');
        $secondary    = $c($p->get('color_secondary', '#475569'), '#475569');
        $secHover     = $c($p->get('color_secondary_hover', '#334155'), '#334155');
        $accent       = $c($p->get('color_accent', '#0ea5e9'), '#0ea5e9');
        $link         = $c($p->get('color_link', $primary), $primary);
        $linkHover    = $c($p->get('color_link_hover', $primaryHover), $primaryHover);
        $hBg          = $c($p->get('header_bg_color', $primary), $primary);
        $hGrad        = $c($p->get('header_grad_color', '#1e293b'), '#1e293b');
        $hBgMode      = (string) $p->get('header_bg_mode', 'flat');
        $hTxt         = $c($p->get('header_text_color', '#ffffff'), '#ffffff');
        $hLinkHover   = $c($p->get('header_link_hover', '#bae6fd'), '#bae6fd');
        $mLink        = $c($p->get('menu_link_color', '#ffffff'), '#ffffff');
        $mHover       = $c($p->get('menu_hover_color', '#bae6fd'), '#bae6fd');
        $mActive      = $c($p->get('menu_active_color', '#7dd3fc'), '#7dd3fc');
        $subBg        = $c($p->get('submenu_bg_color', '#ffffff'), '#ffffff');
        $subHover     = $c($p->get('submenu_hover_color', '#eef3f8'), '#eef3f8');
        $fBg          = $c($p->get('footer_bg_color', '#0f172a'), '#0f172a');
        $fTxt         = $c($p->get('footer_text_color', '#cbd5e1'), '#cbd5e1');
        $fLink        = $c($p->get('footer_link_color', '#93c5fd'), '#93c5fd');
        $fLinkHover   = $c($p->get('footer_link_hover', '#ffffff'), '#ffffff');

        $avBg      = $c($p->get('header_user_avatar_bg', '#fde68a'), '#fde68a');
        $avTxt     = $c($p->get('header_user_avatar_text', '#1e293b'), '#1e293b');
        $uNameMode = (string) $p->get('header_user_name_mode', 'auto');
        if ($uNameMode === 'custom') {
            $uNameCol = $c($p->get('header_user_name_color', '#1e293b'), '#1e293b');
        } elseif (!$customStyleOn && (string) $p->get('header_preset', 'standard') === 'standard') {
            $uNameCol = '#1e293b';
        } else {
            $hexClean = ltrim($hBg, '#');
            if (strlen($hexClean) === 3) {
                $hexClean = $hexClean[0] . $hexClean[0] . $hexClean[1] . $hexClean[1] . $hexClean[2] . $hexClean[2];
            }
            $lum = (0.299 * hexdec(substr($hexClean, 0, 2)) + 0.587 * hexdec(substr($hexClean, 2, 2)) + 0.114 * hexdec(substr($hexClean, 4, 2))) / 255;
            $uNameCol = $lum > 0.62 ? '#1e293b' : '#ffffff';
        }
        $dropBg   = $c($p->get('header_user_dropdown_bg', '#ffffff'), '#ffffff');
        $dropTxt  = $c($p->get('header_user_dropdown_text', '#1e293b'), '#1e293b');
        $slColor  = $c($p->get('slogan_color', '#e2e8f0'), '#e2e8f0');

        $rad = in_array($p->get('radius_base'), ['0px', '0.25rem', '0.5rem', '0.75rem', '1rem'], true) ? (string) $p->get('radius_base') : '0.5rem';

        $blogCardBg  = $c($p->get('blog_card_bg', '#ffffff'), '#ffffff');
        $blogCardBc  = $c($p->get('blog_card_border_color', '#e2e8f0'), '#e2e8f0');
        $blogCardBw  = max(0, min(10, (int) $p->get('blog_card_border_width', 1)));
        $blogCardRad = max(0, min(48, (int) $p->get('blog_card_radius', 12)));
        $blogCardPad = max(0, min(64, (int) $p->get('blog_card_padding', 20)));
        $blogGridGap = max(0, min(64, (int) $p->get('blog_grid_gap', 24)));
        $blogRowMarg = max(0, min(96, (int) $p->get('blog_row_margin', 28)));

        $l  = ['/* PG Framework v3.9.4 */'];
        $ff = FontManagerHelper::buildFontFaceCss();
        if ($ff !== '') {
            $l[] = $ff;
        }

        $l[] = ':root {';
        if (!$customStyleOn) {
            $l[] = "  --pg-primary: var(--cassiopeia-color-primary, var(--bs-primary, {$primary}));";
            $l[] = "  --pg-primary-hover: var(--cassiopeia-color-hover, {$primaryHover});";
        } else {
            $l[] = "  --pg-primary: {$primary};";
            $l[] = "  --pg-primary-hover: {$primaryHover};";
        }
        $l[] = '  --pg-primary-rgb: ' . $r($primary) . ';';
        $l[] = "  --pg-secondary: {$secondary};";
        $l[] = "  --pg-secondary-hover: {$secHover};";
        $l[] = "  --pg-accent: {$accent};";
        $l[] = '  --pg-bg: ' . $c($p->get('color_bg', '#ffffff'), '#ffffff') . ';';
        $l[] = '  --pg-surface: ' . $c($p->get('color_surface', '#f8fafc'), '#f8fafc') . ';';
        $l[] = '  --pg-text: ' . $c($p->get('color_text', '#1e293b'), '#1e293b') . ';';
        $l[] = '  --pg-heading: ' . $c($p->get('color_heading', '#0f172a'), '#0f172a') . ';';
        $l[] = "  --pg-link: {$link};";
        $l[] = "  --pg-link-hover: {$linkHover};";
        $l[] = "  --pg-header-bg: {$hBg};";
        $l[] = "  --pg-header-grad: {$hGrad};";
        $l[] = "  --pg-header-text: {$hTxt};";
        $l[] = "  --pg-header-link-hover: {$hLinkHover};";
        $l[] = '  --pg-topbar-bg: ' . $c($p->get('topbar_bg_color', '#1e293b'), '#1e293b') . ';';
        $l[] = '  --pg-topbar-text: ' . $c($p->get('topbar_text_color', '#f8fafc'), '#f8fafc') . ';';
        $l[] = '  --pg-topbar-link: ' . $c($p->get('topbar_link_color', '#93c5fd'), '#93c5fd') . ';';
        $l[] = '  --pg-topbar-link-hover: ' . $c($p->get('topbar_link_hover', '#ffffff'), '#ffffff') . ';';
        $l[] = "  --pg-menu-link: {$mLink};";
        $l[] = "  --pg-menu-hover: {$mHover};";
        $l[] = "  --pg-menu-active: {$mActive};";
        $l[] = "  --pg-submenu-bg: {$subBg};";
        $l[] = "  --pg-submenu-text: #1e293b;";
        $l[] = "  --pg-submenu-hover: {$subHover};";
        $l[] = "  --pg-submenu-hover-text: #0f172a;";
        $l[] = "  --pg-sidebar-topbar-bg: color-mix(in srgb, {$hBg} 82%, #ffffff 18%);";
        $l[] = "  --pg-footer-bg: {$fBg};";
        $l[] = "  --pg-footer-text: {$fTxt};";
        $l[] = "  --pg-footer-link: {$fLink};";
        $l[] = "  --pg-footer-link-hover: {$fLinkHover};";
        $l[] = "  --pg-user-name-color: {$uNameCol};";
        $l[] = "  --pg-avatar-bg: {$avBg};";
        $l[] = "  --pg-avatar-text: {$avTxt};";
        $l[] = "  --pg-user-drop-bg: {$dropBg};";
        $l[] = "  --pg-user-drop-text: {$dropTxt};";
        $lBg     = $c($p->get('header_login_bg', '#ffffff'), '#ffffff');
        $lTxt    = $c($p->get('header_login_text_color', '#1e293b'), '#1e293b');
        $lBc     = $c($p->get('header_login_border_color', '#cbd5e1'), '#cbd5e1');
        $lBgHov  = $c($p->get('header_login_bg_hover', '#eef3f8'), '#eef3f8');
        $lTxtHov = $c($p->get('header_login_text_hover', '#0f172a'), '#0f172a');
        $lRad    = max(0, min(50, (int) $p->get('header_login_radius', 8)));
        $lPx     = max(4, min(44, (int) $p->get('header_login_pad_x', 14)));
        $lSz     = max(11, min(22, (int) $p->get('header_login_font_size', 14)));
        $lW      = max(400, min(800, (int) $p->get('header_login_font_weight', 600)));
        $l[]     = "  --pg-login-bg: {$lBg}; --pg-login-text: {$lTxt}; --pg-login-bc: {$lBc}; --pg-login-bg-hover: {$lBgHov}; --pg-login-text-hover: {$lTxtHov}; --pg-login-radius: {$lRad}px; --pg-login-px: {$lPx}px; --pg-login-size: {$lSz}px; --pg-login-weight: {$lW};";
        $l[] = '  --pg-logo-height: ' . max(20, min(220, (int) $p->get('logo_height', 44))) . 'px;';
        $l[] = '  --pg-header-height: ' . max(40, min(260, (int) $p->get('header_height', 80))) . 'px;';
        $l[] = '  --pg-container-max: ' . max(960, min(1920, (int) $p->get('container_max_width', 1320))) . 'px;';
        $l[] = "  --pg-radius: {$rad};";
        $l[] = "  --pg-blog-card-bg: {$blogCardBg};";
        $l[] = "  --pg-blog-card-bc: {$blogCardBc};";
        $l[] = "  --pg-blog-card-bw: {$blogCardBw}px;";
        $l[] = "  --pg-blog-card-radius: {$blogCardRad}px;";
        $l[] = "  --pg-blog-card-padding: {$blogCardPad}px;";
        $l[] = "  --pg-blog-gap: {$blogGridGap}px;";
        $l[] = "  --pg-blog-row-margin: {$blogRowMarg}px;";
        $mIndW = trim((string) $p->get('menu_indicator_width', '6px'));
        if (preg_match('/^\d+(?:\.\d+)?(?:px|%|em|rem)$/', $mIndW) !== 1) {
            $mIndW = is_numeric($mIndW) ? ($mIndW . 'px') : '6px';
        }
        $mIndH      = max(1, min(24, (int) $p->get('menu_indicator_height', 6)));
        $mIndOff    = max(-10, min(40, (int) $p->get('menu_indicator_offset', 4)));
        $mIndRad    = max(0, min(50, (int) $p->get('menu_indicator_radius', 50)));
        $mIndCol    = $c($p->get('menu_indicator_color', $primary), $primary);
        $mIndHovCol = $c($p->get('menu_indicator_hover_color', $primaryHover), $primaryHover);
        $l[] = "  --pg-mind-w: {$mIndW}; --pg-mind-h: {$mIndH}px; --pg-mind-offset: {$mIndOff}px; --pg-mind-radius: {$mIndRad}px; --pg-mind-color: {$mIndCol}; --pg-mind-hover-color: {$mIndHovCol};";

        if ($customStyleOn) {
            if ($a === 'cassiopeia' || $a === 'bootstrap5') {
                $l[] = '  --bs-primary: var(--pg-primary); --bs-body-bg: var(--pg-bg); --bs-body-color: var(--pg-text); --bs-link-color: var(--pg-link); --bs-link-hover-color: var(--pg-link-hover); --bs-border-radius: var(--pg-radius);';
            }
            if ($a === 'cassiopeia') {
                $l[] = '  --cassiopeia-color-primary: var(--pg-primary); --cassiopeia-color-link: var(--pg-link); --cassiopeia-color-hover: var(--pg-link-hover);';
            }
        }
        $l[] = '}';

        if ((int) $p->get('logo_text_underline', 0) === 1) {
            $l[] = '.pg-brand-text, a.brand-logo .pg-brand-text, a.navbar-brand .pg-brand-text { text-decoration: underline; text-underline-offset: 4px; }';
        } else {
            $l[] = '.pg-brand-text, a.brand-logo, a.navbar-brand, .pg-brand-logo { text-decoration: none; }';
        }

        $fontB = FontManagerHelper::resolveFontFamilyByKey((string) $p->get('font_stack_body', 'system-ui'));
        $slRules = ["color: {$slColor};"];
        if ((int) $p->get('slogan_font_enable', 0) === 1) {
            $slKey  = (string) $p->get('font_stack_slogan', 'inherit-body');
            $slFont = $slKey === 'inherit-body' ? $fontB : FontManagerHelper::resolveFontFamilyByKey($slKey);
            $slSz   = max(10, min(36, (int) $p->get('slogan_font_size', 13)));
            $slW    = max(300, min(900, (int) $p->get('slogan_font_weight', 400)));
            $slSt   = in_array($p->get('slogan_style'), ['normal', 'italic'], true) ? $p->get('slogan_style') : 'normal';
            $slTr   = in_array($p->get('slogan_transform'), ['none', 'uppercase', 'capitalize', 'lowercase'], true) ? $p->get('slogan_transform') : 'none';
            $slRules[] = "font-family: {$slFont}; font-size: {$slSz}px; font-weight: {$slW}; font-style: {$slSt}; text-transform: {$slTr};";
        }
        $l[] = 'body.pg-enabled .pg-brand-slogan, body.pg-enabled header .pg-brand-slogan, body.pg-enabled .pg-header-bar .pg-brand-slogan, body.pg-enabled .navbar-brand .pg-brand-slogan { ' . implode(' ', $slRules) . ' }';

        $ltColor = $c($p->get('logo_text_color', '#ffffff'), '#ffffff');
        $ltRules = ["color: {$ltColor};"];
        if ((int) $p->get('logo_text_font_enable', 0) === 1) {
            $ltKey  = (string) $p->get('font_stack_logo_text', 'inherit-body');
            $ltFont = $ltKey === 'inherit-body' ? $fontB : FontManagerHelper::resolveFontFamilyByKey($ltKey);
            $ltSz   = max(14, min(64, (int) $p->get('logo_text_size', 22)));
            $ltW    = max(300, min(900, (int) $p->get('logo_text_weight', 700)));
            $ltRules[] = "font-family: {$ltFont}; font-size: {$ltSz}px; font-weight: {$ltW};";
        }
        $l[] = 'body.pg-enabled .pg-brand-text, body.pg-enabled header .pg-brand-text, body.pg-enabled .pg-header-bar .pg-brand-text, body.pg-enabled .navbar-brand .pg-brand-text, body.pg-enabled a.brand-logo .pg-brand-text, body.pg-enabled a.pg-brand-anchor .pg-brand-text { ' . implode(' ', $ltRules) . ' }';

        $srchTheme  = (string) $p->get('header_search_theme', 'light');
        $srchCol    = $srchTheme === 'dark' ? '#0f172a' : ($srchTheme === 'light' ? '#ffffff' : $c($p->get('header_search_color', '#ffffff'), '#ffffff'));
        $srchStroke = max(1, min(5, (float) $p->get('header_search_stroke', 2.4)));
        $l[] = ".pg-search-toggle { color: {$srchCol}; border-color: {$srchCol}; }";
        $l[] = ".pg-search-toggle svg { stroke-width: {$srchStroke}; }";

        $ftrH   = max(40, min(500, (int) $p->get('footer_height', 120)));
        $ftrPy  = max(0, min(160, (int) $p->get('footer_pad_y', 24)));
        $ftrPx  = max(0, min(160, (int) $p->get('footer_pad_x', 16)));
        $l[] = ":root { --pg-footer-py: {$ftrPy}px; --pg-footer-px: {$ftrPx}px; }";
        $l[] = "body.pg-enabled .pg-footer-bar, body.pg-enabled footer#pg-site-footer, body.pg-enabled footer.footer, body.pg-enabled .container-footer, body.pg-enabled .pg-footer { min-height: {$ftrH}px; padding-block: {$ftrPy}px; padding-inline: {$ftrPx}px; background-color: var(--pg-footer-bg); background-image: none; color: var(--pg-footer-text); }";
        $l[] = "body.pg-enabled .pg-footer-bar a, body.pg-enabled footer#pg-site-footer a, body.pg-enabled footer.footer a, body.pg-enabled .container-footer a, body.pg-enabled .pg-footer a { color: var(--pg-footer-link); }";
        $l[] = "body.pg-enabled .pg-footer-bar a:hover, body.pg-enabled footer#pg-site-footer a:hover, body.pg-enabled footer.footer a:hover, body.pg-enabled .container-footer a:hover, body.pg-enabled .pg-footer a:hover { color: var(--pg-footer-link-hover); }";

        if ($hBgMode === 'gradient') {
            $l[] = '.pg-header-bar { background-image: linear-gradient(135deg, var(--pg-header-bg), var(--pg-header-grad)); }';
        } else {
            $l[] = '.pg-header-bar { background-color: var(--pg-header-bg); background-image: none; }';
        }

        if ((int) $p->get('smooth_scroll', 1) === 1) {
            $l[] = '@media (prefers-reduced-motion: no-preference) { html { scroll-behavior: smooth; } }';
        }

        if ($customStyleOn) {
            $l[] = 'body { background-color: var(--pg-bg); color: var(--pg-text); }';
            $l[] = 'a { color: var(--pg-link); }';
            $l[] = 'a:hover, a:focus-visible { color: var(--pg-link-hover); }';
            $l[] = 'a.btn-primary, .btn-primary, .pg-btn--primary { background-color: var(--pg-primary); border-color: var(--pg-primary); color: #ffffff; }';
            $l[] = 'a.btn-primary:hover, .btn-primary:hover, .pg-btn--primary:hover { background-color: var(--pg-primary-hover); border-color: var(--pg-primary-hover); color: #ffffff; }';
            $l[] = 'a.btn-secondary, .btn-secondary, .readmore a, .readmore .btn { background-color: var(--pg-primary); border-color: var(--pg-primary); color: #ffffff; display: inline-flex; align-items: center; gap: .35rem; padding: .45rem 1rem; border-radius: var(--pg-radius); text-decoration: none; font-weight: 600; }';
            $l[] = 'a.btn-secondary:hover, .btn-secondary:hover, .readmore a:hover, .readmore .btn:hover { background-color: var(--pg-primary-hover); border-color: var(--pg-primary-hover); color: #ffffff; }';
            $l[] = '.container-header .mod-menu > li > a, header.header .nav-link, .pg-nav a, .pg-header-bar a { color: var(--pg-menu-link); }';
            $l[] = '.container-header .mod-menu > li > a:hover, header.header .nav-link:hover, .pg-nav a:hover, .pg-header-bar a:hover { color: var(--pg-menu-hover); }';
            $l[] = '.container-header .mod-menu > li.active > a, header.header .nav-link.active, .pg-nav a.active { color: var(--pg-menu-active); }';
            $l[] = '.container-header .mod-menu ul, .dropdown-menu { background-color: var(--pg-submenu-bg); }';
            $l[] = '.container-header .mod-menu ul li a:hover, .dropdown-item:hover { background-color: var(--pg-submenu-hover); }';
            $l[] = 'footer.footer, .container-footer, .pg-footer { background-color: var(--pg-footer-bg); color: var(--pg-footer-text); }';
            $l[] = 'footer.footer a, .container-footer a, .pg-footer a { color: var(--pg-footer-link); }';
            $l[] = 'footer.footer a:hover, .container-footer a:hover, .pg-footer a:hover { color: var(--pg-footer-link-hover); }';
        }

        if (trim((string) $p->get('logo_image', '')) !== '') {
            $l[] = '.pg-custom-logo-img { max-height: var(--pg-logo-height); height: var(--pg-logo-height); width: auto; object-fit: contain; }';
        }

        if ((int) $p->get('typo_body_enable', 0) === 1) {
            $bSize   = max(12, min(26, (int) $p->get('font_size_base', 16)));
            $bWeight = max(300, min(900, (int) $p->get('body_font_weight', 400)));
            $bLh     = is_numeric($p->get('line_height_base')) ? (float) $p->get('line_height_base') : 1.6;
            $bLs     = is_numeric($p->get('body_letter_spacing')) ? (float) $p->get('body_letter_spacing') : 0;
            $l[]     = ":root { --body-font-family: {$fontB}; --bs-body-font-family: {$fontB}; }";
            $l[]     = "html { font-size: {$bSize}px; }";
            $l[]     = "body.pg-enabled { font-family: {$fontB}; font-weight: {$bWeight}; line-height: {$bLh}; letter-spacing: {$bLs}em; }";
        }

        if ((int) $p->get('typo_heading_enable', 0) === 1) {
            $hKey    = (string) $p->get('font_stack_heading', 'inherit-body');
            $fontH   = $hKey === 'inherit-body' ? $fontB : FontManagerHelper::resolveFontFamilyByKey($hKey);
            $hWeight = max(300, min(900, (int) $p->get('heading_weight', 700)));
            $hLh     = is_numeric($p->get('heading_line_height')) ? (float) $p->get('heading_line_height') : 1.25;
            $hLs     = is_numeric($p->get('heading_letter_spacing')) ? (float) $p->get('heading_letter_spacing') : -0.02;
            $hTr     = in_array($p->get('heading_transform'), ['none', 'uppercase', 'capitalize', 'lowercase'], true) ? $p->get('heading_transform') : 'none';
            $hSt     = in_array($p->get('heading_style'), ['normal', 'italic'], true) ? $p->get('heading_style') : 'normal';
            $h1Sz    = max(20, min(80, (int) $p->get('h1_font_size', 36)));
            $h2Sz    = max(18, min(64, (int) $p->get('h2_font_size', 28)));
            $h3Sz    = max(16, min(48, (int) $p->get('h3_font_size', 22)));
            $l[]     = ":root { --heading-font-family: {$fontH}; }";
            $l[]     = "body.pg-enabled h1, body.pg-enabled h2, body.pg-enabled h3, body.pg-enabled h4, body.pg-enabled h5, body.pg-enabled h6, body.pg-enabled .h1, body.pg-enabled .h2, body.pg-enabled .h3, body.pg-enabled .h4, body.pg-enabled .h5, body.pg-enabled .h6 { font-family: {$fontH}; font-weight: {$hWeight}; line-height: {$hLh}; letter-spacing: {$hLs}em; text-transform: {$hTr}; font-style: {$hSt}; }";
            $l[]     = "body.pg-enabled h1, body.pg-enabled .h1 { font-size: {$h1Sz}px; } body.pg-enabled h2, body.pg-enabled .h2 { font-size: {$h2Sz}px; } body.pg-enabled h3, body.pg-enabled .h3 { font-size: {$h3Sz}px; }";
        }

        if ((int) $p->get('typo_nav_enable', 0) === 1) {
            $nKey    = (string) $p->get('font_stack_nav', 'inherit-body');
            $fontN   = $nKey === 'inherit-body' ? $fontB : FontManagerHelper::resolveFontFamilyByKey($nKey);
            $nSz     = max(11, min(26, (int) $p->get('nav_font_size', 15)));
            $nWeight = max(300, min(900, (int) $p->get('nav_font_weight', 600)));
            $nLs     = is_numeric($p->get('nav_letter_spacing')) ? (float) $p->get('nav_letter_spacing') : 0;
            $nTr     = in_array($p->get('nav_transform'), ['none', 'uppercase', 'capitalize', 'lowercase'], true) ? $p->get('nav_transform') : 'none';
            $l[]     = "body.pg-enabled .mod-menu, body.pg-enabled .mod-menu a, body.pg-enabled .navbar-nav, body.pg-enabled .navbar-nav .nav-link, body.pg-enabled .pg-nav, body.pg-enabled .pg-nav a { font-family: {$fontN}; font-size: {$nSz}px; font-weight: {$nWeight}; letter-spacing: {$nLs}em; text-transform: {$nTr}; }";
        }

        if ((int) $p->get('typo_footer_enable', 0) === 1) {
            $ftKey    = (string) $p->get('font_stack_footer', 'inherit-body');
            $fontFt   = $ftKey === 'inherit-body' ? $fontB : FontManagerHelper::resolveFontFamilyByKey($ftKey);
            $ftSz     = max(11, min(24, (int) $p->get('footer_font_size', 14)));
            $ftWeight = max(300, min(900, (int) $p->get('footer_font_weight', 400)));
            $l[]      = "body.pg-enabled .pg-footer-bar, body.pg-enabled .pg-footer-bar *, body.pg-enabled footer#pg-site-footer, body.pg-enabled footer.footer, body.pg-enabled .container-footer, body.pg-enabled .pg-footer { font-family: {$fontFt}; font-size: {$ftSz}px; font-weight: {$ftWeight}; }";
        }

        if ((int) $p->get('typo_btn_enable', 0) === 1) {
            $btKey    = (string) $p->get('font_stack_btn', 'inherit-body');
            $fontBt   = $btKey === 'inherit-body' ? $fontB : FontManagerHelper::resolveFontFamilyByKey($btKey);
            $btSz     = max(11, min(24, (int) $p->get('btn_font_size', 15)));
            $btWeight = max(300, min(900, (int) $p->get('btn_font_weight', 600)));
            $btLs     = is_numeric($p->get('btn_letter_spacing')) ? (float) $p->get('btn_letter_spacing') : 0.01;
            $btTr     = in_array($p->get('btn_transform'), ['none', 'uppercase', 'capitalize', 'lowercase'], true) ? $p->get('btn_transform') : 'none';
            $l[]      = "body.pg-enabled .btn, body.pg-enabled button.pg-btn, body.pg-enabled a.pg-btn, body.pg-enabled .pg-blog-card__btn, body.pg-enabled .readmore a { font-family: {$fontBt}; font-size: {$btSz}px; font-weight: {$btWeight}; letter-spacing: {$btLs}em; text-transform: {$btTr}; }";
        }

        if ((int) $p->get('typo_custom_enable', 0) === 1) {
            $sel = preg_replace('/[^a-zA-Z0-9_\-\.\#\s,>]/', '', (string) $p->get('typo_custom_selector', ''));
            $cF  = FontManagerHelper::resolveFontFamilyByKey((string) $p->get('typo_custom_font', 'system-ui'));
            $cSz = max(10, min(96, (int) $p->get('typo_custom_size', 18)));
            $cW  = max(300, min(900, (int) $p->get('typo_custom_weight', 600)));
            $cTr = in_array($p->get('typo_custom_transform'), ['none', 'uppercase', 'capitalize', 'lowercase'], true) ? $p->get('typo_custom_transform') : 'none';
            if ($sel !== '' && $cF !== '') {
                $l[] = "{$sel} { font-family: {$cF}; font-size: {$cSz}px; font-weight: {$cW}; text-transform: {$cTr}; }";
            }
        }

        $rows = json_decode((string) $p->get('layout_builder_json', '[]'), true);
        if (is_array($rows)) {
            foreach ($rows as $idx => $row) {
                if (!is_array($row)) {
                    continue;
                }
                $sl = 'pg-section-' . ($idx + 1);
                $rl = [];
                $bgMode = (string) ($row['bgMode'] ?? 'solid');
                if ($bgMode === 'solid' && !empty($row['bg'])) {
                    $rl[] = 'background-color: ' . $c($row['bg'], '#ffffff') . ';';
                } elseif ($bgMode === 'gradient') {
                    $g1  = $c($row['gradColor1'] ?? '#43658B', '#43658B');
                    $g2  = $c($row['gradColor2'] ?? '#1e293b', '#1e293b');
                    $ang = max(0, min(360, (int) ($row['gradAngle'] ?? 135)));
                    $rl[] = "background-image: linear-gradient({$ang}deg, {$g1}, {$g2});";
                } elseif ($bgMode === 'image' && !empty($row['bgImage'])) {
                    $imgUrl = htmlspecialchars((string) $row['bgImage'], ENT_QUOTES, 'UTF-8');
                    $bgSize = in_array($row['bgSize'] ?? 'cover', ['cover', 'contain', 'auto'], true) ? $row['bgSize'] : 'cover';
                    $bgAtt  = ($row['bgAttachment'] ?? 'scroll') === 'fixed' ? 'fixed' : 'scroll';
                    $rl[]   = "background-image: url('{$imgUrl}'); background-size: {$bgSize}; background-position: center; background-attachment: {$bgAtt};";
                }
                if (!empty($row['textColor'])) {
                    $rl[] = 'color: ' . $c($row['textColor'], '#1e293b') . ';';
                }
                $pt = max(0, min(240, (int) ($row['padTop'] ?? 0)));
                $pr = max(0, min(240, (int) ($row['padRight'] ?? 0)));
                $pb = max(0, min(240, (int) ($row['padBottom'] ?? 0)));
                $pl = max(0, min(240, (int) ($row['padLeft'] ?? 0)));
                if ($pt > 0 || $pr > 0 || $pb > 0 || $pl > 0) {
                    $rl[] = "padding: {$pt}px {$pr}px {$pb}px {$pl}px;";
                }
                $mt = max(-120, min(240, (int) ($row['marginTop'] ?? 0)));
                $mb = max(-120, min(240, (int) ($row['marginBottom'] ?? 0)));
                if ($mt !== 0 || $mb !== 0) {
                    $rl[] = "margin-top: {$mt}px; margin-bottom: {$mb}px;";
                }
                $bw = max(0, min(16, (int) ($row['borderWidth'] ?? 0)));
                if ($bw > 0) {
                    $bs = in_array($row['borderStyle'] ?? 'solid', ['solid', 'dashed', 'dotted'], true) ? $row['borderStyle'] : 'solid';
                    $bc = $c($row['borderColor'] ?? '#cbd5e1', '#cbd5e1');
                    $rl[] = "border: {$bw}px {$bs} {$bc};";
                }
                $br = max(0, min(64, (int) ($row['radius'] ?? 0)));
                if ($br > 0) {
                    $rl[] = "border-radius: {$br}px;";
                }
                $shadowMap = ['none' => 'none', 'sm' => '0 1px 3px rgba(15,23,42,0.08)', 'md' => '0 6px 18px rgba(15,23,42,0.12)', 'lg' => '0 16px 36px rgba(15,23,42,0.18)'];
                $sh = $shadowMap[$row['shadow'] ?? 'none'] ?? 'none';
                if ($sh !== 'none') {
                    $rl[] = "box-shadow: {$sh};";
                }
                if (!empty($rl)) {
                    $l[] = ".{$sl} { " . implode(' ', $rl) . ' }';
                }
                if (!empty($row['headingColor'])) {
                    $l[] = ".{$sl} h1, .{$sl} h2, .{$sl} h3, .{$sl} h4 { color: " . $c($row['headingColor'], '#0f172a') . '; }';
                }
                if (!empty($row['columns']) && is_array($row['columns'])) {
                    foreach ($row['columns'] as $cIdx => $col) {
                        if (!is_array($col)) {
                            continue;
                        }
                        $csl = "{$sl}-col-" . ($cIdx + 1);
                        $crl = [];
                        if (!empty($col['bg'])) { $crl[] = 'background-color: ' . $c($col['bg'], '#ffffff') . ';'; }
                        if (!empty($col['textColor'])) { $crl[] = 'color: ' . $c($col['textColor'], '#1e293b') . ';'; }
                        $cpad = max(0, min(96, (int) ($col['padding'] ?? 0)));
                        if ($cpad > 0) { $crl[] = "padding: {$cpad}px;"; }
                        $crad = max(0, min(48, (int) ($col['radius'] ?? 0)));
                        if ($crad > 0) { $crl[] = "border-radius: {$crad}px;"; }
                        $cbw = max(0, min(10, (int) ($col['borderWidth'] ?? 0)));
                        if ($cbw > 0) { $crl[] = "border: {$cbw}px solid " . $c($col['borderColor'] ?? '#cbd5e1', '#cbd5e1') . ';'; }
                        if (!empty($col['textAlign']) && in_array($col['textAlign'], ['left', 'center', 'right'], true)) { $crl[] = "text-align: {$col['textAlign']};"; }
                        if (!empty($crl)) { $l[] = ".{$csl} { " . implode(' ', $crl) . ' }'; }
                        if (!empty($col['linkColor'])) { $l[] = ".{$csl} a { color: " . $c($col['linkColor'], '#43658B') . '; }'; }
                    }
                }
            }
        }

        $blogRows = json_decode((string) $p->get('blog_builder_json', '[]'), true);
        if (is_array($blogRows)) {
            foreach ($blogRows as $idx => $bRow) {
                if (!is_array($bRow)) {
                    continue;
                }
                $bsl = 'pg-blog-row-' . ($idx + 1);
                $brl = [];
                if (!empty($bRow['bg'])) { $brl[] = 'background-color: ' . $c($bRow['bg'], '#ffffff') . ';'; }
                if (!empty($bRow['textColor'])) { $brl[] = 'color: ' . $c($bRow['textColor'], '#1e293b') . ';'; }
                $bw = max(0, min(10, (int) ($bRow['borderWidth'] ?? 0)));
                if ($bw > 0) { $brl[] = "border: {$bw}px solid " . $c($bRow['borderColor'] ?? '#cbd5e1', '#cbd5e1') . ';'; }
                $br = max(0, min(48, (int) ($bRow['radius'] ?? 0)));
                if ($br > 0) { $brl[] = "border-radius: {$br}px;"; }
                $pad = max(0, min(64, (int) ($bRow['padding'] ?? 0)));
                if ($pad > 0) { $brl[] = "padding: {$pad}px;"; }
                $mb = max(0, min(96, (int) ($bRow['marginBottom'] ?? 28)));
                $brl[] = "margin-bottom: {$mb}px;";
                $l[] = ".{$bsl} { " . implode(' ', $brl) . ' }';
            }
        }

        $hdrOpacity   = max(10, min(100, (int) $p->get('header_bg_opacity', 100))) / 100;
        $hdrBorderW   = max(0, min(12, (int) $p->get('header_border_bottom_width', 0)));
        $hdrBorderCol = $c($p->get('header_border_bottom_color', '#cbd5e1'), '#cbd5e1');
        $hdrShadowMap = [
            'none' => 'none',
            'sm'   => '0 2px 8px rgba(15, 23, 42, 0.08)',
            'md'   => '0 8px 22px rgba(15, 23, 42, 0.14)',
            'lg'   => '0 16px 38px rgba(15, 23, 42, 0.22)',
        ];
        $hdrShadow    = $hdrShadowMap[(string) $p->get('header_shadow', 'none')] ?? 'none';
        $hdrRgb       = $r($hBg);
        $hdrGradRgb   = $r($hGrad);
        $hdrExtraCss  = [];
        if ($hdrOpacity < 1.0) {
            if ($hBgMode === 'gradient') {
                $hdrExtraCss[] = "background-image: linear-gradient(135deg, rgba({$hdrRgb}, {$hdrOpacity}), rgba({$hdrGradRgb}, {$hdrOpacity}));";
            } else {
                $hdrExtraCss[] = "background-color: rgba({$hdrRgb}, {$hdrOpacity});";
            }
            $hdrExtraCss[] = 'backdrop-filter: blur(10px);';
        }
        if ($hdrBorderW > 0) {
            $hdrExtraCss[] = "border-bottom: {$hdrBorderW}px solid {$hdrBorderCol};";
        }
        if ($hdrShadow !== 'none') {
            $hdrExtraCss[] = "box-shadow: {$hdrShadow};";
        }
        if (!empty($hdrExtraCss)) {
            $l[] = 'body.pg-enabled .pg-header-bar, body.pg-enabled header.header, body.pg-enabled header#sp-header { ' . implode(' ', $hdrExtraCss) . ' }';
        }

        if ((int) $p->get('header_shrink_enable', 0) === 1) {
            $shrinkH     = max(36, min(180, (int) $p->get('header_shrink_height', 56)));
            $shrinkLogoH = max(18, min(140, (int) $p->get('header_shrink_logo_height', 32)));
            $l[] = "body.pg-enabled .pg-header-bar { transition: min-height .22s ease, padding .22s ease, box-shadow .22s ease; }";
            $l[] = "body.pg-enabled .pg-header-bar .pg-custom-logo-img { transition: height .22s ease, max-height .22s ease; }";
            $l[] = "body.pg-enabled.pg-is-scrolled .pg-header-bar { min-height: {$shrinkH}px; }";
            $l[] = "body.pg-enabled.pg-is-scrolled .pg-header-bar .pg-custom-logo-img { max-height: {$shrinkLogoH}px; height: {$shrinkLogoH}px; }";
            if ((int) $p->get('header_shrink_hide_logo', 0) === 1) {
                $l[] = 'body.pg-enabled.pg-is-scrolled .pg-header-bar .pg-header-logo, body.pg-enabled.pg-is-scrolled .pg-header-bar .pg-header-logo-wrap, body.pg-enabled.pg-is-scrolled .pg-header-bar .pg-header-center-logo { display: none; }';
            }
        }

        $ocBg      = $c($p->get('offcanvas_bg_color', '#0f172a'), '#0f172a');
        $ocTxt     = $c($p->get('offcanvas_text_color', '#f8fafc'), '#f8fafc');
        $ocWidth   = max(240, min(460, (int) $p->get('offcanvas_width', 310)));
        $ocBurger  = $c($p->get('offcanvas_burger_color', '#ffffff'), '#ffffff');
        $l[] = ":root { --pg-oc-bg: {$ocBg}; --pg-oc-text: {$ocTxt}; --pg-oc-width: {$ocWidth}px; --pg-oc-burger: {$ocBurger}; }";
        if ((int) $p->get('mobile_hide_header', 0) === 1) {
            $l[] = '@media (max-width: 767.98px) { body.pg-enabled header.header, body.pg-enabled header#sp-header, body.pg-enabled .container-header, body.pg-enabled .pg-header-bar { display: none; } }';
        }

        $artImgPos   = in_array($p->get('article_image_position'), ['above', 'below'], true) ? (string) $p->get('article_image_position') : 'above';
        $artImgAlign = in_array($p->get('article_image_align'), ['left', 'center', 'right'], true) ? (string) $p->get('article_image_align') : 'center';
        $artImgMt    = max(0, min(120, (int) $p->get('article_image_mt', 0)));
        $artImgMb    = max(0, min(120, (int) $p->get('article_image_mb', 24)));
        $artImgPad   = max(0, min(64, (int) $p->get('article_image_padding', 0)));
        $artImgRad   = max(0, min(64, (int) $p->get('article_image_radius', 12)));
        $artImgBw    = max(0, min(12, (int) $p->get('article_image_border_width', 0)));
        $artImgBc    = $c($p->get('article_image_border_color', '#cbd5e1'), '#cbd5e1');
        $artImgSh    = $hdrShadowMap[(string) $p->get('article_image_shadow', 'none')] ?? 'none';

        $artTitAlign = in_array($p->get('article_title_align'), ['left', 'center', 'right'], true) ? (string) $p->get('article_title_align') : 'left';
        $artTitMt    = max(0, min(120, (int) $p->get('article_title_mt', 0)));
        $artTitMb    = max(0, min(120, (int) $p->get('article_title_mb', 18)));
        $artTitPad   = max(0, min(64, (int) $p->get('article_title_padding', 0)));
        $artTitRad   = max(0, min(48, (int) $p->get('article_title_radius', 0)));
        $artTitBw    = max(0, min(12, (int) $p->get('article_title_border_width', 0)));
        $artTitBc    = $c($p->get('article_title_border_color', '#cbd5e1'), '#cbd5e1');
        $artTitBg    = trim((string) $p->get('article_title_bg', ''));
        $artTitSh    = $hdrShadowMap[(string) $p->get('article_title_shadow', 'none')] ?? 'none';

        $imgMarginAlign = $artImgAlign === 'center' ? 'margin-left: auto; margin-right: auto; text-align: center; align-items: center;' : ($artImgAlign === 'right' ? 'margin-left: auto; margin-right: 0; text-align: right; align-items: flex-end;' : 'margin-left: 0; margin-right: auto; text-align: left; align-items: flex-start;');
        $imgInnerAlign  = $artImgAlign === 'center' ? 'margin-left: auto; margin-right: auto;' : ($artImgAlign === 'right' ? 'margin-left: auto; margin-right: 0;' : 'margin-left: 0; margin-right: auto;');
        $imgMaxW        = $artImgAlign === 'center' ? '100%' : 'min(100%, 760px)';
        $l[] = "body.pg-enabled .com-content-article .item-image, body.pg-enabled .item-page .item-image, body.pg-enabled .pg-injected-article-img { display: flex; flex-direction: column; width: {$imgMaxW}; {$imgMarginAlign} margin-top: {$artImgMt}px; margin-bottom: {$artImgMb}px; padding: {$artImgPad}px; border-radius: {$artImgRad}px; border: {$artImgBw}px solid {$artImgBc}; box-shadow: {$artImgSh}; overflow: hidden; }";
        $l[] = "body.pg-enabled .com-content-article .item-image img, body.pg-enabled .item-page .item-image img, body.pg-enabled .pg-injected-article-img img { display: block; {$imgInnerAlign} border-radius: max(0px, calc({$artImgRad}px - {$artImgPad}px)); }";

        $titBgRule = ($artTitBg !== '' && preg_match('/^#([a-f0-9]{3}|[a-f0-9]{6})$/i', $artTitBg) === 1) ? "background-color: {$artTitBg};" : '';
        $l[] = "body.pg-enabled .com-content-article .page-header, body.pg-enabled .item-page .page-header { text-align: {$artTitAlign}; margin-top: {$artTitMt}px; margin-bottom: {$artTitMb}px; padding: {$artTitPad}px; border-radius: {$artTitRad}px; border: {$artTitBw}px solid {$artTitBc}; box-shadow: {$artTitSh}; {$titBgRule} }";
        if ($artImgPos === 'above') {
            $l[] = 'body.pg-enabled .com-content-article, body.pg-enabled .item-page { display: flex; flex-direction: column; }';
            $l[] = 'body.pg-enabled .com-content-article > .item-image, body.pg-enabled .item-page > .item-image, body.pg-enabled .com-content-article > .pg-injected-article-img { order: -2; }';
            $l[] = 'body.pg-enabled .com-content-article > .page-header, body.pg-enabled .item-page > .page-header { order: -1; }';
        }

        if ($a === 'cassiopeia') {
            $l[] = '.container-header .grid-child, .site-grid { max-width: var(--pg-container-max); margin-inline: auto; }';
        } elseif ($a === 'bootstrap5') {
            $l[] = '.container, .container-lg, .container-xl, .container-xxl { max-width: var(--pg-container-max); }';
        }
        if ((int) $p->get('body_boxed', 0) === 1) {
            $l[] = 'html:has(body.pg-boxed-layout) { background-color: var(--pg-surface, #e2e8f0); } body.pg-boxed-layout { max-width: var(--pg-container-max); margin-inline: auto; overflow-x: clip; box-shadow: 0 0 32px rgba(15,23,42,0.12); }';
        }

                $rmStyle     = (string) $p->get('blog_readmore_style', 'solid');
        if ($rmStyle === 'custom') {
            $rmBg       = $c($p->get('blog_rm_bg', $primary), $primary);
            $rmTxt      = $c($p->get('blog_rm_text', '#ffffff'), '#ffffff');
            $rmBc       = $c($p->get('blog_rm_border_color', $primary), $primary);
            $rmBgHov    = $c($p->get('blog_rm_bg_hover', $primaryHover), $primaryHover);
            $rmTxtHov   = $c($p->get('blog_rm_text_hover', '#ffffff'), '#ffffff');
            $rmBcHov    = $c($p->get('blog_rm_border_hover', $primaryHover), $primaryHover);
            $rmBw       = max(0, min(8, (int) $p->get('blog_rm_border_width', 1)));
            $rmRad      = max(0, min(50, (int) $p->get('blog_rm_radius', 8)));
            $rmPy       = max(2, min(28, (int) $p->get('blog_rm_pad_y', 8)));
            $rmPx       = max(6, min(48, (int) $p->get('blog_rm_pad_x', 16)));
            $rmSz       = max(11, min(24, (int) $p->get('blog_rm_font_size', 14)));
            $rmW        = max(400, min(800, (int) $p->get('blog_rm_font_weight', 600)));
            $rmTr       = in_array($p->get('blog_rm_transform'), ['none', 'uppercase', 'capitalize', 'lowercase'], true) ? (string) $p->get('blog_rm_transform') : 'none';
            $l[] = ":root { --pg-rm-bg: {$rmBg}; --pg-rm-text: {$rmTxt}; --pg-rm-bc: {$rmBc}; --pg-rm-bg-hover: {$rmBgHov}; --pg-rm-text-hover: {$rmTxtHov}; --pg-rm-bc-hover: {$rmBcHov}; --pg-rm-bw: {$rmBw}px; --pg-rm-radius: {$rmRad}px; --pg-rm-py: {$rmPy}px; --pg-rm-px: {$rmPx}px; --pg-rm-size: {$rmSz}px; --pg-rm-weight: {$rmW}; --pg-rm-transform: {$rmTr}; }";
        }

                $tagsBg     = $c($p->get('tags_bg', '#eef3f8'), '#eef3f8');
        $tagsTxt    = $c($p->get('tags_text', $primary), $primary);
        $tagsBc     = $c($p->get('tags_border_color', '#cbd5e1'), '#cbd5e1');
        $tagsBgHov  = $c($p->get('tags_bg_hover', $primary), $primary);
        $tagsTxtHov = $c($p->get('tags_text_hover', '#ffffff'), '#ffffff');
        $tagsBw     = max(0, min(6, (int) $p->get('tags_border_width', 1)));
        $tagsRad    = max(0, min(50, (int) $p->get('tags_radius', 999)));
        $tagsPy     = max(1, min(20, (int) $p->get('tags_pad_y', 4)));
        $tagsPx     = max(4, min(32, (int) $p->get('tags_pad_x', 11)));
        $tagsSz     = max(10, min(20, (int) $p->get('tags_font_size', 12)));
        $tagsW      = max(400, min(800, (int) $p->get('tags_font_weight', 600)));
        $tagsGap    = max(2, min(24, (int) $p->get('tags_gap', 6)));
        $tagsTr     = in_array($p->get('tags_transform'), ['none', 'uppercase', 'capitalize', 'lowercase'], true) ? (string) $p->get('tags_transform') : 'none';
        $l[] = ":root { --pg-tag-bg: {$tagsBg}; --pg-tag-text: {$tagsTxt}; --pg-tag-bc: {$tagsBc}; --pg-tag-bg-hover: {$tagsBgHov}; --pg-tag-text-hover: {$tagsTxtHov}; --pg-tag-bw: {$tagsBw}px; --pg-tag-radius: {$tagsRad}px; --pg-tag-py: {$tagsPy}px; --pg-tag-px: {$tagsPx}px; --pg-tag-size: {$tagsSz}px; --pg-tag-weight: {$tagsW}; --pg-tag-gap: {$tagsGap}px; --pg-tag-transform: {$tagsTr}; }";

        if ((int) $p->get('blog_related_enable', 0) === 1) {
            $relBg     = $c($p->get('blog_related_bg', '#f8fafc'), '#f8fafc');
            $relCardBg = $c($p->get('blog_related_card_bg', '#ffffff'), '#ffffff');
            $relBc     = $c($p->get('blog_related_border_color', '#e2e8f0'), '#e2e8f0');
            $relRad    = max(0, min(48, (int) $p->get('blog_related_radius', 14)));
            $relPad    = max(0, min(80, (int) $p->get('blog_related_padding', 24)));
            $l[] = ":root { --pg-rel-bg: {$relBg}; --pg-rel-card-bg: {$relCardBg}; --pg-rel-bc: {$relBc}; --pg-rel-radius: {$relRad}px; --pg-rel-pad: {$relPad}px; }";
        }


        // Color y subrayado independiente para títulos de artículos en vista Blog
        $bTitColRaw = trim((string) $p->get('blog_title_color', ''));
        $bTitHovRaw = trim((string) $p->get('blog_title_hover_color', ''));
        $bTitDeco   = (int) $p->get('blog_title_underline', 0) === 1 ? 'underline' : 'none';
        $bTitParts  = ["--pg-blog-title-deco: {$bTitDeco};"];
        if ($bTitColRaw !== '') {
            $bTitParts[] = '--pg-blog-title-color: ' . $c($bTitColRaw, '#0f172a') . ';';
        }
        if ($bTitHovRaw !== '') {
            $bTitParts[] = '--pg-blog-title-hover: ' . $c($bTitHovRaw, $primary) . ';';
        }
        $l[] = ':root { ' . implode(' ', $bTitParts) . ' }';

        // Colores personalizables de la paginación del Blog
        $pagBg      = $c($p->get('blog_pag_bg', '#ffffff'), '#ffffff');
        $pagTxt     = $c($p->get('blog_pag_text', '#1e293b'), '#1e293b');
        $pagBc      = $c($p->get('blog_pag_border_color', '#cbd5e1'), '#cbd5e1');
        $pagActBg   = $c($p->get('blog_pag_active_bg', $primary), $primary);
        $pagActTxt  = $c($p->get('blog_pag_active_text', '#ffffff'), '#ffffff');
        $pagActBc   = $c($p->get('blog_pag_active_border', $primary), $primary);
        $pagHovBg   = $c($p->get('blog_pag_hover_bg', '#f8fafc'), '#f8fafc');
        $pagHovTxt  = $c($p->get('blog_pag_hover_text', $primary), $primary);
        $l[] = ":root { --pg-pag-bg: {$pagBg}; --pg-pag-text: {$pagTxt}; --pg-pag-bc: {$pagBc}; --pg-pag-active-bg: {$pagActBg}; --pg-pag-active-text: {$pagActTxt}; --pg-pag-active-bc: {$pagActBc}; --pg-pag-hover-bg: {$pagHovBg}; --pg-pag-hover-text: {$pagHovTxt}; }";

        // Enlaces externos (subrayado + icono cuadrado con flecha)
        $extCol = $c($p->get('ext_links_color', $link), $link);
        $extHov = $c($p->get('ext_links_hover_color', $linkHover), $linkHover);
        $l[] = ":root { --pg-ext-link-color: {$extCol}; --pg-ext-link-hover: {$extHov}; }";

        // Vista Lista / Documentación (Categoría Lista)
        $clBg     = $c($p->get('catlist_card_bg', '#ffffff'), '#ffffff');
        $clBc     = $c($p->get('catlist_card_border', '#e2e8f0'), '#e2e8f0');
        $clAcc    = $c($p->get('catlist_accent_color', $primary), $primary);
        $clIconBg = $c($p->get('catlist_icon_bg', '#eef3f8'), '#eef3f8');
        $clRad    = max(0, min(40, (int) $p->get('catlist_radius', 12)));
        $clPad    = max(8, min(48, (int) $p->get('catlist_padding', 20)));
        $l[] = ":root { --pg-catlist-bg: {$clBg}; --pg-catlist-bc: {$clBc}; --pg-catlist-accent: {$clAcc}; --pg-catlist-icon-bg: {$clIconBg}; --pg-catlist-radius: {$clRad}px; --pg-catlist-pad: {$clPad}px; }";

        // Personalización de Página 404
        $eMaxW    = max(420, min(1400, (int) $p->get('error_page_max_width', 760)));
        $eImgW    = max(80, min(640, (int) $p->get('error_page_img_width', 320)));
        $eAlign   = in_array($p->get('error_page_align'), ['left', 'center', 'right'], true) ? (string) $p->get('error_page_align') : 'center';
        $eRad     = max(0, min(60, (int) $p->get('error_page_radius', 16)));
        $eBw      = max(0, min(10, (int) $p->get('error_page_border_width', 1)));
        $ePy      = max(12, min(120, (int) $p->get('error_page_pad_y', 44)));
        $ePx      = max(12, min(120, (int) $p->get('error_page_pad_x', 32)));
        $eBg      = $c($p->get('error_page_bg', '#f8fafc'), '#f8fafc');
        $eBc      = $c($p->get('error_page_border_color', '#e2e8f0'), '#e2e8f0');
        $eTitCol  = $c($p->get('error_page_title_color', '#0f172a'), '#0f172a');
        $eTxtCol  = $c($p->get('error_page_text_color', '#475569'), '#475569');
        $eBtnBg   = $c($p->get('error_page_btn_bg', $primary), $primary);
        $eBtnTxt  = $c($p->get('error_page_btn_text', '#ffffff'), '#ffffff');
        $eSh      = $hdrShadowMap[(string) $p->get('error_page_shadow', 'md')] ?? '0 14px 36px rgba(15, 23, 42, 0.08)';
        $l[] = ":root { --pg-404-maxw: {$eMaxW}px; --pg-404-imgw: {$eImgW}px; --pg-404-align: {$eAlign}; --pg-404-radius: {$eRad}px; --pg-404-bw: {$eBw}px; --pg-404-py: {$ePy}px; --pg-404-px: {$ePx}px; --pg-404-bg: {$eBg}; --pg-404-bc: {$eBc}; --pg-404-title: {$eTitCol}; --pg-404-text: {$eTxtCol}; --pg-404-btn-bg: {$eBtnBg}; --pg-404-btn-text: {$eBtnTxt}; --pg-404-shadow: {$eSh}; }";

        // Personalización de Formulario de Login (Tarjeta, Lightbox Blur, Split 50/50)
        $lgMaxW   = max(420, min(760, (int) $p->get('login_max_width', 490)));
        $lgPad    = max(16, min(72, (int) $p->get('login_padding', 36)));
        $lgRad    = max(0, min(48, (int) $p->get('login_radius', 16)));
        $lgInRad  = max(0, min(40, (int) $p->get('login_input_radius', 10)));
        $lgBw     = max(0, min(8, (int) $p->get('login_border_width', 1)));
        $lgBlur   = max(0, min(24, (int) $p->get('login_backdrop_blur', 10)));
        $lgBg     = $c($p->get('login_card_bg', '#ffffff'), '#ffffff');
        $lgBc     = $c($p->get('login_border_color', '#e2e8f0'), '#e2e8f0');
        $lgTit    = $c($p->get('login_title_color', '#0f172a'), '#0f172a');
        $lgTxt    = $c($p->get('login_text_color', '#475569'), '#475569');
        $lgInBg   = $c($p->get('login_input_bg', '#f8fafc'), '#f8fafc');
        $lgInBc   = $c($p->get('login_input_border', '#cbd5e1'), '#cbd5e1');
        $lgBtnBg  = $c($p->get('login_btn_bg', $primary), $primary);
        $lgBtnTxt = $c($p->get('login_btn_text_color', '#ffffff'), '#ffffff');
        $lgBtnHov = $c($p->get('login_btn_hover_bg', $primaryHover), $primaryHover);
        $l[] = ":root { --pg-login-card-maxw: {$lgMaxW}px; --pg-login-card-pad: {$lgPad}px; --pg-login-card-radius: {$lgRad}px; --pg-login-in-radius: {$lgInRad}px; --pg-login-card-bw: {$lgBw}px; --pg-login-blur: {$lgBlur}px; --pg-login-card-bg: {$lgBg}; --pg-login-card-bc: {$lgBc}; --pg-login-tit-col: {$lgTit}; --pg-login-txt-col: {$lgTxt}; --pg-login-in-bg: {$lgInBg}; --pg-login-in-bc: {$lgInBc}; --pg-login-submit-bg: {$lgBtnBg}; --pg-login-submit-txt: {$lgBtnTxt}; --pg-login-submit-hov: {$lgBtnHov}; }";

                $l[] = '.pg-login-lightbox{position:fixed;inset:0;z-index:2147483000;display:flex;align-items:center;justify-content:center;padding:1.25rem}.pg-login-lightbox[hidden]{display:none!important}.pg-login-lightbox__backdrop{position:absolute;inset:0;background:rgba(15,23,42,.58);backdrop-filter:blur(var(--pg-login-blur,10px));-webkit-backdrop-filter:blur(var(--pg-login-blur,10px))}.pg-login-lightbox__dialog{position:relative;z-index:2;width:100%;max-width:max(var(--pg-login-card-maxw,490px),470px)}.pg-login-lightbox__close{position:absolute;top:.85rem;right:.85rem;z-index:3;width:34px;height:34px;border-radius:50%;border:1px solid var(--pg-login-card-bc,#e2e8f0);background:var(--pg-login-card-bg,#fff);color:var(--pg-login-tit-col,#0f172a);cursor:pointer;display:flex;align-items:center;justify-content:center}';
        // Personalización de Páginas de Registro y Perfil
        $profMaxW   = max(680, min(1400, (int) $p->get('profile_max_width', 1080)));
        $regMaxW    = max(480, min(1100, (int) $p->get('register_max_width', 680)));
        $covC1      = $c($p->get('profile_cover_color1', $primary), $primary);
        $covC2      = $c($p->get('profile_cover_color2', '#1e293b'), '#1e293b');
        $accCardBg  = $c($p->get('account_card_bg', '#ffffff'), '#ffffff');
        $accFsBg    = $c($p->get('account_fieldset_bg', '#f8fafc'), '#f8fafc');
        $l[] = ":root { --pg-profile-maxw: {$profMaxW}px; --pg-register-maxw: {$regMaxW}px; --pg-prof-cov-c1: {$covC1}; --pg-prof-cov-c2: {$covC2}; --pg-acc-card-bg: {$accCardBg}; --pg-acc-fs-bg: {$accFsBg}; }";

        $safeCc = self::sanitizeCustomCss((string) $p->get('custom_css', ''));
        if ($safeCc !== '') {
            $l[] = "/* Custom CSS */\n" . $safeCc;
        }

        $css = implode("\n", $l) . "\n";
        if ((int) $p->get('minify_generated_css', 0) === 1) {
            $css = (string) preg_replace('!/\*[^*]*\*+([^/][^*]*\*+)*/!', '', $css);
            $css = trim(str_replace([' {', '{ ', ' }', '} ', ': ', '; ', ', '], ['{', '{', '}', '}', ':', ';', ','], (string) preg_replace('/\s+/', ' ', $css)));
        }

        $out = self::getOutputFilePath();
        if (!is_dir(dirname($out))) {
            @mkdir(dirname($out), 0755, true);
        }
        return @file_put_contents($out, $css, LOCK_EX) !== false;
    }
}
