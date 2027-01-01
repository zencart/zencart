<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @copyright Portions Copyright 2003 osCommerce
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 * @version $Id: lat9 2026 Mar 17 Modified in v2.2.1 $
*/
$define = [
    'HEADING_TITLE' => 'Plugin Manager',

    'ERROR_CANT_REMOVE_DIR' => 'Unable to remove  directory: %s',
    'ERROR_INVALID_SYNTAX' => 'The table cannot be identified as syntax is invalid in: ',
    'ERROR_NOT_FOUND_IN_SQL_FUNCTIONS_MAP' => 'Check your SQL statement. A SQL function map cannot be found for : ',
    'ERROR_PLUGIN_MINIMUM_ZC_VERSION' => 'This plugin requires Zen Cart v%1$s or later; this site is running v%2$s.',
    'ERROR_PLUGIN_MINIMUM_ZC_VERSION_INVALID' => 'This plugin declares an invalid minimum Zen Cart version (%s), so it cannot be installed. Please contact the plugin author.',
    'ERROR_REMOVE_FILES_CANT_DELETE' => 'Unable to remove file: %s',
    'ERROR_REMOVE_FILES_CONTEXT' => 'Invalid context supplied (%s), it must be either "catalog" or "admin".',
    'ERROR_SQL_PATCH' => 'Error while processing SQL install. ',
    'ERROR_UNKNOWN_FAILURE' => 'The plugin denied the %s action, but did not provide a message indicating the reason.',
        'ERROR_UNKNOWN_FAILURE_DISABLE' => 'disable',
        'ERROR_UNKNOWN_FAILURE_ENABLE' => 'enable',
        'ERROR_UNKNOWN_FAILURE_INSTALL' => 'install',
        'ERROR_UNKNOWN_FAILURE_UNINSTALL' => 'un-install',
        'ERROR_UNKNOWN_FAILURE_UPGRADE' => 'upgrade',

    'TABLE_HEADING_FILE_SPACE' => 'File Space',
    'TABLE_HEADING_KEY' => 'Plugin Key',
    'TABLE_HEADING_NAME' => 'Name',
    'TABLE_HEADING_VERSION_INSTALLED' => 'Version',

    'TEXT_ALL_STATUSES' => 'All',
    'TEXT_CLEANUP' => 'Clean Up',
    'TEXT_CLEANUP_ERROR' => 'Please check file permissions. Some Directories not removed',
    'TEXT_CLEANUP_SUCCESS' => 'Directories successfully removed',
    'TEXT_CONFIRM' => 'Confirm',
    'TEXT_CONFIRM_DISABLE' => 'Are you sure you want to disable this plugin?',
    'TEXT_CONFIRM_ENABLE' => 'Are you sure you want to enable this plugin?',
    'TEXT_CONFIRM_UNINSTALL' => 'Are you sure you want to uninstall this plugin?',
    'TEXT_CONFIRM_UPGRADE' => 'Are you sure you want to upgrade this plugin?',
    'TEXT_DISABLE' => 'Disable',
    'TEXT_DISABLE_SUCCESS' => 'Plugin disabled successfully',
    'TEXT_ENABLE' => 'Enable',
    'TEXT_ENABLE_SUCCESS' => 'Plugin enabled successfully',
    'TEXT_INFO_CLEANUP' => 'Remove unwanted plugin version directories',
    'TEXT_INFO_CONFIRM_CLEAN' => 'Confirm version directories to clean/remove',
    'TEXT_INFO_DESCRIPTION' => '<strong>Plugin Description:</strong>',
    'TEXT_INFO_SELECT_CLEAN' => 'Select versions you want to remove',
    'TEXT_INFO_UPGRADE' => 'Please select the version you want to upgrade to.',
    'TEXT_INFO_UPGRADE_CONFIRM' => 'Upgrade version %s',
    'TEXT_INFO_UPGRADE_WARNING' => '',
    'TEXT_INSTALL' => 'Install',
    'TEXT_INSTALL_SUCCESS' => 'Plugin installed successfully',
    'TEXT_INSTALLED_DISABLED' => 'Installed (Disabled)',
    'TEXT_INSTALLED_ENABLED' => 'Installed (Enabled)',
    'TEXT_LABEL_STATUS' => 'Status: ',
    'TEXT_NEW_PLUGIN_DOWNLOAD_AVAILABLE' => 'A newer version %1$s is available to download from the <a target="_blank" rel="noreferrer" href="https://www.zen-cart.com/downloads.php?do=file&id=%2$s">plugin library</a>',
    'TEXT_NOT_INSTALLED' => 'Not Installed',
    'TEXT_PLUGIN_AUTHOR' => '<strong>Author:</strong> %s',
    'TEXT_PLUGIN_DOWNLOAD_PAGE' => '<a target="_blank" rel="noreferrer" href="https://www.zen-cart.com/downloads.php?do=file&id=%s">Plugin Download Page</a>',
    'TEXT_UNINSTALL' => 'Un-Install',
    'TEXT_UNINSTALL_SUCCESS' => 'Plugin un-installed successfully',
    'TEXT_UPGRADE' => 'Upgrade',
    'TEXT_UPGRADE_AVAILABLE' => 'Upgrade Available',
    'TEXT_CAUTION_PLUGIN_UPGRADE_AVAILABLE' => '%1$s: version %2$s is installed, but version %3$s is present in its plugin folder. Select the plugin and click <strong>Upgrade Available</strong> to upgrade it.',
    'TEXT_UPGRADE_SUCCESS' => 'Plugin upgraded successfully',
    'TEXT_VERSION_INSTALLED' => '<strong>Version Installed:</strong> %s',

    'WARNING_NONENCAPSULATED_REMOVAL' => '<b>Note:</b> Installing this plugin will result in files provided by a non-encapsulated version (if present) being <b>permanently</b> removed!',
    'WARNING_TEMPLATE_IS_ACTIVE' => 'This plugin contains a template that is currently selected by the <a href="%1$s">%2$s</a> tool. Uninstalling the plugin prior to selecting a different template will have unwanted consequences!',
    'WARNING_TEMPLATE_IS_ACTIVE_PARENT' => 'This plugin contains a template that is the <em>parent</em> of one or more templates that are currently selected by the <a href="%1$s">%2$s</a> tool. Uninstalling the plugin prior to selecting a different template will have unwanted consequences!',
];

return $define;
