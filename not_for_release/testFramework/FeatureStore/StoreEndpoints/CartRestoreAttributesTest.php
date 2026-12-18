<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

declare(strict_types=1);

namespace Tests\FeatureStore\StoreEndpoints;

use Tests\Support\Database\TestDb;
use Tests\Support\helpers\ProfileManager;
use Tests\Support\zcFeatureTestCaseStore;

/**
 * At login, shoppingCart::restore_contents() writes the guest cart, with its attributes, into the
 * customer's stored basket. Attribute option keys come from the posted add-to-cart form, so they are
 * stored as numbers (or "option_chkvalue" for checkboxes), and a text attribute keeps its text.
 *
 * Demo product 34 has radio, dropdown, text and checkbox options.
 */
class CartRestoreAttributesTest extends zcFeatureTestCaseStore
{
    private const PROFILE = 'florida-basic1';
    private const PRODUCT_ID = '34';
    private const PRODUCT_URL = '/index.php?main_page=product_info&cPath=22&products_id=34';
    private const LINE_1_TEXT = "For O'Brien & family";

    private int $customerId;
    private string $addToCartUri = '';

    public function setUp(): void
    {
        parent::setUp();
        $profile = $this->createCustomerAccountOrLogin(self::PROFILE);
        $this->customerId = (int)$this->getCustomerIdFromEmail($profile['email_address']);
        $this->clearBasket();
    }

    public function tearDown(): void
    {
        $this->clearBasket();
        $this->browser->followRedirects(true);
        parent::tearDown();
    }

    public function testGuestCartAttributesAreRestoredAtLogin(): void
    {
        $this->logoutCustomer();
        $values = $this->productFormValues();
        $values['id'][1] = '28';                           // Color (radio): Brown
        $values['id'][2] = '20';                           // Size (dropdown): Large
        $values['id'][6] = '22';                           // Media Type (dropdown): VHS
        $values['id']['txt_10'] = self::LINE_1_TEXT;       // Line 1 (text)
        $values['id'][13] = ['34' => '34', '36' => '36'];  // Gift Options (checkboxes): Wrapping, Collector's Tin
        $this->addToCart($values);

        $this->logIn();

        $this->assertSame(1, $this->basketCount(), 'The guest cart was not restored.');
        $this->assertSame([
            '1' => ['28', ''],
            '10' => ['0', self::LINE_1_TEXT],
            '13_chk34' => ['34', ''],
            '13_chk36' => ['36', ''],
            '2' => ['20', ''],
            '5' => ['24', ''],
            '6' => ['22', ''],
        ], $this->basketAttributes());

        $this->browser->request('GET', HTTP_SERVER . '/index.php?main_page=shopping_cart');
        $content = (string)$this->browser->getResponse()->getContent();
        foreach (['Brown', 'Large', 'VHS', 'Wrapping', 'Collector', htmlspecialchars(self::LINE_1_TEXT, ENT_NOQUOTES)] as $shown) {
            $this->assertStringContainsString($shown, $content, "The restored cart does not show '$shown'.");
        }
    }

    public function testOptionKeyWithAQuoteIsStoredAsANumberAtLogin(): void
    {
        $this->logoutCustomer();
        $values = $this->productFormValues();
        $values['id']["13'x"] = ['34' => '34'];
        $this->addToCart($values);

        $this->logIn();

        $this->assertSame(1, $this->basketCount(), 'The guest cart was not restored.');
        foreach (array_keys($this->basketAttributes()) as $optionKey) {
            $this->assertMatchesRegularExpression('/^\d+(_chk\d+)?$/', (string)$optionKey, 'An option key was stored as posted.');
        }
    }

    /**
     * The add-to-cart form's values, including its security token.
     */
    private function productFormValues(): array
    {
        $crawler = $this->browser->request('GET', HTTP_SERVER . self::PRODUCT_URL);
        $this->assertSame(200, $this->browser->getResponse()->getStatusCode());
        $form = $crawler->filter('#addToCartForm')->form();
        $this->addToCartUri = $form->getUri();

        return $form->getPhpValues();
    }

    private function addToCart(array $values): void
    {
        $this->browser->request('POST', $this->addToCartUri, $values);
        $this->assertStringContainsString('shopping_cart', $this->browser->getInternalRequest()->getUri(), 'The product was not added to the cart.');
    }

    /**
     * Logs in without following the redirect, so a database error in restore_contents() shows as the response.
     */
    private function logIn(): void
    {
        $this->browser->request('GET', HTTP_SERVER . '/index.php?main_page=login');
        $this->browser->followRedirects(false);
        $this->browser->submitForm('Sign In', ProfileManager::getProfileForLogin(self::PROFILE));
        $this->assertSame(302, $this->browser->getInternalResponse()->getStatusCode(), 'The login did not complete: ' . substr((string)$this->browser->getInternalResponse()->getContent(), 0, 500));
        $this->browser->followRedirects(true);
    }

    private function basketCount(): int
    {
        return (int)TestDb::selectValue(
            'SELECT COUNT(*) FROM ' . TABLE_CUSTOMERS_BASKET . ' WHERE customers_id = :customer AND products_id LIKE :product',
            [':customer' => $this->customerId, ':product' => self::PRODUCT_ID . ':%']
        );
    }

    /**
     * @return array<string, array{string, string}> option key => [value id, text]
     */
    private function basketAttributes(): array
    {
        $statement = TestDb::pdo()->prepare(
            'SELECT products_options_id, products_options_value_id, products_options_value_text FROM ' . TABLE_CUSTOMERS_BASKET_ATTRIBUTES
            . ' WHERE customers_id = :customer ORDER BY products_options_id'
        );
        $statement->execute([':customer' => $this->customerId]);
        $attributes = [];
        foreach ($statement->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $attributes[(string)$row['products_options_id']] = [(string)$row['products_options_value_id'], (string)$row['products_options_value_text']];
        }

        return $attributes;
    }

    private function clearBasket(): void
    {
        foreach ([TABLE_CUSTOMERS_BASKET, TABLE_CUSTOMERS_BASKET_ATTRIBUTES] as $table) {
            TestDb::pdo()->prepare('DELETE FROM ' . $table . ' WHERE customers_id = :customer')->execute([':customer' => $this->customerId]);
        }
    }
}
