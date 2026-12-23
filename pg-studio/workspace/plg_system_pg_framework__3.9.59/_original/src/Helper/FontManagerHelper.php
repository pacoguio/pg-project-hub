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

use Joomla\CMS\Uri\Uri;
use Joomla\Filesystem\Path;
use Joomla\Registry\Registry;

final class FontManagerHelper
{
    public const GOOGLE_FONTS = [
        'google:Inter'             => ['label' => 'Inter (Google Fonts)', 'family' => "'Inter', system-ui, sans-serif", 'spec' => 'Inter:wght@300;400;500;600;700;800'],
        'google:Plus Jakarta Sans' => ['label' => 'Plus Jakarta Sans (Google Fonts)', 'family' => "'Plus Jakarta Sans', system-ui, sans-serif", 'spec' => 'Plus+Jakarta+Sans:wght@400;500;600;700;800'],
        'google:Poppins'           => ['label' => 'Poppins (Google Fonts)', 'family' => "'Poppins', system-ui, sans-serif", 'spec' => 'Poppins:wght@300;400;500;600;700'],
        'google:Montserrat'        => ['label' => 'Montserrat (Google Fonts)', 'family' => "'Montserrat', system-ui, sans-serif", 'spec' => 'Montserrat:wght@400;500;600;700;800'],
        'google:DM Sans'           => ['label' => 'DM Sans (Google Fonts)', 'family' => "'DM Sans', system-ui, sans-serif", 'spec' => 'DM+Sans:ital,wght@0,400;0,500;0,700;1,400'],
        'google:Roboto'            => ['label' => 'Roboto (Google Fonts)', 'family' => "'Roboto', system-ui, sans-serif", 'spec' => 'Roboto:ital,wght@0,300;0,400;0,500;0,700;1,400'],
        'google:Open Sans'         => ['label' => 'Open Sans (Google Fonts)', 'family' => "'Open Sans', system-ui, sans-serif", 'spec' => 'Open+Sans:ital,wght@0,400;0,600;0,700;1,400'],
        'google:Lato'              => ['label' => 'Lato (Google Fonts)', 'family' => "'Lato', system-ui, sans-serif", 'spec' => 'Lato:ital,wght@0,400;0,700;1,400'],
        'google:Playfair Display'  => ['label' => 'Playfair Display (Google Serif)', 'family' => "'Playfair Display', Georgia, serif", 'spec' => 'Playfair+Display:ital,wght@0,500;0,700;1,400'],
        'google:Merriweather'      => ['label' => 'Merriweather (Google Serif)', 'family' => "'Merriweather', Georgia, serif", 'spec' => 'Merriweather:ital,wght@0,400;0,700;1,400'],
        'google:Lora'              => ['label' => 'Lora (Google Serif)', 'family' => "'Lora', Georgia, serif", 'spec' => 'Lora:ital,wght@0,400;0,600;0,700;1,400'],
        'google:JetBrains Mono'    => ['label' => 'JetBrains Mono (Google Mono)', 'family' => "'JetBrains Mono', monospace", 'spec' => 'JetBrains+Mono:wght@400;500;700'],
    ];

    public static function getFontsDir(): string { return Path::clean(JPATH_ROOT . '/media/plg_system_pg_framework/fonts'); }
    public static function getRegistryPath(): string { return self::getFontsDir() . '/pg-fonts.json'; }

    public static function getInstalledFonts(): array
    {
        $r = self::getRegistryPath();
        if (!is_file($r)) {
            return [];
        }
        $d = json_decode((string) @file_get_contents($r), true);
        return is_array($d) ? $d : [];
    }

    public static function installUploadedFont(array $f, string $n = ''): array
    {
        if (empty($f['tmp_name']) || !is_uploaded_file($f['tmp_name'])) {
            return ['success' => false, 'message' => 'Archivo inválido.'];
        }
        $ext = strtolower(pathinfo((string) ($f['name'] ?? ''), PATHINFO_EXTENSION));
        if (!in_array($ext, ['woff2', 'woff', 'ttf', 'otf'], true)) {
            return ['success' => false, 'message' => 'Formato no soportado.'];
        }
        if ((int) ($f['size'] ?? 0) > 5242880) {
            return ['success' => false, 'message' => 'Supera 5MB.'];
        }
        $d = self::getFontsDir();
        if (!is_dir($d)) {
            @mkdir($d, 0755, true);
        }
        $base = trim($n) !== '' ? trim($n) : pathinfo((string) $f['name'], PATHINFO_FILENAME);
        $slug = trim(strtolower((string) preg_replace('/[^a-zA-Z0-9]+/', '-', $base)), '-') ?: 'font-' . time();
        if (!@move_uploaded_file($f['tmp_name'], $d . '/' . $slug . '.' . $ext)) {
            return ['success' => false, 'message' => 'Error al guardar.'];
        }
        return ['success' => true, 'message' => 'Fuente instalada.', 'fonts' => self::syncFonts(), 'added' => 'local:' . $slug];
    }

