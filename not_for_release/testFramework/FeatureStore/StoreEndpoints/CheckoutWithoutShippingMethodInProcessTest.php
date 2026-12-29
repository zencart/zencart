<?php

declare(strict_types=1);

/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

namespace Tests\FeatureStore\StoreEndpoints;

use PHPUnit\Framework\Attributes\Group;
use Tests\Support\Database\TestDb;
use Tests\Support\InProcess\FeatureRequest;
use Tests\Support\InProcess\StorefrontFeatureRunner;
use Tests\Support\Traits\CustomerAccountConcerns;
use Tests\Support\zcInProcessFeatureTestCaseStore;

/**
 * If no shipping method is available for an address, the session holds false instead of a method. The payment page
 * stops such a customer, but not everyone gets there: PayPal Express Checkout can go straight to the confirmation
 * page, and a later page can still be open in the browser from before the address was changed.
 */
#[Group('parallel-candidate')]
class CheckoutWithoutShippingMethodInProcessTest extends zcInProcessFeatureTestCaseStore
{
    use CustomerAccountConcerns;

    protected $runTestInSeparateProcess = true;
    protected $preserveGlobalState = false;

    private string $installedModules = '';

    public function setUp(): void
    {
        parent::setUp();

        $this->installedModules = $this->getConfigurationSetting('MODULE_SHIPPING_INSTALLED');
        $this->createCustomerAccountOrLogin('florida-basic1');
        $this->addProductToCart(25)->assertRedirect('main_page=shopping_cart');
    }

    protected function tearDown(): void
    {
        $this->emptyCart();
        $this->setConfiguration('MODULE_SHIPPING_INSTALLED', $this->installedModules);
        parent::tearDown();
    }

    public function testConfirmationPageSendsTheCustomerBackToChooseAShippingMethod(): void
    {
        $this->leaveNoShippingMethodAvailable();

        $this->visitCheckoutConfirmation()->assertRedirect('main_page=checkout_shipping');
    }

    public function testAjaxConfirmationSendsTheCustomerBackToChooseAShippingMethod(): void
    {
        $paymentPage = $this->continueCheckoutShipping()->assertOk()->assertSee('Payment Information');
        $this->leaveNoShippingMethodAvailable();

        (new StorefrontFeatureRunner(entrypoint: ROOTCWD . 'ajax.php'))->handle(new FeatureRequest(
            '/ajax.php?act=ajaxPayment&method=prepareConfirmation',
            'POST',
            request: ['payment' => 'moneyorder'] + $paymentPage->formDefaults('checkout_payment'),
            server: $this->sslServer + ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'],
            cookies: $this->cookies
        ))->assertRedirect('main_page=checkout_shipping');
    }

    public function testOrderIsNotPlacedFromAConfirmationPageThatIsStillOpen(): void
    {
        $this->continueCheckoutShipping()->assertOk()->assertSee('Payment Information');
        $confirmationPage = $this->continueCheckoutPayment(['payment' => 'moneyorder'])
            ->assertOk()
            ->assertSee('Order Confirmation');
        $orders = $this->countOrders();
        $this->leaveNoShippingMethodAvailable();

        $this->postSslMainPage('checkout_process', $confirmationPage->formDefaults('checkout_confirmation'))
            ->assertRedirect('main_page=checkout_shipping');
        $this->assertSame($orders, $this->countOrders());
    }

    private function leaveNoShippingMethodAvailable(): void
    {
        $this->setConfiguration('MODULE_SHIPPING_INSTALLED', '');
        $this->visitCheckoutShipping()->assertOk();
    }

    private function countOrders(): int
    {
        return (int)TestDb::selectValue('SELECT COUNT(*) FROM orders');
    }
}
