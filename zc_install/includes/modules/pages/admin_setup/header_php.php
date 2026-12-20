<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 * @version $Id: Ian Wilson 2026 Dec 06 Modified in v2.2.3 $
 */

// remove any stale progress-meter artifacts
if (file_exists(zcDatabaseInstaller::$initialProgressMeterFilename)) {
    unlink(zcDatabaseInstaller::$initialProgressMeterFilename);
}

$changedDir = (bool)($_POST['changedDir'] ?? false);
$adminDir = $_POST['adminDir'] ?? 'admin';
$adminNewDir = $_POST['adminNewDir'] ?? 'admin';

if (defined('DEVELOPER_MODE') && DEVELOPER_MODE === true) {
    $admin_password = 'developer1';
} else {
    $admin_password = zen_create_PADSS_password();
}

if (isset($_POST['upgrade_mode']) && $_POST['upgrade_mode'] === 'yes') {
    $isUpgrade = true;
} elseif (isset($_POST['http_server_catalog'])) {
    $isUpgrade = false;
    require DIR_FS_INSTALL . 'includes/classes/class.zcConfigureFileWriter.php';
    $result = new zcConfigureFileWriter($_POST, true);

    $errors = $result->errors;
}
