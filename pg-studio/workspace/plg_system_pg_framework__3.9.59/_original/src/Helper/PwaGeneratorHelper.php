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

use Joomla\CMS\Factory;
use Joomla\CMS\Uri\Uri;
use Joomla\Registry\Registry;

final class PwaGeneratorHelper
{
    public static function generate(Registry $p): bool
    {
        if ((int) $p->get('pwa_enable', 0) !== 1) {
            return true;
        }
        $app = Factory::getApplication();
        $sn  = (string) $app->get('sitename', 'Site');
        $n   = trim((string) $p->get('pwa_name', '')) ?: $sn;
        $sh  = trim((string) $p->get('pwa_short_name', '')) ?: mb_substr($n, 0, 12);
        $th  = (string) $p->get('pwa_theme_color', '#43658B');
        $bg  = (string) $p->get('pwa_bg_color', '#ffffff');
        $ds  = in_array($p->get('pwa_display'), ['standalone', 'minimal-ui', 'fullscreen', 'browser'], true) ? $p->get('pwa_display') : 'standalone';
        $ic  = trim((string) $p->get('pwa_icon_url', ''));
        if ($ic === '') {
            $ic = Uri::root(true) . '/media/plg_system_pg_framework/images/pg-logo.svg';
        } elseif (!str_starts_with($ic, 'http') && !str_starts_with($ic, '/')) {
            $ic = Uri::root(true) . '/' . ltrim($ic, '/');
        }
        $mf = [
            'name'             => $n,
            'short_name'       => $sh,
            'start_url'        => Uri::root(true) . '/?source=pwa',
            'scope'            => Uri::root(true) . '/',
            'display'          => $ds,
            'background_color' => $bg,
            'theme_color'      => $th,
            'icons'            => [[
                'src' => $ic, 'sizes' => '192x192 512x512',
                'type' => (str_ends_with(strtolower($ic), '.svg') ? 'image/svg+xml' : 'image/png'),
                'purpose' => 'any maskable',
            ]],
        ];
        $mo = @file_put_contents(JPATH_ROOT . '/manifest.webmanifest', json_encode($mf, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n", LOCK_EX);
        $sw = "/* PG PWA */\nconst c = 'pg-pwa-v1';\nself.addEventListener('install', e => e.waitUntil(caches.open(c).then(x => x.addAll(['./'])).then(()=>self.skipWaiting())));\nself.addEventListener('activate', e => e.waitUntil(caches.keys().then(k => Promise.all(k.filter(y => y !== c).map(y => caches.delete(y)))).then(()=>self.clients.claim())));\nself.addEventListener('fetch', e => { if (e.request.method === 'GET' && !new URL(e.request.url).pathname.startsWith('/administrator')) { if (e.request.mode === 'navigate') { e.respondWith(fetch(e.request).catch(() => caches.match(e.request).then(r => r || caches.match('./')))); } else { e.respondWith(caches.match(e.request).then(r => r || fetch(e.request).then(rr => { if(rr && rr.status===200 && rr.type==='basic') { const cl=rr.clone(); caches.open(c).then(x => x.put(e.request, cl)); } return rr; }))); } } });\n";
        $so = @file_put_contents(JPATH_ROOT . '/pg-sw.js', $sw, LOCK_EX);
        return $mo !== false && $so !== false;
    }
}
