<?php

declare(strict_types=1);

/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

namespace Tests\Unit\testsSundry;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\ScriptedDatabase;
use Tests\Support\zcUnitTestCase;

/**
 * Customers can pay with PayPal Express Checkout without logging in to the store. When they come back from PayPal, the
 * module logs them in itself. The next page checks that login like any other, and must not end it.
 */
#[AllowMockObjectsWithoutExpectations]
#[RunTestsInSeparateProcesses]
class PayPalExpressLoginTest extends zcUnitTestCase
{
    use ScriptedDatabase;

    public function testCustomerStaysLoggedInAfterReturningFromPayPal(): void
    {
        require_once DIR_FS_CATALOG . 'includes/functions/functions_customers.php';
        require_once DIR_FS_CATALOG . 'includes/functions/functions_general_shared.php';
        require_once DIR_FS_CATALOG . 'includes/modules/payment/paypalwpp.php';

        $this->useScriptedDatabase();
        $GLOBALS['db']->method('bindVars')->willReturnArgument(0);
        $this->respondTo('/FROM ' . TABLE_CUSTOMERS . '\s/', [[
            'customers_id' => '5',
            'customers_firstname' => 'Dirk',
            'customers_lastname' => 'Gently',
            'customers_password' => '$2y$10$KqP0eY1mJb5H3nH0n0X9yO',
            'customers_default_address_id' => '7',
        ]]);
        $this->respondTo('/FROM ' . TABLE_ADDRESS_BOOK . '\s/', [['entry_country_id' => '223', 'entry_zone_id' => '18']]);
        $GLOBALS['order'] = (object)['customer' => []];
        $GLOBALS['session_started'] = true;
        $_SESSION['paypal_ec_temp'] = true;

        $module = (new \ReflectionClass(\paypalwpp::class))->newInstanceWithoutConstructor();
        $module->user_login('dirk@example.com', false);

        $this->assertTrue(zen_is_logged_in());
        $this->assertTrue(zen_is_customer_password_session_valid());
    }
}
