<?php
/**
 * Module Template for responsive mobile support
 *
 * @copyright Copyright 2003-2024 Zen Cart Development Team
 * @copyright Portions Copyright 2003 osCommerce
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 * @version $Id: DrByte 2024 Aug 26 Modified in v2.1.0-alpha2 $
 */
?>

<nav id="menu" aria-label="<?= ARIA_SITE_NAVIGATION ?>">
  <ul>
    <li><?php echo '<a href="' . HTTP_SERVER . DIR_WS_CATALOG . '">'; ?><?php echo HEADER_TITLE_CATALOG; ?></a></li>
<?php  if (DEFINE_CONTACT_US_STATUS <= 1) { ?>
    <li><a href="<?php echo zen_href_link(FILENAME_CONTACT_US, '', 'SSL'); ?>"><?php echo BOX_INFORMATION_CONTACT; ?></a></li>
<?php  } ?>
<?php
// -----
// The following flag is set by /includes/init_includes/init_common_elements.php; refer to that module's
// comments for the way to override this setting.
//
if ($flag_show_about_us_sidebox_link === true) {
?>
    <li><?php echo '<a href="' . zen_href_link(FILENAME_ABOUT_US) . '">' . BOX_INFORMATION_ABOUT_US . '</a>'; ?></li>
<?php
}
?>
<?php if (zen_is_logged_in() && !zen_in_guest_checkout()) { ?>
    <li><a href="<?php echo zen_href_link(FILENAME_LOGOFF, '', 'SSL'); ?>"><?php echo HEADER_TITLE_LOGOFF; ?></a></li>
    <li><a href="<?php echo zen_href_link(FILENAME_ACCOUNT, '', 'SSL'); ?>"><?php echo HEADER_TITLE_MY_ACCOUNT; ?></a></li>
<?php
  } elseif (STORE_STATUS == '0') {
?>
    <li><a href="<?php echo zen_href_link(FILENAME_LOGIN, '', 'SSL'); ?>"><?php echo HEADER_TITLE_LOGIN; ?></a></li>
<?php } ?>
<?php if ($_SESSION['cart']->count_contents() > 0) { ?>
    <li><a href="<?php echo zen_href_link(FILENAME_SHOPPING_CART, '', 'NONSSL'); ?>"><?php echo HEADER_TITLE_CART_CONTENTS; ?></a></li>
    <li><a href="<?php echo zen_href_link(FILENAME_CHECKOUT_SHIPPING, '', 'SSL'); ?>"><?php echo HEADER_TITLE_CHECKOUT; ?></a></li>
<?php }?>

    <li><span><?php echo BOX_HEADING_CATEGORIES; ?></span>
<?php
// load the UL-generator class and produce the menu list dynamically from there
require_once DIR_WS_CLASSES . 'categories_ul_generator.php';
$zen_CategoriesUL = new zen_categories_ul_generator(parent_group_end_string: "</ul>", child_end_string: "</li>\n");
$menulist = $zen_CategoriesUL->buildTree(true);
$menulist = str_replace(
    ['"level4"', '"level3"', '"level2"', '"level1"', '<li>', "</li>\n</ul>\n</li>\n</ul>\n"],
    ['"level5"', '"level4"', '"level3"', '"level2"', '<li>', "</li>\n</ul>\n"],
    $menulist);
echo $menulist;
?>
    </li>

<?php
  if (SHOW_CATEGORIES_BOX_SPECIALS === 'true') {
   $show_this = $db->Execute("SELECT s.products_id FROM " . TABLE_SPECIALS . " s WHERE s.status= 1", 1);
   if ($show_this->RecordCount() > 0) { ?>
    <li><a class="category-links" href="<?php echo zen_href_link(FILENAME_SPECIALS); ?>"><?php echo CATEGORIES_BOX_HEADING_SPECIALS; ?></a></li>
<?php
    }
  }
?>

