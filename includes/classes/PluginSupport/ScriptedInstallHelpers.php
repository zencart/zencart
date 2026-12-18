<?php

declare(strict_types=1);
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 * @version $Id: DrByte 2026 Feb 26 Modified in v2.2.1 $
 *
 */

namespace Zencart\PluginSupport;

use Zencart\DbRepositories\LayoutBoxRepository;
use queryFactory;
use queryFactoryResult;

/**
 * @since ZC v2.0.1
 */
trait ScriptedInstallHelpers
{
    protected queryFactory $dbConn;

    /**
     * Checks the running Zen Cart version against the plugin's optional MIN_ZC_VERSION constant.
     *
     * @since ZC v3.0.0
     */
    protected function zcVersionIsSupported(): bool
    {
        if (!defined('static::MIN_ZC_VERSION')) {
            return true;
        }

        $minimumVersion = constant('static::MIN_ZC_VERSION');
        $currentVersion = PROJECT_VERSION_MAJOR . '.' . PROJECT_VERSION_MINOR;
        if (version_compare($currentVersion, $minimumVersion, '>=')) {
            return true;
        }

        $errorMessage = sprintf(ERROR_PLUGIN_MINIMUM_ZC_VERSION, $minimumVersion, $currentVersion);
        $this->errorContainer->addError('error', $errorMessage, true);
        return false;
    }

    /**
     * Get details of current configuration record entry, false if not found.
     * Optional: when $only_check_existence is true, will simply return true/false.
     * @since ZC v2.0.1
     */
    protected function getConfigurationKeyDetails(string $key_name, bool $only_check_existence = false): array|bool
    {
        $sql = "SELECT * FROM " . TABLE_CONFIGURATION . " WHERE configuration_key = '" . $this->dbConn->prepare_input($key_name) . "'";
        $result = $this->executeInstallerSelectQuery($sql, 1);

        // false if not found, or if existence-check fails
        if ($only_check_existence || $result->EOF) {
            return !$result->EOF;
        }

        return $result->fields;
    }

    /**
     * @since ZC v2.0.1
     */
    protected function addConfigurationKey(string $key_name, array $properties): int
    {
        $exists = $this->getConfigurationKeyDetails($key_name, true);
        if ($exists !== false) {
            return 0;
        }

        $fields = [
            //'configuration_key', // VARCHAR(180)
            'configuration_title',
            'configuration_value',
            'configuration_description',
            'configuration_group_id',
            'sort_order', // INT(5) default NULL
            'use_function', // TEXT default NULL
            'set_function', // TEXT default NULL
            'val_function', // TEXT default NULL
            //'date_added', // DATETIME
            //'last_modified', // DATETIME default NULL
        ];

        $sql_data_array = [];
        $sql_data_array[] = ['fieldName' => 'configuration_key', 'value' => $key_name, 'type' => 'string'];
        foreach ($fields as $field) {
            if (isset($properties[$field])) {
                $type = 'string';
                if (in_array($field, ['configuration_group_id', 'sort_order'])) {
                    $type = 'integer';
                }
                $sql_data_array[] = ['fieldName' => $field, 'value' => $properties[$field], 'type' => $type];
            }
        }

        $sql_data_array[] = ['fieldName' => 'date_added', 'value' => 'NOW()', 'type' => 'passthru'];

        $this->executeInstallerDbPerform(TABLE_CONFIGURATION, $sql_data_array);

        $insert_id = $this->dbConn->insert_ID();

        $sql_data_array[] = ['fieldName' => 'configuration_key_id', 'value' => $insert_id, 'type' => 'integer'];
        zen_record_admin_activity('Added configuration record: ' . print_r($this->redactSensitiveConfigValue($sql_data_array, $key_name), true), 'warning');

        return $insert_id;
    }

