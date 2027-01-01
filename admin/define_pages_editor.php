<?php

/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @copyright Portions Copyright 2003 osCommerce
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 * @version $Id: DrByte 2025 Dec 03 Modified in v2.2.1 $
 */
use Zencart\FileSystem\FileSystem;
use Zencart\ResourceLoaders\HtmlIncludesFinder;

require 'includes/application_top.php';

/**
 * To treat certain pages as raw-html-only (no rich-text editor, ever, on those pages), enter those page names here
 * @array $no_html_editor_on_these_pages - Array of page-name strings. Eg: ['define_main_page.php','define_shopping_cart.php']
 */
$no_html_editor_on_these_pages = [
    // 'define_main_page.php',
    // 'define_shopping_cart.php'
];

zen_define_default('TEXT_FULLSCREEN', 'Full Screen');

$action = $_GET['action'] ?? '';
$selected_page = (int)($_GET['define_it'] ?? -1);

// Safeguard.
if (isset($_GET['filename'])) {
    $_GET['filename'] = basename($_GET['filename']);
}
$file = '';

// Build dropdown for define pages.
$htmlIncludesFinder = new HtmlIncludesFinder(new FileSystem(), $installedPlugins, $_SESSION['language'], $template_dir);
$define_file_names = $htmlIncludesFinder->findAll();

/**
 * Edits are always saved to the active template's override directory, no matter where the
 * content was loaded from (base directory, parent template, plugin or fallback language).
 */
$override_directory = DIR_FS_CATALOG_LANGUAGES . $_SESSION['language'] . '/html_includes/' . $template_dir . '/';

$check_directory = [];
$za_lookup = [];
$za_lookup[-1] = ['id' => -1, 'text' => TEXT_INFO_SELECT_FILE];
$filenames = array_keys($define_file_names);
sort($filenames);
$i = 0;
foreach ($filenames as $next_file) {
    if (str_starts_with($next_file, 'bak')) {
        continue;
    }
    $za_lookup[$i] = ['id' => $i, 'text' => $next_file];
    $i++;
}

switch ($action) {
    case 'set_editor':
        // Reset will be done by init_html_editor.php. Here we simply redirect to refresh the page properly.
        zen_redirect(zen_href_link(FILENAME_DEFINE_PAGES_EDITOR));
        break;
    case 'save':
        if (!empty($_GET['lngdir']) && !empty($_GET['filename'])) {
            // Backup copies aren't offered for editing, so don't accept them here either.
            if (isset($define_file_names[$_GET['filename']]) && !str_starts_with($_GET['filename'], 'bak')) {
                $file = $override_directory . $_GET['filename'];
                $relative_file = str_replace(DIR_FS_CATALOG, '', $file);
                if (!is_dir($override_directory)) {
                    @mkdir($override_directory, 0755, true);
                }

                /**
                 * Write to a temporary file and move it into place only once it is complete, so a failed
                 * save never touches the live file. The leading dot keeps it out of the list of define pages.
                 */
                $file_contents = $_POST['file_contents'] ?? '';
                $temp_file = $override_directory . '.' . $_GET['filename'] . '.' . bin2hex(random_bytes(8)) . '.tmp';
                // A short write (e.g. disk full) returns a positive count, so compare the bytes written.
                $saved = @file_put_contents($temp_file, $file_contents) === strlen($file_contents);
                if ($saved && is_file($file)) {
                    $bak_file = $override_directory . 'bak' . $_GET['filename'];
                    if (is_file($bak_file)) {
                        @unlink($bak_file);
                    }
                    @chmod($temp_file, fileperms($file) & 0777);
                    $saved = @copy($file, $bak_file);
                }
                $saved = $saved && @rename($temp_file, $file);
                if (!$saved) {
                    if (is_file($temp_file)) {
                        @unlink($temp_file);
                    }
                    $messageStack->add_session(sprintf(ERROR_FILE_NOT_WRITEABLE, $relative_file), 'error');
                } else {
                    zen_record_admin_activity('Define-Page-Editor was used to save changes to file ' . $relative_file, 'info');
                    $messageStack->add_session(sprintf(SUCCESS_FILE_SAVED_SUCCESSFULLY, $relative_file), 'success');
                }
            }
            zen_redirect(zen_href_link(FILENAME_DEFINE_PAGES_EDITOR));
        }
        break;
    case 'edit':
            if ($selected_page === -1 || !isset($za_lookup[$selected_page])) {
                $action = '';
            } else {
                $_GET['filename'] = $za_lookup[$selected_page]['text'];
                $file = zen_get_file_directory(DIR_FS_CATALOG_LANGUAGES . $_SESSION['language'] . '/html_includes/', $_GET['filename'] ?? '', 'false');
            }
        break;
}

