<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

namespace Tests\FeatureStore\StoreEndpoints;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DomCrawler\Crawler;
use Tests\Support\zcInProcessFeatureTestCaseStore;

#[Group('parallel-candidate')]
class ListingDisplayOrderInProcessTest extends zcInProcessFeatureTestCaseStore
{
    #[DataProvider('displayOrderProvider')]
    public function testSorterListsEachSortOrderOnceAndSelectsTheRequestedOne(string $requestedOrder): void
    {
        $response = $this->get('/index.php?main_page=products_all&disp_order=' . $requestedOrder)->assertOk();
        $sorter = (new Crawler($response->content))->filter('select#disp-order-sorter');

        $this->assertCount(1, $sorter);
        $this->assertSame(
            ['8', '1', '2', '3', '4', '5', '6', '7'],
            $sorter->filter('option')->extract(['value']),
            'The sorter must offer each sort order once, with no extra reset entry.'
        );
        $this->assertSame([$requestedOrder], $sorter->filter('option[selected]')->extract(['value']));
        $this->assertStringNotContainsString('RESET', $sorter->text());
    }

    public static function displayOrderProvider(): array
    {
        return [
            'store default for All Products' => ['1'],
            'another sort order' => ['3'],
        ];
    }
}
