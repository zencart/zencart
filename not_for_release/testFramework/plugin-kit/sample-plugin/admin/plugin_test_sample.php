<?php
require 'includes/application_top.php';
require_once dirname(__DIR__) . '/catalog/includes/classes/PluginTestSampleGreeting.php';
?>
<!doctype html>
<html <?= HTML_PARAMS ?>>
  <head>
    <?php require DIR_WS_INCLUDES . 'admin_html_head.php'; ?>
  </head>
  <body>
    <?php require DIR_WS_INCLUDES . 'header.php'; ?>
    <div class="container-fluid">
      <h1><?= PluginTestSampleGreeting::greeting('admin') ?></h1>
    </div>
    <?php require DIR_WS_INCLUDES . 'footer.php'; ?>
  </body>
</html>
<?php
require DIR_WS_INCLUDES . 'application_bottom.php';
