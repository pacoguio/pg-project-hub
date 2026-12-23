<?php
/**
 * @package     Joomla.Site
 * @subpackage  mod_pg_floating_toc
 * @copyright   (C) 2026 Paco Guio. Todos los derechos reservados.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

$displayMode       = (string) $params->get('display_mode', 'sidebar');
$accordionState    = (string) $params->get('accordion_state', 'collapsed');
$showSearch        = (int) $params->get('show_search', 1) === 1;
$tocTitle          = htmlspecialchars((string) $params->get('toc_title', Text::_('MOD_PG_TOC_DEFAULT_TITLE')), ENT_COMPAT, 'UTF-8');
$searchTitle       = htmlspecialchars((string) $params->get('search_title', Text::_('MOD_PG_TOC_DEFAULT_SEARCH_TITLE')), ENT_COMPAT, 'UTF-8');
$searchPlaceholder = htmlspecialchars((string) $params->get('search_placeholder', Text::_('MOD_PG_TOC_DEFAULT_SEARCH_PLACEHOLDER')), ENT_COMPAT, 'UTF-8');
$isExpanded        = ($displayMode === 'sidebar' || $accordionState === 'expanded');
$configJson        = htmlspecialchars(json_encode($jsConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_COMPAT, 'UTF-8');
?>
<?php if ($displayMode === 'doc_bridge') : ?>
<div
    id="<?php echo $instanceId; ?>"
    class="pg-toc-doc-bridge <?php echo $moduleclass_sfx; ?>"
    data-pg-doc-bridge-config="<?php echo $configJson; ?>"
    aria-hidden="true"
></div>
<?php else : ?>
<div
    id="<?php echo $instanceId; ?>"
    class="pg-toc-wrap pg-toc-mode-<?php echo htmlspecialchars($displayMode, ENT_COMPAT, 'UTF-8'); ?> <?php echo $isExpanded ? 'is-expanded' : 'is-collapsed'; ?> <?php echo $moduleclass_sfx; ?>"
    style="<?php echo $inlineStyleAttr; ?>"
    data-pg-toc-config="<?php echo $configJson; ?>"
>
    <div class="pg-toc-box">
        <?php if ($displayMode === 'accordion') : ?>
            <button
                type="button"
                class="pg-toc-accordion-toggle"
                aria-expanded="<?php echo $isExpanded ? 'true' : 'false'; ?>"
            >
                <span class="pg-toc-accordion-title"><?php echo $tocTitle; ?></span>
                <span class="pg-toc-accordion-icon" aria-hidden="true">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
                        <polyline points="6 9 12 15 18 9"></polyline>
                    </svg>
                </span>
            </button>
        <?php endif; ?>

        <div class="pg-toc-body">
            <?php if ($showSearch) : ?>
                <?php if ($displayMode === 'sidebar' && $searchTitle !== '') : ?>
                    <div class="pg-toc-section-label"><?php echo $searchTitle; ?></div>
                <?php endif; ?>
                <div class="pg-toc-search-box">
                    <input
                        type="search"
                        class="pg-toc-search"
                        placeholder="<?php echo $searchPlaceholder; ?>"
                        aria-label="<?php echo $searchPlaceholder; ?>"
                    />
                </div>
            <?php endif; ?>

            <?php if ($displayMode === 'sidebar' && $tocTitle !== '') : ?>
                <div class="pg-toc-section-label"><?php echo $tocTitle; ?></div>
            <?php endif; ?>

            <nav aria-label="<?php echo $tocTitle; ?>">
                <ul class="pg-toc-nav"></ul>
            </nav>

            <div class="pg-toc-empty-search" role="status" aria-live="polite">
                <?php echo Text::_('MOD_PG_TOC_NO_MATCHES'); ?>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>
