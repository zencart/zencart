<?php

/**
 * @copyright Copyright 2003-2025 Zen Cart Development Team
 * @copyright Portions Copyright 2003 osCommerce
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 * @version $Id: ZenExpert 2026-12-11 Modified in v2.3.0 $
 */
require 'includes/application_top.php';

if (!isset($_SESSION['ez_sort_order'])) {
    $_SESSION['ez_sort_order'] = 0;
}
$currentSortOrder = $_SESSION['ez_sort_order'] ?? 0;
$currentPage = (int)($_GET['page'] ?? 0);
$action = ($_GET['action'] ?? '');

if ($action === 'set_editor') {
    // Reset will be done by init_html_editor.php. Now we simply redirect to refresh page properly.
    $action = '';
    zen_redirect(zen_href_link(FILENAME_EZPAGES_ADMIN));
}

$languages = zen_get_languages();

if (!empty($action)) {
    switch ($action) {
        case 'set_ez_sort_order':
            $currentSortOrder = $_SESSION['ez_sort_order'] = (int)($_GET['reset_ez_sort_order'] ?? 0);
            zen_redirect(zen_href_link(FILENAME_EZPAGES_ADMIN, zen_get_all_get_params(['action'])));
            break;
        case 'update_status':
            zen_set_ezpage_status((int)$_POST['ezID'], (int)$_POST['new_status'], $_POST['fieldName']);
            $messageStack->add(SUCCESS_PAGE_STATUS_UPDATED, 'success');
            zen_redirect(zen_href_link(FILENAME_EZPAGES_ADMIN, zen_get_all_get_params(['action', 'ezID']) . 'ezID=' . $_POST['ezID']));
            break;
        case 'insert':
        case 'update':
            if (isset($_POST['pages_id'])) {
                $pages_id = (int)$_POST['pages_id'];
            }
            $page_open_new_window = (int)$_POST['page_open_new_window'];
            $status_visible = (int)$_POST['status_visible'];

            $alt_url = zen_db_prepare_input($_POST['alt_url']);

            $alt_url_external = zen_db_prepare_input($_POST['alt_url_external']);

            $pages_header_sort_order = (int)$_POST['header_sort_order'];
            $pages_sidebox_sort_order = (int)$_POST['sidebox_sort_order'];
            $pages_footer_sort_order = (int)$_POST['footer_sort_order'];
            $pages_toc_sort_order = (int)$_POST['toc_sort_order'];
            $pages_mobile_sort_order = (int)$_POST['mobile_sort_order'];

            $toc_chapter = (int)$_POST['toc_chapter'];

            $status_header = ($pages_header_sort_order === 0 ? 0 : (int)$_POST['status_header']);
            $status_sidebox = ($pages_sidebox_sort_order === 0 ? 0 : (int)$_POST['status_sidebox']);
            $status_footer = ($pages_footer_sort_order === 0 ? 0 : (int)$_POST['status_footer']);
            $status_toc = ($pages_toc_sort_order === 0 ? 0 : (int)$_POST['status_toc']);
            $status_mobile = ($pages_mobile_sort_order === 0 ? 0 : (int)$_POST['status_mobile']);

            $pages_html_url_flag = false;
            $page_error = false;
            for ($i = 0, $n = count($languages); $i < $n; $i++) {
                if (!empty($_POST['pages_html_text'][$languages[$i]['id']]) && mb_strlen(trim($_POST['pages_html_text'][$languages[$i]['id']])) > 6) {
                    $pages_html_url_flag = true;
                }
                if (empty($_POST['pages_title'][$languages[$i]['id']])) {
                    $messageStack->add(ERROR_PAGE_TITLE_REQUIRED . ' (' . $languages[$i]['name'] . ')', 'error');
                    $page_error = true;
                }
            }

            $zv_link_method_cnt = 0;
            if ($alt_url !== '') {
                $zv_link_method_cnt++;
            }
            if ($alt_url_external !== '') {
                $zv_link_method_cnt++;
            }
            $pages_html_text_count = 0;
            for ($i = 0, $n = count($languages); $i < $n; $i++) {
                if (!empty($pages_html_text[$languages[$i]['id']]) && mb_strlen(trim($pages_html_text[$languages[$i]['id']])) > 6) {
                    $pages_html_text_count = $i + 1;
                }
            }
            if ($pages_html_text_count > 0) {
                $zv_link_method_cnt++;
            }
            if ($zv_link_method_cnt > 1) {
                $messageStack->add(ERROR_MULTIPLE_HTML_URL, 'error');
                $page_error = true;
            }

            $sql_data_array = [
                'page_open_new_window' => $page_open_new_window,
                'alt_url' => $alt_url,
                'alt_url_external' => $alt_url_external,
                'status_mobile' => $status_mobile,
                'status_header' => $status_header,
                'status_sidebox' => $status_sidebox,
                'status_footer' => $status_footer,
                'status_toc' => $status_toc,
                'status_visible' => $status_visible,
                'mobile_sort_order' => $pages_mobile_sort_order,
                'header_sort_order' => $pages_header_sort_order,
                'sidebox_sort_order' => $pages_sidebox_sort_order,
                'footer_sort_order' => $pages_footer_sort_order,
                'toc_sort_order' => $pages_toc_sort_order,
                'toc_chapter' => $toc_chapter,
            ];

            // -----
            // Let a watching observer know that the EZ-Page's data is about to be recorded in the
            // database, giving it the opportunity to perform its checks on any additional data and
            // add any additional fields to be written to the 'ezpages' table.
            //
            // If the observer sets the $page_error (i.e. $p2) value to (bool)true, it is the observer's
            // responsibility to add a message for display to the current admin.
            //
            // The observer may update the $sql_data_array.
            //
            // The $page_id is passed as extra information in the case of action=update
            // so the observer knows which page is affected, but the observer cannot change the page ID.

            // Pass the page ID as a separate variable so that an observer cannot change it.
            $page_id = (int)($pages_id ?? 0);
            $zco_notifier->notify('NOTIFY_ADMIN_EZPAGES_UPDATE_BASE', $action, $page_error, $sql_data_array, $page_id);

            if ($page_error === false) {
                if ($action === 'insert') {
                    zen_db_perform(TABLE_EZPAGES, $sql_data_array);
                    $pages_id = $db->insert_ID();
                    $pages_title_array = zen_db_prepare_input($_POST['pages_title']);
                    $pages_html_text_array = zen_db_prepare_input($_POST['pages_html_text']);
                    for ($i = 0, $n = count($languages); $i < $n; $i++) {
                        $language_id = $languages[$i]['id'];
                        $sql_data_array = [
                            'pages_title' => $pages_title_array[$language_id],
                            'pages_html_text' => $pages_html_text_array[$language_id],
                            'languages_id' => (int)$language_id,
                            'pages_id' => (int)$pages_id,
                        ];

                        $zco_notifier->notify('NOTIFY_ADMIN_EZPAGES_UPDATE_LANG_INSERT', ['pages_id' => (int)$pages_id, 'languages_id' => $language_id], $sql_data_array);

                        zen_db_perform(TABLE_EZPAGES_CONTENT, $sql_data_array);
                    }
                    $messageStack->add(SUCCESS_PAGE_INSERTED, 'success');
                    zen_record_admin_activity('EZ-Page with ID ' . (int)$pages_id . ' added.', 'info');
                } elseif ($action === 'update') {
                    zen_db_perform(TABLE_EZPAGES, $sql_data_array, 'update', "pages_id = " . (int)$pages_id);
                    $pages_title_array = zen_db_prepare_input($_POST['pages_title']);
                    $pages_html_text_array = zen_db_prepare_input($_POST['pages_html_text']);
                    for ($i = 0, $n = count($languages); $i < $n; $i++) {
                        $language_id = $languages[$i]['id'];
                        $sql_data_array = [
                            'pages_title' => $pages_title_array[$language_id],
                            'pages_html_text' => $pages_html_text_array[$language_id],
                        ];

                        $zco_notifier->notify('NOTIFY_ADMIN_EZPAGES_UPDATE_LANG_UPDATE', ['pages_id' => (int)$pages_id, 'languages_id' => $language_id], $sql_data_array);

                        zen_db_perform(TABLE_EZPAGES_CONTENT, $sql_data_array, 'update', "pages_id = " . (int)$pages_id . " and languages_id = " . (int)$language_id);
                    }
                    $messageStack->add(SUCCESS_PAGE_UPDATED, 'success');
                    zen_record_admin_activity('EZ-Page with ID ' . (int)$pages_id . ' updated.', 'info');
                }

                zen_redirect(zen_href_link(FILENAME_EZPAGES_ADMIN, ($currentPage !== 0 ? 'page=' . $currentPage . '&' : '') . 'ezID=' . $pages_id));
            } else {
                $_GET['pages_id'] = $pages_id;
                $_GET['ezID'] = $pages_id;
                $_GET['action'] = 'new';
                $action = 'new';
                $ezID = $pages_id;
            }
            break;
        case 'deleteconfirm':
            $pages_id = zen_db_prepare_input($_POST['ezID']);
            $db->Execute(
                "DELETE FROM " . TABLE_EZPAGES . "
                WHERE pages_id = " . (int)$pages_id
            );
            $db->Execute(
                "DELETE FROM " . TABLE_EZPAGES_CONTENT . "
                WHERE pages_id = " . (int)$pages_id
            );
            $messageStack->add(SUCCESS_PAGE_REMOVED, 'success');
            zen_record_admin_activity('EZ-Page with ID ' . (int)$pages_id . ' deleted.', 'notice');
            zen_redirect(zen_href_link(FILENAME_EZPAGES_ADMIN, ($currentPage !== 0 ? 'page=' . $currentPage . '&' : '')));
            break;
    }
}
?>
    <!doctype html>
    <html <?= HTML_PARAMS ?>>
    <head>
        <?php
        require DIR_WS_INCLUDES . 'admin_html_head.php'; ?>
        <?php
        if ($editor_handler !== '') {
            include $editor_handler;
        }
        ?>
    </head>
    <body>
    <?php
    require DIR_WS_INCLUDES . 'header.php'; ?>
    <!-- header_eof //-->
    <!-- body //-->
    <div class="container-fluid">
        <h1><?= HEADING_TITLE . ' ' . (!empty($_GET['ezID']) ? TEXT_INFO_PAGES_ID . $_GET['ezID'] : TEXT_INFO_PAGES_ID_SELECT) ?></h1>
        <!-- body_text //-->
        <?php
        if ($action !== 'new') {
            // toggle switch for display sort order
            $ez_sort_order_array = [
                ['id' => '0', 'text' => TEXT_SORT_CHAPTER_TOC_TITLE],
                ['id' => '1', 'text' => TEXT_SORT_HEADER_TITLE],
                ['id' => '2', 'text' => TEXT_SORT_SIDEBOX_TITLE],
                ['id' => '3', 'text' => TEXT_SORT_FOOTER_TITLE],
                ['id' => '4', 'text' => TEXT_SORT_MOBILE_TITLE],
                ['id' => '5', 'text' => TEXT_SORT_PAGE_TITLE],
                ['id' => '6', 'text' => TEXT_SORT_PAGE_ID_TITLE],
            ];
            ?>
            <div class="row">
                <div class="col-sm-offset-4 col-sm-4">
                    <?= zen_draw_form('set_ez_sort_order_form', FILENAME_EZPAGES_ADMIN, '', 'get', 'class="form-horizontal"') ?>
                    <div class="form-group">
                        <?= zen_draw_label(TEXT_SORT_CHAPTER_TOC_TITLE_INFO, 'reset_ez_sort_order', 'class="control-label col-sm-3"') ?>
                        <div class="col-sm-9">
                            <?= zen_draw_pull_down_menu('reset_ez_sort_order', $ez_sort_order_array, $currentSortOrder, 'onChange="this.form.submit();" class="form-control" id="reset_ez_sort_order"') ?>
                        </div>
                    </div>
                    <?= zen_hide_session_id() ?>
                    <?= ($currentPage !== 0 ? zen_draw_hidden_field('page', $currentPage) : '') ?>
                    <?= zen_draw_hidden_field('action', 'set_ez_sort_order') ?>
                    <?= '</form>' ?>
                </div>
                <div class="col-sm-4">
                    <?= zen_draw_form('set_editor_form', FILENAME_EZPAGES_ADMIN, '', 'get', 'class="form-horizontal"') ?>
                    <div class="form-group">
                        <?= zen_draw_label(TEXT_EDITOR_INFO, 'reset_editor', 'class="control-label col-sm-3"') ?>
                        <div class="col-sm-9">
                            <?= zen_draw_pull_down_menu('reset_editor', $editors_pulldown, $current_editor_key, 'onChange="this.form.submit();" class="form-control" id="reset_editor"') ?>
                        </div>
                    </div>
                    <?= zen_hide_session_id() ?>
                    <?= zen_draw_hidden_field('action', 'set_editor') ?>
                    <?= '</form>' ?>
                </div>
            </div>
            <?php
        }

        if ($action === 'new') {
            $form_action = 'insert';

            $parameters = [
                'pages_title' => '',
                'pages_html_text' => '',
                'alt_url' => '',
                'alt_url_external' => '',
                'mobile_sort_order' => '',
                'header_sort_order' => '',
                'sidebox_sort_order' => '',
                'footer_sort_order' => '',
                'toc_sort_order' => '',
                'toc_chapter' => '',
                'status_mobile' => 1,
                'status_header' => 1,
                'status_sidebox' => 1,
                'status_footer' => 1,
                'status_toc' => 1,
                'page_open_new_window' => 0,
            ];

            $zco_notifier->notify('NOTIFY_ADMIN_EZPAGES_NEW', '', $parameters);

            $ezInfo = new objectInfo($parameters);

            if (isset($_GET['ezID'])) {
                $form_action = 'update';

                $ezID = (int)$_GET['ezID'];

                $page_query = "SELECT e.*, ec.pages_title, ec.pages_html_text
                         FROM " . TABLE_EZPAGES . " e
                         INNER JOIN " . TABLE_EZPAGES_CONTENT . " ec ON (e.pages_id=ec.pages_id AND ec.languages_id = " . (int)$_SESSION['languages_id'] . ")
                         WHERE e.pages_id = " . (int)$_GET['ezID'];
                $page = $db->Execute($page_query);
                $ezInfo->updateObjectInfo($page->fields);
            } elseif (!empty($_POST)) {
                $ezInfo->updateObjectInfo($_POST);
            }

            echo zen_draw_form('new_page', FILENAME_EZPAGES_ADMIN, ($currentPage != 0 ? 'page=' . $currentPage . '&' : '') . 'action=' . $form_action, 'post', 'enctype="multipart/form-data" class="ez-edit-form"');
            if ($form_action === 'update') {
                echo zen_draw_hidden_field('pages_id', $ezID);
            }

            $cancel_link = zen_href_link(FILENAME_EZPAGES_ADMIN, ($currentPage !== 0 ? 'page=' . $currentPage . '&' : '') . (isset($_GET['ezID']) ? 'ezID=' . $_GET['ezID'] : ''));
            $submit_label = ($form_action === 'insert') ? IMAGE_INSERT : IMAGE_UPDATE;
            ?>

            <div class="ez-action-bar">
                <a href="<?= $cancel_link ?>" class="btn btn-default" role="button"><?= IMAGE_CANCEL ?></a>
                <button type="submit" class="btn btn-primary"><?= $submit_label ?></button>
            </div>

            <div class="row">
                <!-- Main Content Column -->
                <div class="col-md-7 col-lg-8">
                    <div class="ez-card">
                        <div class="ez-card-body">
                            <div class="form-group">
                                <?= zen_draw_label(TEXT_PAGES_TITLE, 'pages_title[' . $languages[0]['id'] . ']', 'class="ez-field-label"') ?>
                                <?php
                                $pages_title = '';
                                for ($i = 0, $n = count($languages); $i < $n; $i++) {
                                    $pages_title = '';
                                    if (!empty($_GET['ezID'])) {
                                        $title_query_sql = "SELECT pages_title
                                                        FROM " . TABLE_EZPAGES_CONTENT . "
                                                        WHERE pages_id = " . (int)$_GET['ezID'] . "
                                                        AND languages_id = " . (int)$languages[$i]['id'];
                                        $title_query = $db->Execute($title_query_sql);
                                        $pages_title = $title_query->fields['pages_title'];
                                    }
                                    ?>
                                    <div class="input-group ez-lang-item">
                                        <span class="input-group-addon"><?= zen_image(DIR_WS_CATALOG_LANGUAGES . $languages[$i]['directory'] . '/images/' . $languages[$i]['image'], $languages[$i]['name']) ?></span>
                                        <?= zen_draw_input_field('pages_title[' . $languages[$i]['id'] . ']', htmlspecialchars($pages_title, ENT_COMPAT, CHARSET, true), zen_set_field_length(TABLE_EZPAGES_CONTENT, 'pages_title') . ' class="form-control" id="pages_title[' . $languages[$i]['id'] . ']" required', false) ?>
                                        <span class="input-group-addon alert-danger">*</span>
                                    </div>
                                    <?php
                                } ?>
                            </div>

                            <div class="form-group" style="margin-bottom: 0;">
                                <span class="ez-field-label"><?= TEXT_PAGES_HTML_TEXT ?></span>
                                <?php
                                for ($i = 0, $n = count($languages); $i < $n; $i++) {
                                    $pages_html_text = '';
                                    if (!empty($_GET['ezID'])) {
                                        $text_query_sql = "SELECT pages_html_text
                                               FROM " . TABLE_EZPAGES_CONTENT . "
                                               WHERE pages_id = " . (int)$_GET['ezID'] . "
                                               AND languages_id = " . (int)$languages[$i]['id'];
                                        $text_query = $db->Execute($text_query_sql);
                                        $pages_html_text = $text_query->fields['pages_html_text'];
                                    }
                                    ?>
                                    <div class="ez-lang-item ez-editor-wrap">
                                        <div class="ez-editor-lang-bar">
                                            <?= zen_image(DIR_WS_CATALOG_LANGUAGES . $languages[$i]['directory'] . '/images/' . $languages[$i]['image'], $languages[$i]['name']) ?>
                                            <span><?= $languages[$i]['name'] ?></span>
                                        </div>
                                        <?= zen_draw_textarea_field('pages_html_text[' . $languages[$i]['id'] . ']', 'soft', '', '20', htmlspecialchars($pages_html_text, ENT_COMPAT, CHARSET, true), 'class="editorHook form-control"') ?>
                                    </div>
                                    <?php
                                }
                                ?>
                            </div>
                        </div>
                    </div>

                    <div class="ez-card">
                        <div class="ez-card-body ez-url-grid">
                            <div class="form-group ez-url-internal">
                                <?= zen_draw_label(TEXT_ALT_URL, 'alt_url', 'class="ez-field-label"') ?>
                                <?= zen_draw_input_field('alt_url', $ezInfo->alt_url, 'size="100" class="form-control" id="alt_url"') ?>
                                <span class="help-block"><?= TEXT_ALT_URL_EXPLAIN ?></span>
                            </div>
                            <div class="form-group ez-url-external">
                                <?= zen_draw_label(TEXT_ALT_URL_EXTERNAL, 'alt_url_external', 'class="ez-field-label"') ?>
                                <?= zen_draw_input_field('alt_url_external', $ezInfo->alt_url_external, 'size="100" class="form-control" id="alt_url_external"') ?>
                                <span class="help-block"><?= TEXT_ALT_URL_EXTERNAL_EXPLAIN ?></span>
                            </div>
                        </div>
                    </div>

                    <?php
                    // -----
                    // Give an observer the chance to supply some additional ezpages-related inputs.
                    // Each entry in the $extra_page_inputs returned is expected to contain:
                    //
                    // array(
                    //    'label' => array(
                    //        'text' => 'The label text',   (required)
                    //        'field_name' => 'The name of the field associated with the label', (required)
                    //        'addl_class' => {Any additional class to be applied to the label} (optional)
                    //        'parms' => {Any additional parameters for the label, e.g. 'style="font-weight: 700;"} (optional)
                    //    ),
                    //    'input' => 'The HTML to be inserted' (required)
                    // )
                    //
                    $extra_page_inputs = [];
                    $zco_notifier->notify('NOTIFY_ADMIN_EZPAGES_FORM_FIELDS', $ezInfo, $extra_page_inputs);
                    if (!empty($extra_page_inputs)) {
                        ?>
                        <div class="ez-card">
                            <div class="ez-card-body form-horizontal">
                                <?php
                                foreach ($extra_page_inputs as $extra_input) {
                                    $addl_class = (isset($extra_input['label']['addl_class'])) ? (' ' . $extra_input['label']['addl_class']) : '';
                                    $parms = (isset($extra_input['label']['parms'])) ? (' ' . $extra_input['label']['parms']) : '';
                                    ?>
                                    <div class="form-group">
                                        <?= zen_draw_label($extra_input['label']['text'], $extra_input['label']['field_name'], 'class="col-sm-3 control-label' . $addl_class . '"' . $parms) ?>
                                        <div class="col-sm-9"><?= $extra_input['input'] ?></div>
                                    </div>
                                    <?php
                                }
                                ?>
                            </div>
                        </div>
                        <?php
                    }
                    ?>
                </div>

                <!-- Settings & Placement Sidebar -->
                <div class="col-md-5 col-lg-4">
                    <div class="ez-card">
                        <div class="ez-card-body">
                            <div class="ez-setting-row">
                                <?= zen_draw_label(TABLE_HEADING_PAGE_OPEN_NEW_WINDOW, 'page_open_new_window', 'class="ez-row-label"') ?>
                                <div class="ez-segmented">
                                    <label class="ez-yes"><?= zen_draw_radio_field('page_open_new_window', '1', ($ezInfo->page_open_new_window == 1)) ?><span><?= TEXT_YES ?></span></label>
                                    <label class="ez-no"><?= zen_draw_radio_field('page_open_new_window', '0', ($ezInfo->page_open_new_window == 0)) ?><span><?= TEXT_NO ?></span></label>
                                </div>
                            </div>
                            <div class="ez-setting-row" style="border-bottom: 0; padding-bottom: 0;">
                                <?= zen_draw_label(TABLE_HEADING_PAGE_IS_VISIBLE, 'page_is_visible', 'class="ez-row-label"') ?>
                                <div class="ez-segmented">
                                    <label class="ez-yes"><?= zen_draw_radio_field('status_visible', '1', ($ezInfo->status_visible == 1)) ?><span><?= TEXT_YES ?></span></label>
                                    <label class="ez-no"><?= zen_draw_radio_field('status_visible', '0', ($ezInfo->status_visible == 0)) ?><span><?= TEXT_NO ?></span></label>
                                </div>
                            </div>
                            <p class="ez-muted-note"><?= TABLE_HEADING_PAGE_IS_VISIBLE_EXPLANATION ?></p>
                        </div>
                    </div>

                    <div class="ez-card">
                        <div class="ez-card-body">
                            <table class="table ez-placement-table">
                                <thead>
                                <tr>
                                    <th></th>
                                    <th class="text-center"></th>
                                    <th class="text-right"><?= TEXT_HEADER_SORT_ORDER ?></th>
                                </tr>
                                </thead>
                                <tbody>
                                <tr>
                                    <td class="ez-loc-name"><?= TABLE_HEADING_STATUS_HEADER ?></td>
                                    <td class="text-center">
                                        <div class="ez-segmented">
                                            <label class="ez-yes"><?= zen_draw_radio_field('status_header', '1', ($ezInfo->status_header == 1)) ?><span><?= TEXT_YES ?></span></label>
                                            <label class="ez-no"><?= zen_draw_radio_field('status_header', '0', ($ezInfo->status_header == 0)) ?><span><?= TEXT_NO ?></span></label>
                                        </div>
                                    </td>
                                    <td class="ez-sort-col">
                                        <?= zen_draw_label(TEXT_HEADER_SORT_ORDER, 'header_sort_order', 'class="sr-only"') ?>
                                        <?= zen_draw_input_field('header_sort_order', $ezInfo->header_sort_order, zen_set_field_length(TABLE_EZPAGES, 'header_sort_order') . ' class="form-control ez-sort-input" id="header_sort_order"', false, 'number') ?>
                                    </td>
                                </tr>
                                <tr>
                                    <td class="ez-loc-name"><?= zen_draw_label(TABLE_HEADING_STATUS_SIDEBOX, 'status_sidebox') ?></td>
                                    <td class="text-center">
                                        <div class="ez-segmented">
                                            <label class="ez-yes"><?= zen_draw_radio_field('status_sidebox', '1', ($ezInfo->status_sidebox == 1)) ?><span><?= TEXT_YES ?></span></label>
                                            <label class="ez-no"><?= zen_draw_radio_field('status_sidebox', '0', ($ezInfo->status_sidebox == 0)) ?><span><?= TEXT_NO ?></span></label>
                                        </div>
                                    </td>
                                    <td class="ez-sort-col">
                                        <?= zen_draw_label(TEXT_SIDEBOX_SORT_ORDER, 'sidebox_sort_order', 'class="sr-only"') ?>
                                        <?= zen_draw_input_field('sidebox_sort_order', $ezInfo->sidebox_sort_order, zen_set_field_length(TABLE_EZPAGES, 'sidebox_sort_order') . ' class="form-control ez-sort-input" id="sidebox_sort_order"', false, 'number') ?>
                                    </td>
                                </tr>
                                <tr>
                                    <td class="ez-loc-name"><?= TABLE_HEADING_STATUS_FOOTER ?></td>
                                    <td class="text-center">
                                        <div class="ez-segmented">
                                            <label class="ez-yes"><?= zen_draw_radio_field('status_footer', '1', ($ezInfo->status_footer == 1)) ?><span><?= TEXT_YES ?></span></label>
                                            <label class="ez-no"><?= zen_draw_radio_field('status_footer', '0', ($ezInfo->status_footer == 0)) ?><span><?= TEXT_NO ?></span></label>
                                        </div>
                                    </td>
                                    <td class="ez-sort-col">
                                        <?= zen_draw_label(TEXT_FOOTER_SORT_ORDER, 'footer_sort_order', 'class="sr-only"') ?>
                                        <?= zen_draw_input_field('footer_sort_order', $ezInfo->footer_sort_order, zen_set_field_length(TABLE_EZPAGES, 'footer_sort_order') . ' class="form-control ez-sort-input" id="footer_sort_order"', false, 'number') ?>
                                    </td>
                                </tr>
                                <tr>
                                    <td class="ez-loc-name"><?= zen_draw_label(TABLE_HEADING_STATUS_MOBILE, 'status_mobile') ?></td>
                                    <td class="text-center">
                                        <div class="ez-segmented">
                                            <label class="ez-yes"><?= zen_draw_radio_field('status_mobile', '1', ($ezInfo->status_mobile == 1)) ?><span><?= TEXT_YES ?></span></label>
                                            <label class="ez-no"><?= zen_draw_radio_field('status_mobile', '0', ($ezInfo->status_mobile == 0)) ?><span><?= TEXT_NO ?></span></label>
                                        </div>
                                    </td>
                                    <td class="ez-sort-col">
                                        <?= zen_draw_label(TEXT_MOBILE_SORT_ORDER, 'mobile_sort_order', 'class="sr-only"') ?>
                                        <?= zen_draw_input_field('mobile_sort_order', $ezInfo->mobile_sort_order, zen_set_field_length(TABLE_EZPAGES, 'mobile_sort_order') . ' class="form-control ez-sort-input" id="mobile_sort_order"', false, 'number') ?>
                                    </td>
                                </tr>
                                <tr class="ez-note-row">
                                    <td colspan="3">
                                        <div class="ez-muted-note"><?= TABLE_HEADING_MOBILE_EXPLANATION ?></div>
                                    </td>
                                </tr>
                                <tr>
                                    <td class="ez-loc-name"><?= TABLE_HEADING_STATUS_TOC ?></td>
                                    <td class="text-center">
                                        <div class="ez-segmented">
                                            <label class="ez-yes"><?= zen_draw_radio_field('status_toc', '1', ($ezInfo->status_toc == 1)) ?><span><?= TEXT_YES ?></span></label>
                                            <label class="ez-no"><?= zen_draw_radio_field('status_toc', '0', ($ezInfo->status_toc == 0)) ?><span><?= TEXT_NO ?></span></label>
                                        </div>
                                    </td>
                                    <td class="ez-sort-col">
                                        <?= zen_draw_label(TEXT_TOC_SORT_ORDER, 'toc_sort_order', 'class="sr-only"') ?>
                                        <?= zen_draw_input_field('toc_sort_order', $ezInfo->toc_sort_order, zen_set_field_length(TABLE_EZPAGES, 'toc_sort_order') . ' class="form-control ez-sort-input" id="toc_sort_order"', false, 'number') ?>
                                    </td>
                                </tr>
                                </tbody>
                            </table>

                            <div class="ez-setting-row ez-chapter-row">
                                <?= zen_draw_label(TABLE_HEADING_CHAPTER_PREV_NEXT, 'toc_chapter', 'class="ez-row-label"') ?>
                                <div class="ez-sort-col">
                                    <?= zen_draw_input_field('toc_chapter', $ezInfo->toc_chapter, zen_set_field_length(TABLE_EZPAGES, 'toc_chapter', '6') . ' class="form-control ez-sort-input" id="toc_chapter"', false, 'number') ?>
                                </div>
                            </div>
                        </div>
                        <div class="ez-card-footer">
                            <details class="ez-help-details" open>
                                <summary><i class="fa-solid fa-circle-info"></i> <?= IMAGE_ICON_INFO ?></summary>
                                <ul>
                                    <li><?= TEXT_HEADER_SORT_ORDER_EXPLAIN ?></li>
                                    <li><?= TEXT_SIDEBOX_ORDER_EXPLAIN ?></li>
                                    <li><?= TEXT_FOOTER_ORDER_EXPLAIN ?></li>
                                    <li><?= TEXT_TOC_SORT_ORDER_EXPLAIN ?></li>
                                    <li><?= TEXT_CHAPTER_EXPLAIN ?></li>
                                </ul>
                            </details>
                        </div>
                    </div>
                </div>
            </div>

            <div class="ez-action-bar">
                <a href="<?= $cancel_link ?>" class="btn btn-default" role="button"><?= IMAGE_CANCEL ?></a>
                <button type="submit" class="btn btn-primary"><?= $submit_label ?></button>
            </div>
            <?= '</form>' ?>
            <?php
        } else { ?>
            <?php
            // Additional notification, allowing admin-observers to include additional legend icons
            $extra_legends = '';
            $zco_notifier->notify('NOTIFY_ADMIN_EZPAGES_MENU_LEGEND', [], $extra_legends);
            ?>

            <div class="row"><?= TEXT_LEGEND . ' ' . zen_icon('status-red', TEXT_WARNING_MULTIPLE_SETTINGS) . ' ' . TEXT_WARNING_MULTIPLE_SETTINGS . $extra_legends ?></div>
            <div class="row">
                <div class="col-xs-12 col-sm-12 col-md-9 col-lg-9 configurationColumnLeft">
                    <table class="table table-hover" role="listbox">
                        <thead>
                        <tr class="dataTableHeadingRow">
                            <th class="dataTableHeadingContent text-center"><?= TABLE_HEADING_ID ?></th>
                            <th class="dataTableHeadingContent"><?= TABLE_HEADING_PAGES ?></th>
                            <th class="dataTableHeadingContent text-center"><?= TABLE_HEADING_PAGE_OPEN_NEW_WINDOW ?></th>
                            <th class="dataTableHeadingContent text-right"><?= TABLE_HEADING_STATUS_HEADER ?></th>
                            <th class="dataTableHeadingContent text-right"><?= TABLE_HEADING_STATUS_SIDEBOX ?></th>
                            <th class="dataTableHeadingContent text-right"><?= TABLE_HEADING_STATUS_FOOTER ?></th>
                            <th class="dataTableHeadingContent text-right"><?= TABLE_HEADING_STATUS_MOBILE ?></th>
                            <th class="dataTableHeadingContent text-right"><?= TABLE_HEADING_CHAPTER ?></th>
                            <th class="dataTableHeadingContent text-center"><?= TABLE_HEADING_VISIBLE ?></th>
                            <th class="dataTableHeadingContent text-right"><?= TABLE_HEADING_STATUS_TOC ?></th>
                            <th class="dataTableHeadingContent text-right"><?= TABLE_HEADING_ACTION ?></th>
                        </tr>
                        </thead>
                        <tbody>

                        <?php
                        // set display order
                        switch ($currentSortOrder) {
                            case (0):
                                $ez_order_by = " ORDER BY e.toc_chapter, e.toc_sort_order, ec.pages_title";
                                break;
                            case (1):
                                $ez_order_by = " ORDER BY e.header_sort_order, ec.pages_title";
                                break;
                            case (2):
                                $ez_order_by = " ORDER BY e.sidebox_sort_order, ec.pages_title";
                                break;
                            case (3):
                                $ez_order_by = " ORDER BY e.footer_sort_order, ec.pages_title";
                                break;
                            case (4):
                                $ez_order_by = " ORDER BY e.status_mobile DESC, e.mobile_sort_order, ec.pages_title";
                                break;
                            case (5):
                                $ez_order_by = " ORDER BY ec.pages_title";
                                break;
                            case (6):
                                $ez_order_by = " ORDER BY e.pages_id, ec.pages_title";
                                break;
                            default:
                                $ez_order_by = " ORDER BY e.toc_chapter, e.toc_sort_order, ec.pages_title";
                                break;
                        }

                        $pages_query_raw = "SELECT e.*, ec.pages_title, ec.pages_html_text
                                    FROM " . TABLE_EZPAGES . " e
                                    INNER JOIN " . TABLE_EZPAGES_CONTENT . " ec ON (e.pages_id=ec.pages_id AND ec.languages_id = " . (int)$_SESSION['languages_id'] . ")
                                    " . $ez_order_by;

                        // Split Page
                        // reset page when page is unknown
                        if ((empty($_GET['page']) || $_GET['page'] == '1') && !empty($_GET['ezID'])) {
                            $check_page = $db->Execute($pages_query_raw);
                            $check_count = 0;
                            if ($check_page->RecordCount() > zen_config('MAX_DISPLAY_SEARCH_RESULTS_EZPAGE')) {
                                foreach ($check_page as $item) {
                                    if ($item['pages_id'] == $_GET['ezID']) {
                                        break;
                                    }
                                    $check_count++;
                                }
                                $_GET['page'] = round((($check_count / zen_config('MAX_DISPLAY_SEARCH_RESULTS_EZPAGE')) + (fmod_round($check_count, zen_config('MAX_DISPLAY_SEARCH_RESULTS_EZPAGE')) != 0 ? .5 : 0)), 0);
                            } else {
                                $_GET['page'] = 1;
                            }
                        }

                        $pages_split = new splitPageResults($_GET['page'], (int)zen_config('MAX_DISPLAY_SEARCH_RESULTS_EZPAGE'), $pages_query_raw, $pages_query_numrows);
                        $pages = $db->Execute($pages_query_raw);

                        foreach ($pages as $page) {
                            if ((!isset($_GET['ezID']) || (isset($_GET['ezID']) && ($_GET['ezID'] == $page['pages_id']))) && !isset($ezInfo) && (substr($action, 0, 3) !== 'new')) {
                                $ezInfo_array = $page;
                                $ezInfo = new objectInfo($ezInfo_array);
                            }
                            $zv_link_method_cnt = 0;
                            if ($page['alt_url'] !== '') {
                                $zv_link_method_cnt++;
                            }
                            if ($page['alt_url_external'] !== '') {
                                $zv_link_method_cnt++;
                            }
                            if ($page['pages_html_text'] !== '' && mb_strlen(trim($page['pages_html_text'])) > 6) {
                                $zv_link_method_cnt++;
                            }
                            if (isset($ezInfo) && is_object($ezInfo) && ($page['pages_id'] == $ezInfo->pages_id)) {
                                ?>
                                <tr id="defaultSelected" class="dataTableRowSelected" onclick="document.location.href = '<?= zen_href_link(FILENAME_EZPAGES_ADMIN, ($currentPage !== 0 ? 'page=' . $currentPage . '&' : '') . 'ezID=' . $page['pages_id']); ?>'" role="option" aria-selected="true">
                                <?php
                            } else { ?>
                                <tr class="dataTableRow" onclick="document.location.href = '<?= zen_href_link(FILENAME_EZPAGES_ADMIN, ($currentPage !== 0 ? 'page=' . $currentPage . '&' : '') . 'ezID=' . $page['pages_id']); ?>'" role="option" aria-selected="false">
                                <?php
                            } ?>
                            <td class="dataTableContent text-right"><?= ($zv_link_method_cnt > 1 ? zen_icon('status-red', IMAGE_ICON_STATUS_RED_EZPAGES) : '') . '&nbsp;' . $page['pages_id']; ?></td>
                            <td class="dataTableContent"><?= $page['pages_title']; ?></td>
                            <td class="dataTableContent text-center">
                                <?= zen_draw_form('page_open_new_window', FILENAME_EZPAGES_ADMIN, 'action=update_status') ?>
                                <button type="submit" class="btn btn-status">
                                    <?php
                                    if ($page['page_open_new_window'] === '1') { ?>
                                        <i class="fa-solid fa-square fa-lg txt-status-on" title="<?= IMAGE_ICON_STATUS_ON ?>"></i>
                                        <?php
                                    } else { ?>
                                        <i class="fa-solid fa-square fa-lg txt-status-off" title="<?= IMAGE_ICON_STATUS_OFF ?>"></i>
                                        <?php
                                    } ?>
                                </button>
                                <?php
                                echo zen_draw_hidden_field('ezID', $page['pages_id']);
                                echo zen_draw_hidden_field('new_status', ($page['page_open_new_window'] === '1' ? '0' : '1'));
                                echo zen_draw_hidden_field('fieldName', 'page_open_new_window');
                                echo '</form>';
                                ?></td>
                            <td class="dataTableContent text-right">
                                <?= $page['header_sort_order'] . '&nbsp;' ?>
                                <?= zen_draw_form('header_status', FILENAME_EZPAGES_ADMIN, 'action=update_status') ?>
                                <button type="submit" class="btn btn-status">
                                    <?php
                                    if ($page['status_header'] === '1') { ?>
                                        <i class="fa-solid fa-square fa-lg txt-status-on" title="<?= IMAGE_ICON_STATUS_ON ?>"></i>
                                        <?php
                                    } else { ?>
                                        <i class="fa-solid fa-square fa-lg txt-status-off" title="<?= IMAGE_ICON_STATUS_OFF ?>"></i>
                                        <?php
                                    } ?>
                                </button>
                                <?php
                                echo zen_draw_hidden_field('ezID', $page['pages_id']);
                                echo zen_draw_hidden_field('new_status', ($page['status_header'] === '1' ? '0' : '1'));
                                echo zen_draw_hidden_field('fieldName', 'status_header');
                                echo '</form>';
                                ?></td>
                            <td class="dataTableContent text-right">
                                <?= $page['sidebox_sort_order'] . '&nbsp;' ?>
                                <?= zen_draw_form('sidebox_status', FILENAME_EZPAGES_ADMIN, 'action=update_status') ?>
                                <button type="submit" class="btn btn-status">
                                    <?php
                                    if ($page['status_sidebox'] === '1') { ?>
                                        <i class="fa-solid fa-square fa-lg txt-status-on" title="<?= IMAGE_ICON_STATUS_ON ?>"></i>
                                        <?php
                                    } else { ?>
                                        <i class="fa-solid fa-square fa-lg txt-status-off" title="<?= IMAGE_ICON_STATUS_OFF ?>"></i>
                                        <?php
                                    } ?>
                                </button>
                                <?php
                                echo zen_draw_hidden_field('ezID', $page['pages_id']);
                                echo zen_draw_hidden_field('new_status', ($page['status_sidebox'] === '1' ? '0' : '1'));
                                echo zen_draw_hidden_field('fieldName', 'status_sidebox');
                                echo '</form>';
                                ?></td>
                            <td class="dataTableContent text-right">
                                <?= $page['footer_sort_order'] . '&nbsp;' ?>
                                <?= zen_draw_form('footer_status', FILENAME_EZPAGES_ADMIN, 'action=update_status') ?>
                                <button type="submit" class="btn btn-status">
                                    <?php
                                    if ($page['status_footer'] === '1') { ?>
                                        <i class="fa-solid fa-square fa-lg txt-status-on" title="<?= IMAGE_ICON_STATUS_ON ?>"></i>
                                        <?php
                                    } else { ?>
                                        <i class="fa-solid fa-square fa-lg txt-status-off" title="<?= IMAGE_ICON_STATUS_OFF ?>"></i>
                                        <?php
                                    } ?>
                                </button>
                                <?php
                                echo zen_draw_hidden_field('ezID', $page['pages_id']);
                                echo zen_draw_hidden_field('new_status', ($page['status_footer'] === '1' ? '0' : '1'));
                                echo zen_draw_hidden_field('fieldName', 'status_footer');
                                echo '</form>';
                                ?>
                            </td>
                            <td class="dataTableContent text-right">
                                <?= $page['mobile_sort_order'] . '&nbsp;' ?>
                                <?= zen_draw_form('mobile_status', FILENAME_EZPAGES_ADMIN, 'action=update_status') ?>
                                <button type="submit" class="btn btn-status">
                                    <?php
                                    if ($page['status_mobile'] === '1') { ?>
                                        <i class="fa-solid fa-square fa-lg txt-status-on" title="<?= IMAGE_ICON_STATUS_ON ?>"></i>
                                        <?php
                                    } else { ?>
                                        <i class="fa-solid fa-square fa-lg txt-status-off" title="<?= IMAGE_ICON_STATUS_OFF ?>"></i>
                                        <?php
                                    } ?>
                                </button>
                                <?php
                                echo zen_draw_hidden_field('ezID', $page['pages_id']);
                                echo zen_draw_hidden_field('new_status', ($page['status_mobile'] === '1' ? '0' : '1'));
                                echo zen_draw_hidden_field('fieldName', 'status_mobile');
                                echo '</form>';
                                ?>
                            </td>
                            <td class="dataTableContent text-right"><?= $page['toc_chapter'] ?></td>
                            <td class="dataTableContent text-center">
                                <?= zen_draw_form('status_visible', FILENAME_EZPAGES_ADMIN, 'action=update_status') ?>
                                <button type="submit" class="btn btn-status">
                                    <?php
                                    if ($page['status_visible'] === '1') { ?>
                                        <i class="fa-solid fa-square fa-lg txt-status-on" title="<?= IMAGE_ICON_STATUS_ON ?>"></i>
                                        <?php
                                    } else { ?>
                                        <i class="fa-solid fa-square fa-lg txt-status-off" title="<?= IMAGE_ICON_STATUS_OFF ?>"></i>
                                        <?php
                                    } ?>
                                </button>
                                <?php
                                echo zen_draw_hidden_field('ezID', $page['pages_id']);
                                echo zen_draw_hidden_field('new_status', ($page['status_visible'] === '1' ? '0' : '1'));
                                echo zen_draw_hidden_field('fieldName', 'status_visible');
                                echo '</form>';
                                ?>
                            </td>
                            <td class="dataTableContent text-right">
                                <?= $page['toc_sort_order'] . '&nbsp;' ?>
                                <?= zen_draw_form('status_toc', FILENAME_EZPAGES_ADMIN, 'action=update_status') ?>
                                <button type="submit" class="btn btn-status">
                                    <?php
                                    if ($page['status_toc'] === '1') { ?>
                                        <i class="fa-solid fa-square fa-lg txt-status-on" title="<?= IMAGE_ICON_STATUS_ON ?>"></i>
                                        <?php
                                    } else { ?>
                                        <i class="fa-solid fa-square fa-lg txt-status-off" title="<?= IMAGE_ICON_STATUS_OFF ?>"></i>
                                        <?php
                                    } ?>
                                </button>
                                <?php
                                echo zen_draw_hidden_field('ezID', $page['pages_id']);
                                echo zen_draw_hidden_field('new_status', ($page['status_toc'] === '1' ? '0' : '1'));
                                echo zen_draw_hidden_field('fieldName', 'status_toc');
                                echo '</form>';
                                ?>
                            </td>
                            <?php
                            // -----
                            // Give a watching observer the chance to insert another icon/link to the standard list of 'action' icons.
                            //
                            $extra_action_icons = '';
                            $zco_notifier->notify('NOTIFY_ADMIN_EZPAGES_EXTRA_ACTION_ICONS', $page, $extra_action_icons);
                            ?>
                            <td class="dataTableContent text-right actions">
                                <div class="btn-group">
                                    <a href="<?= zen_href_link(FILENAME_EZPAGES_ADMIN, ($currentPage !== 0 ? 'page=' . $currentPage . '&' : '') . 'ezID=' . $page['pages_id'] . '&action=new') ?>" title="<?= ICON_EDIT ?>" class="btn btn-sm btn-default btn-edit" role="button">
                                        <?= zen_icon('pencil', '', 'lg', hidden: true) ?>
                                    </a>
                                    <?= $extra_action_icons ?>
                                    <?php
                                    if (isset($ezInfo) && is_object($ezInfo) && ($page['pages_id'] == $ezInfo->pages_id)) {
                                        echo zen_icon('caret-right', '', '2x', true);
                                    } else { ?>
                                        <a href="<?= zen_href_link(FILENAME_EZPAGES_ADMIN, ($currentPage !== 0 ? 'page=' . $currentPage . '&' : '') . (isset($page['pages_id']) ? 'ezID=' . $page['pages_id'] : '')) ?>" title="<?= IMAGE_ICON_INFO ?>" role="button">
                                            <?= zen_icon('circle-info', '', '2x', true) ?>
                                        </a>
                                        <?php
                                    } ?>
                                </div>
                            </td>
                            </tr>
                            <?php
                        }
                        ?>
                        </tbody>
                    </table>
                </div>
                <div class="col-xs-12 col-sm-12 col-md-3 col-lg-3 configurationColumnRight">
                    <?php
                    $heading = [];
                    $contents = [];
                    switch ($action) {
                        case 'delete':
                            $heading[] = ['text' => '<h4>' . $ezInfo->pages_title . '</h4>'];

                            $contents = ['form' => zen_draw_form('pages', FILENAME_EZPAGES_ADMIN, 'page=' . $_GET['page'] . '&action=deleteconfirm') . zen_draw_hidden_field('ezID', $ezInfo->pages_id)];
                            $contents[] = ['text' => TEXT_INFO_DELETE_INTRO];
                            $contents[] = ['text' => '<br><b>' . $ezInfo->pages_title . '</b>'];

                            $contents[] = [
                                'align' => 'center',
                                'text' => '<br><button type="submit" class="btn btn-danger">' . IMAGE_DELETE . '</button>
                                        <a href="' . zen_href_link(FILENAME_EZPAGES_ADMIN, 'page=' . $_GET['page'] . '&ezID=' . $_GET['ezID']) . '" class="btn btn-default" role="button">' . IMAGE_CANCEL . '</a>',
                            ];
                            break;
                        default:
                            if (!empty($ezInfo) && is_object($ezInfo)) {
                                $heading[] = ['text' => '<h4>' . TEXT_PAGE_TITLE . '&nbsp;' . $ezInfo->pages_title . '&nbsp;|&nbsp;' . TEXT_CHAPTER . '&nbsp;' . $ezInfo->toc_chapter . '</h4>'];

                                $zv_link_method_cnt = 0;
                                if ($ezInfo->alt_url !== '') {
                                    $zv_link_method_cnt++;
                                }
                                if ($ezInfo->alt_url_external !== '') {
                                    $zv_link_method_cnt++;
                                }
                                if ($ezInfo->pages_html_text !== '' && mb_strlen(trim($ezInfo->pages_html_text)) > 6) {
                                    $zv_link_method_cnt++;
                                }

                                if ($zv_link_method_cnt > 1) {
                                    $contents[] = ['text' => zen_icon('status-red', IMAGE_ICON_STATUS_RED_EZPAGES) . ' &nbsp;' . '<b>' . TEXT_WARNING_MULTIPLE_SETTINGS . '</b>'];
                                }

                                $contents[] = ['text' => TEXT_ALT_URL . (empty($ezInfo->alt_url) ? '&nbsp;' . TEXT_NONE : '<br>' . $ezInfo->alt_url)];
                                $contents[] = ['text' => TEXT_ALT_URL_EXTERNAL . (empty($ezInfo->alt_url_external) ? '&nbsp;' . TEXT_NONE : '<br>' . $ezInfo->alt_url_external)];
                                $ez_content = strip_tags($ezInfo->pages_html_text);
                                $ez_sub_content = zen_trunc_string($ez_content, (int)zen_config('MAX_PREVIEW'));
                                $contents[] = ['text' => TEXT_PAGES_HTML_TEXT . '<br>' . $ez_sub_content];

                                $contents[] = [
                                    'align' => 'text-center',
                                    'text' => '<br><a href="' . zen_href_link(FILENAME_EZPAGES_ADMIN, 'page=' . $_GET['page'] . '&ezID=' . $ezInfo->pages_id . '&action=new') . '" class="btn btn-primary" role="button">' . IMAGE_EDIT . '</a>
                                           <a href="' . zen_href_link(FILENAME_EZPAGES_ADMIN, 'page=' . $_GET['page'] . '&ezID=' . $ezInfo->pages_id . '&action=delete') . '" class="btn btn-warning" role="button">' . IMAGE_DELETE . '</a>',
                                ];

                                if ($ezInfo->date_status_change) {
                                    $contents[] = ['text' => '<br>' . sprintf(TEXT_PAGES_STATUS_CHANGE, zen_date_short($ezInfo->date_status_change))];
                                }
                            }
                            break;
                    }

                    if (!empty($heading) && !empty($contents)) {
                        $box = new box;
                        echo $box->infoBox($heading, $contents);
                    }
                    ?>
                </div>
            </div>
            <div class="row">
                <table class="table">
                    <tr>
                        <td><?= $pages_split->display_count($pages_query_numrows, zen_config('MAX_DISPLAY_SEARCH_RESULTS_EZPAGE'), $_GET['page'], TEXT_DISPLAY_NUMBER_OF_PAGES) ?></td>
                        <td class="text-right"><?= $pages_split->display_links($pages_query_numrows, zen_config('MAX_DISPLAY_SEARCH_RESULTS_EZPAGE'), zen_config('MAX_DISPLAY_PAGE_LINKS'), $_GET['page'], zen_get_all_get_params(['page', 'info', 'x', 'y', 'ezID'])) ?></td>
                    </tr>
                    <tr>
                        <td class="text-right" colspan="2"><a href="<?= zen_href_link(FILENAME_EZPAGES_ADMIN, 'action=new') ?>" class="btn btn-primary" role="button"><?= IMAGE_NEW_PAGE ?></a></td>
                    </tr>
                </table>
            </div>
            <?php
        }
        ?>
        <!-- body_text_eof //-->
    </div>
    <!-- body_eof //-->

    <!-- footer //-->
    <?php
    require DIR_WS_INCLUDES . 'footer.php'; ?>
    <!-- footer_eof //-->
    </body>
    </html>
<?php
require DIR_WS_INCLUDES . 'application_bottom.php'; ?>