    /**
     * @since ZC v2.0.1
     */
    protected function updateConfigurationKey(string $key_name, array $properties): int
    {
        $fields = [
            'configuration_title',
            'configuration_value',
            'configuration_description',
            'configuration_group_id',
            'sort_order', // INT(5) default NULL
            'use_function', // TEXT default NULL
            'set_function', // TEXT default NULL
            'val_function', // TEXT default NULL
            //'date_added', // DATETIME
            //'last_modified', // DATETIME default NULL
        ];

        $sql_data_array = [];
        foreach ($fields as $field) {
            if (isset($properties[$field])) {
                $type = 'string';
                if (in_array($field, ['configuration_group_id', 'sort_order'])) {
                    $type = 'integer';
                }
                $sql_data_array[] = ['fieldName' => $field, 'value' => $properties[$field], 'type' => $type];
            }
        }
        $sql_data_array[] = ['fieldName' => 'last_modified', 'value' => 'now()', 'type' => 'passthru'];

        $this->executeInstallerDbPerform(TABLE_CONFIGURATION, $sql_data_array, 'UPDATE', "configuration_key = '" . $this->dbConn->prepare_input($key_name) . "'");
        $rows = $this->dbConn->affectedRows();

        $sql_data_array[] = ['fieldName' => 'configuration_key', 'value' => $key_name, 'type' => 'string'];
        zen_record_admin_activity('Updated configuration record: ' . print_r($this->redactSensitiveConfigValue($sql_data_array, $key_name), true), 'warning');

        return $rows;
    }

    /**
     * @since ZC v2.2.3
     */
    protected function redactSensitiveConfigValue(array $sql_data_array, string $key_name): array
    {
        if (!\zcObserverLogEventListener::isSensitiveFieldName($key_name)) {
            return $sql_data_array;
        }

        foreach ($sql_data_array as &$entry) {
            if ($entry['fieldName'] === 'configuration_value') {
                $entry['value'] = '[redacted]';
            }
        }
        unset($entry);

        return $sql_data_array;
    }

    /**
     * @since ZC v2.0.1
     */
    protected function deleteConfigurationKeys(array $key_names): int
    {
        if (empty($key_names)) {
            return 0;
        }

        $db = $this->dbConn;
        $keys_list = implode("','", array_map(static fn($val) => $db->prepare_input($val), $key_names));

        $sql = "DELETE FROM " . TABLE_CONFIGURATION . " WHERE configuration_key IN ('" . $keys_list . "')";
        $this->executeInstallerSelectQuery($sql);

        $rows = $this->dbConn->affectedRows();

        zen_record_admin_activity('Deleted configuration record(s): ' . $keys_list . ", $rows rows affected.", 'warning');

        return $rows;
    }

    /**
     * @since ZC v2.1.0
     */
    protected function getOrCreateConfigGroupId(string $config_group_title, string $config_group_description, ?int $sort_order = 1): int
    {
        $config_group_title = $this->dbConn->prepare_input($config_group_title);
        $config_group_description = $this->dbConn->prepare_input($config_group_description);
        $sort_order = (int)($sort_order ?? 0);

        $sql =
            "SELECT configuration_group_id
               FROM " . TABLE_CONFIGURATION_GROUP . "
              WHERE configuration_group_title = '$config_group_title'
              LIMIT 1";
        $check = $this->executeInstallerSelectQuery($sql);
        if (!$check->EOF) {
            return (int)$check->fields['configuration_group_id'];
        }

        $sql =
            "INSERT INTO " . TABLE_CONFIGURATION_GROUP . "
                (configuration_group_title, configuration_group_description, sort_order, visible)
             VALUES
                ('$config_group_title', '$config_group_description', $sort_order, 1)";
        $this->executeInstallerSql($sql);

        $sql = "SELECT configuration_group_id FROM " . TABLE_CONFIGURATION_GROUP . " WHERE configuration_group_title = '$config_group_title' LIMIT 1";
        $result = $this->executeInstallerSelectQuery($sql);
        $cgi = (int)$result->fields['configuration_group_id'];

        if (empty($sort_order)) {
            $sql = "UPDATE " . TABLE_CONFIGURATION_GROUP . " SET sort_order = $cgi WHERE configuration_group_id = $cgi LIMIT 1";
            $this->executeInstallerSql($sql);
        }

        return $cgi;
    }

