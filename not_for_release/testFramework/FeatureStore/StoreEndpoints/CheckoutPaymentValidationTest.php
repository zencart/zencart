<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

declare(strict_types=1);

namespace Tests\FeatureStore\StoreEndpoints;

use Tests\Support\Database\TestDb;
use Tests\Support\Traits\CustomerAccountConcerns;
use Tests\Support\zcFeatureTestCaseStore;

/**
 * checkout_process creates the order. An order with a value to pay must have an installed, enabled
 * payment module selected, however the session's payment value was set.
 *
 * The confirmation step stores the posted payment value in the session before checking it. A client
 * that does not follow the confirmation step's redirect back to the payment page (which would reselect
 * the store's only module) keeps that value, then posts straight to checkout_process.
 *
 * The empty-payment and Free Charge cases fail without the checkout_process check: an order is created
 * with no payment, or a priced order is paid by Free Charge.
 */
class CheckoutPaymentValidationTest extends zcFeatureTestCaseStore
{
    use CustomerAccountConcerns;

    private int $customerId;

    public function setUp(): void
    {
        parent::setUp();
        $profile = $this->createCustomerAccountOrLogin('florida-basic1');
        $this->customerId = (int)$this->getCustomerIdFromEmail($profile['email_address']);
    }

    public function tearDown(): void
    {
        $this->browser->followRedirects(true);
        parent::tearDown();
    }

    public function testOrderWithEmptyPaymentIsNotCreated(): void
    {
        $this->assertOrderRejected('');
    }

    /**
     * The test store has a single payment module, and the payment class substitutes it for a module name
     * it does not know, so the order that results is a normal Check/Money Order order. What must never
     * happen is an order carrying the unknown module. (In a store with several modules there is no
     * substitution, and checkout_process rejects the order like the empty case above.)
     */
    public function testUnknownPaymentModuleNeverReachesAnOrder(): void
    {
        $this->tamperAndPostCheckoutProcess('zctest_no_such_module');

        $this->assertSame(0, $this->orderCount('zctest_no_such_module'), 'An order was created with an unknown payment module.');
    }

    /**
     * Free Charge only applies to orders with nothing to pay.
     */
    public function testPricedOrderIsNotPaidByFreeCharge(): void
    {
        $freeChargeOrdersBefore = $this->orderCount('freecharger');

        $this->tamperAndPostCheckoutProcess('freecharger');

        $this->assertSame($freeChargeOrdersBefore, $this->orderCount('freecharger'), 'A priced order was created with Free Charge.');
    }

    public function testOrderWithValidPaymentModuleIsCreated(): void
    {
        $ordersBefore = $this->orderCount();

        $this->goToPaymentPage();
        $this->browser->submitForm('Continue', ['payment' => 'moneyorder']);
        $this->assertStringContainsString('checkout_confirmation', $this->browser->getInternalRequest()->getUri());
        $this->browser->submitForm('Confirm Order', []);

        $this->assertSame($ordersBefore + 1, $this->orderCount(), 'A Check/Money Order order was not created.');
        $this->assertStringContainsString('checkout_success', $this->browser->getInternalRequest()->getUri());
    }

    /**
     * A free order on a store with Free Charge and another module installed, as on a default install.
     * The confirmation step ignores a posted 'freecharger'; the order is paid by Free Charge because the
     * payment page has already selected it, as the only module the payment class offers for a free cart.
     */
    public function testFreeOrderIsPaidByFreeCharge(): void
    {
        $installed = (string)TestDb::selectValue("SELECT configuration_value FROM configuration WHERE configuration_key = 'MODULE_PAYMENT_INSTALLED'");
        $this->assertStringContainsString('freecharger.php', $installed);
        $this->assertStringContainsString('moneyorder.php', $installed);
        $freeChargeOrdersBefore = $this->orderCount('freecharger');

        // product 52 is free and virtual, so the shipping page forwards straight to the payment page
        $this->browser->request('GET', HTTP_SERVER . '/index.php?main_page=shopping_cart&action=empty_cart');
        $this->browser->request('GET', HTTP_SERVER . '/index.php?main_page=product_info&cPath=24&products_id=52&action=buy_now');
        $this->browser->request('GET', HTTP_SERVER . '/index.php?main_page=checkout_shipping');
        $this->assertStringContainsString('checkout_payment', $this->browser->getInternalRequest()->getUri(), 'The payment page was not reached.');

        $payment = $this->browser->getCrawler()->filter('input[name="payment"]');
        $this->assertSame(1, $payment->count(), 'The payment page did not offer exactly one payment field.');
        $this->assertSame('hidden', $payment->attr('type'));
        $this->assertSame('freecharger', $payment->attr('value'));

        $this->browser->submitForm('Continue', []);
        $this->assertStringContainsString('checkout_confirmation', $this->browser->getInternalRequest()->getUri(), 'The free order was sent back from the confirmation step.');
        $this->browser->submitForm('Confirm Order', []);

        $this->assertStringContainsString('checkout_success', $this->browser->getInternalRequest()->getUri());
        $this->assertSame($freeChargeOrdersBefore + 1, $this->orderCount('freecharger'), 'The free order was not created with Free Charge.');
    }

    private function assertOrderRejected(string $payment): void
    {
        $ordersBefore = $this->orderCount();

        $this->tamperAndPostCheckoutProcess($payment);

        $this->assertSame($ordersBefore, $this->orderCount(), "An order was created with payment '$payment'.");
        $this->assertStringContainsString('checkout_payment', (string)$this->browser->getInternalResponse()->getHeader('Location'), "payment '$payment' was not sent back to the payment page");
    }

    /**
     * Post the payment value to the confirmation step without following its redirect, then post
     * straight to checkout_process.
     */
    private function tamperAndPostCheckoutProcess(string $payment): void
    {
        $this->goToPaymentPage();
        $token = $this->browser->getCrawler()->filter('input[name="securityToken"]');
        $this->assertGreaterThan(0, $token->count(), 'No security token was rendered.');
        $token = (string)$token->first()->attr('value');

        $this->browser->followRedirects(false);
        $this->browser->submitForm('Continue', ['payment' => $payment]);
        $this->browser->request('POST', HTTP_SERVER . '/index.php?main_page=checkout_process', ['securityToken' => $token]);
    }

    /**
     * An empty cart, one priced product, the default shipping, then the payment page.
     */
    private function goToPaymentPage(): void
    {
        $this->browser->request('GET', HTTP_SERVER . '/index.php?main_page=shopping_cart&action=empty_cart');
        $this->browser->request('GET', HTTP_SERVER . '/index.php?main_page=product_info&cPath=1_9&products_id=3&action=buy_now');
        $this->browser->request('GET', HTTP_SERVER . '/index.php?main_page=checkout_shipping');
        $this->browser->submitForm('Continue', []);
        $this->assertStringContainsString('checkout_payment', $this->browser->getInternalRequest()->getUri(), 'The payment page was not reached.');
    }

    private function orderCount(?string $paymentModule = null): int
    {
        $sql = 'SELECT COUNT(*) FROM orders WHERE customers_id = :id';
        $params = [':id' => $this->customerId];
        if ($paymentModule !== null) {
            $sql .= ' AND payment_module_code = :module';
            $params[':module'] = $paymentModule;
        }

        return (int)TestDb::selectValue($sql, $params);
    }
}
