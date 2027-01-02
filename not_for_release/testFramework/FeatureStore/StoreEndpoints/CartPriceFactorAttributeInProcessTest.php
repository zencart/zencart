<?php

declare(strict_types=1);

/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

namespace Tests\FeatureStore\StoreEndpoints;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\Database\TestDb;
use Tests\Support\InProcess\FeatureResponse;
use Tests\Support\zcInProcessFeatureTestCaseStore;

/**
 * Options priced by a factor of the product's price, in the cart. Uses the demo products made to show them,
 * which cost $10.00 before the option.
 */
#[Group('parallel-candidate')]
class CartPriceFactorAttributeInProcessTest extends zcInProcessFeatureTestCaseStore
{
    protected $runTestInSeparateProcess = true;
    protected $preserveGlobalState = false;

    private const PRICE_FACTOR_PRODUCT = 155;
    private const OPTION_COLOR = 1;
    private const RED = 16;
    private const YELLOW = 17;

    protected function tearDown(): void
    {
        $this->setOnetimeFactorOfRed('0.0000');
        TestDb::pdo()->exec('DELETE FROM specials WHERE products_id = ' . self::PRICE_FACTOR_PRODUCT);
        parent::tearDown();
    }

    /**
     * Yellow has a price factor of 2. These are the prices the demo product descriptions give for it.
     */
    #[DataProvider('demoProducts')]
    public function testOptionWithPriceFactorIsPricedInTheCart(int $productsId, string $expectedSubTotal): void
    {
        $this->addToCart($productsId, self::YELLOW, 1);

        $this->visitCart()->assertOk()->assertSee('Sub-Total: ' . $expectedSubTotal);
    }

    public static function demoProducts(): array
    {
        return [
            'factor' => [self::PRICE_FACTOR_PRODUCT, '$30.00'],
            'factor and offset' => [156, '$20.00'],
            'factor and offset, priced by attributes' => [157, '$20.00'],
        ];
    }

    /**
     * Red has a price factor of 1; a one-time factor of 0.5 is added to it here. Two of them cost
     * 2 x ($10.00 + $10.00) + $5.00, or 2 x ($8.00 + $8.00) + $4.00 when the product is on special at $8.00.
     * Factors of a special price of $0.00 are free as well.
     */
    #[DataProvider('specialPrices')]
    public function testOnetimePriceFactorIsChargedOnce(?string $specialPrice, string $expectedSubTotal): void
    {
        $this->setOnetimeFactorOfRed('0.5000');
        if ($specialPrice !== null) {
            TestDb::insert('specials', ['products_id' => self::PRICE_FACTOR_PRODUCT, 'specials_new_products_price' => $specialPrice]);
        }

        $this->addToCart(self::PRICE_FACTOR_PRODUCT, self::RED, 2);

        $this->visitCart()->assertOk()->assertSee('Sub-Total: ' . $expectedSubTotal);
    }

    public static function specialPrices(): array
    {
        return [
            'regular price' => [null, '$45.00'],
            'on special' => ['8.0000', '$36.00'],
            'free on special' => ['0.0000', '$0.00'],
        ];
    }

    private function addToCart(int $productsId, int $color, int $quantity): FeatureResponse
    {
        return $this->post('/index.php?main_page=product_info&products_id=' . $productsId . '&action=add_product', [
            'products_id' => (string)$productsId,
            'cart_quantity' => (string)$quantity,
            'id' => [self::OPTION_COLOR => (string)$color],
            'securityToken' => $this->visitProduct($productsId)->assertOk()->securityToken(),
        ])->assertRedirect('main_page=shopping_cart');
    }

    private function setOnetimeFactorOfRed(string $factor): void
    {
        TestDb::update(
            'products_attributes',
            ['attributes_price_factor_onetime' => $factor],
            'products_id = :product AND options_values_id = :value',
            [':product' => self::PRICE_FACTOR_PRODUCT, ':value' => self::RED]
        );
    }
}
