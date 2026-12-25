<?php
/**
 * @copyright Copyright 2003-2025 Zen Cart Development Team
 * @copyright Portions Copyright 2003 osCommerce
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 * @version $Id: DrByte 2025 Oct 25 Modified in v2.2.0 $
 */

use Zencart\Filters\FilterFactory;
use Zencart\Filters\FilterManager;
use Zencart\PluginManager\PluginManager;
use Zencart\PluginSupport\Installer;
use Zencart\PluginSupport\InstallerFactory;
use Zencart\PluginSupport\PluginErrorContainer;
use Zencart\PluginSupport\PluginStatus;
use Zencart\PluginSupport\ScriptedInstallerFactory;
use Zencart\PluginSupport\SqlPatchInstaller;
use Zencart\ViewBuilders\DerivedItemsManager;
use Zencart\ViewBuilders\PluginManagerController;
use Zencart\ViewBuilders\PluginManagerDataSource;
use Zencart\ViewBuilders\SimpleDataFormatter;

/* @var PluginManager $pluginManager */
/* @var queryFactory $db */
/* @var messageStack $messageStack */

require 'includes/application_top.php';
$pluginManager->inspectAndUpdate();

// These next few classes are only needed by the plugin manager
$errorContainer = new PluginErrorContainer();
$pluginInstaller = new Installer(new SqlPatchInstaller($db, $errorContainer), new ScriptedInstallerFactory($db, $errorContainer), $errorContainer);
$installerFactory = new InstallerFactory($db, $pluginInstaller, $errorContainer);

// define the table definition. Just using an array here, but could have used the fluent interface
$tableDefinition = [
    'colKey' => 'unique_key',
    'maxRowCount' => 999,
    'defaultRowAction' => '',
    'columns' => [
        'name' => [
            'title' => TABLE_HEADING_NAME,
            'derivedItem' => [
                'type' => 'local',
                'method' => 'getLanguageTranslationForName',
            ],
            'class' => '',
        ],
        'version' => ['title' => TABLE_HEADING_VERSION_INSTALLED],
        'filespace' => [
            'title' => TABLE_HEADING_FILE_SPACE,
            'derivedItem' => [
                'type' => 'local',
                'method' => 'getPluginFileSize',
            ],
            'class' => '',
        ],
        'unique_key' => ['title' => TABLE_HEADING_KEY],
        'status' => [
            'title' => TABLE_HEADING_STATUS,
            'derivedItem' => [
                'type' => 'closure',
                'method' => static function(
                    $tableRow,
                    string $colName,
                    array $_columnInfo
                ) use ($pluginManager): string {
                    if ($pluginManager->isUpgradeAvailable(
                        (string)$tableRow['unique_key'],
                        (string)$tableRow['version']
                    )) {
                        // Link the icon to this plugin's row, landing on its "Upgrade Available" button
                        // (the template moves focus there). Without the link, a click on the icon only
                        // selects the row, and the button may be out of view in the side panel.
                        return '<a href="'
                            . zen_href_link(
                                FILENAME_PLUGIN_MANAGER,
                                'page=' . (int)($_GET['page'] ?? 1) . '&colKey=' . urlencode((string)$tableRow['unique_key'])
                            )
                            . '#pluginUpgradeAvailable" onclick="event.stopPropagation();" aria-label="' . TEXT_UPGRADE_AVAILABLE . '">'
                            . zen_icon('status-upgrade', TEXT_UPGRADE_AVAILABLE)
                            . '</a>';
                    }

                    return match ($tableRow[$colName]) {
                        PluginStatus::ENABLED => zen_icon('status-green'),
                        PluginStatus::DISABLED => zen_icon('status-yellow'),
                        default => zen_icon('status-red'),
                    };
                },
            ],
            'class' => static function($value) {
                return match ($value) {
                    PluginStatus::ENABLED => 'status-enabled',
                    PluginStatus::DISABLED => 'status-disabled',
                    default => 'status-not-installed',
                };
            }
        ],
    ],
];

// Instantiate the table definition DTO
$table = new \Zencart\ViewBuilders\TableViewDefinition($tableDefinition);

// the datasource for building the initial query
$dataSource = new PluginManagerDataSource($table);
$query = $dataSource->processRequest($sanitizedRequest);

// Define filters for this view. If there were no filters we could skip this and the other calls to filterManager
$filterDefinitions = [
    [
        'type' => 'selectWhere',
        'field' => 'status',
        'label' => TEXT_LABEL_STATUS,
        'source' => 'options',
        'selectName' => 'plugin_status',
        'auto' => true,
        'options' => [
            '*' => TEXT_ALL_STATUSES,
            (string)PluginStatus::NOT_INSTALLED => TEXT_NOT_INSTALLED,
            (string)PluginStatus::ENABLED => TEXT_INSTALLED_ENABLED,
            (string)PluginStatus::DISABLED => TEXT_INSTALLED_DISABLED,
        ],
    ],
];

// filter manager changes the query based on defined filters
$filterManager = new FilterManager($filterDefinitions, new FilterFactory());
$filterManager->build();
$query = $filterManager->processRequest($sanitizedRequest, $query);

// process the query now, and get the query results to pass to the formatter
$queryResults = $dataSource->processQuery($query);

//the simple formatter returns data that can be used for a simple html page
$formatter = new SimpleDataFormatter($sanitizedRequest, $table, $queryResults, new DerivedItemsManager());

// finally get a controller to respond to requests and build infoboxes etc
$tableController = new PluginManagerController($sanitizedRequest, $messageStack, $table, $formatter);
$tableController->init($pluginManager, $installerFactory);
$tableController->processRequest();

// caution about any enabled plugin that has a newer version directory under zc_plugins/<unique_key>/
foreach ($pluginManager->getInstalledPlugins() as $plugin) {
    $newerVersions = $pluginManager->getVersionsForUpgrade($plugin['unique_key'], $plugin['version']);
    if ($newerVersions === []) {
        continue;
    }
    usort($newerVersions, 'version_compare');
    $messageStack->add(
        sprintf(
            TEXT_CAUTION_PLUGIN_UPGRADE_AVAILABLE,
            zen_output_string_protected((string)zen_lookup_admin_menu_language_override('plugin_name', $plugin['unique_key'], $plugin['name'])),
            zen_output_string_protected((string)$plugin['version']),
            zen_output_string_protected((string)end($newerVersions))
        ),
        'caution'
    );
}

?>
<!doctype html>
<html <?= HTML_PARAMS ?>>
<head>
<?php require DIR_WS_INCLUDES . 'admin_html_head.php'; ?>
      <style>
          .w-20 {width: 20%}
          .w-15 {width: 15%}
          .w-10 {width: 10%}
          .w-5 {width: 5%}
      </style>
</head>
<body>
<!-- header //-->
<?php require DIR_WS_INCLUDES . 'header.php'; ?>
<!-- header_eof //-->

<!-- body //-->
<?php require 'includes/templates/plugin_manager.php'; ?>
<!-- body_eof //-->

<!-- footer //-->
<?php require DIR_WS_INCLUDES . 'footer.php'; ?>
<!-- footer_eof //-->
</body>
</html>
<?php require DIR_WS_INCLUDES . 'application_bottom.php'; ?>