    public static function syncFonts(): array
    {
        $d = self::getFontsDir();
        if (!is_dir($d)) {
            @mkdir($d, 0755, true);
        }
        $ex = [];
        foreach (self::getInstalledFonts() as $f) {
            if (!empty($f['slug'])) {
                $ex[$f['slug']] = $f;
            }
        }
        $dis = [];
        if (is_dir($d)) {
            foreach (@scandir($d) ?: [] as $e) {
                if ($e === '.' || $e === '..') {
                    continue;
                }
                $ext = strtolower(pathinfo($e, PATHINFO_EXTENSION));
                if (!in_array($ext, ['woff2', 'woff', 'ttf', 'otf'], true)) {
                    continue;
                }
                $slug = trim(strtolower((string) preg_replace('/[^a-zA-Z0-9]+/', '-', pathinfo($e, PATHINFO_FILENAME))), '-');
                $dis[$slug] = [
                    'slug'   => $slug,
                    'key'    => 'local:' . $slug,
                    'label'  => $ex[$slug]['label'] ?? ucwords(str_replace('-', ' ', $slug)),
                    'family' => 'PGFont_' . preg_replace('/[^a-zA-Z0-9]/', '', ucwords($slug, '-')),
                    'file'   => $e,
                    'format' => match ($ext) {
                        'ttf'   => 'truetype',
                        'otf'   => 'opentype',
                        default => $ext,
                    },
                ];
            }
        }
        $l = array_values($dis);
        @file_put_contents(self::getRegistryPath(), json_encode($l, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
        return $l;
    }

    public static function buildFontFaceCss(): string
    {
        $b = [];
        $u = rtrim(Uri::root(true), '/') . '/media/plg_system_pg_framework/fonts';
        foreach (self::getInstalledFonts() as $f) {
            if (!empty($f['family']) && !empty($f['file'])) {
                $b[] = "@font-face {\n  font-family: '{$f['family']}';\n  src: url('{$u}/{$f['file']}') format('{$f['format']}');\n  font-weight: 100 900;\n  font-style: normal;\n  font-display: swap;\n}";
            }
        }
        return implode("\n", $b);
    }

    public static function buildGoogleFontsStylesheetUrl(Registry $p): string
    {
        $keys = [
            (string) $p->get('font_stack_body', 'system-ui'),
            (string) $p->get('font_stack_heading', 'inherit-body'),
            (string) $p->get('font_stack_nav', 'inherit-body'),
            (string) $p->get('font_stack_btn', 'inherit-body'),
            (string) $p->get('font_stack_logo_text', 'inherit-body'),
            (string) $p->get('font_stack_slogan', 'inherit-body'),
            (string) $p->get('font_stack_footer', 'inherit-body'),
            (string) $p->get('typo_custom_font', 'editorial'),
        ];
        $specs = [];
        foreach ($keys as $k) {
            if (isset(self::GOOGLE_FONTS[$k])) {
                $specs[] = 'family=' . self::GOOGLE_FONTS[$k]['spec'];
            }
        }
        $customFamilies = trim((string) $p->get('google_fonts_custom', ''));
        if ($customFamilies !== '') {
            foreach (explode(',', $customFamilies) as $rawName) {
                $clean = trim($rawName);
                if ($clean !== '') {
                    $specs[] = 'family=' . rawurlencode($clean) . ':wght@400;600;700';
                }
            }
        }
        $specs = array_values(array_unique($specs));
        if (empty($specs)) {
            return '';
        }
        return 'https://fonts.googleapis.com/css2?' . implode('&', $specs) . '&display=swap';
    }

    public static function resolveFontFamilyByKey(string $k): string
    {
        if (isset(self::GOOGLE_FONTS[$k])) {
            return self::GOOGLE_FONTS[$k]['family'];
        }
        if (str_starts_with($k, 'google:')) {
            $name = trim(substr($k, 7));
            if ($name !== '') {
                $safe = str_replace(["'", '"', ';', '{', '}'], '', $name);
                return "'{$safe}', system-ui, sans-serif";
            }
        }
        if (str_starts_with($k, 'local:')) {
            $s = substr($k, 6);
            foreach (self::getInstalledFonts() as $f) {
                if (($f['slug'] ?? '') === $s && !empty($f['family'])) {
                    return "'{$f['family']}', system-ui, sans-serif";
                }
            }
        }
        return match ($k) {
            'humanist'  => "Seravek, 'Gill Sans Nova', Ubuntu, Calibri, sans-serif",
            'geometric' => "Avenir, Montserrat, Corbel, sans-serif",
            'editorial' => "Charter, Georgia, serif",
            'mono'      => "ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace",
            default     => "system-ui, -apple-system, sans-serif",
        };
    }
}
