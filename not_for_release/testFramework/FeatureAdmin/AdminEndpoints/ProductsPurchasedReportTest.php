<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

namespace Tests\FeatureAdmin\AdminEndpoints;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\Traits\CustomerAccountConcerns;
use Tests\Support\Traits\InProcessStorefrontCheckoutConcerns;
use Tests\Support\zcInProcessFeatureTestCaseAdmin;

#[Group('parallel-candidate')]
class ProductsPurchasedReportTest extends zcInProcessFeatureTestCaseAdmin
{
    use CustomerAccountConcerns;
    use InProcessStorefrontCheckoutConcerns;

    protected $runTestInSeparateProcess = true;
    protected $preserveGlobalState = false;

    public function setUp(): void
    {
        parent::setUp();
        $this->resetStorefrontSession();
    }

    #[DataProvider('searchProvider')]
    public function testReportListsAPurchasedProduct(string $search): void
    {
        $order = $this->completeSimpleStorefrontCheckout('florida-basic1');
        $this->completeInitialAdminSetup();

        $this->getAdmin('/admin/index.php?cmd=stats_products_purchased&' . $search)
            ->assertOk()
            ->assertSee($order['product_name']);
    }

    public static function searchProvider(): array
    {
        return [
            'all time' => ['all_time=1'],
            'date range' => ['start_date=2000-01-01&end_date=' . date('Y-m-d')],
            'product name' => ['products_filter_name_model=a'],
        ];
    }
}
