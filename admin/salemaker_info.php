<?php
/**
 * @copyright Copyright 2003-2024 Zen Cart Development Team
 * @copyright Portions Copyright 2003 osCommerce
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 * @version $Id: neekfenwick 2023 July 04 Modified in v2.0.0-alpha1 $
 */
//
require("includes/application_top.php");
?>
<!doctype html>
<html <?php echo HTML_PARAMS; ?>>
  <head>
    <?php require DIR_WS_INCLUDES . 'admin_html_head.php'; ?>
  </head>
  <body>
    <h1 class="text-center"><?php echo HEADING_TITLE; ?></h1>
    <?php echo zen_draw_separator(); ?>
    <h3><?php echo SUBHEADING_TITLE; ?></h3>
    <div class="main"><?php echo INFO_TEXT; ?></div>
    <p align="center" class="main"><a href="javascript:window.close();"><?php echo TEXT_CLOSE_WINDOW; ?></a></p>
  </body>
</html>
<?php
require(DIR_WS_INCLUDES . 'application_bottom.php');
