<?php
/**
 * @package     Joomla.Site
 * @subpackage  mod_pg_floating_toc
 * @copyright   (C) 2026 Paco Guio. Todos los derechos reservados.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JEXEC') or die;

use Joomla\CMS\Helper\ModuleHelper;

require_once __DIR__ . '/helper.php';

$moduleId        = (int) $module->id;
$instanceId      = 'pg-toc-module-' . $moduleId;
$displayMode     = (string) $params->get('display_mode', 'sidebar');
$cssVars         = ModPgFloatingTocHelper::getCssVariables($params);
$inlineStyleAttr = ModPgFloatingTocHelper::buildInlineStyleAttr($cssVars);
$jsConfig        = ModPgFloatingTocHelper::getJsConfig($params, $instanceId);

// Registra assets globales (floating-toc.css y floating-toc.js) y sincroniza variables con .pg-doc-layout si existe
ModPgFloatingTocHelper::registerAssets($cssVars);

$moduleclass_sfx = htmlspecialchars((string) $params->get('moduleclass_sfx', ''), ENT_COMPAT, 'UTF-8');

require ModuleHelper::getLayoutPath('mod_pg_floating_toc', $params->get('layout', 'default'));
