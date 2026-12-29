<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

declare(strict_types=1);

namespace Tests\FeatureStore\StoreEndpoints;

use Tests\Support\Database\TestDb;
use Tests\Support\helpers\ProfileManager;
use Tests\Support\Traits\CustomerAccountConcerns;
use Tests\Support\zcInProcessFeatureTestCaseStore;

/**
 * A cart holds at most 200 distinct items. At login, shoppingCart::restore_contents() merges the guest
 * cart into the customer's stored basket, so it must apply the same limit: otherwise filling guest carts
 * and logging in after each takes the stored basket past it.
 *
 * The stored basket is seeded directly with placeholder product ids. The login response is not followed,
 * so no page is built from them; the assertions are on the stored basket.
 */
#[\PHPUnit\Framework\Attributes\Group('parallel-candidate')]
#[\PHPUnit\Framework\Attributes\Group('customer-account-write')]
class CartRestoreLimitTest extends zcInProcessFeatureTestCaseStore
{
    use CustomerAccountConcerns;

    protected $runTestInSeparateProcess = true;
    protected $preserveGlobalState = false;

    private const PROFILE = 'florida-basic1';
    private const LIMIT = 200;
    private const GUEST_PRODUCT_ID = '3';

    private int $customerId;

    public function setUp(): void
    {
        parent::setUp();
        $email = ProfileManager::getProfileForLogin(self::PROFILE)['email_address'];
        if ($this->getCustomerIdFromEmail($email) === null) {
            $this->createCustomerAccountOrLogin(self::PROFILE);
        }
        $this->customerId = (int)$this->getCustomerIdFromEmail($email);
        $this->clearBasket();
    }

    protected function tearDown(): void
    {
        $this->clearBasket();
        parent::tearDown();
    }

    public function testLoginDoesNotTakeAFullBasketPastTheLimit(): void
    {
        $this->fillBasket(self::LIMIT);

        $this->addGuestProductAndLogIn();

        $this->assertSame(self::LIMIT, $this->basketCount(), 'The stored basket went past the limit.');
        $this->assertSame(0, $this->basketCount(self::GUEST_PRODUCT_ID), 'The guest item was added to a full basket.');
    }

    public function testLoginAddsAGuestItemWhileTheBasketHasRoom(): void
    {
        $this->fillBasket(self::LIMIT - 1);

        $this->addGuestProductAndLogIn();

        $this->assertSame(self::LIMIT, $this->basketCount());
        $this->assertSame(1, $this->basketCount(self::GUEST_PRODUCT_ID), 'The guest item was not added.');
    }

    private function addGuestProductAndLogIn(): void
    {
        // a new visitor, so the guest cart holds only the item added here
        $this->cookies = [];
        $this->addProductToCart((int)self::GUEST_PRODUCT_ID, '1_9')
            ->assertRedirect('main_page=shopping_cart');

        $this->submitLoginForm(ProfileManager::getProfileForLogin(self::PROFILE))
            ->assertRedirect();
    }

    private function fillBasket(int $count): void
    {
        $insert = TestDb::pdo()->prepare(
            'INSERT INTO ' . TABLE_CUSTOMERS_BASKET . ' (customers_id, products_id, customers_basket_quantity, customers_basket_date_added)'
            . ' VALUES (:customer, :product, 1, :added)'
        );
        for ($i = 1; $i <= $count; $i++) {
            $insert->execute([':customer' => $this->customerId, ':product' => (string)(900000 + $i), ':added' => date('Ymd')]);
        }
    }

    private function basketCount(?string $productsId = null): int
    {
        $sql = 'SELECT COUNT(*) FROM ' . TABLE_CUSTOMERS_BASKET . ' WHERE customers_id = :customer';
        $params = [':customer' => $this->customerId];
        if ($productsId !== null) {
            $sql .= ' AND products_id = :product';
            $params[':product'] = $productsId;
        }

        return (int)TestDb::selectValue($sql, $params);
    }

    private function clearBasket(): void
    {
        TestDb::pdo()->prepare('DELETE FROM ' . TABLE_CUSTOMERS_BASKET . ' WHERE customers_id = :customer')->execute([':customer' => $this->customerId]);
    }
}