?>
<!doctype html>
<html <?= HTML_PARAMS ?>>
<head>
    <?php require DIR_WS_INCLUDES . 'admin_html_head.php'; ?>
    <?php
    if ($editor_handler !== '') {
        include $editor_handler;
    }
    ?>
</head>
<body>
<!-- header //-->
<?php require DIR_WS_INCLUDES . 'header.php'; ?>
<!-- header_eof //-->

<!-- body //-->
<div class="container-fluid">
    <h1><?= HEADING_TITLE . '&nbsp;' . $_SESSION['language'] . '&nbsp;/&nbsp;' . $template_dir ?></h1>
    <div class="row">
        <div class="col-sm-4 col-md-4">
            <?php
            echo zen_draw_form('choose_file', FILENAME_DEFINE_PAGES_EDITOR, '', 'get');
            echo zen_draw_pull_down_menu('define_it', $za_lookup, (string)$selected_page, 'onchange="this.form.submit();" class="form-control"');
            echo zen_hide_session_id();
            echo zen_draw_hidden_field('action', 'edit');
            echo '</form>';
            ?>
        </div>
        <div class="col-sm-5 col-md-6">&nbsp;</div>
        <div class="col-sm-3 col-md-2" style="margin-top: -15px;">
            <?php
            // toggle switch for editor
            echo zen_draw_form('set_editor_form', FILENAME_DEFINE_PAGES_EDITOR, '', 'get', 'class="form-horizontal"');
            echo zen_draw_label(TEXT_EDITOR_INFO, 'reset_editor', 'class="control-label"');
            echo zen_draw_pull_down_menu('reset_editor', $editors_pulldown, $current_editor_key, 'onChange="this.form.submit();" class="form-control"');
            echo zen_draw_hidden_field('action', 'set_editor');
            echo zen_hide_session_id();
            echo '</form>';
            ?>
        </div>
    </div>
    <?php
    // show editor
    if (isset($_GET['filename'])) {
        ?>
        <?php
        if ($_SESSION['language'] && $_GET['filename']) {
            $relative_file = $file;
            $file = DIR_FS_CATALOG . $relative_file;
            if (is_file($file)) {
                $file_contents = file_get_contents($file);

                $override_file = $override_directory . $_GET['filename'];
                $relative_override_file = str_replace(DIR_FS_CATALOG, '', $override_file);
                $is_new_override = !is_file($override_file);

                // Saving adds files to the override directory. If it doesn't exist yet, check its closest existing parent.
                $directory_check = rtrim($override_directory, '/');
                while (!file_exists($directory_check) && $directory_check !== dirname($directory_check)) {
                    $directory_check = dirname($directory_check);
                }

                $file_writeable = true;
                $directory_writeable = is_writable($directory_check);
                if (!$directory_writeable || (!$is_new_override && !is_writable($override_file))) {
                    $file_writeable = false;
                    $not_writeable = $directory_writeable ? $relative_override_file : str_replace(DIR_FS_CATALOG, '', $directory_check . '/');
                    $messageStack->reset();
                    $messageStack->add(sprintf(ERROR_FILE_NOT_WRITEABLE, $not_writeable), 'error');
                    echo $messageStack->output();
                }

                $editorCSSClass = 'editorHook';
                if (in_array($_GET['filename'], $no_html_editor_on_these_pages, true) || str_starts_with($file_contents, '<?php')) {
                    $editorCSSClass = 'noEditor';
                }
                $fullscreenButtonStyle = ($current_editor_key !== $plain_editor_key && $editorCSSClass !== 'noEditor') ? ' style="display:none"' : '';
                ?>
                <div class="row">
                    <div class="col-sm-6">
                        <strong><?= TEXT_INFO_CAUTION . '<br><br>' . TEXT_INFO_EDITING . '<br>' . $relative_file . '<br>' ?></strong>
                        <?php
                        if ($is_new_override && $file_writeable) {
                            ?>
                            <p><?= sprintf(TEXT_INFO_OVERRIDE_WILL_BE_CREATED, $relative_override_file) ?></p>
                            <?php
                        }
                        ?>
                    </div>
                    <div class="col-sm-6 text-left">
                        <button type="button" id="fullscreen-toggle" class="btn btn-default" title="<?= TEXT_FULLSCREEN ?>" aria-label="<?= TEXT_FULLSCREEN ?>"<?= $fullscreenButtonStyle ?>>
                            <?= zen_icon('maximize', hidden: true) ?>
                        </button>
                    </div>
                </div>
                <div class="row">
                    <?= zen_draw_form('page_editor', FILENAME_DEFINE_PAGES_EDITOR, 'lngdir=' . $_SESSION['language'] . '&filename=' . $_GET['filename'] . '&action=save', 'post', 'id="editing_form"') ?>
                    <div class="col-sm-6"><?= zen_draw_textarea_field(
                            'file_contents',
                            'soft',
                            '',
                            '30',
                            htmlspecialchars($file_contents, ENT_COMPAT, CHARSET, true),
                            (($file_writeable) ? '' : 'readonly')
                            . ' class="' . $editorCSSClass . ' form-control" id="file_contents_editor"'
                        ) ?>
                    </div>
                    <div class="col-sm-6">&nbsp;</div>
                    <div class="col-sm-12 py-4"></div>
                    <div class="col-sm-6 text-right">
                        <?php
                        if ($file_writeable) {
                            ?>
                            <button type="submit" class="btn btn-primary"><?= IMAGE_SAVE ?></button>
                            <a href="<?= zen_href_link(FILENAME_DEFINE_PAGES_EDITOR, 'define_it=' . $selected_page . '&action=edit') ?>" class="btn btn-primary" role="button">
                                <?= IMAGE_RESET ?>
                            </a>
                            <a href="<?= zen_href_link(FILENAME_DEFINE_PAGES_EDITOR . '.php') ?>" class="btn btn-default">
                                <?= IMAGE_CANCEL ?></a>
                            <?php
                        } else {
                            ?>
                            <a href="<?= zen_href_link(FILENAME_DEFINE_PAGES_EDITOR, 'lngdir=' . $_SESSION['language']) ?>" class="btn btn-default" role="button">
                                <?= IMAGE_BACK; ?>
                            </a>
                            <?php
                        }
                        ?>
                    </div>
                    <div class="col-sm-6">&nbsp;</div>
                    <?= '</form>' ?>
                </div>
                <?php
            } else {
                ?>
                <div class="row"><strong><?= sprintf(TEXT_FILE_DOES_NOT_EXIST, $relative_file) ?></strong></div>
                <div class="row py-4"></div>
                <div class="row"><a href="<?= zen_href_link($_GET['filename'], 'lngdir=' . $_SESSION['language']) ?>" class="btn btn-default" role="button"><?= IMAGE_BACK ?></a></div>
                <?php
            }
        } else {
            $filename = $_SESSION['language'] . '.php';
            ?>
            <div class="row">
                <table class="table">
                    <tr>
                        <td>
                            <a href="<?= zen_href_link($_GET['filename'], 'lngdir=' . $_SESSION['language'] . '&filename=' . $filename) ?>">
                                <strong><?= $filename ?></strong>
                            </a>
                        </td>
                        <?php
                        $dir = dir(DIR_FS_CATALOG_LANGUAGES . $_SESSION['language']);
                        $left = false;
                        if ($dir) {
                            while ($file = $dir->read()) {
                                if (preg_match('~^[^\._].*\.php$~i', $file) > 0) {
                                    echo '                <td class="smallText"><a href="' . zen_href_link($_GET['filename'], 'lngdir=' . $_SESSION['language'] . '&filename=' . $file) . '">' . $file . '</a></td>' . "\n";
                                    if (!$left) {
                                        echo '              </tr>' . "\n" .
                                             '              <tr>' . "\n";
                                    }
                                    $left = !$left;
                                }
                            }
                            $dir->close();
                        }
                        ?>
                    </tr>
                </table>
            </div>
            <?php
        }
        ?>
        <?php
    } // filename
    ?>
    <!-- body_text_eof //-->
    <?php $zco_notifier->notify('NOTIFY_ADMIN_DEFINE_PAGES_EDITOR_EXTRA_CONTENT'); ?>
</div>
<!-- body_eof //-->
<script>
$(function() {
    $('#fullscreen-toggle').on('click', function() {
        $('#file_contents_editor').toggleClass('fullscreen-textarea');
        $('body').toggleClass('no-scroll', $('#file_contents_editor').hasClass('fullscreen-textarea'));
    });
});
</script>
<style>
.fullscreen-textarea {
    width: 85vw !important;
    height: 65vh !important;
    resize: none;
}
.no-scroll {
    overflow: hidden !important;
}
</style>
<!-- footer //-->
<?php
require DIR_WS_INCLUDES . 'footer.php'; ?>
<!-- footer_eof //-->
</body>
</html>
<?php
require DIR_WS_INCLUDES . 'application_bottom.php'; ?>
