<?php

declare(strict_types=1);

/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

namespace Tests\Unit\testsSundry;

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\zcUnitTestCase;

/**
 * Once a payment is accepted, the PayPal modules save its details in the paypal table. PayPal leaves some fields out
 * of its answers, and most columns don't accept NULL, so a missing field has to be saved as an empty string.
 */
#[RunTestsInSeparateProcesses]
class PayPalPaymentRecordTest extends zcUnitTestCase
{
    private array $queries = [];

    public function setUp(): void
    {
        parent::setUp();

        require_once DIR_FS_CATALOG . 'includes/functions/database.php';
        require_once DIR_FS_CATALOG . 'includes/functions/functions_general_shared.php';
        require_once DIR_FS_CATALOG . 'includes/functions/password_funcs.php';
        require_once DIR_FS_CATALOG . 'includes/classes/db/mysql/query_factory.php';
        require_once DIR_FS_CATALOG . 'includes/modules/payment/paypal/paypal_functions.php';
        eval('function zen_update_orders_history() { return 1; }');
        define('MODULE_PAYMENT_PAYPALWPP_MODULE_MODE', 'Payflow-UK');
        define('MODULE_PAYMENT_PAYPALWPP_PFVENDOR', 'shopvendor');
        define('STORE_OWNER_EMAIL_ADDRESS', 'shop@example.com');
        define('DEFAULT_ORDERS_STATUS_ID', 1);

        $db = $this->createStub(\queryFactory::class);
        $db->method('prepare_input')->willReturnArgument(0);
        $db->method('Execute')->willReturnCallback(function (string $query) {
            $this->queries[] = $query;
            return $this->createStub(\queryFactoryResult::class);
        });
        $GLOBALS['db'] = $db;
        $GLOBALS['insert_id'] = 1;
        $GLOBALS['order'] = (object)[
            'info' => ['order_status' => 2, 'cc_type' => 'Amex'],
            'billing' => ['company' => '', 'name' => 'Dirk Gently', 'street_address' => '1 Main St', 'city' => 'Miami', 'state' => 'Florida', 'postcode' => '33101'],
        ];
    }

    public function testPaymentsStandardWithPaymentDataTransfer(): void
    {
        $_SESSION['paypal_transaction_PDT_passed'] = true;

        $this->assertRecordHasNoNull('paypal', [
            'pdtData' => [
                'mc_gross' => '79.89', 'address_status' => 'confirmed', 'payer_id' => 'LPLWNMTBWMFAY',
                'payment_date' => '20:12:59 Dec 13, 2026 PST', 'payment_status' => 'Completed', 'first_name' => 'Dirk',
                'mc_fee' => '0.88', 'payer_status' => 'verified', 'business' => 'shop@example.com',
                'payer_email' => 'dirk@example.com', 'txn_id' => '61E67681CH3238416', 'payment_type' => 'instant',
                'last_name' => 'Gently', 'receiver_email' => 'shop@example.com', 'receiver_id' => 'S8XGHLYDW9T3S',
                'txn_type' => 'web_accept', 'mc_currency' => 'USD', 'residence_country' => 'US',
            ],
        ]);
    }

    public function testExpressCheckoutThroughPayflow(): void
    {
        $_SESSION['paypal_ec_token'] = 'EC-17C76533PL706494P';
        $_SESSION['paypal_ec_payer_id'] = 'FHY4JXY7CV9PG';
        $_SESSION['paypal_ec_payer_info'] = array_fill_keys([
            'payer_firstname', 'payer_lastname', 'payer_business', 'ship_name', 'ship_street_1', 'ship_city',
            'ship_state', 'ship_postal_code', 'ship_country_name', 'ship_address_status', 'payer_email', 'payer_status',
        ], '');

        $this->assertRecordHasNoNull('paypalwpp', [
            'transaction_id' => 'EFHP0CDBF5C7', 'payment_type' => 'PayPal Express Checkout (instant)',
            'payment_status' => 'Completed', 'payment_time' => '', 'feeamt' => '2.62', 'amt' => ' ',
            'infoPrefix' => '', 'responsedata' => ['PNREF' => 'EFHP0CDBF5C7', 'PPREF' => '8P774566BT7700433', 'PENDINGREASON' => 'completed'],
        ]);
    }

    public function testPaymentsProThroughPayflow(): void
    {
        $this->assertRecordHasNoNull('paypaldp', [
            'transaction_id' => 'VXYZ01234567', 'payment_type' => 'PayPal Payments Pro (Payflow)',
            'payment_status' => 'Completed', 'payment_time' => '2026-12-28 08:00:00', 'feeamt' => '', 'amt' => '79.89 GBP',
            'pendingreason' => '', 'reasoncode' => '', 'merchant_country' => 'UK',
            'responsedata' => ['PNREF' => 'VXYZ01234567', 'PPREF' => '4GX05007DC5519303', 'CURRENCYCODE' => 'GBP', 'EXCHANGERATE' => 1],
        ]);
    }

    /**
     * Runs the module's after_process() with these properties, and looks at the record that it saves.
     */
    private function assertRecordHasNoNull(string $class, array $properties): void
    {
        require_once DIR_FS_CATALOG . 'includes/modules/payment/' . $class . '.php';
        $module = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
        foreach (['code' => $class] + $properties as $name => $value) {
            (new \ReflectionProperty($module, $name))->setValue($module, $value);
        }

        $module->after_process();

        $record = preg_grep('/^INSERT INTO ' . TABLE_PAYPAL . ' /', $this->queries);
        $this->assertCount(1, $record);
        $this->assertDoesNotMatchRegularExpression('/[(,] ?null[,)]/', reset($record));
    }
}
