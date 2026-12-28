<?php

/**
 * ajaxGetHelpText.php
 * @copyright Copyright 2003-2024 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 * @version $Id: DrByte 2024 Aug 11 Modified in v2.1.0-alpha2 $
 */
define('IS_ADMIN_FLAG', false);
define('DIR_FS_INSTALL', __DIR__ . '/');
define('DIR_FS_ROOT', realpath(__DIR__ . '/../') . '/');

require DIR_FS_INSTALL . 'includes/application_top.php';

/**
 * Both keys are always present in the response: the caller's success handler reads
 * data.title and data.text unconditionally, and has no error handler to fall back on.
 */
$content = '';
$title = '';

if (isset($_POST['id']) && is_string($_POST['id'])) {
    $result = strtoupper(str_replace('helpId', '', zen_output_string_protected($_POST['id'])));
    $contentKey = "TEXT_HELP_CONTENT_" . $result;
    $titleKey = "TEXT_HELP_TITLE_" . $result;
    /**
     * The help id arrives from the request, so the constants it names may not exist.
     * constant() on an undefined name is a fatal in PHP 8, which would return a 500
     * in place of the JSON the caller expects.
     */
    if (defined($contentKey)) {
        $content = "<p>" . constant($contentKey) . "</p>";
    }
    if (defined($titleKey)) {
        $title = constant($titleKey);
    }
}

echo json_encode(['text' => $content, 'title' => $title]);
