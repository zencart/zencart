<?php

declare(strict_types=1);

/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

namespace Tests\FeatureStore\GVCoupons;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\Database\TestDb;
use Tests\Support\InProcess\FeatureResponse;
use Tests\Support\Traits\CustomerAccountConcerns;
use Tests\Support\Traits\DiscountCouponConcerns;
use Tests\Support\zcInProcessFeatureTestCaseStore;

/**
 * A coupon that is only for one product, used on an order that has another product in it as well. The amount
 * taken off, and the tax that goes with it, have to be worked out on the coupon's own product.
 */
#[Group('parallel-candidate')]
class DiscountCouponRestrictedProductTest extends zcInProcessFeatureTestCaseStore
{
    use CustomerAccountConcerns;
    use DiscountCouponConcerns;

    protected $runTestInSeparateProcess = true;
    protected $preserveGlobalState = false;

    // $90.00, the product the coupon is for.
    private const COUPON_PRODUCT = 24;
    // $75.00
    private const OTHER_PRODUCT = 104;
    // $45.00, and a one-time charge of $5.00 when it is ordered in red.
    private const ONETIME_CHARGE_PRODUCT = 158;
    private const OPTION_COLOR = 1;
    private const RED = 16;

    // "Taxable Goods", 7% in Florida.
    private const TAX_CLASS = '1';
    private const FLORIDA_ZONE = 18;

    protected function tearDown(): void
    {
        $this->switchToTaxNonInclusive();
        $this->switchFlatShippingTax('off');
        $this->setConfiguration('MODULE_ORDER_TOTAL_COUPON_INC_SHIPPING', 'false');
        TestDb::pdo()->exec("DELETE FROM address_book WHERE entry_lastname = 'Delivery-Address'");
        parent::tearDown();
    }

    /**
     * $90.00 + $75.00, $5.00 shipping and 7% tax.
     */
    #[DataProvider('coupons')]
    public function testDiscountIsWorkedOutOnTheCouponsProduct(
        string $type,
        string $amount,
        string $discount,
        string $tax,
        string $total
    ): void {
        $this->createCustomerAccountOrLogin('florida-basic1');
        $this->fillCart(self::OTHER_PRODUCT);

        $this->assertOrderTotalsWithCoupon($type, $amount, $discount, $tax, $total);
    }

    public static function coupons(): array
    {
        return [
            '10 percent' => ['P', '10', '$9.00', '$10.92', '$171.92'],
            'more than the price of the product' => ['F', '500', '$90.00', '$5.25', '$85.25'],
        ];
    }

    /**
     * Canada has a 3% tax with an 8% tax on top of it, $4.95 and $13.60 here. $9.00 off takes $0.27 and $0.74 from them.
     */
    public function testEveryTaxOnTheOtherProductIsLeftAlone(): void
    {
        $this->setupCompoundTaxes();
        $this->createCustomerAccountOrLogin('canada-basic');
        $this->fillCart(self::OTHER_PRODUCT);

        $this->assertOrderTotalsWithCoupon('P', '10', '$9.00', '$17.54', '$178.54');
    }

    /**
     * The customer's own address is in New Mexico, where the store charges no tax.
     */
    #[DataProvider('taxDisplays')]
    public function testTaxIsThatOfTheDeliveryAddress(bool $pricesIncludeTax, string $discount): void
    {
        if ($pricesIncludeTax) {
            $this->switchToTaxInclusive();
        }
        $profile = $this->createCustomerAccountOrLogin('US-not-florida-basic');
        $this->fillCart(self::OTHER_PRODUCT);
        $this->deliverToFlorida($this->getCustomerIdFromEmail($profile['email_address']));

        $this->assertOrderTotalsWithCoupon('P', '10', $discount, '$10.92', '$171.92');
    }

    public static function taxDisplays(): array
    {
        return [
            'prices shown without tax' => [false, '$9.00'],
            'prices shown with tax' => [true, '$9.63'],
        ];
    }

    public function testOnetimeChargeOfTheOtherProductIsNotDiscounted(): void
    {
        $this->createCustomerAccountOrLogin('florida-basic1');
        $this->fillCart(self::ONETIME_CHARGE_PRODUCT, [self::OPTION_COLOR => (string)self::RED]);

        $this->assertOrderTotalsWithCoupon('P', '10', '$9.00', '$9.17', '$145.17');
    }

