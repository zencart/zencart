<?php
/**
 * pop up image additional
 *
 * @copyright Copyright 2003-2025 Zen Cart Development Team
 * @copyright Portions Copyright 2003 osCommerce
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 * @version $Id: DrByte 2025 Oct 29 Modified in v2.2.0 $
 */
// set $pid before the notifier starts
$pid = $_GET['pID'] ?? $_GET['pid'] ?? $_GET['products_id'] ?? $_GET['product_id'] ?? 0;

// This should be first line of the script:
  $zco_notifier->notify('NOTIFY_HEADER_START_POPUP_IMAGES_ADDITIONAL');

  $_SESSION['navigation']->remove_current_page();

  $products_values_query = "SELECT pd.products_name, p.products_image
                            FROM " . TABLE_PRODUCTS . " p
                            left join " . TABLE_PRODUCTS_DESCRIPTION . " pd
                            on p.products_id = pd.products_id
                            WHERE p.products_status = 1
                            and p.products_id = :productsID
                            and pd.language_id = :languagesID ";

  $products_values_query = $db->bindVars($products_values_query, ':productsID', $pid, 'integer');
  $products_values_query = $db->bindVars($products_values_query, ':languagesID', $_SESSION['languages_id'], 'integer');

  $products_values = $db->Execute($products_values_query);

  $products_image = '';
  if (!$products_values->EOF) {
    $products_image = $products_values->fields['products_image'];
  }

  if ($products_image === '') {
      $products_image_extension = '';
      $products_image_base = '';
      $products_image_medium = '';
      $products_image_large = '';
  } else {
      $products_image_extension = '.' . pathinfo($products_image, PATHINFO_EXTENSION);
      $products_image_base = substr($products_image, 0, -strlen($products_image_extension));
      $products_image_medium = $products_image_base . zen_config('IMAGE_SUFFIX_MEDIUM') . $products_image_extension;
      $products_image_large = $products_image_base . zen_config('IMAGE_SUFFIX_LARGE') . $products_image_extension;
  }

  $requested_image = str_replace(' ', '+', stripslashes((string)($_GET['products_image_large_additional'] ?? '')));
  $_GET['products_image_large_additional'] = '';

  // -----
  // The requested image must be an image file that resides within an allowed base directory.  Image-handling
  // plugins that serve their large images from another directory can add it via this notifier.
  //
  // $p1 ... (n/a) ... An empty array, not applicable.
  // $p2 ... (r/w) ... A reference to the array of allowed base directories, relative to the store's root.
  //
  $allowed_image_bases = [DIR_WS_IMAGES];
  $zco_notifier->notify('NOTIFY_POPUP_IMAGES_ADDITIONAL_ALLOWED_BASES', [], $allowed_image_bases);
  $allowed_image_extensions = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif'];

  $realUserPath = ($requested_image === '') ? false : realpath($requested_image);
  if ($realUserPath !== false && in_array(strtolower(pathinfo($realUserPath, PATHINFO_EXTENSION)), $allowed_image_extensions, true)) {
      foreach ($allowed_image_bases as $allowed_base) {
          $realBase = realpath((string)$allowed_base);
          if ($realBase !== false && str_starts_with($realUserPath, rtrim($realBase, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)) {
              $_GET['products_image_large_additional'] = $requested_image;
              break;
          }
      }
  }

  // This should be last line of the script:
  $zco_notifier->notify('NOTIFY_HEADER_END_POPUP_IMAGES_ADDITIONAL');
