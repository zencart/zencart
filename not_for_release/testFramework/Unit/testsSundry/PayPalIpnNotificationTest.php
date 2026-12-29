<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 *
 * Regression coverage for the PayPal IPN handler:
 * - a notification PayPal does not confirm as VERIFIED must be rejected, and the handler's
 *   rejection must not be nested inside any condition derived from the request (such as the
 *   Express Checkout marker in "custom");
 * - new orders may only be created for an enabled ('True') PayPal module;
 * - a transaction lookup prefers a txn_id match over an invoice match;
 * - a field that PayPal leaves out of a notification is stored as an empty string, not as NULL.
 */

namespace Tests\Unit\testsSundry;

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\zcUnitTestCase;

/**
 * @runTestsInSeparateProcesses
 */
#[RunTestsInSeparateProcesses]
class PayPalIpnNotificationTest extends zcUnitTestCase
{
    public function setUp(): void
    {
        parent::setUp();

        defined('STORE_OWNER_EMAIL_ADDRESS') || define('STORE_OWNER_EMAIL_ADDRESS', 'owner@example.com');
        defined('TABLE_PAYPAL') || define('TABLE_PAYPAL', 'paypal');

        require_once DIR_FS_CATALOG . 'includes/functions/functions_general_shared.php';
        require_once DIR_FS_CATALOG . 'includes/functions/password_funcs.php';
        require_once DIR_FS_CATALOG . 'includes/classes/db/mysql/query_factory.php';
        require_once DIR_FS_CATALOG . 'includes/modules/payment/paypal/paypal_functions.php';
    }

    public function testInvalidPostbackIsRejected(): void
    {
        $this->assertFalse(ipn_validate_transaction('INVALID', ['custom' => 'EC-anything'], 'IPN'));
        $this->assertFalse(ipn_validate_transaction('', ['custom' => 'EC-anything'], 'IPN'));
    }

    public function testVerifiedPostbackIsAccepted(): void
    {
        $this->assertTrue(ipn_validate_transaction('VERIFIED', [], 'IPN'));
    }

    public function testVerifiedPostbackForAnotherMerchantIsRejected(): void
    {
        define('MODULE_PAYMENT_PAYPAL_BUSINESS_ID', 'merchant@example.com');

        $this->assertFalse(ipn_validate_transaction('VERIFIED', ['business' => 'other@example.com', 'receiver_email' => 'other@example.com'], 'IPN'));
        $this->assertTrue(ipn_validate_transaction('VERIFIED', ['business' => 'Merchant@Example.com', 'receiver_email' => ''], 'IPN'));
    }

    /**
     * The handler itself cannot be run without a live postback, so this asserts its structure:
     * the abort on a failed validation must sit at the same nesting depth as the unconditional
     * transaction-type detection, i.e. not inside any request-derived condition.
     */
    public function testHandlerAbortsOnFailedValidationUnconditionally(): void
    {
        $source = file_get_contents(DIR_FS_CATALOG . 'ipn_main_handler.php');

        $abortPattern = '/if \(!ipn_validate_transaction\(\$info, \$_POST, \'IPN\'\) === true\) \{\s*ipn_debug_email\([^;]*\);\s*die\(\);\s*\}/';
        $this->assertSame(1, preg_match($abortPattern, $source, $match, PREG_OFFSET_CAPTURE), 'Failed-validation abort not found in ipn_main_handler.php');
        $abortOffset = $match[0][1];

        $anchorOffset = strpos($source, '$isECtransaction = ');
        $this->assertNotFalse($anchorOffset, 'Transaction-type detection not found in ipn_main_handler.php');

        $this->assertSame(
            $this->braceDepthAt($source, $anchorOffset),
            $this->braceDepthAt($source, $abortOffset),
            'The failed-validation abort is nested inside a condition; it must be unconditional.'
        );
    }

    public function testOrderCreationRequiresAnEnabledStandardModule(): void
    {
        $this->assertFalse(ipn_module_may_create_order(false), 'uninstalled');

        define('MODULE_PAYMENT_PAYPAL_STATUS', 'False');
        $this->assertFalse(ipn_module_may_create_order(false), 'disabled');
        $this->assertFalse(ipn_module_may_create_order(true), 'Standard status must not authorize EC/DP');
    }

