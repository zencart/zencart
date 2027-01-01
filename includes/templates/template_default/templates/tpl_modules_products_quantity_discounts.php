<?php
/**
 * Module Template
 *
 * @copyright Copyright 2003-2022 Zen Cart Development Team
 * @copyright Portions Copyright 2003 osCommerce
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 * @version $Id: DrByte 2020 Dec 25 Modified in v1.5.8-alpha $
 */

?>
<div id="productQuantityDiscounts" tabindex="0" role="group" aria-labelledby="quantityDiscountsTitle">
<?php
  if ($zc_hidden_discounts_on) {
?>
  <table id="quantityDiscountsDetails">
    <caption id="quantityDiscountsTitle"><?php echo TEXT_HEADER_DISCOUNTS_OFF; ?></caption>
    <tr>
      <td class="alignCenter">
      <?php echo $zc_hidden_discounts_text; ?>
      </td>
    </tr>
  </table>
<?php } else { ?>
  <table id="quantityDiscountsDetails">
    <caption id="quantityDiscountsTitle">
<?php
  switch ($products_discount_type) {
    case '1':
      echo TEXT_HEADER_DISCOUNT_PRICES_PERCENTAGE;
      break;
    case '2':
      echo TEXT_HEADER_DISCOUNT_PRICES_ACTUAL_PRICE;
      break;
    case '3':
      echo TEXT_HEADER_DISCOUNT_PRICES_AMOUNT_OFF;
      break;
  }
?>
    </caption>
<?php
  // Each quantity is the column heading for the price below it.
  $discount_tax_rate = zen_get_tax_rate($products_tax_class_id);
  // Each row has at most $discount_col_cnt discounts; the first row also has the base price.
  $discounts_per_row = ($discount_col_cnt > 0) ? $discount_col_cnt : max(1, count($quantityDiscounts));
  $discount_rows = array_chunk($quantityDiscounts, $discounts_per_row) ?: [[]];
  array_unshift($discount_rows[0], ['show_qty' => $show_qty, 'discounted_price' => $show_price]);
  $cells_per_row = count($discount_rows[0]);
  foreach ($discount_rows as $discount_row) {
    $empty_cells = $cells_per_row - count($discount_row);
?>
    <tbody>
    <tr>
<?php
    foreach ($discount_row as $discount_cell) {
?>
      <th scope="col"><?php echo $discount_cell['show_qty']; ?></th>
<?php
    }
    if ($empty_cells > 0) {
?>
      <td colspan="<?php echo $empty_cells; ?>"></td>
<?php
    }
?>
    </tr>
    <tr>
<?php
    foreach ($discount_row as $discount_cell) {
?>
      <td class="alignCenter"><?php echo $currencies->display_price($discount_cell['discounted_price'], $discount_tax_rate); ?></td>
<?php
    }
    if ($empty_cells > 0) {
?>
      <td colspan="<?php echo $empty_cells; ?>"></td>
<?php
    }
?>
    </tr>
    </tbody>
<?php
  }
  if (zen_has_product_attributes($products_id_current)) {
?>
    <tfoot>
    <tr>
      <td colspan="<?php echo $cells_per_row; ?>" class="alignCenter">
        <?php echo TEXT_FOOTER_DISCOUNT_QUANTITIES; ?>
      </td>
    </tr>
    </tfoot>
<?php } ?>
  </table>
<?php } // hide discounts ?>
</div>
<script>
  (function () {
    /**
     * Keyboard users need a Tab stop here only when the table is wide enough to scroll.
     */
    var box = document.getElementById('productQuantityDiscounts');
    if (!box || !('ResizeObserver' in window)) {
      return;
    }
    var observer = new ResizeObserver(function () {
      var scrolls = getComputedStyle(box).overflowX !== 'visible' && box.scrollWidth > box.clientWidth;
      if (scrolls) {
        box.setAttribute('tabindex', '0');
      } else {
        box.removeAttribute('tabindex');
      }
    });
    observer.observe(box);
    observer.observe(document.getElementById('quantityDiscountsDetails'));
  })();
</script>
