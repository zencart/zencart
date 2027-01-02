<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

namespace Tests\FeatureAdmin\AdminEndpoints;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\Database\TestDb;
use Tests\Support\InProcess\FeatureResponse;
use Tests\Support\zcInProcessFeatureTestCaseAdmin;

/**
 * The quantity-discount table of the Products Price Manager. Demo product 127 has four quantity
 * discounts. While the table passed '' as a tax rate to currencies::display_price(), the page stopped
 * after the first discount row, and saving the edit screen deleted the other three.
 */
#[Group('parallel-candidate')]
class ProductsPriceManagerDiscountsTest extends zcInProcessFeatureTestCaseAdmin
{
    protected $runTestInSeparateProcess = true;
    protected $preserveGlobalState = false;

    private const PRODUCT_ID = 127;

    #[DataProvider('pageProvider')]
    public function testPageShowsEveryDiscount(string $action, string $pricesWithTax): void
    {
        $this->completeInitialAdminSetup();
        TestDb::update('configuration', ['configuration_value' => $pricesWithTax], 'configuration_key = :key', [':key' => 'DISPLAY_PRICE_WITH_TAX_ADMIN']);

        $page = $this->visitProduct($action)->assertSee('</html>');

        $this->assertSame(4, substr_count($page->content, 'name="discount_qty['));
    }

    public static function pageProvider(): array
    {
        return [
            'product view' => ['', 'false'],
            'edit screen' => ['edit', 'false'],
            'edit screen, prices with tax' => ['edit', 'true'],
        ];
    }

    public function testSavingTheEditScreenKeepsEveryDiscount(): void
    {
        $this->completeInitialAdminSetup();
        $page = $this->visitProduct('edit');

        $fields = array_merge($page->formDefaults('new_prices'), ['discount_price[2]' => '12.5']);
        // As a browser submission would, turn names such as "discount_price[2]" into arrays.
        parse_str(http_build_query($fields), $data);
        $action = (string)$page->formAction('new_prices');
        $this->postAdmin(parse_url($action, PHP_URL_PATH) . '?' . parse_url($action, PHP_URL_QUERY), $data)->assertRedirect();

        $this->assertSame(
            ['1' => '5.0000', '2' => '12.5000', '3' => '8.0000', '4' => '10.0000'],
            TestDb::pdo()
                ->query('SELECT discount_id, discount_price FROM products_discount_quantity WHERE products_id = ' . self::PRODUCT_ID . ' ORDER BY discount_id')
                ->fetchAll(\PDO::FETCH_KEY_PAIR)
        );
    }

    /**
     * The "Edit Product" button's address (action=edit) redirects to the edit screen.
     */
    private function visitProduct(string $action): FeatureResponse
    {
        $response = $this->getAdmin(
            '/admin/index.php?cmd=products_price_manager&products_filter=' . self::PRODUCT_ID . '&current_category_id=1'
            . ($action === '' ? '' : '&action=' . $action)
        );

        return ($response->isRedirect() ? $this->followAdminRedirect($response) : $response)->assertOk();
    }
}