    /**
     * @since ZC v2.0.1
     */
    protected function addConfigurationGroup(array $properties): int
    {
        $exists = $this->getConfigurationKeyDetails($this->dbConn->prepare_input($properties['configuration_group_title']));
        if ($exists !== false) {
            return (int)$exists['configuration_group_id'];
        }

        $fields = [
            'configuration_group_title', // varchar(64)
            'configuration_group_description', // varchar(255)
            'sort_order', // int (will be made to match auto-increment id if not specified)
            'visible', // 0/1 default '1'
        ];

        $sql_data_array = [];
        foreach ($fields as $field) {
            if (isset($properties[$field])) {
                $type = 'string';
                if (in_array($field, ['sort_order', 'visible'])) {
                    $type = 'integer';
                }
                $sql_data_array[] = ['fieldName' => $field, 'value' => $properties[$field], 'type' => $type];
            }
        }

        $this->executeInstallerDbPerform(TABLE_CONFIGURATION_GROUP, $sql_data_array);
        $insert_id = $this->dbConn->insert_ID();

        // update array for subsequent logging
        $sql_data_array[] = ['fieldName' => 'configuration_group_id', 'value' => $insert_id, 'type' => 'integer'];

        // manually set sort order if none was provided:
        if (empty($properties['sort_order'])) {
            $sql = "UPDATE " . TABLE_CONFIGURATION_GROUP . " SET sort_order = $insert_id WHERE configuration_group_id = $insert_id LIMIT 1";
            $this->executeInstallerSql($sql);
            $sql_data_array[] = ['fieldName' => 'sort_order', 'value' => $insert_id, 'type' => 'integer'];
        }

        zen_record_admin_activity('Configuration Group added: ' . print_r($sql_data_array, true), 'warning');

        return $insert_id;
    }

    /**
     * @since ZC v2.0.1
     */
    protected function updateConfigurationGroup(int $group_id, array $properties): int
    {
        $fields = [
            'configuration_group_title', // varchar(64) NOT NULL default ''
            'configuration_group_description', // varchar(255) NOT NULL default ''
            'sort_order', // int(5) default NULL
            'visible', // int(1) default '1'
        ];

        $sql_data_array = [];
        foreach ($fields as $field) {
            if (isset($properties[$field])) {
                $type = 'string';
                if (in_array($field, ['sort_order', 'visible'])) {
                    $type = 'integer';
                }
                $sql_data_array[] = ['fieldName' => $field, 'value' => $properties[$field], 'type' => $type];
            }
        }

        $this->executeInstallerDbPerform(TABLE_CONFIGURATION_GROUP, $sql_data_array, 'UPDATE', "configuration_group_id = " . (int)$group_id);
        $rows = $this->dbConn->affectedRows();

        $sql_data_array[] = ['fieldName' => 'configuration_group_id', 'value' => $group_id, 'type' => 'integer'];
        zen_record_admin_activity('Updated configuration group: ' . print_r($sql_data_array, true) . ", $rows rows affected.", 'warning');

        return $rows;
    }

    /**
     * @since ZC v2.0.1
     */
    protected function deleteConfigurationGroup(int|string $group, bool $cascadeDeleteKeysToo = false): int
    {
        $rows = 0;

        $sql = "SELECT * FROM " . TABLE_CONFIGURATION_GROUP;
        if (is_numeric($group)) {
            $sql .= " WHERE configuration_group_id = " . (int)$group;
        } else {
            $sql .= " WHERE configuration_group_title = '" . $this->dbConn->prepare_input($group) . "'";
        }
        $result = $this->executeInstallerSelectQuery($sql);

        $cgi = (int)($result->fields['configuration_group_id'] ?? 0);

        if ($cascadeDeleteKeysToo) {
            $sql = "DELETE FROM " . TABLE_CONFIGURATION . " WHERE configuration_group_id = $cgi";
            $this->executeInstallerSql($sql);
            $rows += $this->dbConn->affectedRows();
        }

        $sql = "DELETE FROM " . TABLE_CONFIGURATION_GROUP . " WHERE configuration_group_id = " . (int)$cgi;
        $this->executeInstallerSql($sql);
        $rows += $this->dbConn->affectedRows();

        zen_record_admin_activity("Deleted configuration group ID: '$group'; $rows rows affected.", 'warning');

        return $rows;
    }

