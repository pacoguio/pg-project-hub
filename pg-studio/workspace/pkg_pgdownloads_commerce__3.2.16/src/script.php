<?php
/**
 * @package     PG Downloads Commerce
 * @author      Paco Guio <hola@pacoguio.com>
 * @copyright   Copyright (C) 2026 Paco Guio. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

defined('_JEXEC') or die;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

return new class () implements InstallerScriptInterface {
    private DatabaseInterface $db;
    private CMSApplicationInterface $app;

    public function __construct()
    {
        $this->db  = Factory::getContainer()->get(DatabaseInterface::class);
        $this->app = Factory::getApplication();
    }

    public function install(InstallerAdapter $adapter): bool
    {
        $this->ensureSchemaCompatibility();
        return true;
    }

    public function update(InstallerAdapter $adapter): bool
    {
        $this->ensureSchemaCompatibility();
        return true;
    }

    public function uninstall(InstallerAdapter $adapter): bool
    {
        return true;
    }

    public function preflight(string $type, InstallerAdapter $adapter): bool
    {
        if (version_compare(PHP_VERSION, '8.2.0', '<')) {
            $this->app->enqueueMessage(Text::_('PKG_PGDOWNLOADS_COMMERCE_ERR_PHP'), 'error');
            return false;
        }

        if ($type !== 'uninstall' && !$this->isBaseComponentInstalled()) {
            $this->app->enqueueMessage(Text::_('PKG_PGDOWNLOADS_COMMERCE_ERR_NO_BASE'), 'error');
            return false;
        }

        return true;
    }

    public function postflight(string $type, InstallerAdapter $adapter): bool
    {
        if ($type !== 'uninstall') {
            $this->activateSystemPlugin();
            $this->seedDefaultTaxRules();
            $this->migrateLegacyGatewayParams();
        }

        return true;
    }

    private function isBaseComponentInstalled(): bool
    {
        $element = 'com_pgdownloads';
        $query   = $this->db->getQuery(true)
            ->select('COUNT(*)')
            ->from($this->db->quoteName('#__extensions'))
            ->where($this->db->quoteName('type') . ' = ' . $this->db->quote('component'))
            ->where($this->db->quoteName('element') . ' = :element')
            ->bind(':element', $element, ParameterType::STRING);

        return (int) $this->db->setQuery($query)->loadResult() > 0;
    }


    private function migrateLegacyGatewayParams(): void
    {
        $element = 'com_pgdownloadscommerce';
        $type    = 'component';

        $qSel = $this->db->getQuery(true)
            ->select($this->db->quoteName('params'))
            ->from($this->db->quoteName('#__extensions'))
            ->where($this->db->quoteName('type') . ' = :type')
            ->where($this->db->quoteName('element') . ' = :element')
            ->bind(':type', $type, ParameterType::STRING)
            ->bind(':element', $element, ParameterType::STRING);

        $raw = (string) ($this->db->setQuery($qSel)->loadResult() ?? '');
        if ($raw === '') {
            return;
        }

        $params = json_decode($raw, true);
        if (!is_array($params)) {
            return;
        }

        $map = [
            'stripe_public_key'     => 'stripe_live_public_key',
            'stripe_secret_key'     => 'stripe_live_secret_key',
            'stripe_webhook_secret' => 'stripe_live_webhook_secret',
            'paypal_client_id'      => 'paypal_live_client_id',
            'paypal_secret'         => 'paypal_live_secret',
        ];

        $changed = false;
        foreach ($map as $oldKey => $newKey) {
            $oldVal = isset($params[$oldKey]) ? trim((string) $params[$oldKey]) : '';
            $newVal = isset($params[$newKey]) ? trim((string) $params[$newKey]) : '';

            if ($oldVal !== '' && $newVal === '') {
                $params[$newKey] = $oldVal;
                $changed         = true;
            }
        }

        if (!$changed) {
            return;
        }

        $encoded = json_encode($params, JSON_UNESCAPED_UNICODE);
        if ($encoded === false) {
            return;
        }

        $qUpd = $this->db->getQuery(true)
            ->update($this->db->quoteName('#__extensions'))
            ->set($this->db->quoteName('params') . ' = :params')
            ->where($this->db->quoteName('type') . ' = :type')
            ->where($this->db->quoteName('element') . ' = :element')
            ->bind(':params', $encoded, ParameterType::STRING)
            ->bind(':type', $type, ParameterType::STRING)
            ->bind(':element', $element, ParameterType::STRING);

        $this->db->setQuery($qUpd)->execute();
    }

    private function activateSystemPlugin(): void
    {
        $element = 'pgdownloadscommerce';
        $folder  = 'system';
        $type    = 'plugin';

        $query = $this->db->getQuery(true)
            ->update($this->db->quoteName('#__extensions'))
            ->set($this->db->quoteName('enabled') . ' = 1')
            ->where($this->db->quoteName('type') . ' = :type')
            ->where($this->db->quoteName('folder') . ' = :folder')
            ->where($this->db->quoteName('element') . ' = :element')
            ->bind(':type', $type, ParameterType::STRING)
            ->bind(':folder', $folder, ParameterType::STRING)
            ->bind(':element', $element, ParameterType::STRING);

        $this->db->setQuery($query)->execute();
    }

    private function seedDefaultTaxRules(): void
    {
        $tableName = $this->db->replacePrefix('#__pgdownloads_commerce_tax_rules');
        $tables    = $this->db->getTableList();

        if (!in_array($tableName, $tables, true)) {
            return;
        }

        $countQuery = $this->db->getQuery(true)
            ->select('COUNT(*)')
            ->from($this->db->quoteName('#__pgdownloads_commerce_tax_rules'));

        if ((int) $this->db->setQuery($countQuery)->loadResult() > 0) {
            return;
        }

        $rules = [
            ['ES', '', 'IVA España (21%)', 21.00, 1, 0, 10, 1],
            ['FR', '', 'TVA Francia (20%)', 20.00, 1, 1, 15, 1],
            ['DE', '', 'MwSt Alemania (19%)', 19.00, 1, 1, 16, 1],
            ['IT', '', 'IVA Italia (22%)', 22.00, 1, 1, 17, 1],
            ['PT', '', 'IVA Portugal (23%)', 23.00, 1, 1, 18, 1],
            ['NL', '', 'BTW Países Bajos (21%)', 21.00, 1, 1, 19, 1],
            ['BE', '', 'BTW Bélgica (21%)', 21.00, 1, 1, 20, 1],
            ['GB', '', 'VAT Reino Unido (20%)', 20.00, 0, 0, 25, 1],
            ['US', '', 'Sales Tax EE. UU. (0% digital)', 0.00, 0, 0, 30, 1],
            ['CA', '', 'GST/HST Canadá (0% digital)', 0.00, 0, 0, 35, 1],
            ['MX', '', 'IVA México (16%)', 16.00, 0, 0, 40, 1],
            ['*', '', 'Exento / Exportación (0%)', 0.00, 0, 0, 100, 1],
        ];

        foreach ($rules as $rule) {
            $query = $this->db->getQuery(true)
                ->insert($this->db->quoteName('#__pgdownloads_commerce_tax_rules'))
                ->columns([
                    $this->db->quoteName('country_code'),
                    $this->db->quoteName('region_code'),
                    $this->db->quoteName('tax_name'),
                    $this->db->quoteName('rate'),
                    $this->db->quoteName('is_eu'),
                    $this->db->quoteName('reverse_charge_b2b'),
                    $this->db->quoteName('priority'),
                    $this->db->quoteName('state'),
                ])
                ->values(
                    $this->db->quote($rule[0]) . ', ' .
                    $this->db->quote($rule[1]) . ', ' .
                    $this->db->quote($rule[2]) . ', ' .
                    (float) $rule[3] . ', ' .
                    (int) $rule[4] . ', ' .
                    (int) $rule[5] . ', ' .
                    (int) $rule[6] . ', ' .
                    (int) $rule[7]
                );
            $this->db->setQuery($query)->execute();
        }
    }

    private function ensureSchemaCompatibility(): void
    {
        $tableName = $this->db->replacePrefix('#__pgdownloads_commerce_products');
        if (!in_array($tableName, $this->db->getTableList(), true)) {
            return;
        }

        $table = '#__pgdownloads_commerce_products';
        $cols  = $this->db->getTableColumns($table, false);

        if (!isset($cols['tax_class'])) {
            $this->db->setQuery(
                'ALTER TABLE ' . $this->db->quoteName($table) .
                ' ADD COLUMN ' . $this->db->quoteName('tax_class') . " VARCHAR(32) NOT NULL DEFAULT 'digital' AFTER " . $this->db->quoteName('max_domains')
            )->execute();
        }
        if (!isset($cols['design_json'])) {
            $this->db->setQuery(
                'ALTER TABLE ' . $this->db->quoteName($table) .
                ' ADD COLUMN ' . $this->db->quoteName('design_json') . ' MEDIUMTEXT DEFAULT NULL AFTER ' . $this->db->quoteName('tax_class')
            )->execute();
        }
        if (!isset($cols['tax_included'])) {
            $this->db->setQuery(
                'ALTER TABLE ' . $this->db->quoteName($table) .
                ' ADD COLUMN ' . $this->db->quoteName('tax_included') . ' TINYINT(1) DEFAULT NULL AFTER ' . $this->db->quoteName('currency')
            )->execute();
        }
        if (!isset($cols['free_window_type'])) {
            $this->db->setQuery(
                'ALTER TABLE ' . $this->db->quoteName($table) .
                ' ADD COLUMN ' . $this->db->quoteName('free_window_type') . " VARCHAR(16) NOT NULL DEFAULT 'none' AFTER " . $this->db->quoteName('design_json')
            )->execute();
        }
        if (!isset($cols['free_window_day'])) {
            $this->db->setQuery(
                'ALTER TABLE ' . $this->db->quoteName($table) .
                ' ADD COLUMN ' . $this->db->quoteName('free_window_day') . ' TINYINT(1) NOT NULL DEFAULT 1 AFTER ' . $this->db->quoteName('free_window_type')
            )->execute();
        }
        if (!isset($cols['free_window_start'])) {
            $this->db->setQuery(
                'ALTER TABLE ' . $this->db->quoteName($table) .
                ' ADD COLUMN ' . $this->db->quoteName('free_window_start') . ' DATETIME DEFAULT NULL AFTER ' . $this->db->quoteName('free_window_day')
            )->execute();
        }
        if (!isset($cols['free_window_end'])) {
            $this->db->setQuery(
                'ALTER TABLE ' . $this->db->quoteName($table) .
                ' ADD COLUMN ' . $this->db->quoteName('free_window_end') . ' DATETIME DEFAULT NULL AFTER ' . $this->db->quoteName('free_window_start')
            )->execute();
        }

        $bundlesTable = $this->db->replacePrefix('#__pgdownloads_commerce_bundles');
        if (!in_array($bundlesTable, $this->db->getTableList(), true)) {
            $this->db->setQuery(
                'CREATE TABLE IF NOT EXISTS ' . $this->db->quoteName('#__pgdownloads_commerce_bundles') . ' (' .
                '`id` int unsigned NOT NULL AUTO_INCREMENT,' .
                '`title` varchar(200) NOT NULL,' .
                '`description` text DEFAULT NULL,' .
                '`item_ids` text NOT NULL,' .
                '`regular_price` decimal(10,2) NOT NULL DEFAULT \'0.00\',' .
                '`bundle_price` decimal(10,2) NOT NULL DEFAULT \'0.00\',' .
                '`currency` char(3) NOT NULL DEFAULT \'EUR\',' .
                '`license_days` int unsigned NOT NULL DEFAULT 365,' .
                '`max_domains` int unsigned NOT NULL DEFAULT 1,' .
                '`valid_from` datetime DEFAULT NULL,' .
                '`valid_to` datetime DEFAULT NULL,' .
                '`state` tinyint(1) NOT NULL DEFAULT 1,' .
                '`created` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,' .
                'PRIMARY KEY (`id`), KEY `idx_bundle_state` (`state`)' .
                ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
            )->execute();
        }
    }
};
