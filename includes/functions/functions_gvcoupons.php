<?php
/**
 * functions_gvcoupons.php
 * Functions related to processing Gift Vouchers/Certificates
 *
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @copyright Portions Copyright 2003 osCommerce
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 * @version $Id: Ian Wilson 2026 Dec 09 Modified in v2.2.3 $
 */

/**
 * Update the Customer's GV account balance using the amount of the GV specified
 *
 * @param int $customer_id
 * @param int $gv_id
 * @since ZC v1.0.3
 */
function zen_gv_account_update(int $customer_id, int $gv_id)
{
    global $db;
    $sql = "SELECT coupon_amount
            FROM " . TABLE_COUPONS . "
            WHERE coupon_id = " . (int)$gv_id;

    $coupon_gv = $db->Execute($sql);

    if ($coupon_gv->EOF) return;

    zen_gv_balance_add($customer_id, $coupon_gv->fields['coupon_amount']);
}

/**
 * Add an amount to a customer's GV balance, creating the balance if there is none.
 *
 * One statement, so a credit made at the same time as another change to the balance is not lost.
 *
 * @param int $customer_id
 * @param float|string $amount in the store's default currency
 * @since ZC v2.2.3
 */
function zen_gv_balance_add(int $customer_id, float|string $amount): void
{
    global $db;
    $sql = "INSERT INTO " . TABLE_COUPON_GV_CUSTOMER . " (customer_id, amount)
            VALUES (:customerID, :creditAmount)
            ON DUPLICATE KEY UPDATE amount = amount + :creditAmount";
    $sql = $db->bindVars($sql, ':customerID', $customer_id, 'integer');
    $sql = $db->bindVars($sql, ':creditAmount', $amount, 'currency');
    $db->Execute($sql);
}

/**
 * Redeem a GV into a customer's balance, at most once.
 *
 * The "already redeemed?" check, the redemption record and the credit run under a lock on the GV,
 * so simultaneous requests can't redeem the same GV more than once. The caller checks that the
 * GV exists; this returns false if it has already been redeemed or the lock was not granted.
 *
 * @param int $coupon_id
 * @param int $customer_id
 * @return bool true when the GV was redeemed by this call
 * @since ZC v2.2.3
 */
function zen_gv_redeem(int $coupon_id, int $customer_id): bool
{
    global $db;
    $lock_name = zen_gv_redeem_lock_name($coupon_id);
    // only ever held for a few queries, so a short wait is enough
    if (!zen_gv_get_lock($lock_name, 5)) {
        return false;
    }

    $redeemed = $db->ExecuteNoCache("SELECT coupon_id FROM " . TABLE_COUPON_REDEEM_TRACK . " WHERE coupon_id = " . $coupon_id . " LIMIT 1");
    if (!$redeemed->EOF) {
        zen_gv_release_lock($lock_name);
        return false;
    }

    $sql = "INSERT INTO " . TABLE_COUPON_REDEEM_TRACK . " (coupon_id, customer_id, redeem_date, redeem_ip)
            VALUES (:couponID, :customersID, now(), :remoteADDR)";
    $sql = $db->bindVars($sql, ':couponID', $coupon_id, 'integer');
    $sql = $db->bindVars($sql, ':customersID', $customer_id, 'integer');
    $sql = $db->bindVars($sql, ':remoteADDR', zen_get_ip_address(), 'string');
    $db->Execute($sql);

    $db->Execute("UPDATE " . TABLE_COUPONS . " SET coupon_active = 'N' WHERE coupon_id = " . $coupon_id);

    zen_gv_account_update($customer_id, $coupon_id);

    zen_gv_release_lock($lock_name);
    return true;
}

/**
 * Name of the lock held while a customer's GV balance is checked and spent (checkout, gv_send).
 *
 * @param int $customer_id
 * @return string
 * @since ZC v2.2.3
 */
