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

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\UserFactoryInterface;

final class EditorAuthHelper
{
    private const COOKIE_NAME = 'pg_fw_editor_session';

    public static function isStandaloneTemplate(string $templateName): bool
    {
        $n = strtolower(trim($templateName));
        foreach (['shaper_helix', 'helix', 'astroid', 'yootheme', 'ja_', 't4_', 't3_', 'g5_', 'gantry', 'sparky', 'wright'] as $p) {
            if ($n === $p || str_starts_with($n, $p)) {
                return false;
            }
        }
        return true;
    }

    public static function buildLaunchUrl(int $templateStyleId = 0): string
    {
        $app     = Factory::getApplication();
        $secret  = (string) $app->get('secret', '');
        $adminId = (int) ($app->getIdentity()->id ?? 0);
        $exp     = time() + 600;
        $base    = rtrim(Uri::root(), '/');
        $q       = [
            'pg_editor' => '1',
            'pg_uid'    => (string) $adminId,
            'pg_exp'    => (string) $exp,
            'pg_sig'    => hash_hmac('sha256', 'pg_editor_launch:' . $exp . ':' . $adminId, $secret),
        ];

        return $base . '/?' . http_build_query($q, '', '&', PHP_QUERY_RFC3986);
    }

    public static function isAdminUser(CMSApplicationInterface $app): bool
    {
        $i = $app->getIdentity();
        return (bool) ($i && !$i->guest && ($i->authorise('core.admin') || $i->authorise('core.edit', 'com_templates')));
    }

    public static function autoLoginAdminIfNeeded(CMSApplicationInterface $app, int $uid): void
    {
        if ($uid <= 0) {
            return;
        }
        $cur = $app->getIdentity();
        if ($cur && !$cur->guest && (int) $cur->id === $uid) {
            return;
        }
        try {
            $user = Factory::getContainer()->get(UserFactoryInterface::class)->loadUserById($uid);
            if ($user && !$user->guest && (int) $user->id === $uid && !(int) $user->block) {
                if ($user->authorise('core.admin') || $user->authorise('core.edit', 'com_templates')) {
                    $session = $app->getSession();
                    $session->set('user', $user);
                    $app->loadIdentity($user);
                }
            }
        } catch (\Throwable $e) {
        }
    }

    public static function authorizeFrontendEditor(CMSApplicationInterface $app): bool
    {
        $in = $app->getInput();
        if ($in->getInt('pg_device_frame', 0) === 1) {
            return false;
        }

        $secret  = (string) $app->get('secret', '');
        $isAdmin = self::isAdminUser($app);

        if (($in->getInt('pg_studio_open', 0) === 1 || $in->get->getInt('pg_studio_open', 0) === 1) && $isAdmin && $secret !== '') {
            $uid      = (int) ($app->getIdentity()->id ?? 0);
            $exp      = time() + 3600;
            $sig      = hash_hmac('sha256', 'pg_editor_launch:' . $exp . ':' . $uid, $secret);
            $tokenVal = $exp . '.' . $uid . '.' . $sig;
            try {
                $app->getSession()->set(self::COOKIE_NAME, $tokenVal);
            } catch (\Throwable $e) {
            }
            if (!headers_sent()) {
                setcookie(self::COOKIE_NAME, $tokenVal, [
                    'expires'  => 0,
                    'path'     => '/',
                    'secure'   => false,
                    'httponly' => true,
                    'samesite' => 'Lax',
                ]);
            }
            $in->cookie->set(self::COOKIE_NAME, $tokenVal);
            return true;
        }

        $exp = $in->getInt('pg_exp', $in->get->getInt('pg_exp', 0));
        $uid = $in->getInt('pg_uid', $in->get->getInt('pg_uid', 0));
        $sig = $in->getString('pg_sig', $in->get->getString('pg_sig', ''));

        if ($secret !== '' && $exp > 0 && $sig !== '' && time() <= $exp) {
            $expected = hash_hmac('sha256', 'pg_editor_launch:' . $exp . ':' . $uid, $secret);
            if (hash_equals($expected, $sig)) {
                $tokenVal = $exp . '.' . $uid . '.' . $sig;
                self::autoLoginAdminIfNeeded($app, $uid);
                try {
                    $app->getSession()->set(self::COOKIE_NAME, $tokenVal);
                } catch (\Throwable $e) {
                }
                if (!headers_sent()) {
                    setcookie(self::COOKIE_NAME, $tokenVal, [
                        'expires'  => 0,
                        'path'     => '/',
                        'secure'   => false,
                        'httponly' => true,
                        'samesite' => 'Lax',
                    ]);
                }
                $in->cookie->set(self::COOKIE_NAME, $tokenVal);
                return true;
            }
        }

        $c = $in->cookie->getString(self::COOKIE_NAME, '');
        if ($c === '') {
            try {
                $c = (string) ($app->getSession()->get(self::COOKIE_NAME, '') ?: '');
            } catch (\Throwable $e) {
                $c = '';
            }
        }
        if ($secret !== '' && $c !== '' && substr_count($c, '.') === 2) {
            [$ce, $cuid, $cs] = explode('.', $c, 3);
            if ((int) $ce > 0 && time() <= (int) $ce && hash_equals(hash_hmac('sha256', 'pg_editor_launch:' . (int) $ce . ':' . (int) $cuid, $secret), $cs)) {
                self::autoLoginAdminIfNeeded($app, (int) $cuid);
                return true;
            }
        }

        return false;
    }

    public static function clearEditorSession(): void
    {
        try {
            Factory::getApplication()->getSession()->remove(self::COOKIE_NAME);
        } catch (\Throwable $e) {
        }
        if (!headers_sent()) {
            setcookie(self::COOKIE_NAME, '', [
                'expires'  => time() - 3600,
                'path'     => '/',
                'secure'   => false,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        try { Factory::getApplication()->getInput()->cookie->set(self::COOKIE_NAME, ''); } catch (\Throwable $e) {}
    }

    public static function isExplicitLaunchRequest(CMSApplicationInterface $app): bool
    {
        return $app->getInput()->getInt('pg_editor', 0) === 1;
    }
}
