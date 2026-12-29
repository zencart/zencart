<?php

declare(strict_types=1);

/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

namespace Tests\FeatureStore\StoreEndpoints;

use PHPUnit\Framework\Attributes\Group;
use Tests\Support\Database\TestDb;
use Tests\Support\helpers\ProfileManager;
use Tests\Support\Traits\CustomerAccountConcerns;
use Tests\Support\zcInProcessFeatureTestCaseStore;

/**
 * With Configuration > Customer Details > State off, addresses have no state. An order then has NULL in its
 * three state columns, and every page that loads the order has to accept that.
 */
#[Group('parallel-candidate')]
class OrderWithoutStateInProcessTest extends zcInProcessFeatureTestCaseStore
{
    use CustomerAccountConcerns;

    protected $runTestInSeparateProcess = true;
    protected $preserveGlobalState = false;

    private const UNITED_KINGDOM = '222';

    protected function tearDown(): void
    {
        $this->setConfiguration('ACCOUNT_STATE', 'true');
        parent::tearDown();
    }

    public function testCustomerSeesTheOrderAfterCheckoutAndInTheAccount(): void
    {
        $this->setConfiguration('ACCOUNT_STATE', 'false');
        $profile = [
            'email_address' => 'no-state@example.com',
            'zone_country_id' => self::UNITED_KINGDOM,
            'city' => 'London',
            'postcode' => 'SW1A 1AA',
        ] + ProfileManager::getProfile('florida-basic1');
        $this->submitCreateAccountForm($profile)->assertRedirect('main_page=create_account_success');

        $this->addProductToCart(25)->assertRedirect('main_page=shopping_cart');
        $this->continueCheckoutShipping()->assertOk()->assertSee('Payment Information');
        $this->continueCheckoutPayment()->assertOk()->assertSee('Order Confirmation');
        $response = $this->confirmCheckoutOrder()->assertRedirect('main_page=checkout_success');

        $this->followRedirect($response)
            ->assertOk()
            ->assertSee('Your Order Number is:')
            ->assertSee('London');

        $orderId = TestDb::selectValue(
            'SELECT orders_id FROM orders WHERE customers_id = :customer_id',
            [':customer_id' => $this->getCustomerIdFromEmail($profile['email_address'])]
        );
        $this->getSsl('/index.php?main_page=account_history_info&order_id=' . $orderId)
            ->assertOk()
            ->assertSee('Order Information')
            ->assertSee('London');
    }
}
