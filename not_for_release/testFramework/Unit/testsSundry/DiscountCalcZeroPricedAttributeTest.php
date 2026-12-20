<?php

declare(strict_types=1);

/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

namespace Tests\Unit\testsSundry;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\ScriptedDatabase;
use Tests\Support\zcUnitTestCase;

/**
 * Regression coverage for #8063: attribute prices arrive as 4-decimal strings, so a free option is '0.0000',
 * which empty() does not treat as empty. zen_get_discount_calc() must still treat it as "no charge".
 *
 * @see /includes/functions/functions_prices.php
 */
#[AllowMockObjectsWithoutExpectations]
#[RunTestsInSeparateProcesses]
class DiscountCalcZeroPricedAttributeTest extends zcUnitTestCase
{
    use ScriptedDatabase;

    private const PRODUCT_ID = 1;
    private const CATEGORY_ID = 7;
    private const ATTRIBUTE_ID = 10;
    private const OPTION_ID = 20;
    private const OPTION_VALUE_ID = 30;
    private const UPRID = '1:abc';

    public function setUp(): void
    {
        parent::setUp();
        require_once DIR_FS_CATALOG . 'includes/classes/class.base.php';
        require_once DIR_FS_CATALOG . 'includes/classes/Product.php';
        require_once DIR_FS_CATALOG . 'includes/classes/Customer.php';
        require_once DIR_FS_CATALOG . 'includes/classes/shopping_cart.php';
        require_once DIR_FS_CATALOG . 'includes/functions/database.php';
        require_once DIR_FS_CATALOG . 'includes/functions/functions_attributes.php';
        require_once DIR_FS_CATALOG . 'includes/functions/functions_categories.php';
        require_once DIR_FS_CATALOG . 'includes/functions/functions_customers.php';
        require_once DIR_FS_CATALOG . 'includes/functions/functions_general_shared.php';
        require_once DIR_FS_CATALOG . 'includes/functions/functions_prices.php';
        require_once DIR_FS_CATALOG . 'includes/functions/functions_products.php';
        require_once DIR_FS_CATALOG . 'includes/functions/functions_strings.php';
        require_once DIR_FS_CATALOG . 'includes/functions/functions_taxes.php';

        define('WHOLESALE_PRICING_CONFIG', 'false');

        $GLOBALS['lng'] = new class {
            public function get_language_list(): array
            {
                return [1 => 'en'];
            }
        };
        $_SESSION['languages_id'] = 1;
        $_SESSION['languages_code'] = 'en';
        unset($_SESSION['customer_id']);

        $this->useScriptedDatabase();
    }

    #[DataProvider('noChargeProvider')]
    public function testZeroAmountForAnAttributeIsNoCharge(mixed $amount): void
    {
        $this->scriptProduct();
        $this->scriptTenPercentSale();

        $this->assertEquals(0, zen_get_discount_calc(self::PRODUCT_ID, self::ATTRIBUTE_ID, $amount));
    }

    public static function noChargeProvider(): array
    {
        return [
            'formatted price string' => ['0.0000'],
            'zero string' => ['0'],
            'float zero' => [0.0],
            'integer zero' => [0],
            'empty string' => [''],
            'null' => [null],
            'false' => [false],
        ];
    }

    #[DataProvider('chargedProvider')]
    public function testNonZeroAmountForAnAttributeIsStillDiscounted(string $amount, float $expected): void
    {
        $this->scriptProduct();
        $this->scriptTenPercentSale();

        $this->assertEqualsWithDelta($expected, zen_get_discount_calc(self::PRODUCT_ID, self::ATTRIBUTE_ID, $amount), 0.00001);
    }

    public static function chargedProvider(): array
    {
        return [
            'whole amount' => ['50.0000', 45.0],
            'smallest stored amount' => ['0.0001', 0.00009],
            'negative amount' => ['-50.0000', -45.0],
        ];
    }

    public function testZeroAmountWithoutAnAttributeStillReturnsTheSaleDeduction(): void
    {
        $this->scriptProduct();
        $this->scriptTenPercentSale();

        $this->assertEquals(10, zen_get_discount_calc(self::PRODUCT_ID, 0, '0.0000'));
    }