    /**
     * The $5.00 shipping isn't discounted, so the $0.35 tax on it isn't either.
     */
    public function testTaxOnTheShippingIsNotDiscounted(): void
    {
        $this->setConfiguration('MODULE_SHIPPING_FLAT_TAX_CLASS', self::TAX_CLASS);
        $this->createCustomerAccountOrLogin('florida-basic1');
        $this->fillCart(self::OTHER_PRODUCT);

        $this->assertOrderTotalsWithCoupon('P', '10', '$9.00', '$11.27', '$172.27');
    }

    /**
     * A minimum that counts all products: they come to $165.00, without tax and shipping.
     */
    #[DataProvider('minimumOrderSettings')]
    public function testMinimumOrderCountsAllProductsWithoutTax(
        string $pricesIncludeTax,
        string $includeShipping,
        string $discount
    ): void {
        $this->setConfiguration('DISPLAY_PRICE_WITH_TAX', $pricesIncludeTax);
        $this->setConfiguration('MODULE_ORDER_TOTAL_COUPON_INC_SHIPPING', $includeShipping);
        $this->setConfiguration('MODULE_SHIPPING_FLAT_TAX_CLASS', self::TAX_CLASS);
        $this->createCustomerAccountOrLogin('florida-basic1');
        $this->fillCart(self::OTHER_PRODUCT);

        $this->enterCoupon(['coupon_calc_base' => 1, 'coupon_minimum_order' => '165.01'])
            ->assertOk()
            ->assertSee('You must spend at least $165.01');
        $this->enterCoupon(['coupon_calc_base' => 1, 'coupon_minimum_order' => '165.00'])
            ->assertOk()
            ->assertSee('Order Confirmation')
            ->assertSeeIn('#otcoupon', $discount);

        $this->emptyCart();
    }

    public static function minimumOrderSettings(): array
    {
        return [
            'prices shown without tax' => ['false', 'false', '$9.00'],
            'prices shown with tax, shipping discounted as well' => ['true', 'true', '$10.17'],
        ];
    }

    private function fillCart(int $otherProduct, array $attributes = []): void
    {
        // Logging in brings back what an earlier test left in the customer's cart.
        $this->emptyCart()->assertOk();
        $this->addProductToCart(self::COUPON_PRODUCT)->assertRedirect('main_page=shopping_cart');
        $this->post('/index.php?main_page=product_info&products_id=' . $otherProduct . '&action=add_product', [
            'products_id' => (string)$otherProduct,
            'cart_quantity' => '1',
            'id' => $attributes,
            'securityToken' => $this->visitProduct($otherProduct)->assertOk()->securityToken(),
        ])->assertRedirect('main_page=shopping_cart');
    }

    private function deliverToFlorida(int $customerId): void
    {
        $addressId = TestDb::insert('address_book', [
            'customers_id' => $customerId,
            'entry_firstname' => 'Dirk',
            'entry_lastname' => 'Delivery-Address',
            'entry_street_address' => '1234 Main St',
            'entry_postcode' => '33101',
            'entry_city' => 'Miami',
            'entry_country_id' => 223,
            'entry_zone_id' => self::FLORIDA_ZONE,
        ]);
        $page = $this->getSslMainPage('checkout_shipping_address')->assertOk();
        $this->postSslMainPage(
            'checkout_shipping_address',
            ['action' => 'submit', 'address' => (string)$addressId] + $page->formDefaults('checkout_address_book')
        )->assertRedirect('main_page=checkout_shipping');
    }

    private function assertOrderTotalsWithCoupon(
        string $type,
        string $amount,
        string $discount,
        string $tax,
        string $total
    ): void {
        $this->enterCoupon(['coupon_type' => $type, 'coupon_amount' => $amount])
            ->assertOk()
            ->assertSee('Order Confirmation')
            ->assertSeeIn('#otcoupon', $discount)
            ->assertSeeIn('#ottax', $tax)
            ->assertSeeIn('#ottotal', $total);

        $this->emptyCart();
    }

    private function enterCoupon(array $settings): FeatureResponse
    {
        $couponId = $this->createCoupon('test10percent');
        TestDb::update('coupons', $settings, 'coupon_id = ' . $couponId);
        TestDb::insert('coupon_restrict', [
            'coupon_id' => $couponId,
            'product_id' => self::COUPON_PRODUCT,
            'coupon_restrict' => 'N',
        ]);

        $this->continueCheckoutShipping(['shipping' => 'flat_flat'])->assertOk();

        return $this->continueCheckoutPayment(['dc_redeem_code' => 'test10percent']);
    }
}
