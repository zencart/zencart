<?php
/**
 * Module Template
 *
 * @copyright Copyright 2003-2025 Zen Cart Development Team
 * @copyright Portions Copyright 2003 osCommerce
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 * @version $Id: DrByte 2025 Oct 10 Modified in v2.2.0 $
 */
require DIR_WS_MODULES . zen_get_module_directory(FILENAME_MAIN_PRODUCT_IMAGE);
?>

<!-- Modal HTML -->
<div id="imageModalPrimary" class="imgmodal" role="dialog" aria-modal="true" aria-label="<?= zen_output_string($products_name) ?>">
    <div class="imgmodal-content">
        <div onclick="closeModal('imageModalPrimary')">
        <?php echo zen_image($products_image_large, $products_name, '', '', 'class="centered-image"'); ?>
        <button type="button" class="imgmodal-close" aria-label="<?= ARIA_CLOSE_LARGER_IMAGE ?>"><i class="fa-solid fa-circle-xmark" aria-hidden="true"></i></button>
        <div class="center"><?php echo $products_name; ?></div>
<!--        <div class="imgLink center">--><?php //echo TEXT_CLOSE_WINDOW_IMAGE; ?><!--</div>-->
        </div>
    </div>
</div>
<div id="productMainImage" class="centeredContent back">
    <a href="javascript:void(0);" onclick="openModal('imageModalPrimary')" aria-haspopup="dialog" aria-label="<?= zen_output_string($products_name . ' - ' . TEXT_CLICK_TO_ENLARGE) ?>">
        <?php echo zen_image($products_image_medium, $products_name, MEDIUM_IMAGE_WIDTH, MEDIUM_IMAGE_HEIGHT); ?>
        <br>
<!--        <div class="imgLink center">--><?php //echo TEXT_CLICK_TO_ENLARGE; ?><!--</div>-->
    </a>
</div>
