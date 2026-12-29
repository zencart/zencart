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
use Tests\Support\InProcess\FeatureResponse;
use Tests\Support\InProcess\StorefrontFeatureRunner;
use Tests\Support\Traits\CustomerAccountConcerns;
use Tests\Support\zcInProcessFeatureTestCaseStore;

/**
 * When a payment module takes the card details on the store's own page, that page gets the order
 * confirmation from ajax.php.
 */
#[Group('parallel-candidate')]
class AjaxCardPaymentConfirmationInProcessTest extends zcInProcessFeatureTestCaseStore
{
    use CustomerAccountConcerns;

    protected $runTestInSeparateProcess = true;
    protected $preserveGlobalState = false;

    private const CARD_MODULE_SETTINGS = [
        'MODULE_PAYMENT_AUTHORIZENET_AIM_STATUS' => 'True',
        'MODULE_PAYMENT_AUTHORIZENET_AIM_SORT_ORDER' => '0',
        'MODULE_PAYMENT_AUTHORIZENET_AIM_TESTMODE' => 'Test',
        'MODULE_PAYMENT_AUTHORIZENET_AIM_USE_CVV' => 'True',
    ];

    private string $installedPaymentModules = '';

    public function setUp(): void
    {
        parent::setUp();

        $this->installedPaymentModules = $this->getConfigurationSetting('MODULE_PAYMENT_INSTALLED');
        $this->setConfiguration('MODULE_PAYMENT_INSTALLED', 'authorizenet_aim.php;' . $this->installedPaymentModules);
        foreach (self::CARD_MODULE_SETTINGS as $key => $value) {
            TestDb::insert('configuration', [
                'configuration_title' => $key,
                'configuration_key' => $key,
                'configuration_value' => $value,
                'configuration_description' => '',
                'configuration_group_id' => 6,
                'date_added' => date('Y-m-d H:i:s'),
            ]);
        }
    }

    protected function tearDown(): void
    {
        $this->emptyCart();
        $this->setConfiguration('MODULE_PAYMENT_INSTALLED', $this->installedPaymentModules);
        TestDb::pdo()->exec("DELETE FROM configuration WHERE configuration_key LIKE 'MODULE_PAYMENT_AUTHORIZENET_AIM_%'");
        parent::tearDown();
    }

    public function testCardPaymentIsConfirmed(): void
    {
        $response = $this->confirmByAjax($this->cardDetails('4111111111111111'))->assertOk();

        $confirmation = json_decode($response->content, true)['confirmationHtml'] ?? '';
        $this->assertStringContainsString('4111XXXXXXXX1111', $confirmation);
        $this->assertStringContainsString('id="btn_submit"', $confirmation);
    }

    public function testMistypedCardNumberLeadsBackToThePaymentPageWithItsMessage(): void
    {
        $this->confirmByAjax($this->cardDetails('4111111111111112'))->assertRedirect('main_page=checkout_payment');

        /**
         * In the browser the Ajax request follows this redirect, so the script on the payment page has to show the result.
         */
        $this->visitCheckoutPayment()
            ->assertSee('The credit card number entered is invalid.')
            ->assertSee('document.write(jqXHR.responseText);');
    }

    public function testPaymentMethodThatIsNotInstalledIsRefused(): void
    {
        $this->confirmByAjax(['payment' => 'not_installed'])->assertRedirect('main_page=checkout_payment');

        $this->visitCheckoutPayment()->assertSee('Please select a payment method for your order.');
    }

    private function cardDetails(string $number): array
    {
        return [
            'payment' => 'authorizenet_aim',
            'authorizenet_aim_cc_owner' => 'Dirk Gently',
            'authorizenet_aim_cc_number' => $number,
            'authorizenet_aim_cc_expires_month' => '12',
            'authorizenet_aim_cc_expires_year' => date('y', strtotime('+2 years')),
            'authorizenet_aim_cc_cvv' => '123',
        ];
    }

    private function confirmByAjax(array $payment): FeatureResponse
    {
        $this->createCustomerAccountOrLogin('florida-basic1');
        $this->addProductToCart(25)->assertRedirect('main_page=shopping_cart');
        $paymentPage = $this->continueCheckoutShipping()->assertOk()->assertSee('Payment Information');

        return (new StorefrontFeatureRunner(entrypoint: ROOTCWD . 'ajax.php'))->handle(new FeatureRequest(
            '/ajax.php?act=ajaxPayment&method=prepareConfirmation',
            'POST',
            request: $payment + $paymentPage->formDefaults('checkout_payment'),
            server: $this->sslServer + ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'],
            cookies: $this->cookies
        ));
    }
}
