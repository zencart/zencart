<?php

declare(strict_types=1);

namespace Tests\Unit\testsSundry;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\ScriptedDatabase;
use Tests\Support\zcUnitTestCase;

/**
 * shoppingCart::attributes_price() for a priced-by-attributes product with a quantity discount.
 *
 * The product costs $100 and its only discount level starts at 3 units.
 *
 * @see /includes/classes/shopping_cart.php
 * @see /includes/functions/functions_prices.php zen_get_discount_calc()
 */
#[AllowMockObjectsWithoutExpectations]
#[RunTestsInSeparateProcesses]
class ShoppingCartQuantityDiscountTest extends zcUnitTestCase
{
    use ScriptedDatabase;

    private const PRODUCT_ID = 1;
    private const OPTION_ID = 5;
    private const BASE_PRICE = '100.0000';

    private const TYPE_NONE = '0';
    private const TYPE_PERCENTAGE = '1';
    private const TYPE_ACTUAL_PRICE = '2';
    private const TYPE_AMOUNT_OFF = '3';

    /** products_options_values_id => [price_prefix, options_values_price] */
    private const VALUES = [
        50 => ['+', '0.0000'],
        51 => ['+', '40.0000'],
        52 => ['-', '20.0000'],
    ];
    private const PLUS_0 = 50;
    private const PLUS_40 = 51;
    private const MINUS_20 = 52;

    public function setUp(): void
    {
        parent::setUp();
        require_once DIR_FS_CATALOG . 'includes/classes/class.base.php';
        require_once DIR_FS_CATALOG . 'includes/classes/Product.php';
        require_once DIR_FS_CATALOG . 'includes/classes/Customer.php';
        require_once DIR_FS_CATALOG . 'includes/classes/shopping_cart.php';
        require_once DIR_FS_CATALOG . 'includes/functions/database.php';
        require_once DIR_FS_CATALOG . 'includes/functions/functions_categories.php';
        require_once DIR_FS_CATALOG . 'includes/functions/functions_customers.php';
        require_once DIR_FS_CATALOG . 'includes/functions/functions_products.php';
        require_once DIR_FS_CATALOG . 'includes/functions/functions_attributes.php';
        require_once DIR_FS_CATALOG . 'includes/functions/functions_prices.php';
        require_once DIR_FS_CATALOG . 'includes/functions/functions_strings.php';

        define('WHOLESALE_PRICING_CONFIG', 'false');
        define('ATTRIBUTES_ENABLED_TEXT_PRICES', 'false');

        $GLOBALS['lng'] = new class {
            public function get_language_list(): array
            {
                return [1 => 'en'];
            }
        };
        $_SESSION['languages_id'] = 1;
        $_SESSION['languages_code'] = 'en';

        $this->useScriptedDatabase();
        $GLOBALS['db']->method('prepare_input')->willReturnArgument(0);
    }

    /**
     * Below the first discount quantity, the unit price is the one the product has without a quantity discount.
     */
    #[DataProvider('belowBreakProvider')]
    public function testUnitPriceBelowTheFirstDiscountQuantity(
        string $discount_type,
        string $discount_value,
        int $value_id,
        float $expected_price,
        ?string $special = null,
        bool $base_included = false
    ): void {
        $this->scriptProduct($discount_type, $discount_value, special: $special, base_included: $base_included);

        foreach ([1, 2] as $qty) {
            $this->assertEqualsWithDelta($expected_price, $this->unitPrices([[$value_id, $qty]])[0], 0.00001, "$qty in the cart");
        }
    }

    public static function belowBreakProvider(): array
    {
        return [
            'percentage, + 0' => [self::TYPE_PERCENTAGE, '10.0000', self::PLUS_0, 100.0],
            'percentage, + 40' => [self::TYPE_PERCENTAGE, '10.0000', self::PLUS_40, 140.0],
            'percentage, - 20' => [self::TYPE_PERCENTAGE, '10.0000', self::MINUS_20, 80.0],
            'actual price, + 40' => [self::TYPE_ACTUAL_PRICE, '70.0000', self::PLUS_40, 140.0],
            'actual price, - 20' => [self::TYPE_ACTUAL_PRICE, '70.0000', self::MINUS_20, 80.0],
            'amount off, + 40' => [self::TYPE_AMOUNT_OFF, '10.0000', self::PLUS_40, 140.0],
            'amount off, - 20' => [self::TYPE_AMOUNT_OFF, '10.0000', self::MINUS_20, 80.0],
            // the lowest-priced option is part of the product's base price (the default attribute setting)
            'base price included, + 0' => [self::TYPE_PERCENTAGE, '10.0000', self::PLUS_0, 100.0, null, true],
            'base price included, + 40' => [self::TYPE_PERCENTAGE, '10.0000', self::PLUS_40, 140.0, null, true],
            'base price included, - 20' => [self::TYPE_PERCENTAGE, '10.0000', self::MINUS_20, 80.0, null, true],
            // $80 special: 20% off
            'special, + 0' => [self::TYPE_PERCENTAGE, '10.0000', self::PLUS_0, 80.0, '80.0000'],
            'special, + 40' => [self::TYPE_PERCENTAGE, '10.0000', self::PLUS_40, 112.0, '80.0000'],
        ];
    }