    /**
     * The scenario reported in #8063: a $500 product on a 10% sale, with a discounted '-' option.
     */
    #[DataProvider('cartProvider')]
    public function testCartChargesForADiscountedMinusOptionOnSale(string $option_price, float $expected_attribute, float $expected_total): void
    {
        $this->scriptProduct();
        $this->scriptTenPercentSale();
        $this->scriptAttribute('-', $option_price);
        $cart = $this->cartWithOneProduct();

        $this->assertEqualsWithDelta($expected_attribute, $cart->attributes_price(self::UPRID), 0.00001);
        $this->assertEqualsWithDelta($expected_total, $cart->show_total(), 0.00001);
    }

    public static function cartProvider(): array
    {
        return [
            'free option' => ['0.0000', 0.0, 450.0],
            'priced option' => ['50.0000', -45.0, 405.0],
        ];
    }

    public function testFreeOptionDoesNotChangeTheFreeShippingTotalOfAVirtualProductOnSale(): void
    {
        $this->scriptProduct(['products_virtual' => '1']);
        $this->scriptTenPercentSale();
        $this->scriptAttribute('+', '0.0000');
        $cart = $this->cartWithOneProduct();

        $this->assertEqualsWithDelta(450.0, $cart->show_total(), 0.00001);
        $this->assertEqualsWithDelta(450.0, $cart->free_shipping_prices(), 0.00001);
    }

    /**
     * No sale here: without the no-charge return, the quantity discount falls back to the product's own price
     * and the cart subtracts that for the free option.
     */
    public function testFreeMinusOptionDoesNotSubtractTheQuantityDiscountPriceWhenPricedByAttributes(): void
    {
        $this->scriptProduct([
            'products_priced_by_attribute' => '1',
            'products_discount_type' => '1',
        ]);
        $this->scriptAttribute('-', '0.0000');
        $this->respondTo('/FROM \S*products_discount_quantity\s/', [[
            'discount_qty' => '1',
            'discount_price' => '10.0000',
            'discount_price_w' => '',
        ]]);
        $cart = $this->cartWithOneProduct();

        $this->assertEqualsWithDelta(500.0, $cart->show_total(), 0.00001);
    }

    private function cartWithOneProduct(): \shoppingCart
    {
        $cart = new \shoppingCart();
        $cart->contents = [
            self::UPRID => ['qty' => 1.0, 'attributes' => [self::OPTION_ID => self::OPTION_VALUE_ID]],
        ];
        $_SESSION['cart'] = $cart;

        return $cart;
    }

    private function scriptProduct(array $overrides = []): void
    {
        $this->respondTo('/FROM \S*products p\s/', [array_merge([
            'products_id' => (string)self::PRODUCT_ID,
            'products_type' => '1',
            'products_model' => 'TEST-1',
            'products_image' => '',
            'products_price' => '500.0000',
            'products_price_w' => '',
            'products_priced_by_attribute' => '0',
            'products_discount_type' => '0',
            'products_discount_type_from' => '0',
            'products_mixed_discount_quantity' => '0',
            'products_tax_class_id' => '0',
            'products_virtual' => '0',
            'products_weight' => '0',
            'product_is_always_free_shipping' => '0',
            'product_is_free' => '0',
            'master_categories_id' => (string)self::CATEGORY_ID,
            'type_handler' => 'product',
        ], $overrides)]);
    }

    private function scriptTenPercentSale(): void
    {
        $this->respondTo('/FROM \S*salemaker_sales\s/', [[
            'sale_categories_all' => ',' . self::CATEGORY_ID . ',',
            'sale_deduction_value' => '10.0000',
            'sale_deduction_type' => '1',
            'sale_specials_condition' => '0',
        ]]);
    }

    private function scriptAttribute(string $prefix, string $option_price): void
    {
        $this->respondTo('/FROM \S*products_attributes pa\s/', [[
            'products_attributes_id' => (string)self::ATTRIBUTE_ID,
            'products_id' => (string)self::PRODUCT_ID,
            'options_id' => (string)self::OPTION_ID,
            'options_values_id' => (string)self::OPTION_VALUE_ID,
            'options_values_price' => $option_price,
            'options_values_price_w' => '',
            'price_prefix' => $prefix,
            'product_attribute_is_free' => '1',
            'attributes_discounted' => '1',
            'attributes_display_only' => '0',
            'attributes_price_factor' => '0.0000',
            'attributes_price_factor_offset' => '0.0000',
            'attributes_price_factor_onetime' => '0.0000',
            'attributes_price_factor_onetime_offset' => '0.0000',
            'attributes_price_onetime' => '0.0000',
            'attributes_qty_prices' => '',
            'attributes_qty_prices_onetime' => '',
            'products_attributes_weight' => '0',
            'products_attributes_weight_prefix' => '+',
        ]]);
    }
}
