<?php

/**
 * ajaxDeleteInstallDirectory.php
 *
 * Deletes zc_install directly on non-Windows hosts or prepares an external
 * one-shot cleanup script on Windows so zc_install is removed from outside itself.
 *
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 * @version $Id: ZenExpert 2026-12-14 Modified in v2.3.0 $
 */
define('IS_ADMIN_FLAG', false);
define('DIR_FS_INSTALL', __DIR__ . '/');
define('DIR_FS_ROOT', realpath(__DIR__ . '/../') . '/');

require DIR_FS_INSTALL . 'includes/application_top.php';

header('Content-Type: application/json; charset=utf-8');

if (strtoupper($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'error' => true,
        'errorMessage' => TEXT_COMPLETION_INSTALLATION_DIRECTORY_DELETE_FAILED,
    ]);
    exit;
}

$nonce = (string)($_POST['nonce'] ?? '');
if (!zc_install_is_delete_request_authorized($nonce)) {
    http_response_code(403);
    echo json_encode([
        'error' => true,
        'errorMessage' => TEXT_COMPLETION_INSTALLATION_DIRECTORY_DELETE_FAILED,
    ]);
    exit;
}

$result = zc_install_prepare_install_directory_cleanup();

if (!empty($result['deleted'])) {
    unset($_SESSION[ZC_INSTALL_DELETE_AUTH_SESSION_KEY]);
    echo json_encode([
        'error' => false,
        'deleted' => true,
        'message' => TEXT_COMPLETION_INSTALLATION_DIRECTORY_DELETED,
    ]);
    exit;
}

if (!empty($result['error'])) {
    echo json_encode([
        'error' => true,
        'errorMessage' => $result['errorMessage'] ?? TEXT_COMPLETION_INSTALLATION_DIRECTORY_DELETE_FAILED,
    ]);
    exit;
}

echo json_encode([
    'error' => false,
    'cleanupUrl' => $result['cleanupUrl'],
    'token' => $result['token'],
    'message' => TEXT_COMPLETION_INSTALLATION_DIRECTORY_DELETED,
]);