    /**
     * @since ZC v2.0.1
     */
    protected function getConfigurationGroupDetails(int|string $group, bool $only_check_existence = false): array|bool
    {
        $sql = "SELECT * FROM " . TABLE_CONFIGURATION_GROUP;
        if (is_numeric($group)) {
            $sql .= " WHERE configuration_group_id = " . (int)$group;
        } else {
            $sql .= " WHERE configuration_group_title = '" . $this->dbConn->prepare_input($group) . "'";
        }

        $result = $this->executeInstallerSelectQuery($sql);

        // false if not found, or if existence-check fails
        if ($only_check_existence || $result->EOF) {
            return !$result->EOF;
        }

        return $result->fields;
    }

    /**
     * @since ZC v2.1.0
     */
    protected function executeInstallerSelectQuery(string $sql, ?int $limit = null): bool|queryFactoryResult
    {
        $this->dbConn->dieOnErrors = false;
        $result = $this->dbConn->Execute($sql, $limit);

        if ($this->dbConn->error_number !== 0) {
            $this->errorContainer->addError(0, $this->dbConn->error_text, true, PLUGIN_INSTALL_SQL_FAILURE);
            return false;
        }

        $this->dbConn->dieOnErrors = true;
        return $result;
    }

    /**
     * @since ZC v2.1.0
     */
    protected function executeInstallerDbPerform(string $table, array $sql_data_array, $performType = 'INSERT', string $whereCondition = '', $debug = false): bool
    {
        $this->dbConn->dieOnErrors = false;
        $this->dbConn->perform($table, $sql_data_array, $performType, $whereCondition, $debug);

        if ($this->dbConn->error_number !== 0) {
            $this->errorContainer->addError(0, $this->dbConn->error_text, true, PLUGIN_INSTALL_SQL_FAILURE);
            return false;
        }
        $this->dbConn->dieOnErrors = true;
        return true;
    }

    // -----
    // This method provides the means to update various database fields
    // that are managed by core Zen Cart processes on the update of an encapsulated
    // plugin.
    //
    /**
     * @since ZC v2.2.0
     */
    private function updateZenCoreDbFields(string $oldVersion): void
    {
        // -----
        // Update any layout_boxes table entries that reference the current
        // plugin, ensuring that the 'plugin_details' field contains the updated
        // plugin version number.
        //
        $layoutBoxRepository = new LayoutBoxRepository($this->dbConn);
        $layoutBoxRepository->updatePluginDetailsByPrefix($this->pluginKey, $this->version);
    }

    // -----
    // This method provides the means to update various database fields
    // that are managed by core Zen Cart processes on the uninstall of an encapsulated
    // plugin.
    //
    /**
     * @since ZC v2.2.0
     */
    private function uninstallZenCoreDbFields(): void
    {
        // -----
        // Remove any entries in the layout_boxes table that reference this now
        // uninstalled plugin.
        //
        $layoutBoxRepository = new LayoutBoxRepository($this->dbConn);
        $layoutBoxRepository->deleteByPluginDetailsPrefix($this->pluginKey);

        // -----
        // If a plugin includes order_total, payment or shipping modules, any
        // modules that are currently "installed" must be removed from the
        // respective configuration setting (set by the admin's Modules processing)
        // or various PHP errors/warnings could occur.
        //
        zen_update_modules_cache();
    }
}
