<?php

/**
 * Common Template - tpl_header.php
 *
 * @copyright Copyright 2003-2022 Zen Cart Development Team
 * @copyright Portions Copyright 2003 osCommerce
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 * @version $Id: John 2022 Jul 07 Modified in v1.5.8-alpha $
 */
/**
 * @var string $current_page_base
 * @var messageStack $messageStack
 * @var template_func $template
 * @var TemplateSettings $tplSetting
 */

// Display all header alerts via messageStack:
if ($messageStack->size('header') > 0) {
    echo $messageStack->output('header');
}
if (!empty($_GET['error_message'])) {
    echo zen_output_string_protected(urldecode($_GET['error_message']));
}
if (!empty($_GET['info_message'])) {
    echo zen_output_string_protected($_GET['info_message']);
}
// check whether to only display errors/alerts, or to also display the rest of the header
if (isset($flag_disable_header) && $flag_disable_header === true) {
    // do early-return from this template since $flag_disable_header is true
    return;
}
?>

<!--bof-header logo and navigation display-->
<div id="headerWrapper">
    <!--bof-navigation display-->
    <div id="navMainWrapper">
        <div id="navMain">
            <ul class="back">
                <li><a href="<?= HTTP_SERVER . DIR_WS_CATALOG ?>"><?= HEADER_TITLE_CATALOG ?></a></li>
                <?php
                if (zen_is_logged_in() && !zen_in_guest_checkout()) {
                    ?>
                    <li><a href="<?= zen_href_link(FILENAME_LOGOFF, '', 'SSL') ?>"><?= HEADER_TITLE_LOGOFF ?></a></li>
                    <li><a href="<?= zen_href_link(FILENAME_ACCOUNT, '', 'SSL') ?>"><?= HEADER_TITLE_MY_ACCOUNT ?></a></li>
                    <?php
                } else {
                    if (zen_config('STORE_STATUS') === '0') {
                        ?>
                        <li><a href="<?= zen_href_link(FILENAME_LOGIN, '', 'SSL') ?>"><?= HEADER_TITLE_LOGIN ?></a></li>
                        <?php
                    }
                } ?>
                <?php
                if ($_SESSION['cart']->count_contents() != 0) { ?>
                    <li><a href="<?= zen_href_link(FILENAME_SHOPPING_CART, '', 'NONSSL') ?>"><?= HEADER_TITLE_CART_CONTENTS ?></a></li>
                    <li><a href="<?= zen_href_link(FILENAME_CHECKOUT_SHIPPING, '', 'SSL') ?>"><?= HEADER_TITLE_CHECKOUT ?></a></li>
                    <?php
                } ?>
            </ul>
        </div>
        <div id="navMainSearch">
            <?php require DIR_WS_MODULES . zen_get_module_sidebox_directory('search_header.php'); ?>
        </div>
        <br class="clearBoth">
    </div>
    <!--eof-navigation display-->

    <!--bof-branding display-->
    <div id="logoWrapper">
        <div id="logo"><a href="<?= HTTP_SERVER . DIR_WS_CATALOG ?>"><?= zen_image($template->get_template_dir(HEADER_LOGO_IMAGE, DIR_WS_TEMPLATE, $current_page_base, 'images') . '/' . HEADER_LOGO_IMAGE, HEADER_ALT_TEXT) ?></a></div>
        <?php
        if (HEADER_SALES_TEXT !== '' || (!empty($tplSetting->SHOW_BANNERS_GROUP_SET2 && $banner = zen_banner_exists('dynamic', $tplSetting->SHOW_BANNERS_GROUP_SET2)))) { ?>
            <div id="taglineWrapper">
                <?php
                if (HEADER_SALES_TEXT !== '') {
                    ?>
                    <div id="tagline"><?= HEADER_SALES_TEXT ?></div>
                    <?php
                }
                ?>

                <?php
                if (!empty($tplSetting->SHOW_BANNERS_GROUP_SET2) && $banner = zen_banner_exists('dynamic', $tplSetting->SHOW_BANNERS_GROUP_SET2)) {
                    if ($banner->RecordCount() > 0) {
                        ?>
                        <div id="bannerTwo" class="banners"><?= zen_display_banner('static', $banner) ?></div>
                        <?php
                    }
                }
                ?>
            </div>
            <?php
        } // no HEADER_SALES_TEXT or SHOW_BANNERS_GROUP_SET2 ?>
    </div>
    <!--eof-branding display-->
    <!--eof-header logo and navigation display-->
    <br class="clearBoth">

    <!--bof-optional categories tabs navigation display-->
    <?php require $template->get_template_dir('tpl_modules_categories_tabs.php', DIR_WS_TEMPLATE, $current_page_base, 'templates') . '/tpl_modules_categories_tabs.php'; ?>
    <!--eof-optional categories tabs navigation display-->

    <!--bof-header ezpage links-->
    <?php
    if ($tplSetting->EZPAGES_STATUS_HEADER === '1' || ($tplSetting->EZPAGES_STATUS_HEADER === '2' && zen_is_whitelisted_admin_ip())) { ?>
        <?php
        require $template->get_template_dir('tpl_ezpages_bar_header.php', DIR_WS_TEMPLATE, $current_page_base, 'templates') . '/tpl_ezpages_bar_header.php'; ?>
        <?php
    } ?>
    <!--eof-header ezpage links-->
</div>
