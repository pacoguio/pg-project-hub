<?php
/**
 * @package     Joomla.Site
 * @subpackage  mod_pg_categories
 *
 * @copyright   (C) 2026 Paco Guio. Todos los derechos reservados.
 * @license     GNU General Public License version 2 or later
 */

\defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;

/** @var \Joomla\CMS\WebAsset\WebAssetManager $wa */
$wa = $app->getDocument()->getWebAssetManager();
$wa->getRegistry()->addExtensionRegistryFile('mod_pg_categories');
$wa->useStyle('mod_pg_categories.style');

$allEntries = [];
if ($allItem !== null) {
    $allEntries[] = $allItem;
}
$allEntries = array_merge($allEntries, $items);

if (empty($allEntries)) {
    return;
}

$layoutStyle  = htmlspecialchars((string) $params->get('layout_style', 'pills'), ENT_QUOTES, 'UTF-8');
$colorPreset  = htmlspecialchars((string) $params->get('color_preset', 'blue'), ENT_QUOTES, 'UTF-8');
$alignment    = htmlspecialchars((string) $params->get('alignment', 'start'), ENT_QUOTES, 'UTF-8');
$iconPos      = htmlspecialchars((string) $params->get('icon_position', 'left'), ENT_QUOTES, 'UTF-8');
$mobileScroll = (int) $params->get('mobile_scroll', 1) === 1 ? 'pg-cat-mobile-scroll' : '';
$showDesc     = (int) $params->get('show_description', 0) === 1 && in_array($layoutStyle, ['cards', 'list'], true);
$sfx          = htmlspecialchars((string) $params->get('moduleclass_sfx', ''), ENT_QUOTES, 'UTF-8');

$wrapperId = 'pg-cat-mod-' . (int) $moduleId;
?>

<nav id="<?php echo $wrapperId; ?>"
     class="pg-cat-wrapper pg-cat-style-<?php echo $layoutStyle; ?> pg-cat-theme-<?php echo $colorPreset; ?> pg-cat-align-<?php echo $alignment; ?> pg-cat-icon-<?php echo $iconPos; ?> <?php echo $mobileScroll; ?> <?php echo $sfx; ?>"
     aria-label="<?php echo htmlspecialchars($module->title, ENT_QUOTES, 'UTF-8'); ?>">

    <?php foreach ($allEntries as $entry) : ?>
        <?php
        $activeClass = !empty($entry->active) ? ' is-active' : '';
        $ariaCurrent = !empty($entry->active) ? ' aria-current="page"' : '';
        $hasIcon     = !empty($entry->icon);
        ?>
        <a href="<?php echo $entry->link; ?>"
           class="pg-cat-item<?php echo $activeClass; ?>"<?php echo $ariaCurrent; ?>>

            <?php if ($layoutStyle === 'cards') : ?>
                <span class="pg-cat-header-row">
                    <span class="pg-cat-title-group">
                        <?php if ($hasIcon) : ?>
                            <span class="pg-cat-icon" aria-hidden="true">
                                <i class="<?php echo htmlspecialchars($entry->icon, ENT_QUOTES, 'UTF-8'); ?>"></i>
                            </span>
                        <?php endif; ?>
                        <span class="pg-cat-title"><?php echo htmlspecialchars($entry->title, ENT_QUOTES, 'UTF-8'); ?></span>
                    </span>
                    <?php if ($entry->count !== null) : ?>
                        <span class="pg-cat-badge"><?php echo (int) $entry->count; ?></span>
                    <?php endif; ?>
                </span>
                <?php if ($showDesc && !empty($entry->description)) : ?>
                    <span class="pg-cat-desc"><?php echo HTMLHelper::_('string.truncate', $entry->description, 95); ?></span>
                <?php endif; ?>

            <?php elseif ($layoutStyle === 'list') : ?>
                <span class="pg-cat-title-group">
                    <?php if ($hasIcon) : ?>
                        <span class="pg-cat-icon" aria-hidden="true">
                            <i class="<?php echo htmlspecialchars($entry->icon, ENT_QUOTES, 'UTF-8'); ?>"></i>
                        </span>
                    <?php endif; ?>
                    <span>
                        <span class="pg-cat-title"><?php echo htmlspecialchars($entry->title, ENT_QUOTES, 'UTF-8'); ?></span>
                        <?php if ($showDesc && !empty($entry->description)) : ?>
                            <span class="pg-cat-desc"><?php echo HTMLHelper::_('string.truncate', $entry->description, 80); ?></span>
                        <?php endif; ?>
                    </span>
                </span>
                <?php if ($entry->count !== null) : ?>
                    <span class="pg-cat-badge"><?php echo (int) $entry->count; ?></span>
                <?php endif; ?>

            <?php else : ?>
                <?php if ($hasIcon) : ?>
                    <span class="pg-cat-icon" aria-hidden="true">
                        <i class="<?php echo htmlspecialchars($entry->icon, ENT_QUOTES, 'UTF-8'); ?>"></i>
                    </span>
                <?php endif; ?>
                <span class="pg-cat-title"><?php echo htmlspecialchars($entry->title, ENT_QUOTES, 'UTF-8'); ?></span>
                <?php if ($entry->count !== null) : ?>
                    <span class="pg-cat-badge"><?php echo (int) $entry->count; ?></span>
                <?php endif; ?>
            <?php endif; ?>

        </a>
    <?php endforeach; ?>
</nav>