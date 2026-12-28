<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

namespace Tests\FeatureStore\StoreEndpoints;

use Tests\Support\zcInProcessFeatureTestCaseStore;

#[\PHPUnit\Framework\Attributes\Group('parallel-candidate')]
class ProductListingMoreInfoInProcessTest extends zcInProcessFeatureTestCaseStore
{
    /**
     * Product 1 (Matrox G200 MMS) in Hardware > Graphics Cards has attributes that need
     * selecting, so the category listing shows a "... more info" link instead of buy-now.
     * That link's title must be the product name, not the bare products_id (#8082).
     */
    public function testMoreInfoLinkTitleIsProductName(): void
    {
        $response = $this->get('/index.php?main_page=index&cPath=1_4')
            ->assertOk()
            ->assertHeader('X-ZC-InProcess-Runner', 'storefront')
            ->assertSee('Matrox G200 MMS')
            ->assertSee('class="moreinfoLink list-more"');

        self::assertDoesNotMatchRegularExpression(
            '/class="moreinfoLink list-more"[^>]*title="\d+"/',
            $response->content
        );
        self::assertMatchesRegularExpression(
            '/class="moreinfoLink list-more"[^>]*title="Matrox G200 MMS"/',
            $response->content
        );
    }
}