    public function testOrderCreationAllowedForEnabledStandardModule(): void
    {
        define('MODULE_PAYMENT_PAYPAL_STATUS', 'True');
        $this->assertTrue(ipn_module_may_create_order(false));
    }

    public function testRetiredWppModuleCannotCreateOrders(): void
    {
        define('MODULE_PAYMENT_PAYPALWPP_STATUS', 'Retired');
        $this->assertFalse(ipn_module_may_create_order(true));
    }

    /**
     * EC/DP orders are created by their module at checkout; an EC/DP-marked notification that
     * reaches the order-creation branch can only be forged or replayed with a foreign session.
     */
    public function testWppFamilyNotificationsNeverCreateOrdersEvenWhenEnabled(): void
    {
        define('MODULE_PAYMENT_PAYPALWPP_STATUS', 'True');
        define('MODULE_PAYMENT_PAYPALDP_STATUS', 'True');
        define('MODULE_PAYMENT_PAYPAL_STATUS', 'True');
        $this->assertFalse(ipn_module_may_create_order(true));
        $this->assertTrue(ipn_module_may_create_order(false));
    }

    public function testHandlerChecksOrderCreationBeforeWritingTheOrder(): void
    {
        $source = file_get_contents(DIR_FS_CATALOG . 'ipn_main_handler.php');

        $branchStart = strpos($source, "case 'unique':");
        $guard = strpos($source, 'if (ipn_module_may_create_order($isECtransaction || $isDPtransaction) === false) {');
        $orderCreate = strpos($source, '$order->create($order_totals)');

        $this->assertNotFalse($branchStart, 'Order-creation branch not found');
        $this->assertNotFalse($guard, 'Order-creation guard not found');
        $this->assertNotFalse($orderCreate, 'Order creation not found');
        $this->assertGreaterThan($branchStart, $guard);
        $this->assertLessThan($orderCreate, $guard);
    }

    public function testLookupPrefersTxnIdMatchOverInvoiceMatch(): void
    {
        $db = $this->getMockBuilder(\queryFactory::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['Execute', 'prepare_input'])
            ->getMock();
        $db->method('prepare_input')->willReturnCallback(static fn ($value): string => addslashes((string)$value));

        $result = $this->getMockBuilder(\queryFactoryResult::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['RecordCount'])
            ->getMock();
        $result->method('RecordCount')->willReturn(0);

        $executedSql = '';
        $db->expects($this->once())
            ->method('Execute')
            ->willReturnCallback(static function (string $sql) use (&$executedSql, $result) {
                $executedSql = $sql;
                return $result;
            });
        $GLOBALS['db'] = $db;

        $lookup = ipn_lookup_transaction(['txn_id' => 'TXN123', 'payment_status' => 'Completed']);

        $this->assertSame('unique', $lookup['txn_type']);
        $this->assertStringContainsString("ORDER BY (txn_id = 'TXN123') DESC, order_id DESC", preg_replace('/\s+/', ' ', $executedSql));
    }

    /**
     * PayPal only sends parent_txn_id when a transaction follows an earlier one, as a refund does. The status history
     * doesn't accept NULL for it, and the modules search for '' to find an order's original payment.
     */
    public function testFieldsMissingFromANotificationAreStoredAsEmptyStrings(): void
    {
        $_POST = ['txn_id' => 'TXN123', 'payment_status' => 'Completed', 'payment_type' => 'echeck'];

        $history = ipn_create_order_history_array(1);
        $update = ipn_create_order_update_array('cleared-echeck');

        $this->assertSame('', $history['parent_txn_id']);
        $this->assertSame('', $update['parent_txn_id']);
        $this->assertNotContains(null, $history);
        $this->assertNotContains(null, $update);
    }

    private function braceDepthAt(string $source, int $offset): int
    {
        $depth = 0;
        $position = 0;
        foreach (token_get_all($source) as $token) {
            if ($position >= $offset) {
                break;
            }
            $text = is_array($token) ? $token[1] : $token;
            if ($text === '{' || (is_array($token) && in_array($token[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
                $depth++;
            } elseif ($text === '}') {
                $depth--;
            }
            $position += strlen($text);
        }
        return $depth;
    }
}
