<?php
/**
 * @package     Joomla.Site
 * @subpackage  mod_pg_categories
 *
 * @copyright   (C) 2026 Paco Guio. Todos los derechos reservados.
 * @license     GNU General Public License version 2 or later
 */

namespace PacoGuio\Module\PgCategories\Site\Helper;

\defined('_JEXEC') or die;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Categories\Categories;
use Joomla\CMS\Router\Route;
use Joomla\Component\Content\Site\Helper\RouteHelper;
use Joomla\Database\DatabaseAwareInterface;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Database\ParameterType;
use Joomla\Registry\Registry;

class PgCategoriesHelper implements DatabaseAwareInterface
{
    use DatabaseAwareTrait;

    public function getActiveCategoryId(CMSApplicationInterface $app): int
    {
        $input  = $app->getInput();
        $option = $input->getCmd('option', '');
        $view   = $input->getCmd('view', '');

        if ($option !== 'com_content') {
            return 0;
        }

        if (in_array($view, ['category', 'categories'], true)) {
            return $input->getInt('id', 0);
        }

        if ($view === 'article') {
            $catid = $input->getInt('catid', 0);
            if ($catid > 0) {
                return $catid;
            }

            $articleId = $input->getInt('id', 0);
            if ($articleId > 0) {
                $db    = $this->getDatabase();
                $query = $db->getQuery(true)
                    ->select($db->quoteName('catid'))
                    ->from($db->quoteName('#__content'))
                    ->where($db->quoteName('id') . ' = :id')
                    ->bind(':id', $articleId, ParameterType::INTEGER);
                $db->setQuery($query);

                return (int) $db->loadResult();
            }
        }

        return 0;
    }

    public function getAllItem(Registry $params, CMSApplicationInterface $app): ?object
    {
        if (!(int) $params->get('show_all_item', 1)) {
            return null;
        }

        $activeCatId = $this->getActiveCategoryId($app);
        $menuItemId  = (int) $params->get('all_menu_itemid', 0);
        $input       = $app->getInput();

        if ($menuItemId > 0) {
            $link     = Route::_('index.php?Itemid=' . $menuItemId);
            $isActive = ($input->getInt('Itemid', 0) === $menuItemId && $activeCatId === 0);
        } else {
            $parentId = $params->get('parent_catid', 'root');
            if ($params->get('selection_mode', 'auto') === 'auto' && is_numeric($parentId) && (int) $parentId > 0) {
                $link     = Route::_(RouteHelper::getCategoryRoute((int) $parentId));
                $isActive = ($activeCatId === (int) $parentId);
            } else {
                $activeMenu = $app->getMenu()->getActive();
                $link       = $activeMenu ? Route::_($activeMenu->link . '&Itemid=' . $activeMenu->id) : Route::_('index.php');
                $isActive   = ($activeCatId === 0 && $input->getCmd('option') === 'com_content');
            }
        }

        return (object) [
            'id'          => 0,
            'title'       => $params->get('all_label', 'Todas'),
            'description' => '',
            'icon'        => trim((string) $params->get('all_icon', '')),
            'count'       => null,
            'link'        => $link,
            'active'      => $isActive,
        ];
    }

    public function getCategories(Registry $params, CMSApplicationInterface $app): array
    {
        $mode        = $params->get('selection_mode', 'auto');
        $showCount   = (bool) $params->get('show_count', 1);
        $hideEmpty   = (bool) $params->get('hide_empty', 0);
        $activeCatId = $this->getActiveCategoryId($app);

        $categoriesApi = Categories::getInstance('Content', ['countItems' => ($showCount || $hideEmpty)]);
        $result        = [];

        $iconsMap = [];
        $rawIcons = (array) $params->get('category_icons', []);
        foreach ($rawIcons as $iconRow) {
            $iconObj = is_object($iconRow) ? $iconRow : (object) $iconRow;
            if (!empty($iconObj->catid) && !empty($iconObj->icon)) {
                $iconsMap[(int) $iconObj->catid] = trim((string) $iconObj->icon);
            }
        }

        $nodes = [];

        if ($mode === 'select') {
            $selectedIds = (array) $params->get('selected_categories', []);
            foreach ($selectedIds as $catId) {
                $catId = (int) $catId;
                if ($catId <= 0) {
                    continue;
                }
                $node = $categoriesApi->get($catId);
                if ($node) {
                    $nodes[] = $node;
                }
            }
        } else {
            $parentId = $params->get('parent_catid', 'root');
            $rootNode = $categoriesApi->get($parentId);

            if (!$rootNode) {
                return [];
            }

            $maxLevel = (int) $params->get('max_level', 1);
            $nodes    = $this->collectChildren($rootNode, $maxLevel, 1);
        }

        foreach ($nodes as $node) {
            if ((int) $node->published !== 1) {
                continue;
            }

            $count = (int) ($node->numitems ?? 0);
            if ($hideEmpty && $count === 0) {
                continue;
            }

            $result[] = (object) [
                'id'          => (int) $node->id,
                'title'       => $node->title,
                'description' => strip_tags((string) $node->description),
                'icon'        => $iconsMap[(int) $node->id] ?? '',
                'count'       => $showCount ? $count : null,
                'link'        => Route::_(RouteHelper::getCategoryRoute($node->id, $node->language)),
                'active'      => ($activeCatId === (int) $node->id),
                'lft'         => (int) $node->lft,
            ];
        }

        $ordering = $params->get('ordering', 'lft');
        if ($ordering === 'title') {
            usort($result, static fn($a, $b) => strcasecmp($a->title, $b->title));
        } elseif ($ordering === 'count') {
            usort($result, static fn($a, $b) => ($b->count ?? 0) <=> ($a->count ?? 0));
        } elseif ($ordering === 'lft') {
            usort($result, static fn($a, $b) => $a->lft <=> $b->lft);
        }

        return $result;
    }

    private function collectChildren($parentNode, int $maxLevel, int $currentLevel): array
    {
        $items = [];
        if (!$parentNode->hasChildren()) {
            return $items;
        }

        foreach ($parentNode->getChildren() as $child) {
            $items[] = $child;
            if ($maxLevel === 0 || $currentLevel < $maxLevel) {
                $items = array_merge($items, $this->collectChildren($child, $maxLevel, $currentLevel + 1));
            }
        }

        return $items;
    }
}