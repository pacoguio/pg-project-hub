<?php
/**
 * @package     PG Sidebar Menu (mod_pg_sidebarmenu)
 * @author      Paco Guio <info@pacoguio.com>
 * @copyright   (C) 2026 Paco Guio. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace PacoGuio\Module\PgSidebarmenu\Site\Dispatcher;

defined('_JEXEC') or die;

use Joomla\CMS\Dispatcher\AbstractModuleDispatcher;
use Joomla\CMS\Helper\HelperFactoryAwareInterface;
use Joomla\CMS\Helper\HelperFactoryAwareTrait;

class Dispatcher extends AbstractModuleDispatcher implements HelperFactoryAwareInterface
{
    use HelperFactoryAwareTrait;

    protected function getLayoutData(): array
    {
        $data = parent::getLayoutData();
        $params = $data['params'];

        $helper = $this->getHelperFactory()->getHelper('SidebarmenuHelper');

        $data['list']      = $helper->getList($params, $this->getApplication());
        $data['base']      = $helper->getBase($params);
        $data['active']    = $helper->getActive($params);
        $data['default']   = $helper->getDefault();
        $data['active_id'] = $data['active']->id ?? 0;
        $data['path']      = $data['base']->tree ?? [];
        $data['user']      = $this->getApplication()->getIdentity();
        $data['docTitle']  = $this->getApplication()->getDocument()->getTitle();

        return $data;
    }
}
