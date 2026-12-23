<?php
/**
 * @package     PG Sidebar Menu (mod_pg_sidebarmenu)
 * @author      Paco Guio <info@pacoguio.com>
 * @copyright   (C) 2026 Paco Guio. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace PacoGuio\Module\PgSidebarmenu\Site\Helper;

defined('_JEXEC') or die;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Menu\MenuItem;
use Joomla\CMS\Router\Route;
use Joomla\Registry\Registry;

class SidebarmenuHelper
{
    public function getList(Registry $params, CMSApplicationInterface $app): array
    {
        $menu    = $app->getMenu();
        $langTag = $app->getLanguage()->getTag();
        $items   = $menu->getItems('menutype', $params->get('menutype'));

        if (empty($items)) {
            return [];
        }

        $active     = $this->getActive($params);
        $activeId   = $active ? $active->id : 0;
        $path       = $active ? $active->tree : [];
        $lastitem   = 0;
        $user       = $app->getIdentity();
        $levels     = $user ? $user->getAuthorisedViewLevels() : [1];
        $filtered   = [];

        foreach ($items as $item) {
            if (!in_array((int) $item->access, $levels, true)) {
                continue;
            }

            // Multilingual compatibility: allow items for ALL languages (*) or current active language
            if (!empty($item->language) && $item->language !== '*' && $item->language !== $langTag) {
                continue;
            }

            $itemParams = $item->getParams();

            if ((int) $itemParams->get('menu_show', 1) === 0) {
                continue;
            }

            $item = clone $item;
            $item->deeper     = false;
            $item->shallower  = false;
            $item->level_diff = 0;

            if (isset($filtered[$lastitem])) {
                $filtered[$lastitem]->deeper     = ($item->level > $filtered[$lastitem]->level);
                $filtered[$lastitem]->shallower  = ($item->level < $filtered[$lastitem]->level);
                $filtered[$lastitem]->level_diff = ($filtered[$lastitem]->level - $item->level);
            }

            $item->parent = (bool) $menu->getItems('parent_id', (int) $item->id, true);
            $lastitem     = $item->id;
            $item->active = ((int) $item->id === (int) $activeId || in_array($item->id, $path, true));
            $item->flink  = $item->link;

            switch ($item->type) {
                case 'separator':
                case 'heading':
                    $item->flink = '#';
                    break;
                case 'url':
                    if ((str_starts_with($item->link, 'index.php?')) && (!str_contains($item->link, 'Itemid='))) {
                        $item->flink = Route::_($item->link . '&Itemid=' . $item->id);
                    }
                    break;
                case 'alias':
                    $item->flink = Route::_('index.php?Itemid=' . $itemParams->get('aliasoptions'));
                    break;
                default:
                    $item->flink = Route::_('index.php?Itemid=' . $item->id);
                    break;
            }

            $item->title      = htmlspecialchars($item->title, ENT_COMPAT, 'UTF-8');
            $item->anchor_css = trim((string) $itemParams->get('menu-anchor_css', ''));
            $item->menu_icon  = trim((string) $itemParams->get('menu_icon_css', ''));
            $item->menu_image = (string) $itemParams->get('menu_image', '');

            if ($item->menu_icon === '' && $item->anchor_css !== '') {
                $item->menu_icon = $item->anchor_css;
            }

            $filtered[$item->id] = $item;
        }

        if (isset($filtered[$lastitem])) {
            $filtered[$lastitem]->deeper     = ((1 > $filtered[$lastitem]->level));
            $filtered[$lastitem]->shallower  = ((1 < $filtered[$lastitem]->level));
            $filtered[$lastitem]->level_diff = ($filtered[$lastitem]->level - 1);
        }

        return array_values($filtered);
    }

    public function getBase(Registry $params): ?MenuItem
    {
        $menu   = Factory::getApplication()->getMenu();
        $lang   = Factory::getApplication()->getLanguage()->getTag();
        $active = $menu->getActive();

        return $active ?: $menu->getDefault($lang);
    }

    public function getActive(Registry $params): ?MenuItem
    {
        $menu   = Factory::getApplication()->getMenu();
        $lang   = Factory::getApplication()->getLanguage()->getTag();
        $active = $menu->getActive();

        return $active ?: $menu->getDefault($lang);
    }

    public function getDefault(): ?MenuItem
    {
        $menu = Factory::getApplication()->getMenu();
        $lang = Factory::getApplication()->getLanguage()->getTag();

        return $menu->getDefault($lang);
    }
}
