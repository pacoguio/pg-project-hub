<?php

/**
 * @package     Joomla.Plugin
 * @subpackage  System.pg_framework
 *
 * @copyright   (C) 2026 Paco Guio - pacoguio.com
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Helper\ModuleHelper;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Joomla\Component\Content\Site\Helper\RouteHelper;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;
use PacoGuio\Plugin\System\PgFramework\Helper\SiteInspectorHelper;

$db       = Factory::getContainer()->get(DatabaseInterface::class);
$baseCfg  = [];
foreach ([JPATH_ROOT . '/media/pg_framework_config.json', JPATH_ROOT . '/media/plg_system_pg_framework/pg_framework_config.json'] as $cf) {
    if (is_file($cf)) {
        $arr = json_decode((string) (@file_get_contents($cf) ?: ''), true);
        if (is_array($arr) && count($arr) > count($baseCfg)) {
            $baseCfg = $arr;
        }
    }
}
try {
    $pq = $db->getQuery(true)->select('params')->from('#__extensions')
        ->where('type = ' . $db->quote('plugin'))
        ->where('folder = ' . $db->quote('system'))
        ->where('element = ' . $db->quote('pg_framework'));
    $db->setQuery($pq);
    $dbParams = json_decode((string) ($db->loadResult() ?: '{}'), true);
    if (is_array($dbParams) && !empty($dbParams)) {
        $baseCfg = array_merge($baseCfg, $dbParams);
    }
} catch (\Throwable $e) {
    $plugin  = PluginHelper::getPlugin('system', 'pg_framework');
    $dbParams = json_decode((string) ($plugin->params ?? '{}'), true);
    if (is_array($dbParams)) {
        $baseCfg = array_merge($baseCfg, $dbParams);
    }
}
$params = new Registry($baseCfg);
$appTmpl        = Factory::getApplication();
$inTmpl         = $appTmpl->getInput();
$forceTplView   = $inTmpl->getInt('pg_force_tpl', 0) === 1 || $inTmpl->get->getInt('pg_force_tpl', 0) === 1 || ($inTmpl->server->getString('HTTP_X_PG_FORCE_TPL', '') === '1');
$forceCustomVw  = $inTmpl->getInt('pg_force_custom', 0) === 1 || $inTmpl->get->getInt('pg_force_custom', 0) === 1 || ($inTmpl->server->getString('HTTP_X_PG_FORCE_CUSTOM', '') === '1');
if ($forceTplView || (!$forceCustomVw && (string) $params->get('blog_layout_mode', 'template') !== 'custom')) {
    $isFeat = $inTmpl->getCmd('view', 'category') === 'featured';
    if (isset($this) && is_object($this) && method_exists($this, 'setLayout')) {
        $this->setLayout($isFeat ? 'default' : 'blog');
    }
    $coreView   = $isFeat ? 'featured/default.php' : 'category/blog.php';
    $tplObjCur  = $appTmpl->getTemplate(true);
    $candPaths  = array_filter([
        !empty($tplObjCur->template) ? JPATH_SITE . '/templates/' . basename((string) $tplObjCur->template) . '/html/com_content/' . $coreView : '',
        !empty($tplObjCur->parent) ? JPATH_SITE . '/templates/' . basename((string) $tplObjCur->parent) . '/html/com_content/' . $coreView : '',
        JPATH_SITE . '/components/com_content/tmpl/' . $coreView,
    ]);
    foreach ($candPaths as $candPath) {
        if (is_file($candPath)) {
            require $candPath;
            return;
        }
    }
}

$isStandaloneRender = isset($pgStandaloneBlogRender) && $pgStandaloneBlogRender === true;
if ($isStandaloneRender) {
    $appObj   = Factory::getApplication();
    $inObj    = $appObj->getInput();
    $menuAct  = $appObj->getMenu()->getActive();
    $catIdCtx = $inObj->getInt('id', (int) ($menuAct->query['id'] ?? 0));
    $catTitle = $menuAct ? (string) ($menuAct->title ?? 'Blog') : 'Blog';
    $catDesc  = '';
    if ($catIdCtx > 0) {
        try {
            $cq = $db->getQuery(true)->select(['title', 'description'])->from('#__categories')->where('id = ' . $catIdCtx);
            $db->setQuery($cq);
            $cRow = $db->loadAssoc();
            if (is_array($cRow)) {
                $catTitle = (string) ($cRow['title'] ?? $catTitle);
                $catDesc  = (string) ($cRow['description'] ?? '');
            }
        } catch (\Throwable $e) {
        }
    }
    $viewCtx = new stdClass();
    $viewCtx->category = (object) ['id' => $catIdCtx, 'title' => $catTitle, 'description' => $catDesc];
    $viewCtx->params   = $menuAct && method_exists($menuAct, 'getParams') ? $menuAct->getParams() : new Registry();
    $viewCtx->lead_items  = [];
    $viewCtx->intro_items = [];
    $viewCtx->items       = [];
    $viewCtx->pagination  = null;
} else {
    $viewCtx = $this;
}

$showSearch    = (int) $params->get('blog_show_search', 1) === 1;
$showCatFilter = (int) $params->get('blog_show_cat_filter', 1) === 1;
$pagType       = (string) $params->get('blog_pagination_type', 'numbers');
$listImgSize   = (string) $params->get('blog_list_image', 'small');
$leadImgSize   = (string) $params->get('blog_leading_image', 'large');

$builderRows = json_decode((string) $params->get('blog_builder_json', '[]'), true);
if (!is_array($builderRows) || empty($builderRows)) {
    $builderRows = [
        ['name' => 'Artículo Destacado', 'type' => 'articles', 'cols' => 1, 'count' => 1, 'imageSize' => $leadImgSize, 'imagePosition' => 'top', 'showImage' => 1, 'showTitle' => 1, 'showExcerpt' => 1, 'showMeta' => 1, 'showTags' => 1, 'showReadmore' => 1, 'readmoreText' => 'Leer más…'],
        ['name' => 'Rejilla Principal', 'type' => 'articles', 'cols' => 3, 'count' => 9, 'imageSize' => $listImgSize, 'imagePosition' => 'top', 'showImage' => 1, 'showTitle' => 1, 'showExcerpt' => 1, 'showMeta' => 1, 'showTags' => 1, 'showReadmore' => 1, 'readmoreText' => 'Leer más…'],
    ];
}

$allItems    = array_merge($viewCtx->lead_items ?? [], $viewCtx->intro_items ?? [], (empty($viewCtx->lead_items) && empty($viewCtx->intro_items) && !empty($viewCtx->items)) ? (array) $viewCtx->items : []);
$db          = Factory::getContainer()->get(DatabaseInterface::class);

$rowsTotalCount = 0;
foreach ($builderRows as $brTmp) {
    if (($brTmp['type'] ?? 'articles') === 'articles') {
        $rowsTotalCount += max(0, (int) ($brTmp['count'] ?? 0));
    }
}
$menuLeadCount  = ($menuAct && isset($menuAct->getParams)) ? (int) $menuAct->getParams()->get('num_leading_articles', -1) : -1;
$menuIntroCount = ($menuAct && isset($menuAct->getParams)) ? (int) $menuAct->getParams()->get('num_intro_articles', -1) : -1;
$menuTotalCount = ($menuLeadCount >= 0 || $menuIntroCount >= 0)
    ? max(0, $menuLeadCount) + max(0, $menuIntroCount)
    : 0;
$perPageLimit = (int) $params->get('blog_items_per_page', 0);
if ($menuTotalCount > 0 && ($perPageLimit <= 0 || $perPageLimit === 9)) {
    $perPageLimit = $menuTotalCount;
} elseif ($perPageLimit <= 0) {
    $perPageLimit = $rowsTotalCount > 0 ? $rowsTotalCount : 9;
}
$activeCatId = (int) ($viewCtx->category->id ?? Factory::getApplication()->getInput()->getInt('id', 0));
if ($activeCatId <= 1) { $activeCatId = 0; }
if (empty($allItems) || $isStandaloneRender || count($allItems) < $perPageLimit) {
    try {
        $startOffset = Factory::getApplication()->getInput()->getInt('limitstart', Factory::getApplication()->getInput()->getInt('start', 0));
        $qFull = $db->getQuery(true)
            ->select(['a.*', 'c.title AS category_title', 'c.alias AS category_alias'])
            ->from('#__content AS a')
            ->join('LEFT', '#__categories AS c ON c.id = a.catid')
            ->where('a.state = 1')
            ->order('a.publish_up DESC, a.id DESC');
        if ($activeCatId > 0) {
            $subCatIds = [$activeCatId];
            try {
                $qSub = $db->getQuery(true)->select('id')->from('#__categories')->where('parent_id = ' . $activeCatId)->where('published = 1');
                $db->setQuery($qSub);
                foreach ($db->loadColumn() ?: [] as $scid) {
                    $subCatIds[] = (int) $scid;
                }
            } catch (\Throwable $eSub) {
            }
            $qFull->where('a.catid IN (' . implode(',', array_unique($subCatIds)) . ')');
        }
        $db->setQuery($qFull, $startOffset, $perPageLimit);
        $fetchedObjs = $db->loadObjectList() ?: [];
        if (!empty($fetchedObjs)) {
            foreach ($fetchedObjs as $fo) {
                $fo->slug = $fo->id . ':' . $fo->alias;
            }
            $allItems = $fetchedObjs;
        }
    } catch (\Throwable $e) {
    }
}
$badgeFilterSlug = SiteInspectorHelper::slugifyBadge(Factory::getApplication()->getInput()->getString('pg_badge', ''));
$badgeBannerHtml = '';
if ($badgeFilterSlug !== '') {
    $filteredByBadge = [];
    $badgeDisplayLbl = $badgeFilterSlug;
    foreach ($allItems as $candIt) {
        $candAtt = json_decode((string) ($candIt->attribs ?? '{}'), true) ?: [];
        $candB   = SiteInspectorHelper::renderArticleBadgeFromAttribs($candAtt);
        if (($candB['slug'] ?? '') === $badgeFilterSlug) {
            $filteredByBadge[] = $candIt;
            if (!empty($candB['label'])) {
                $badgeDisplayLbl = (string) $candB['label'];
            }
        }
    }
    $allItems = $filteredByBadge;
    $clearU   = clone Uri::getInstance();
    $clearU->delVar('pg_badge');
    $clearU->delVar('limitstart');
    $clearU->delVar('start');
    $badgeBannerHtml = '<div class="pg-badge-filter-banner" role="status">'
        . '<span>Mostrando artículos con el distintivo: <strong>' . htmlspecialchars($badgeDisplayLbl, ENT_QUOTES, 'UTF-8') . '</strong> (' . count($allItems) . ')</span>'
        . '<a href="' . htmlspecialchars($clearU->toString(), ENT_QUOTES, 'UTF-8') . '" class="pg-badge-filter-clear">✕ Ver todos los artículos</a>'
        . '</div>';
}

if ($perPageLimit > 0 && count($allItems) > $perPageLimit) {
    $allItems = array_slice($allItems, 0, $perPageLimit);
}
if ($isStandaloneRender && $perPageLimit > 0) {
    try {
        $qCnt = $db->getQuery(true)->select('COUNT(*)')->from('#__content AS a')->where('a.state = 1');
        if ($activeCatId > 0) {
            $subCatIdsCnt = [$activeCatId];
            try {
                $qSubCnt = $db->getQuery(true)->select('id')->from('#__categories')->where('parent_id = ' . $activeCatId)->where('published = 1');
                $db->setQuery($qSubCnt);
                foreach ($db->loadColumn() ?: [] as $scidCnt) {
                    $subCatIdsCnt[] = (int) $scidCnt;
                }
            } catch (\Throwable $eSubCnt) {
            }
            $qCnt->where('a.catid IN (' . implode(',', array_unique($subCatIdsCnt)) . ')');
        }
        $db->setQuery($qCnt);
        $totalArticles = (int) $db->loadResult();
        if ($totalArticles > $perPageLimit && class_exists(\Joomla\CMS\Pagination\Pagination::class)) {
            $startOffset = Factory::getApplication()->getInput()->getInt('limitstart', Factory::getApplication()->getInput()->getInt('start', 0));
            $viewCtx->pagination = new \Joomla\CMS\Pagination\Pagination($totalArticles, $startOffset, $perPageLimit);
        }
    } catch (\Throwable $e) {
    }
}

$categoriesList = [];
if ($showCatFilter) {
    try {
        $q = $db->getQuery(true)->select(['id', 'title', 'alias'])->from('#__categories')
            ->where('extension = ' . $db->quote('com_content'))->where('published = 1')->order('lft ASC');
        $db->setQuery($q);
        $categoriesList = $db->loadAssocList() ?: [];
    } catch (\Throwable $e) {
        $categoriesList = [];
    }
}

$builderRows = json_decode((string) $params->get('blog_builder_json', '[]'), true);
if (!is_array($builderRows) || empty($builderRows)) {
    $builderRows = [
        ['name' => 'Artículo Destacado', 'type' => 'articles', 'cols' => 1, 'count' => 1, 'imageSize' => $leadImgSize, 'imagePosition' => 'top', 'showImage' => 1, 'showTitle' => 1, 'showExcerpt' => 1, 'showMeta' => 1, 'showTags' => 1, 'showReadmore' => 1, 'readmoreText' => 'Leer más…'],
        ['name' => 'Rejilla Principal', 'type' => 'articles', 'cols' => 3, 'count' => 9, 'imageSize' => $listImgSize, 'imagePosition' => 'top', 'showImage' => 1, 'showTitle' => 1, 'showExcerpt' => 1, 'showMeta' => 1, 'showTags' => 1, 'showReadmore' => 1, 'readmoreText' => 'Leer más…'],
    ];
}

$articleIds = [];
foreach ($allItems as $it) {
    if (!empty($it->id)) {
        $articleIds[] = (int) $it->id;
    }
}
$extraRowsById = [];
if (!empty($articleIds)) {
    try {
        $q = $db->getQuery(true)->select(['id', 'images', 'attribs', 'introtext', 'fulltext'])
            ->from('#__content')->where('id IN (' . implode(',', array_unique($articleIds)) . ')');
        $db->setQuery($q);
        $extraRowsById = $db->loadAssocList('id') ?: [];
    } catch (\Throwable $e) {
        $extraRowsById = [];
    }
}

$cleanJoomlaUrl = static function (string $raw): string {
    $raw = trim(html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    if ($raw === '') {
        return '';
    }
    $raw   = str_replace('\\/', '/', $raw);
    $clean = preg_replace('/#joomlaImage:.*$/i', '', $raw) ?? $raw;
    $clean = explode('#', $clean)[0];
    $clean = trim($clean, " \t\n\r\"'");
    if ($clean === '') {
        return '';
    }
    if (str_starts_with($clean, 'http://') || str_starts_with($clean, 'https://') || str_starts_with($clean, '//')) {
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
};

$resolveAllCardImages = static function (object $item) use ($cleanJoomlaUrl, $extraRowsById): array {
    $urls = ['small' => '', 'thumbnail' => '', 'medium' => '', 'large' => '', 'fallback' => ''];
    $id   = (int) ($item->id ?? 0);
    $dbEx = $extraRowsById[$id] ?? [];

    $attribs = json_decode((string) ($dbEx['attribs'] ?? '{}'), true) ?: [];
    $rawAttribs = $item->attribs ?? null;
    if ($rawAttribs instanceof Registry) {
        $attribs = array_merge($attribs, $rawAttribs->toArray());
    } elseif (is_string($rawAttribs) && $rawAttribs !== '') {
        $attribs = array_merge($attribs, json_decode($rawAttribs, true) ?: []);
    } elseif (is_array($rawAttribs)) {
        $attribs = array_merge($attribs, $rawAttribs);
    }

    if (!empty($attribs['pg_blog_images'])) {
        $pgImgs = is_string($attribs['pg_blog_images']) ? (json_decode($attribs['pg_blog_images'], true) ?: []) : (array) $attribs['pg_blog_images'];
        foreach (['small', 'thumbnail', 'medium', 'large'] as $k) {
            if (!empty($pgImgs[$k])) {
                $urls[$k] = $cleanJoomlaUrl((string) $pgImgs[$k]);
            }
        }
        if (!empty($pgImgs['original'])) {
            $urls['fallback'] = $cleanJoomlaUrl((string) $pgImgs['original']);
        }
    }

    $images = json_decode((string) ($dbEx['images'] ?? '{}'), true) ?: [];
    $rawImages = $item->images ?? null;
    if ($rawImages instanceof Registry) {
        $images = array_merge($images, $rawImages->toArray());
    } elseif (is_string($rawImages) && $rawImages !== '') {
        $images = array_merge($images, json_decode($rawImages, true) ?: []);
    } elseif (is_array($rawImages)) {
        $images = array_merge($images, $rawImages);
    }

    $stdImg = !empty($attribs['helix_ultimate_image']) ? (string) $attribs['helix_ultimate_image'] : (!empty($images['image_intro']) ? (string) $images['image_intro'] : (!empty($images['image_fulltext']) ? (string) $images['image_fulltext'] : ''));
    if (is_string($stdImg) && $stdImg !== '') {
        $cleanStd = $cleanJoomlaUrl($stdImg);
        if ($urls['fallback'] === '') {
            $urls['fallback'] = $cleanStd;
        }
        foreach (['small', 'thumbnail', 'medium', 'large'] as $k) {
            if ($urls[$k] === '') {
                $urls[$k] = $cleanStd;
            }
        }
    }

    if ($urls['fallback'] === '') {
        $htmlIntro = (string) ($item->introtext ?? ($dbEx['introtext'] ?? '')) . ' ' . (string) ($item->fulltext ?? ($dbEx['fulltext'] ?? ''));
        if (preg_match('#<img\b[^>]*\bsrc=(["\'])(.*?)\1#i', $htmlIntro, $imgMatch) === 1) {
            $firstSrc = $cleanJoomlaUrl((string) $imgMatch[2]);
            if ($firstSrc !== '') {
                $urls['fallback'] = $firstSrc;
                foreach (['small', 'thumbnail', 'medium', 'large'] as $k) {
                    if ($urls[$k] === '') {
                        $urls[$k] = $firstSrc;
                    }
                }
            }
        }
    }
    if ($urls['fallback'] === '' && !empty($item->alias)) {
        $aSlug = strtolower(trim((string) $item->alias));
        $pgBase = JPATH_ROOT . '/images/pg_blog';
        if ($aSlug !== '' && is_dir($pgBase)) {
            try {
                $itD = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($pgBase, \FilesystemIterator::SKIP_DOTS));
                $itD->setMaxDepth(4);
                $rootN = str_replace('\\', '/', JPATH_ROOT) . '/';
                $slugWords = array_values(array_filter(explode('-', $aSlug), static fn (string $w): bool => strlen($w) >= 4));
                foreach ($itD as $fiD) {
                    if (!$fiD->isFile()) continue;
                    $fnD   = $fiD->getFilename();
                    $fnLow = strtolower($fnD);
                    $isMatch = str_starts_with($fnLow, $aSlug . '-');
                    if (!$isMatch && !empty($slugWords)) {
                        foreach ($slugWords as $sw) {
                            if (str_contains($fnLow, $sw)) {
                                $isMatch = true;
                                break;
                            }
                        }
                    }
                    if ($isMatch) {
                        $relD = ltrim(str_replace($rootN, '', str_replace('\\', '/', $fiD->getPathname())), '/');
                        $uD   = $cleanJoomlaUrl($relD);
                        if ($urls['fallback'] === '' || str_contains($fnD, '_medium.')) $urls['fallback'] = $uD;
                        foreach (['small', 'thumbnail', 'medium', 'large'] as $szK) {
                            if (str_contains($fnD, '_' . $szK . '.')) $urls[$szK] = $uD;
                        }
                    }
                }
                foreach (['small', 'thumbnail', 'medium', 'large'] as $szK) {
                    if ($urls[$szK] === '' && $urls['fallback'] !== '') $urls[$szK] = $urls['fallback'];
                }
            } catch (\Throwable $e) {
            }
        }
    }
    return $urls;
};

$defaultReadmore = html_entity_decode(Text::_('JGLOBAL_READ_MORE'), ENT_QUOTES | ENT_HTML5, 'UTF-8');
?>
<section class="pg-blog-wrapper" id="pg-blog-live-root" aria-label="<?php echo htmlspecialchars($viewCtx->category->title ?? 'Blog', ENT_QUOTES, 'UTF-8'); ?>">
    <?php if ($viewCtx->params->get('show_category_title', 1)) : ?>
        <header class="pg-blog-header">
            <h1 class="pg-blog-title"><?php echo htmlspecialchars($viewCtx->category->title ?? '', ENT_QUOTES, 'UTF-8'); ?></h1>
            <?php if ($viewCtx->params->get('show_description', 1) && !empty($viewCtx->category->description)) : ?>
                <div class="pg-blog-desc"><?php echo HTMLHelper::_('content.prepare', (string) $viewCtx->category->description, '', 'com_content.category'); ?></div>
            <?php endif; ?>
        </header>
    <?php endif; ?>

    <?php echo $badgeBannerHtml; ?>
    <div class="pg-blog-toolbar" id="pg-blog-toolbar" role="search" <?php echo (!$showSearch && !$showCatFilter) ? 'hidden' : ''; ?>>
        <div class="pg-blog-toolbar__search" id="pg-blog-search-wrap" <?php echo !$showSearch ? 'hidden' : ''; ?>>
            <label for="pg-blog-search-input" class="visually-hidden">Buscar artículos</label>
            <input type="search" id="pg-blog-search-input" class="pg-blog-input" placeholder="Buscar artículos por título o palabra clave..." />
        </div>
        <?php if (!empty($categoriesList)) : ?>
            <div class="pg-blog-toolbar__cats" id="pg-blog-cats-wrap" <?php echo !$showCatFilter ? 'hidden' : ''; ?>>
                <label for="pg-blog-cat-select" class="visually-hidden">Filtrar por categoría</label>
                <select id="pg-blog-cat-select" class="pg-blog-select">
                    <option value="all">Todas las categorías</option>
                    <?php foreach ($categoriesList as $cat) : ?>
                        <option value="<?php echo (int) $cat['id']; ?>"><?php echo htmlspecialchars((string) $cat['title'], ENT_QUOTES, 'UTF-8'); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>
    </div>

    <div id="pg-blog-rows-container">
        <?php
        $cursor     = 0;
        $totalItems = count($allItems);

        foreach ($builderRows as $rowIdx => $rowCfg) :
            $rowType  = (string) ($rowCfg['type'] ?? 'articles');
            $rowClass = 'pg-blog-row pg-blog-row-' . ($rowIdx + 1);

            if ($rowType === 'module') :
                $modMode = (string) ($rowCfg['moduleMode'] ?? 'id');
                $modHtml = '';
                if ($modMode === 'id') {
                    $modIds = !empty($rowCfg['moduleIds']) && is_array($rowCfg['moduleIds'])
                        ? array_map('intval', $rowCfg['moduleIds'])
                        : (!empty($rowCfg['moduleId']) ? [(int) $rowCfg['moduleId']] : []);
                    foreach ($modIds as $mid) {
                        if ($mid > 0) {
                            $modHtml .= '<div class="pg-blog-mod-item">' . SiteInspectorHelper::renderModuleById($mid) . '</div>';
                        }
                    }
                } else {
                    $modPos = trim((string) ($rowCfg['modulePosition'] ?? 'banner'));
                    if ($modPos !== '') {
                        foreach (ModuleHelper::getModules($modPos) as $mod) {
                            $modHtml .= '<div class="pg-blog-mod-item">' . ModuleHelper::renderModule($mod, ['style' => 'html5']) . '</div>';
                        }
                    }
                }
                if ($modHtml !== '') :
                    $mCols = max(1, min(4, (int) ($rowCfg['modCols'] ?? 1)));
                    ?>
                    <div class="<?php echo $rowClass; ?> pg-blog-module-slot pg-blog-cols-<?php echo $mCols; ?>" data-blog-row-index="<?php echo $rowIdx; ?>">
                        <?php echo $modHtml; ?>
                    </div>
                    <?php
                endif;
                continue;
            endif;

            $count = max(0, min(30, (int) ($rowCfg['count'] ?? 6)));
            if ($count === 0 || $cursor >= $totalItems) {
                continue;
            }

            $cols      = max(1, min(4, (int) ($rowCfg['cols'] ?? 3)));
            $imgKey    = (string) ($rowCfg['imageSize'] ?? $listImgSize);
            $imgPos    = in_array($rowCfg['imagePosition'] ?? 'top', ['top', 'left', 'right', 'bottom', 'cover'], true) ? $rowCfg['imagePosition'] : 'top';
            $showImg   = (int) ($rowCfg['showImage'] ?? 1) === 1;
            $showTitle = (int) ($rowCfg['showTitle'] ?? 1) === 1;
            $showEx    = (int) ($rowCfg['showExcerpt'] ?? 1) === 1;
            $showMeta  = (int) ($rowCfg['showMeta'] ?? 1) === 1;
            $showTags  = (int) ($rowCfg['showTags'] ?? 1) === 1;
            $showRm    = (int) ($rowCfg['showReadmore'] ?? 1) === 1;
            $rawRm     = trim((string) ($rowCfg['readmoreText'] ?? ''));
            $rmText    = $rawRm !== '' ? html_entity_decode($rawRm, ENT_QUOTES | ENT_HTML5, 'UTF-8') : $defaultReadmore;

            $slice = array_slice($allItems, $cursor, $count);
            $cursor += count($slice);
            ?>
            <div class="<?php echo $rowClass; ?> pg-blog-grid pg-blog-cols-<?php echo $cols; ?>" data-blog-row-index="<?php echo $rowIdx; ?>">
                <?php foreach ($slice as $item) :
                    $link     = Route::_(RouteHelper::getArticleRoute((string) ($item->slug ?? ($item->id . ':' . ($item->alias ?? ''))), (int) ($item->catid ?? 0), (string) ($item->language ?? '*')));
                    $imgUrls  = $resolveAllCardImages($item);
                    $imgSrc   = $imgUrls[$imgKey] ?: ($imgUrls['fallback'] ?: ($imgUrls['large'] ?: ($imgUrls['medium'] ?: ($imgUrls['small'] ?: $imgUrls['thumbnail']))));
                    $catId    = (int) ($item->catid ?? 0);
                    $title    = (string) ($item->title ?? '');
                    $itemAttribs = json_decode((string) ($extraRowsById[(int) ($item->id ?? 0)]['attribs'] ?? '{}'), true) ?: [];
                    $badgeData   = SiteInspectorHelper::renderArticleBadgeFromAttribs($itemAttribs);
                    $badgeHtml   = (string) ($badgeData['html'] ?? '');
                    $badgePos    = (string) ($badgeData['position'] ?? 'top-left');
                    $badgeOnImg  = ($badgeHtml !== '' && in_array($badgePos, ['top-left', 'top-right', 'bottom-left', 'bottom-right'], true)) ? $badgeHtml : '';
                    $badgeAboveT = ($badgeHtml !== '' && $badgePos === 'above-title') ? $badgeHtml : '';
                    $badgeInT    = ($badgeHtml !== '' && $badgePos === 'inline-title') ? (' ' . $badgeHtml) : '';
                    $badgeBelowT = ($badgeHtml !== '' && $badgePos === 'below-title') ? $badgeHtml : '';
                    $rawIntro = (string) ($item->introtext ?? ($extraRowsById[(int) ($item->id ?? 0)]['introtext'] ?? ''));
                    $intro    = trim(html_entity_decode(strip_tags($rawIntro), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                    if (mb_strlen($intro) > 165) {
                        $intro = mb_substr($intro, 0, 162) . '…';
                    }
                    ?>
                    <article
                        class="pg-blog-card pg-card-img--<?php echo $imgPos; ?>"
                        data-cat-id="<?php echo $catId; ?>"
                        data-search="<?php echo htmlspecialchars(mb_strtolower($title . ' ' . $intro), ENT_QUOTES, 'UTF-8'); ?>"
                        data-img-small="<?php echo htmlspecialchars($imgUrls['small'], ENT_QUOTES, 'UTF-8'); ?>"
                        data-img-thumbnail="<?php echo htmlspecialchars($imgUrls['thumbnail'], ENT_QUOTES, 'UTF-8'); ?>"
                        data-img-medium="<?php echo htmlspecialchars($imgUrls['medium'], ENT_QUOTES, 'UTF-8'); ?>"
                        data-img-large="<?php echo htmlspecialchars($imgUrls['large'], ENT_QUOTES, 'UTF-8'); ?>"
                        data-img-fallback="<?php echo htmlspecialchars($imgUrls['fallback'], ENT_QUOTES, 'UTF-8'); ?>"
                    >
                        <?php if ($showImg && $imgSrc !== '') : ?>
                            <div class="pg-blog-card__media-wrap" style="position:relative">
                                <?php echo $badgeOnImg; ?>
                                <a href="<?php echo $link; ?>" class="pg-blog-card__media">
                                    <img src="<?php echo htmlspecialchars($imgSrc, ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?>" loading="lazy" />
                                </a>
                            </div>
                        <?php elseif ($badgeOnImg !== '') : ?>
                            <?php echo $badgeOnImg; ?>
                        <?php endif; ?>

                        <div class="pg-blog-card__body">
                            <?php if ($showMeta) : ?>
                                <div class="pg-blog-card__meta">
                                    <?php if (!empty($item->category_title)) : ?>
                                        <span class="pg-blog-card__cat"><?php echo htmlspecialchars((string) $item->category_title, ENT_QUOTES, 'UTF-8'); ?></span>
                                    <?php endif; ?>
                                    <?php if (!empty($item->publish_up)) : ?>
                                        <time datetime="<?php echo htmlspecialchars((string) $item->publish_up, ENT_QUOTES, 'UTF-8'); ?>">
                                            <?php echo HTMLHelper::_('date', $item->publish_up, Text::_('DATE_FORMAT_LC3')); ?>
                                        </time>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>

                            <?php echo $badgeAboveT; ?>
                            <?php if ($showTitle) : ?>
                                <h2 class="pg-blog-card__title"><a href="<?php echo $link; ?>"><?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?></a><?php echo $badgeInT; ?></h2>
                            <?php endif; ?>
                            <?php echo $badgeBelowT; ?>

                            <?php if ($showEx && $intro !== '') : ?>
                                <p class="pg-blog-card__excerpt"><?php echo htmlspecialchars($intro, ENT_QUOTES, 'UTF-8'); ?></p>
                            <?php endif; ?>

                            <?php if ($showTags && !empty($item->tags->itemTags)) : ?>
                                <div class="pg-blog-card__tags">
                                    <?php foreach ($item->tags->itemTags as $tag) : ?>
                                        <span class="pg-blog-tag"><?php echo htmlspecialchars((string) $tag->title, ENT_QUOTES, 'UTF-8'); ?></span>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <?php if ($showRm) : ?>
                                <div class="pg-blog-card__footer">
                                    <a href="<?php echo $link; ?>" class="pg-blog-card__btn"><?php echo htmlspecialchars($rmText, ENT_QUOTES, 'UTF-8'); ?></a>
                                </div>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>

        <?php if ($cursor < $totalItems) :
            $rest = array_slice($allItems, $cursor);
            ?>
            <div class="pg-blog-row pg-blog-grid pg-blog-cols-3">
                <?php foreach ($rest as $item) :
                    $link    = Route::_(RouteHelper::getArticleRoute((string) ($item->slug ?? ($item->id . ':' . ($item->alias ?? ''))), (int) ($item->catid ?? 0), (string) ($item->language ?? '*')));
                    $imgUrls = $resolveAllCardImages($item);
                    $imgSrc  = $imgUrls[$listImgSize] ?: $imgUrls['fallback'];
                    $title   = (string) ($item->title ?? '');
                    ?>
                    <article class="pg-blog-card pg-card-img--top" data-cat-id="<?php echo (int) ($item->catid ?? 0); ?>" data-search="<?php echo htmlspecialchars(mb_strtolower($title), ENT_QUOTES, 'UTF-8'); ?>">
                        <?php if ($imgSrc !== '') : ?>
                            <a href="<?php echo $link; ?>" class="pg-blog-card__media">
                                <img src="<?php echo htmlspecialchars($imgSrc, ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?>" loading="lazy" />
                            </a>
                        <?php endif; ?>
                        <div class="pg-blog-card__body">
                            <h2 class="pg-blog-card__title"><a href="<?php echo $link; ?>"><?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?></a></h2>
                            <div class="pg-blog-card__footer"><a href="<?php echo $link; ?>" class="pg-blog-card__btn"><?php echo htmlspecialchars($defaultReadmore, ENT_QUOTES, 'UTF-8'); ?></a></div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <?php if (!empty($viewCtx->pagination) && $viewCtx->pagination->pagesTotal > 1) : ?>
        <nav class="pg-blog-pagination pg-blog-pag--<?php echo htmlspecialchars($pagType, ENT_QUOTES, 'UTF-8'); ?>" aria-label="Paginación del blog">
            <?php echo $viewCtx->pagination->getPagesLinks(); ?>
        </nav>
    <?php endif; ?>
</section>