function zen_gv_balance_lock_name(int $customer_id): string
{
    return 'zc_gv_balance_' . zen_gv_lock_scope() . '_' . $customer_id;
}

/**
 * Name of the lock held while one GV is redeemed.
 *
 * @param int $coupon_id
 * @return string
 * @since ZC v2.2.3
 */
function zen_gv_redeem_lock_name(int $coupon_id): string
{
    return 'zc_gv_redeem_' . zen_gv_lock_scope() . '_' . $coupon_id;
}

/**
 * Lock names are shared by everything on a database server, so each store adds its own mark.
 *
 * @return string
 * @since ZC v2.2.3
 */
function zen_gv_lock_scope(): string
{
    return substr(md5((defined('DB_DATABASE') ? DB_DATABASE : '') . '|' . (defined('DB_PREFIX') ? DB_PREFIX : '')), 0, 12);
}

/**
 * Take a MySQL named lock (GET_LOCK), waiting at most $timeout_seconds.
 *
 * Not through the query cache, which would answer a repeated SELECT without asking the database.
 * A lock still held when the request ends is released when its database connection closes.
 *
 * @param string $lock_name
 * @param int $timeout_seconds
 * @return bool true when the lock was granted
 * @since ZC v2.2.3
 */
function zen_gv_get_lock(string $lock_name, int $timeout_seconds = 10): bool
{
    global $db;
    $result = $db->ExecuteNoCache("SELECT GET_LOCK('" . zen_db_input($lock_name) . "', " . (int)$timeout_seconds . ") AS got_lock");
    return !$result->EOF && (int)$result->fields['got_lock'] === 1;
}

/**
 * Release a lock taken with zen_gv_get_lock().
 *
 * @param string $lock_name
 * @since ZC v2.2.3
 */
function zen_gv_release_lock(string $lock_name): void
{
    global $db;
    $db->ExecuteNoCache("SELECT RELEASE_LOCK('" . zen_db_input($lock_name) . "')");
}

/**
 * Return GV balance for customer
 *
 * @param int $customer_id
 * @return mixed|string
 * @since ZC v1.1.0
 */
function zen_user_has_gv_account(int $customer_id)
{
    global $customer;
    if (!zen_is_logged_in() || zen_in_guest_checkout()) {
        return 0.00;
    }

    if (isset($customer) && is_a($customer, Customer::class) && ($customer_id === (int)$customer->getData('customers_id'))) {
        return $customer->getData('gv_balance');
    }

    $newCustomer = new Customer($customer_id);
    return $newCustomer->getData('gv_balance');
}

/**
 * @deprecated v2.0.0; use Coupon::generateRandomCouponCode() instead.
 * @since ZC v1.0.3
 */
function zen_create_coupon_code(string $salt = "secret", $length = SECURITY_CODE_LENGTH, string $prefix = '')
{
    return Coupon::generateRandomCouponCode($salt, $length, $prefix);
}

/**
 * @deprecated v2.0.0 use CouponValidation::is_coupon_valid_for_sales
 * @since ZC v1.5.6
 */
function is_coupon_valid_for_sales($product_id, $coupon_id): bool
{
    return CouponValidation::is_coupon_valid_for_sales($product_id, $coupon_id);
}

/**
 * @deprecated v2.0.0 use CouponValidation::is_product_valid
 * @since ZC v1.0.3
 */
function is_product_valid($product_id, $coupon_id): bool
{
    return CouponValidation::is_product_valid($product_id, $coupon_id);
}

/**
 * @deprecated v2.0.0 use CouponValidation::validate_for_category
 * @since ZC v1.3.0
 */
function validate_for_category(int $product_id, int $coupon_id)
{
    return CouponValidation::validate_for_category($product_id, $coupon_id);
}

/**
 * @deprecated v2.0.0 use CouponValidation::validate_for_product
 * @since ZC v1.3.0
 */
function validate_for_product(int $product_id, int $coupon_id)
{
    return CouponValidation::validate_for_product($product_id, $coupon_id);
}
