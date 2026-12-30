<?php
/**
 * @copyright Copyright 2003-2025 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 * @version $Id: torvista 2025 Mar 23 Modified in v2.2.0 $
 */
// Display the modal and the original image. Contained in the wrapping image-grid div.
?>
<!-- Modal -->
<div id="<?= $modal_id ?>" class="imgmodal" role="dialog" aria-modal="true" aria-label="<?= zen_output_string($image['products_name']) ?>">
    <div id="<?= $modal_content_id ?>" class="imgmodal-content">
        <div onclick="closeModal('<?= $modal_id ?>')">
            <?= zen_image($image['products_image_large'], $image['products_name'], '', '', 'class="centered-image"') ?>
            <button type="button" class="imgmodal-close" aria-label="<?= ARIA_CLOSE_LARGER_IMAGE ?>"><i class="fa-solid fa-circle-xmark" aria-hidden="true"></i></button>
            <div class="center"><?= $image['products_name'] ?></div>
            <?php /*
            <div class="imgLink center"><?= TEXT_CLOSE_WINDOW_IMAGE ?></div>
            */ ?>
        </div>
    </div>
</div>
<div class="back">
    <a id="<?= $modal_link_id ?>" <?= $modal_link_attributes ?>><?= $modal_link_img ?>
    <?php /*
    <div class="imgLink center"><?= TEXT_CLICK_TO_ENLARGE ?></div>
     */ ?>
    </a>
</div>
