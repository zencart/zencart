<?php

declare(strict_types=1);

/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

namespace Tests\FeatureStore\StoreEndpoints;

use Tests\Support\Database\TestDb;
use Tests\Support\Traits\CustomerAccountConcerns;
use Tests\Support\zcInProcessFeatureTestCaseStore;

/**
 * Modules > Order Total accepts an empty "Sort Order". The order then stored '' in the integer
 * orders_total.sort_order column, which strict MySQL refuses, so placing the order failed after
 * the order row had been written.
 */
#[\PHPUnit\Framework\Attributes\Group('parallel-candidate')]
class CheckoutOrderTotalSortOrderInProcessTest extends zcInProcessFeatureTestCaseStore
{
    use CustomerAccountConcerns;

    protected $runTestInSeparateProcess = true;
    protected $preserveGlobalState = false;

    public function testOrderIsPlacedWhenAnOrderTotalHasNoSortOrder(): void
    {
        TestDb::update('configuration', ['configuration_value' => ''], 'configuration_key = :key', [':key' => 'MODULE_ORDER_TOTAL_SUBTOTAL_SORT_ORDER']);

        $profile = $this->createCustomerAccountOrLogin('florida-basic1');
        $customerId = $this->getCustomerIdFromEmail($profile['email_address']);
        $this->assertNotNull($customerId);

        $this->addProductToCart(25)->assertRedirect('main_page=shopping_cart');
        $this->continueCheckoutShipping()->assertOk()->assertSee('Payment Information');
        $this->continueCheckoutPayment()->assertOk()->assertSee('Order Confirmation');
        $this->followRedirect($this->confirmCheckoutOrder()->assertRedirect('main_page=checkout_success'))->assertOk();

        $orderId = (int)TestDb::selectValue('SELECT MAX(orders_id) FROM orders WHERE customers_id = :customer_id', [':customer_id' => $customerId]);
        $this->assertSame(
            'ot_shipping,ot_subtotal,ot_tax,ot_total',
            TestDb::selectValue('SELECT GROUP_CONCAT(class ORDER BY class) FROM orders_total WHERE orders_id = :order_id', [':order_id' => $orderId]),
            'The order must be stored with all of its totals.'
        );
        $this->assertSame(
            '0',
            (string)TestDb::selectValue("SELECT sort_order FROM orders_total WHERE orders_id = :order_id AND class = 'ot_subtotal'", [':order_id' => $orderId])
        );
    }
}