<?php if (SHOW_CATEGORIES_BOX_PRODUCTS_NEW === 'true') {
      // display limits
      $display_limit = zen_get_new_date_range();

      $show_this = $db->Execute("SELECT p.products_id
                                 FROM " . TABLE_PRODUCTS . " p
                                 WHERE p.products_status = 1 " . $display_limit, 1);
      if ($show_this->RecordCount() > 0) {
?>
    <li><a class="category-links" href="<?php echo zen_href_link(FILENAME_PRODUCTS_NEW); ?>"><?php echo CATEGORIES_BOX_HEADING_WHATS_NEW; ?></a></li>
<?php
    }
  }
?>
<?php if (SHOW_CATEGORIES_BOX_FEATURED_PRODUCTS === 'true') {
       $show_this = $db->Execute("SELECT products_id FROM " . TABLE_FEATURED . " WHERE status= 1", 1);
       if ($show_this->RecordCount() > 0) {
?>
    <li><a class="category-links" href="<?php echo zen_href_link(FILENAME_FEATURED_PRODUCTS); ?>"><?php echo CATEGORIES_BOX_HEADING_FEATURED_PRODUCTS; ?></a></li>
<?php
    }
  }
?>
<?php if (SHOW_CATEGORIES_BOX_FEATURED_CATEGORIES === 'true') {
       $show_this = $db->Execute("SELECT categories_id FROM " . TABLE_FEATURED_CATEGORIES . " WHERE status= 1", 1);
       if ($show_this->RecordCount() > 0) {
?>
    <li><a class="category-links" href="<?php echo zen_href_link(FILENAME_FEATURED_CATEGORIES); ?>"><?php echo CATEGORIES_BOX_HEADING_FEATURED_CATEGORIES; ?></a></li>
<?php
    }
  }
?>
<?php if (SHOW_CATEGORIES_BOX_PRODUCTS_ALL === 'true') { ?>
    <li><a class="category-links" href="<?php echo zen_href_link(FILENAME_PRODUCTS_ALL); ?>"><?php echo CATEGORIES_BOX_HEADING_PRODUCTS_ALL; ?></a></li>
<?php } ?>

    <li><span><?php echo BOX_HEADING_INFORMATION; ?></span>
      <ul>
<?php if (DEFINE_SHIPPINGINFO_STATUS <= 1) { ?>
        <li><a href="<?php echo zen_href_link(FILENAME_SHIPPING); ?>"><?php echo BOX_INFORMATION_SHIPPING; ?></a></li>
<?php } ?>
<?php if (DEFINE_PRIVACY_STATUS <= 1) { ?>
        <li><a href="<?php echo zen_href_link(FILENAME_PRIVACY); ?>"><?php echo BOX_INFORMATION_PRIVACY; ?></a></li>
<?php } ?>
<?php if (DEFINE_CONDITIONS_STATUS <= 1) { ?>
        <li><a href="<?php echo zen_href_link(FILENAME_CONDITIONS); ?>"><?php echo BOX_INFORMATION_CONDITIONS; ?></a></li>
<?php } ?>
<?php
// -----
// The following flag is set by /includes/init_includes/init_common_elements.php; refer to that module's
// comments for the way to override this setting.
//
if ($flag_show_accessibility_sidebox_link === true) {
?>
    <li><?php echo '<a href="' . zen_href_link(FILENAME_ACCESSIBILITY) . '">' . BOX_INFORMATION_ACCESSIBILITY . '</a>'; ?></li>
<?php
}
?>
<?php if (!empty($external_bb_url) && !empty($external_bb_text)) { // forum/bb link ?>
        <li><a href="<?php echo $external_bb_url; ?>" rel="noopener" target="_blank"><?php echo $external_bb_text; ?></a></li>
<?php } ?>
<?php if (DEFINE_SITE_MAP_STATUS <= 1) { ?>
        <li><a href="<?php echo zen_href_link(FILENAME_SITE_MAP); ?>"><?php echo BOX_INFORMATION_SITE_MAP; ?></a></li>
<?php } ?>
<?php if (defined('MODULE_ORDER_TOTAL_GV_STATUS') && MODULE_ORDER_TOTAL_GV_STATUS === 'true') { ?>
        <li><a href="<?php echo zen_href_link(FILENAME_GV_FAQ); ?>"><?php echo BOX_INFORMATION_GV; ?></a></li>
<?php } ?>
<?php if (DEFINE_DISCOUNT_COUPON_STATUS <= 1 && defined('MODULE_ORDER_TOTAL_COUPON_STATUS') && MODULE_ORDER_TOTAL_COUPON_STATUS === 'true') { ?>
        <li><a href="<?php echo zen_href_link(FILENAME_DISCOUNT_COUPON); ?>"><?php echo BOX_INFORMATION_DISCOUNT_COUPONS; ?></a></li>
<?php } ?>
<?php if (SHOW_NEWSLETTER_UNSUBSCRIBE_LINK === 'true') { ?>
        <li><a href="<?php echo zen_href_link(FILENAME_UNSUBSCRIBE); ?>"><?php echo BOX_INFORMATION_UNSUBSCRIBE; ?></a></li>
<?php } ?>
<?php if (DEFINE_PAGE_2_STATUS <= 1) { ?>
        <li><a href="<?php echo zen_href_link(FILENAME_PAGE_2); ?>"><?php echo BOX_INFORMATION_PAGE_2; ?></a></li>
<?php } ?>
<?php if (DEFINE_PAGE_3_STATUS <= 1) { ?>
        <li><a href="<?php echo zen_href_link(FILENAME_PAGE_3); ?>"><?php echo BOX_INFORMATION_PAGE_3; ?></a></li>
<?php } ?>
<?php if (DEFINE_PAGE_4_STATUS <= 1) { ?>
        <li><a href="<?php echo zen_href_link(FILENAME_PAGE_4); ?>"><?php echo BOX_INFORMATION_PAGE_4; ?></a></li>
<?php } ?>
      </ul>
    </li>

<?php
  include(DIR_WS_MODULES . zen_get_module_directory('ezpages_mobile.php'));
  if (!empty($var_linksList)) {
?>
    <li><span><?php echo BOX_HEADING_EZPAGES; ?></span>
      <ul>
<?php
    for ($i=1, $n=count($var_linksList); $i<=$n; $i++) {
      echo '<li><a href="' . $var_linksList[$i]['link'] . '">' . $var_linksList[$i]['name'] . '</a></li>' . "\n";
    }
?>
      </ul>
    </li>
<?php
  }
?>

    <li id="menu-search">
      <?php require(DIR_WS_MODULES . zen_get_module_sidebox_directory('search_header.php')); ?>
    </li>

  </ul>
</nav>

<script src="<?php echo $template->get_template_dir('jquery.mmenu.min.all.js',DIR_WS_TEMPLATE, $current_page_base,'jscript') . '/jquery.mmenu.min.all.js' ?>"></script>
<script>
  $(function() {
    $("#menu")
      .mmenu({
        slidingSubmenus : false,
        extensions : [ "theme-dark", "effect-listitems-slide" ],
        iconPanels: {
          add : true,
          visible: 1
        },
        navbar: {
          add : false
        },
        counters: true
      }).on('click', 'a[href^="#/"]', function() {
        return false;
      });

    // -----
    // Make the menu usable from a keyboard and by screen readers.  The mmenu script blocks the Tab key while the
    // menu is open, doesn't move the focus and doesn't name its submenu buttons.
    //
    var menu = $("#menu");
    var menuApi = menu.data("mmenu");
    var menuOpener = $('.header a[href="#menu"]');
    var submenuButtons = menu.find("a.mm-next");
    var updateSubmenuButtons = function() {
      submenuButtons.each(function() {
        $(this).attr("aria-expanded", $(this).parent().hasClass("mm-opened") ? "true" : "false");
      });
    };

    $(window).off("keydown.mm-offCanvas");
    menu.find("a.mm-subblocker").attr({"aria-hidden": "true", "tabindex": "-1"});
    submenuButtons.each(function() {
      var submenuName = $(this).nextAll("a, span").first().text();
      $(this).attr({"role": "button", "aria-label": <?= json_encode(ARIA_SUBMENU_FOR, JSON_HEX_TAG) ?>.replace("%s", submenuName)});
    });
    updateSubmenuButtons();
    menuOpener.attr("aria-expanded", "false");

    menuApi.bind("openPanel", updateSubmenuButtons);
    menuApi.bind("closePanel", updateSubmenuButtons);
    menuApi.bind("opened", function() {
      menuOpener.attr("aria-expanded", "true");
      menu.find("a:visible").not(".mm-subblocker").first().trigger("focus");
    });
    menuApi.bind("closed", function() {
      menuOpener.attr("aria-expanded", "false").trigger("focus");
    });

    $(document).on("keydown", function(event) {
      if (!$("html").hasClass("mm-opened")) {
        return;
      }
      if (event.key === "Escape") {
        menuApi.close();
        return;
      }
      if (event.key === " " && $(event.target).is("a.mm-next")) {
        event.preventDefault();
        event.target.click();
        return;
      }
      if (event.key !== "Tab") {
        return;
      }
      // Keep the focus in the menu; the page behind it is blocked.
      var stops = menu.find("a, input, button").filter(":visible").not('[tabindex="-1"], [type="hidden"]');
      var position = stops.index(document.activeElement);
      if (event.shiftKey && position <= 0) {
        event.preventDefault();
        stops.last().trigger("focus");
      } else if (!event.shiftKey && (position === -1 || position === stops.length - 1)) {
        event.preventDefault();
        stops.first().trigger("focus");
      }
    });
  });
</script>
