<?php
/**
 * ajaxLoadUpdatesSql.php
 * @copyright Copyright 2003-2024 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 * @version $Id: Zcwilt 2024 Jan 20 Modified in v2.0.0-alpha1 $
 */
define('IS_ADMIN_FLAG', false);
define('DIR_FS_INSTALL', __DIR__ . '/');
define('DIR_FS_ROOT', realpath(__DIR__ . '/../') . '/');

require(DIR_FS_INSTALL . 'includes/application_top.php');

// load $versionArray details:
$versionArray = require DIR_FS_INSTALL . 'includes/version_upgrades.php';

$error = false;
$errorList = [];
$db_type = 'mysql';
$postedVersion = sanitize_version($_POST['version'] ?? '');
$updateVersion = str_replace(['version-', '_'], ['', '.'], $postedVersion);
$versionInfo = $versionArray[$updateVersion] ?? null;
$upgradeAuthNonce = $_POST['upgradeAuthNonce'] ?? '';

if (
    !is_string($upgradeAuthNonce)
    || !zc_install_start_installer_session()
    || !zc_install_is_upgrade_request_authorized($upgradeAuthNonce, $updateVersion)
    || !is_array($versionInfo)
) {
    $error = true;
    $errorList[] = TEXT_ERROR_UPGRADE_NOT_AUTHORIZED;
}

if ($error) {
    echo json_encode(['error' => $error, 'version' => $updateVersion, 'errorList' => $errorList]);
    die();
}

$systemChecker = new systemChecker();
$dbVersion = $systemChecker->findCurrentDbVersion();

if ($versionInfo['required'] !== $dbVersion) {
    $error = true;
    if (empty($versionInfo['required'])) {
        $versionInfo['required'] = '[ ERROR: NOT READY FOR UPGRADES YET. NOTIFY DEV TEAM!] ';
    }
    $errorList[] = sprintf(TEXT_COULD_NOT_UPDATE_BECAUSE_ANOTHER_VERSION_REQUIRED, $updateVersion, $dbVersion, $versionInfo['required']);
}
if ($error) {
    echo json_encode(['error' => $error, 'version' => $updateVersion, 'errorList' => $errorList]);
    die();
}

require_once(DIR_FS_INSTALL . 'includes/classes/class.zcDatabaseInstaller.php');

$file = DIR_FS_INSTALL . 'sql/updates/' . $db_type . '_upgrade_zencart_' . str_replace('.', '', $updateVersion) . '.sql';
$options = $systemChecker->getDbConfigOptions();
$dbInstaller = new zcDatabaseInstaller($options);
$extendedOptions = [
    'doJsonProgressLogging' => true,
    'doJsonProgressLoggingFileName' => DEBUG_LOG_FOLDER . '/progress.json',
    'id' => 'main',
    'message' => sprintf(TEXT_UPGRADING_TO_VERSION, $updateVersion),
];
$result = $dbInstaller->getConnection();
$errDates = $dbInstaller->runZeroDateSql($options);
$errorUpg = $dbInstaller->parseSqlFile($file, $extendedOptions);
if ($error) {
    echo json_encode(['error' => $error, 'version' => $updateVersion, 'errorList' => $errorList]);
    die();
}

// Plugins
$pluginsfolder = DIR_FS_INSTALL . 'sql/plugins/updates/';
// get all *.sql files in alpha order
$sql_files = glob($pluginsfolder . '*.sql');
if ($sql_files !== false) {
    foreach ($sql_files as $file) {
        $extendedOptions = [
            'doJsonProgressLogging' => true,
            'doJsonProgressLoggingFileName' => DEBUG_LOG_FOLDER . '/progress.json',
            'id' => 'main',
            'message' => TEXT_LOADING_PLUGIN_UPGRADES . ' ' . $file,
        ];
        logDetails('processing file ' . $file);
        $errorUpg = $dbInstaller->parseSqlFile($file, $extendedOptions);
    }
}

echo json_encode(['error' => $error, 'version' => $updateVersion, 'errorList' => $errorList]);

function sanitize_version($version): string
{
    if (!is_scalar($version)) {
        return '';
    }

    return preg_replace('/[^a-zA-Z0-9_-]/', '', (string)$version);
}