    /**
     * A discount level that is still in the database after the discount type is set to None has no effect.
     */
    public function testLeftoverDiscountLevelIsIgnoredWhenTheTypeIsNone(): void
    {
        $this->scriptProduct(self::TYPE_NONE, '10.0000');

        $this->assertEqualsWithDelta(140.0, $this->unitPrices([[self::PLUS_40, 1]])[0], 0.00001);
        $this->assertEqualsWithDelta(140.0, $this->unitPrices([[self::PLUS_40, 3]])[0], 0.00001);
    }

    public function testDiscountAppliesFromTheFirstDiscountQuantity(): void
    {
        $this->scriptProduct(self::TYPE_PERCENTAGE, '10.0000');

        $this->assertEqualsWithDelta(126.0, $this->unitPrices([[self::PLUS_40, 3]])[0], 0.00001);
        $this->assertEqualsWithDelta(90.0, $this->unitPrices([[self::PLUS_0, 4]])[0], 0.00001);
    }

    /**
     * 2 + 1 units of different options reach the discount quantity of 3 together only when
     * "Discount Qty Applies to Mixed Attributes" is on.
     */
    #[DataProvider('mixedAttributesProvider')]
    public function testMixedAttributes(bool $mixed, array $expected_prices): void
    {
        $this->scriptProduct(self::TYPE_PERCENTAGE, '10.0000', mixed: $mixed);

        $this->assertEqualsWithDelta($expected_prices, $this->unitPrices([[self::PLUS_40, 2], [self::PLUS_0, 1]]), 0.00001);
    }

    public static function mixedAttributesProvider(): array
    {
        return [
            'mixed on' => [true, [126.0, 90.0]],
            'mixed off' => [false, [140.0, 100.0]],
        ];
    }

    /**
     * The unit price of each cart line, as the cart charges it: the product's price plus attributes_price().
     *
     * @param array<int, array{0: int, 1: int}> $lines [products_options_values_id, quantity]
     * @return float[]
     */
    private function unitPrices(array $lines): array
    {
        $cart = new \shoppingCart();
        $_SESSION['cart'] = $cart;
        foreach ($lines as [$value_id, $qty]) {
            $cart->contents[self::PRODUCT_ID . ':' . md5((string)$value_id)] = [
                'qty' => $qty,
                'attributes' => [self::OPTION_ID => $value_id],
            ];
        }

        return array_map(
            static fn(string $uprid): float => (float)self::BASE_PRICE + $cart->attributes_price($uprid),
            array_keys($cart->contents)
        );
    }

    private function scriptProduct(
        string $discount_type,
        string $discount_value,
        ?string $special = null,
        bool $base_included = false,
        bool $mixed = true
    ): void {
        foreach (self::VALUES as $value_id => [$prefix, $price]) {
            $this->respondTo('/FROM \S*products_attributes pa\s.*options_values_id = ' . $value_id . '\b/s', [[
                'products_attributes_id' => (string)$value_id,
                'products_id' => (string)self::PRODUCT_ID,
                'options_id' => (string)self::OPTION_ID,
                'options_values_id' => (string)$value_id,
                'options_values_price' => $price,
                'options_values_price_w' => '',
                'price_prefix' => $prefix,
                'product_attribute_is_free' => '0',
                'attributes_discounted' => '1',
                'attributes_display_only' => '0',
                'attributes_price_factor' => '0.0000',
                'attributes_price_factor_offset' => '0.0000',
                'attributes_qty_prices' => '',
                'products_options_type' => '0',
            ]]);
        }
        if ($base_included) {
            // zen_get_products_base_price() reads these lowest first and uses the first row of each option
            $this->respondTo('/FROM \S*products_attributes\s.*attributes_price_base_included=1/s', [[
                'options_id' => (string)self::OPTION_ID,
                'price_prefix' => '-',
                'options_values_price' => '20.0000',
                'options_values_price_w' => '',
            ]]);
        }
        $this->respondTo('/FROM \S*products p\s/', [[
            'products_id' => (string)self::PRODUCT_ID,
            'products_type' => '1',
            'products_model' => 'TEST-1',
            'products_image' => '',
            'products_price' => self::BASE_PRICE,
            'products_price_w' => '',
            'products_priced_by_attribute' => '1',
            'products_discount_type' => $discount_type,
            'products_discount_type_from' => '0',
            'products_mixed_discount_quantity' => $mixed ? '1' : '0',
            'product_is_free' => '0',
            'master_categories_id' => '0',
            'type_handler' => 'product',
        ]]);
        if ($special !== null) {
            $this->respondTo('/FROM \S*specials\s/', [['specials_new_products_price' => $special]]);
        }

        // a query without a quantity finds the discount level; one with a quantity finds it from 3 units
        $level = [[
            'products_id' => (string)self::PRODUCT_ID,
            'discount_id' => '1',
            'discount_qty' => '3',
            'discount_price' => $discount_value,
            'discount_price_w' => '',
        ]];
        $this->respondTo('/FROM \S*products_discount_quantity\s(?!.*discount_qty <=)/s', $level);
        $this->respondTo('/FROM \S*products_discount_quantity\s.*discount_qty <= \'(?:[3-9]|\d{2,})\'/s', $level);
    }
}
