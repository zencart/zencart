<?php

/**
 * Shipping Estimator module
 *
 * Customized by: Linda McGrath osCommerce@WebMakers.com to:
 * - Handles Free Shipping for orders over $total as defined in the Admin
 * - Shows Free Shipping on Virtual products
 *
 * @copyright Copyright 2003-2025 Zen Cart Development Team
 * @copyright Portions Copyright 2003 osCommerce
 * portions Copyright (c) 2003 Edwin Bekaert (edwin@ednique.com)
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 * @version $Id: DrByte 2025 Oct 16 Modified in v2.2.0 $
 */
if (!defined('IS_ADMIN_FLAG')) {
    die('Illegal Access');
}
if (isset($_POST['zone_country_id'])) {
    $_POST['zone_country_id'] = (int)$_POST['zone_country_id'];
}
if (isset($_POST['scid'])) {
    $_POST['scid'] = preg_replace('/[^a-z_0-9\- ]/i', '', $_POST['scid']);
}
?>
<!-- shipping_estimator //-->

<script>
    function shipincart_submit() {
        document.estimator.submit();
        return false;
    }
</script>

<?php
// Only do when something is in the cart
if ($_SESSION['cart']->count_contents() > 0) {
    $postcode = $_SESSION['cart_postcode'] ?? '';
    $postcode = (isset($_POST['postcode'])) ? strip_tags(addslashes($_POST['postcode'])) : $postcode;
    $state_zone_id = (isset($_SESSION['cart_zone'])) ? (int)$_SESSION['cart_zone'] : '';
    if (zen_config('ACCOUNT_STATE_DRAW_INITIAL_DROPDOWN') === 'true') {
        $state_zone_id = (isset($_POST['zone_id'])) ? (int)$_POST['zone_id'] : $state_zone_id;
    } elseif (isset($_POST['zone_country_id'], $_POST['state'])) {
        $state_value_sql =
            'SELECT zone_id
               FROM ' . TABLE_ZONES . '
              WHERE zone_country_id = '. (int)$_POST['zone_country_id'] . '
                AND (zone_name = :state OR zone_code = :state) LIMIT 1';
        $state_value_sql = $db->bindVars($state_value_sql, ':state', $_POST['state'], 'stringIgnoreNull');
        $state_value_id = $db->Execute($state_value_sql);
        $state_zone_id = (isset($state_value_id->fields['zone_id'])) ? (int)$state_value_id->fields['zone_id'] : $state_zone_id;
    }
    $selectedState = (isset($_POST['state']) ? zen_output_string_protected($_POST['state']) : '');
    // Could be placed in english.php
    // shopping cart quotes
    // shipping cost

    $sendto = 0;

    if (zen_is_logged_in() && !zen_in_guest_checkout()) {
        // user is logged in
        if (isset($_POST['address_id'])) {
            // user changed address
            $sendto = $_POST['address_id'];
        } elseif (!empty($_SESSION['sendto'])) {
            // user has previously selected a destination address
            $sendto = $_SESSION['sendto'];
        } elseif (!empty($_SESSION['cart_address_id'])) {
            // user once changed address
            $sendto = $_SESSION['cart_address_id'];
        } else {
            // first timer
            $sendto = $_SESSION['customer_default_address_id'];
        }
        $sendto = (int)$sendto;
        // The posted/saved address might not exist
        // (e.g. it was deleted from the address book during this session);
        // if so, use the customer's default address instead.
        $check_address = $db->Execute(
            'SELECT address_book_id
               FROM ' . TABLE_ADDRESS_BOOK . '
              WHERE address_book_id = ' . $sendto . '
                AND customers_id = ' . (int)$_SESSION['customer_id'] . '
              LIMIT 1'
        );
        if ($check_address->EOF) {
            $sendto = (int)$_SESSION['customer_default_address_id'];
            unset($_SESSION['shipping']);
        }
        $_SESSION['sendto'] = $sendto;
        // set session now
        $_SESSION['cart_address_id'] = $sendto;
        // set shipping to null ! multipickup changes address to store address...
        $shipping = '';
        // include the order class (uses the sendto!)
        require DIR_WS_CLASSES . 'order.php';
        $order = new order();
    } else {
        // user not logged in !
        require DIR_WS_CLASSES . 'order.php';
        $order = new order();
        if (!empty($_POST['zone_country_id'])) {
            // country is selected
            $_SESSION['country_info'] = zen_get_countries((int)$_POST['zone_country_id'], true);
            $country_info = $_SESSION['country_info'];
            $order->delivery = [
                'postcode' => $postcode,
                'country' => [
                    'id' => $_POST['zone_country_id'],
                    'title' => $country_info['countries_name'],
                    'iso_code_2' => $country_info['countries_iso_code_2'],
                    'iso_code_3' => $country_info['countries_iso_code_3'],
                ],
                'country_id' => $_POST['zone_country_id'],
                //add state zone_id
                'zone_id' => $state_zone_id,
                'format_id' => zen_get_address_format_id((int)$_POST['zone_country_id']),
                'state' => zen_db_prepare_input($_POST['state'] ?? ''),
            ];
            $_SESSION['cart_country_id'] = $_POST['zone_country_id'];
            //add state zone_id
            $_SESSION['cart_zone'] = $state_zone_id;
            $_SESSION['cart_postcode'] = $postcode;
        } elseif (!empty($_SESSION['cart_country_id'])) {
            // session is available
            $_SESSION['country_info'] = zen_get_countries((int)$_SESSION['cart_country_id'], true);
            $country_info = $_SESSION['country_info'];
            // fix here - check for error on $cart_country_id
            $order->delivery = [
                'postcode' => $postcode,
                'country' => [
                    'id' => $_SESSION['cart_country_id'],
                    'title' => $country_info['countries_name'],
                    'iso_code_2' => $country_info['countries_iso_code_2'],
                    'iso_code_3' => $country_info['countries_iso_code_3'],
                ],
                'country_id' => $_SESSION['cart_country_id'],
                'zone_id' => $state_zone_id,
                'format_id' => zen_get_address_format_id((int)$_SESSION['cart_country_id']),
                'state' => zen_db_prepare_input($_POST['state'] ?? ''),
            ];
        } else {
            // first timer
            $_SESSION['cart_country_id'] = zen_config('STORE_COUNTRY');
            $_SESSION['country_info'] = zen_get_countries((int)zen_config('STORE_COUNTRY'), true);
            $country_info = $_SESSION['country_info'];
            $order->delivery = [
                //'postcode' => '',
                'country' => [
                    'id' => zen_config('STORE_COUNTRY'),
                    'title' => $country_info['countries_name'],
                    'iso_code_2' => $country_info['countries_iso_code_2'],
                    'iso_code_3' => $country_info['countries_iso_code_3'],
                ],
                'country_id' => zen_config('STORE_COUNTRY'),
                'zone_id' => $state_zone_id,
                'format_id' => zen_get_address_format_id((int)zen_config('STORE_COUNTRY')),
                'state' => zen_db_prepare_input($_POST['state'] ?? ''),
            ];
        }
        // set the cost to be able to calculate free shipping
        $order->info = [
            'total' => $_SESSION['cart']->show_total(), // TAX ????
            'currency' => $currency ?? zen_config('DEFAULT_CURRENCY'),
            'currency_value' => $currencies->is_set($currency ?? zen_config('DEFAULT_CURRENCY')) ? $currencies->get_value($currency ?? zen_config('DEFAULT_CURRENCY')) : 1,
        ];
    }
    // weight and count needed for shipping !
    $total_weight = $_SESSION['cart']->show_weight();
    $shipping_estimator_display_weight = $total_weight;
    $total_count = $_SESSION['cart']->count_contents();
    require DIR_WS_CLASSES . 'shipping.php';
    $shipping_modules = new shipping();
    // some shipping modules need subtotal to be set.
    $order->info['subtotal'] = $_SESSION['cart']->show_total();
    $quotes = $shipping_modules->quote();

    // set selections for displaying
    $selected_country = $order->delivery['country']['id'];
    $selected_address = $sendto;
    // eo shipping cost
    // check free shipping based on order $total
    $free_shipping = $pass = false;
    if (zen_config('MODULE_ORDER_TOTAL_SHIPPING_FREE_SHIPPING') === 'true') {
        switch (zen_config('MODULE_ORDER_TOTAL_SHIPPING_DESTINATION')) {
            case 'national':
                if ($order->delivery['country_id'] == zen_config('STORE_COUNTRY')) {
                    $pass = true;
                }
                break;
            case 'international':
                if ($order->delivery['country_id'] != zen_config('STORE_COUNTRY')) {
                    $pass = true;
                }
                break;
            case 'both':
                $pass = true;
                break;
            default:
                $pass = false;
                break;
        }
        if ($pass && $_SESSION['cart']->show_total() >= zen_config('MODULE_ORDER_TOTAL_SHIPPING_FREE_SHIPPING_OVER')) {
            $free_shipping = true;
            zen_include_language_file('ot_shipping.php', '/modules/order_total/', 'inline');
        }
    }
    // begin shipping cost
    if (!$free_shipping && $_SESSION['cart']->get_content_type() !== 'virtual') {
        if (!empty($_POST['scid'])) {
            [$module, $method] = explode('_', $_POST['scid']);
            $_SESSION['cart_sid'] = $_POST['scid'];
        } elseif (!empty($_SESSION['cart_sid'])) {
            [$module, $method] = explode('_', $_SESSION['cart_sid']);
        } else {
            $module = '';
            $method = '';
        }

        if (!empty($module)) {
            foreach ($quotes as $key => $value) {
                if (!isset($value['id'])) {
                    continue;
                }
                if ($value['id'] == $module) {
                    $selected_quote[0] = $value;
                    if (!empty($method)) {
                        foreach ($selected_quote[0]['methods'] as $qkey => $qval) {
                            if (($qval['id'] ?? '') == $method) {
                                $selected_quote[0]['methods'] = [$qval];
                                continue 2;
                            }
                        }
                    }
                }
            }

            if (!isset($selected_quote) || (isset($selected_quote[0]['error']) && $selected_quote[0]['error']) || !zen_not_null($selected_quote[0]['methods'][0]['cost'])) {
                $order->info['shipping_method'] = $selected_shipping['title'] ?? '';
                $order->info['shipping_cost'] = $selected_shipping['cost'] ?? 0;
                $order->info['total'] += $selected_shipping['cost'] ?? 0;
            } else {
                $order->info['shipping_method'] = $selected_quote[0]['module'].' ('.$selected_quote[0]['methods'][0]['title'].')';
                $order->info['shipping_cost'] = $selected_quote[0]['methods'][0]['cost'];
                $order->info['total'] += $selected_quote[0]['methods'][0]['cost'];
                $selected_shipping['title'] = $order->info['shipping_method'];
                $selected_shipping['cost'] = $order->info['shipping_cost'];
                $selected_shipping['id'] = $selected_quote[0]['id'].'_'.$selected_quote[0]['methods'][0]['id'];
            }
        } else {
            $order->info['shipping_method'] = $selected_shipping['title'] ?? '';
            $order->info['shipping_cost'] = $selected_shipping['cost'] ?? 0;
            $order->info['total'] += $selected_shipping['cost'] ?? 0;
        }
    }
    // virtual products need a free shipping
    if ($_SESSION['cart']->get_content_type() === 'virtual') {
        $order->info['shipping_method'] = CART_SHIPPING_METHOD_FREE_TEXT.' '.CART_SHIPPING_METHOD_ALL_DOWNLOADS;
        $order->info['shipping_cost'] = 0;
    }
    if ($free_shipping) {
        $order->info['shipping_method'] = MODULE_ORDER_TOTAL_SHIPPING_TITLE;
        $order->info['shipping_cost'] = 0;
    }

    // set cheapest last
    $selected_shipping = $shipping_modules->cheapest();
    $shipping = $selected_shipping;
    if ($tplSetting->SHOW_SHIPPING_ESTIMATOR_BUTTON === '1') {
        $show_in = FILENAME_POPUP_SHIPPING_ESTIMATOR;
    } else {
        $show_in = FILENAME_SHOPPING_CART;
    }
    if (zen_is_logged_in() && !zen_in_guest_checkout()) {
        $addresses = $db->Execute('SELECT address_book_id, entry_city AS city, entry_postcode AS postcode, entry_state AS state, entry_zone_id AS zone_id, entry_country_id AS country_id FROM '. TABLE_ADDRESS_BOOK .' WHERE customers_id = '. (int)$_SESSION['customer_id']);
        // only display addresses if more than 1
        if ($addresses->RecordCount() > 1) {
            while (!$addresses->EOF) {
                $addresses_array[] = ['id' => $addresses->fields['address_book_id'], 'text' => zen_address_format(zen_get_address_format_id((int)$addresses->fields['country_id']), $addresses->fields, 0, ' ', ' ')];
                $addresses->MoveNext();
            }
        }
    } elseif ($_SESSION['cart']->get_content_type() !== 'virtual') {
            $state_array = [];
            $state_array[] = ['id' => '', 'text' => PULL_DOWN_SHIPPING_ESTIMATOR_SELECT];
            $state_values = $db->Execute('SELECT zone_name, zone_id FROM ' . TABLE_ZONES . ' WHERE zone_country_id = ' . (int)$selected_country . ' ORDER BY zone_country_id DESC, zone_name');
            while (!$state_values->EOF) {
                $state_array[] = [
                    'id' => $state_values->fields['zone_id'],
                    'text' => $state_values->fields['zone_name']
                ];
                $state_values->MoveNext();
            }
        }

    // This is done after quote-calcs in order to include Tare info accurately.
    // NOTE: tare values are *not* included in weights shown on-screen.
    $totalsDisplay = '';
    if ((int)$tplSetting->SHOW_SHIPPING_ESTIMATOR_BUTTON !== 2) {
        switch (true) {
            case ($tplSetting->SHOW_TOTALS_IN_CART === '1'):
                $totalsDisplay = TEXT_TOTAL_ITEMS . $_SESSION['cart']->count_contents() . TEXT_TOTAL_WEIGHT . $shipping_estimator_display_weight . TEXT_PRODUCT_WEIGHT_UNIT . TEXT_TOTAL_AMOUNT . $currencies->format($_SESSION['cart']->show_total());
                break;
            case ($tplSetting->SHOW_TOTALS_IN_CART === '2'):
                $totalsDisplay = TEXT_TOTAL_ITEMS . $_SESSION['cart']->count_contents() . ($shipping_estimator_display_weight > 0 ? TEXT_TOTAL_WEIGHT . $shipping_estimator_display_weight . TEXT_PRODUCT_WEIGHT_UNIT : '') . TEXT_TOTAL_AMOUNT . $currencies->format($_SESSION['cart']->show_total());
                break;
            case ($tplSetting->SHOW_TOTALS_IN_CART === '3'):
                $totalsDisplay = TEXT_TOTAL_ITEMS . $_SESSION['cart']->count_contents() . TEXT_TOTAL_AMOUNT . $currencies->format($_SESSION['cart']->show_total());
                break;
        }
    }

    if (!isset($tplVars['flagShippingPopUp']) || $tplVars['flagShippingPopUp'] !== true) {
        // display the result with template tpl_modules_shipping_estimator.php
        require $template->get_template_dir('tpl_modules_shipping_estimator.php', DIR_WS_TEMPLATE, $current_page_base, 'templates').'/'.'tpl_modules_shipping_estimator.php';
    }
} else { // Only do when something is in the cart
    ?>
<h2><?php echo CART_SHIPPING_OPTIONS; ?></h2>
<div class="cartTotalsDisplay important"><?php echo EMPTY_CART_TEXT_NO_QUOTE; ?></div>
    <?php
}
?>

<!-- shipping_estimator_eof //-->
