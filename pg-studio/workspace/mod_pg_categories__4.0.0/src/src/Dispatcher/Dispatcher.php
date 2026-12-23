<?php
/**
 * @package     Joomla.Site
 * @subpackage  mod_pg_categories
 *
 * @copyright   (C) 2026 Paco Guio. Todos los derechos reservados.
 * @license     GNU General Public License version 2 or later
 */

namespace PacoGuio\Module\PgCategories\Site\Dispatcher;

\defined('_JEXEC') or die;

use Joomla\CMS\Dispatcher\AbstractModuleDispatcher;
use Joomla\CMS\Helper\HelperFactoryAwareInterface;
use Joomla\CMS\Helper\HelperFactoryAwareTrait;

class Dispatcher extends AbstractModuleDispatcher implements HelperFactoryAwareInterface
{
    use HelperFactoryAwareTrait;

    protected function getLayoutData(): array
    {
        $data   = parent::getLayoutData();
        $params = $data['params'];
        $helper = $this->getHelperFactory()->getHelper('PgCategoriesHelper');

        $data['items']       = $helper->getCategories($params, $this->getApplication());
        $data['allItem']     = $helper->getAllItem($params, $this->getApplication());
        $data['activeCatId'] = $helper->getActiveCategoryId($this->getApplication());
        $data['moduleId']    = (int) $this->module->id;

        return $data;
    }
}