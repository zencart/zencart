<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

declare(strict_types=1);

namespace Tests\Unit\testsOrderTotals;

use Tests\Support\zcUnitTestCase;

/**
 * ot_gv checks the balance again, under a lock, while an order is being placed. A customer who has not paid is
 * sent back to the payment page when the balance no longer covers the deduction. One who has already paid (a
 * PayPal notification, or a return from an off-site gateway) keeps their order, and it is flagged instead.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class GiftVoucherCheckoutBalanceCheckTest extends zcUnitTestCase
{
    private object $module;
    private object $db;

    public function setUp(): void
    {
        parent::setUp();
        foreach ([
            'FILENAME_CHECKOUT_PROCESS' => 'checkout_process', 'FILENAME_CHECKOUT_PAYMENT' => 'checkout_payment',
            'TABLE_COUPON_GV_CUSTOMER' => 'coupon_gv_customer', 'TEXT_INVALID_REDEEM_AMOUNT' => 'invalid amount',
            'HTTP_SERVER' => 'http://shop.example.com', 'HTTPS_SERVER' => 'https://shop.example.com',
        ] as $name => $value) {
            defined($name) || define($name, $value);
        }
        if (!function_exists('zen_db_input')) {
            eval('function zen_db_input($string) { return addslashes((string)$string); }');
        }
        if (!function_exists('zen_href_link')) {
            eval('function zen_href_link($page = "", $params = "", $connection = "") { return $page; }');
        }
        if (!function_exists('zen_redirect')) {
            eval('function zen_redirect($url) { throw new \RuntimeException("redirect to " . $url); }');
        }
        require_once DIR_FS_CATALOG . 'includes/functions/functions_gvcoupons.php';
        require_once DIR_FS_CATALOG . 'includes/modules/order_total/ot_gv.php';

        $this->db = new class {
            public float $balance = 0.0;
            public bool $grantLock = true;

            public function ExecuteNoCache(string $sql): object
            {
                $fields = ['got_lock' => $this->grantLock ? 1 : 0, 'amount' => $this->balance];
                return new class($fields) {
                    public bool $EOF = false;
                    public function __construct(public array $fields) {}
                    public function RecordCount(): int { return 1; }
                };
            }
        };
        $GLOBALS['db'] = $this->db;
        $GLOBALS['currencies'] = new class {
            public float $rate = 1.0;
            public function value($number): float { return round($number * $this->rate, 2); }
        };
        $GLOBALS['messageStack'] = new class {
            public function add_session(): void {}
        };
        $GLOBALS['current_page_base'] = FILENAME_CHECKOUT_PROCESS;
        $_SESSION['customer_id'] = 5;
        $_SESSION['cot_gv'] = '10.00';
        $_SESSION['payment'] = 'moneyorder';

        $this->module = (new \ReflectionClass(\ot_gv::class))->newInstanceWithoutConstructor();
    }

    public function testUnpaidCheckoutIsSentBackWhenTheBalanceNoLongerCoversIt(): void
    {
        $this->db->balance = 0;

        try {
            $this->check(10);
            $this->fail('The checkout was not sent back.');
        } catch (\RuntimeException $e) {
            $this->assertSame('redirect to checkout_payment', $e->getMessage());
        }
        $this->assertSame('0.00', $_SESSION['cot_gv']);
    }

    public function testConversionRoundingIsNotAShortfall(): void
    {
        // at 0.9, a balance of 10.05 shows as 9.05, which converts back to 10.06
        $GLOBALS['currencies']->rate = 0.9;
        $this->db->balance = 10.05;

        $this->check(10.06);

        $this->assertFalse($this->property('balanceShortfall'));
    }

    public function testPayPalNotificationKeepsTheOrderAndFlagsIt(): void
    {
        $GLOBALS['current_page_base'] = 'paypalipn';
        $this->db->balance = 0;

        $this->check(10);

        $this->assertTrue($this->property('balanceShortfall'));
        $this->assertNotNull($this->property('heldBalanceLock'));
    }

    public function testReturnFromAnOffSiteGatewayKeepsTheOrderAndFlagsIt(): void
    {
        $_SESSION['payment'] = 'paypal';
        $GLOBALS['paypal'] = (object)['form_action_url' => 'https://www.paypal.com/cgi-bin/webscr'];
        $this->db->balance = 0;

        $this->check(10);

        $this->assertTrue($this->property('balanceShortfall'));
    }

    public function testAModuleThatPostsBackToTheStoreCountsAsUnpaid(): void
    {
        $_SESSION['payment'] = 'authorizenet_aim';
        $GLOBALS['authorizenet_aim'] = (object)['form_action_url' => HTTPS_SERVER . '/index.php?main_page=checkout_process'];
        $this->db->balance = 0;

        $this->expectExceptionMessage('redirect to checkout_payment');
        $this->check(10);
    }

    private function check(float $deduction): void
    {
        $method = new \ReflectionMethod($this->module, 'lockBalanceForCheckoutProcess');
        if (PHP_VERSION_ID < 80100) {
            $method->setAccessible(true);
        }
        $method->invoke($this->module, $deduction);
    }

    private function property(string $name): mixed
    {
        $property = new \ReflectionProperty($this->module, $name);
        if (PHP_VERSION_ID < 80100) {
            $property->setAccessible(true);
        }
        return $property->getValue($this->module);
    }
}
