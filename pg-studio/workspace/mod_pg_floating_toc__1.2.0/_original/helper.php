<?php
/**
 * @package     Joomla.Site
 * @subpackage  mod_pg_floating_toc
 * @copyright   (C) 2026 Paco Guio. Todos los derechos reservados.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\Registry\Registry;

class ModPgFloatingTocHelper
{
    private static bool $docVarsRegistered = false;

    public static function sanitizeColor(string $value, string $fallback): string
    {
        $value = trim($value);
        if (preg_match('/^#([A-Fa-f0-9]{3}|[A-Fa-f0-9]{4}|[A-Fa-f0-9]{6}|[A-Fa-f0-9]{8})$/', $value)) {
            return $value;
        }
        if (preg_match('/^rgba?\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}(\s*,\s*(0|1|0?\.\d+))?\s*\)$/i', $value)) {
            return $value;
        }
        return $fallback;
    }

    public static function sanitizeWidth(string $preset, string $custom): string
    {
        $raw = ($preset === 'custom') ? trim($custom) : trim($preset);
        if (preg_match('/^\d+(\.\d+)?(px|%|rem|em|vw)$/i', $raw)) {
            return $raw;
        }
        if (preg_match('/^\d+(\.\d+)?$/', $raw)) {
            return $raw . 'px';
        }
        return '100%';
    }

    public static function getCssVariables(Registry $params): array
    {
        $scale = (string) $params->get('font_size_scale', 'normal');
        $fontMain  = '0.92rem';
        $fontSub   = '0.82rem';
        $fontTitle = '0.84rem';

        if ($scale === 'small') {
            $fontMain  = '0.84rem';
            $fontSub   = '0.76rem';
            $fontTitle = '0.76rem';
        } elseif ($scale === 'large') {
            $fontMain  = '1.02rem';
            $fontSub   = '0.90rem';
            $fontTitle = '0.90rem';
        }

        $allowedRadius = ['0px', '6px', '10px', '16px'];
        $radius = (string) $params->get('border_radius', '10px');
        if (!in_array($radius, $allowedRadius, true)) {
            $radius = '10px';
        }

        $allowedPadding = ['0.85rem', '1.25rem', '1.75rem'];
        $padding = (string) $params->get('box_padding', '1.25rem');
        if (!in_array($padding, $allowedPadding, true)) {
            $padding = '1.25rem';
        }

        $allowedShadows = [
            'none',
            '0 2px 10px rgba(0, 0, 0, 0.04)',
            '0 8px 24px rgba(0, 0, 0, 0.08)',
            '0 14px 34px rgba(0, 0, 0, 0.14)',
        ];
        $shadow = (string) $params->get('box_shadow', '0 2px 10px rgba(0, 0, 0, 0.04)');
        if (!in_array($shadow, $allowedShadows, true)) {
            $shadow = '0 2px 10px rgba(0, 0, 0, 0.04)';
        }

        $width = self::sanitizeWidth(
            (string) $params->get('box_width', '100%'),
            (string) $params->get('box_width_custom', '450px')
        );

        $align = (string) $params->get('box_align', 'left');
        $marginLeft  = '0';
        $marginRight = 'auto';
        if ($align === 'center') {
            $marginLeft  = 'auto';
            $marginRight = 'auto';
        } elseif ($align === 'right') {
            $marginLeft  = 'auto';
            $marginRight = '0';
        }

        return [
            '--pg-toc-accent'       => self::sanitizeColor((string) $params->get('accent_color', '#e65c2e'), '#e65c2e'),
            '--pg-toc-active-text'  => self::sanitizeColor((string) $params->get('active_text_color', '#c9481d'), '#c9481d'),
            '--pg-toc-active-bg'    => self::sanitizeColor((string) $params->get('active_bg_color', '#fdeee9'), '#fdeee9'),
            '--pg-toc-bg'           => self::sanitizeColor((string) $params->get('box_bg_color', '#f8f9fa'), '#f8f9fa'),
            '--pg-toc-border'       => self::sanitizeColor((string) $params->get('border_color', '#dee2e6'), '#dee2e6'),
            '--pg-toc-text'         => self::sanitizeColor((string) $params->get('text_color', '#212529'), '#212529'),
            '--pg-toc-subtext'      => self::sanitizeColor((string) $params->get('subtext_color', '#5c636a'), '#5c636a'),
            '--pg-toc-hover-bg'     => self::sanitizeColor((string) $params->get('hover_bg_color', '#e9ecef'), '#e9ecef'),
            '--pg-toc-width'        => $width,
            '--pg-toc-ml'           => $marginLeft,
            '--pg-toc-mr'           => $marginRight,
            '--pg-toc-radius'       => $radius,
            '--pg-toc-shadow'       => $shadow,
            '--pg-toc-padding'      => $padding,
            '--pg-toc-font-main'    => $fontMain,
            '--pg-toc-font-sub'     => $fontSub,
            '--pg-toc-font-title'   => $fontTitle,
        ];
    }

    public static function buildInlineStyleAttr(array $cssVars): string
    {
        $parts = [];
        foreach ($cssVars as $prop => $val) {
            $parts[] = $prop . ':' . $val;
        }
        return htmlspecialchars(implode(';', $parts) . ';', ENT_COMPAT, 'UTF-8');
    }

    public static function getJsConfig(Registry $params, string $instanceId): array
    {
        return [
            'instanceId'      => $instanceId,
            'displayMode'     => (string) $params->get('display_mode', 'sidebar'),
            'scrollBehavior'  => (string) $params->get('scroll_behavior', 'follow'),
            'submenuBehavior' => (string) $params->get('submenu_behavior', 'active_only'),
            'topGap'          => max(0, (int) $params->get('top_gap', 100)),
            'accordionState'  => (string) $params->get('accordion_state', 'collapsed'),
            'autoNumbering'   => (int) $params->get('auto_numbering', 0) === 1,
            'showSearch'      => (int) $params->get('show_search', 1) === 1,
            'headingLevels'   => (string) $params->get('heading_levels', 'h2_h3'),
            'scrollOffset'    => max(0, (int) $params->get('scroll_offset', 115)),
            'contentSelector' => trim((string) $params->get('content_selector', '')),
        ];
    }

    public static function registerAssets(array $cssVars = []): void
    {
        $app = Factory::getApplication();
        $wa  = $app->getDocument()->getWebAssetManager();

        $wa->registerAndUseStyle(
            'mod_pg_floating_toc.style',
            'media/mod_pg_floating_toc/css/floating-toc.css',
            [],
            ['version' => '1.2.0']
        );

        $wa->registerAndUseScript(
            'mod_pg_floating_toc.script',
            'media/mod_pg_floating_toc/js/floating-toc.js',
            [],
            ['defer' => true, 'version' => '1.2.0']
        );

        if (!empty($cssVars) && !self::$docVarsRegistered) {
            $parts = [];
            foreach ($cssVars as $prop => $val) {
                $parts[] = $prop . ': ' . $val . ';';
            }
            $wa->addInlineStyle('.pg-doc-layout { ' . implode(' ', $parts) . ' }');
            self::$docVarsRegistered = true;
        }
    }
}
