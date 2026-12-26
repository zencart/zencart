<?php

declare(strict_types=1);

/**
 * Common Template - tpl_box_default_left.php
 *
 * @copyright Copyright 2003-2022 Zen Cart Development Team
 * @copyright Portions Copyright 2003 osCommerce
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 * @version $Id: DrByte 2020 Jul 10 Modified in v1.5.8-alpha $
 */
/**
 * @var string $box_id
 * @var int $column_width
 * @var string $content
 * @var string $title
 * @var bool|string $title_link
 */

if (!empty($title_link)) {
    $title = '<a href="' . zen_href_link($title_link) . '">' . $title . BOX_HEADING_LINKS . '</a>';
}
?>
<!--// bof: <?= $box_id ?> //-->
<div class="leftBoxContainer" id="<?= str_replace('_', '-', $box_id) ?>" style="width:<?= $column_width ?>px;">
    <h3 class="leftBoxHeading" id="<?= str_replace('_', '-', $box_id) . 'Heading' ?>"><?= $title ?></h3>
    <?= $content ?>
</div>
<!--// eof: <?= $box_id ?> //-->
