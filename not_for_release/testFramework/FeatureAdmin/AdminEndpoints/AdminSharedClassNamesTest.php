<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

namespace Tests\FeatureAdmin\AdminEndpoints;

use Symfony\Component\DomCrawler\Crawler;
use Tests\Support\Database\TestDb;
use Tests\Support\zcInProcessFeatureTestCaseAdmin;

/**
 * messageStack and splitPageResults each exist twice, in includes/classes and in admin/includes/classes,
 * with different signatures. Admin feature tests must run against the admin versions, as a real admin does.
 */
#[\PHPUnit\Framework\Attributes\Group('parallel-candidate')]
class AdminSharedClassNamesTest extends zcInProcessFeatureTestCaseAdmin
{
    public function testAdminMessageTextRendersInAnAlert(): void
    {
        $this->completeInitialAdminSetup();

        // A country used by a customer's address can't be deleted; the page says so after its redirect.
        $countryId = (int) TestDb::selectValue('SELECT entry_country_id FROM address_book ORDER BY address_book_id LIMIT 1');
        $this->assertGreaterThan(0, $countryId);

        $deletePage = $this->visitAdminCommand('countries&page=1&cID=' . $countryId . '&action=delete')->assertOk();
        $response = $this->submitAdminForm($deletePage, 'countries', ['cID' => (string) $countryId])->assertOk();

        $alerts = (new Crawler($response->content))
            ->filter('.messageStackAlert.alert-danger')
            ->each(static fn (Crawler $alert): string => $alert->text());

        $this->assertContains('ERROR: Cannot delete selected country because it is connected to customer records.', $alerts);
    }

    public function testCategoryProductListingRendersPagedProducts(): void
    {
        $this->completeInitialAdminSetup();

        $categoryId = 22;
        $total = (int) TestDb::selectValue(
            'SELECT COUNT(*) FROM products_to_categories WHERE categories_id = :categories_id',
            [':categories_id' => $categoryId]
        );
        $this->assertGreaterThan(20, $total, 'The demo category needs more than two pages of products.');

        $this->visitAdminCommand('category_product_listing&cPath=' . $categoryId . '&page=2')
            ->assertOk()
            ->assertSee('product-listing-row')
            ->assertSee('Displaying <b>11</b> to <b>20</b> (of <b>' . $total . '</b> Products)');
    }
}
