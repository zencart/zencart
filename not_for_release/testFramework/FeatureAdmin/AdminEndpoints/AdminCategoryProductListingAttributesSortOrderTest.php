<?php

declare(strict_types=1);

/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

namespace Tests\FeatureAdmin\AdminEndpoints;

use Tests\Support\Database\TestDb;
use Tests\Support\zcInProcessFeatureTestCaseAdmin;

#[\PHPUnit\Framework\Attributes\Group('parallel-candidate')]
class AdminCategoryProductListingAttributesSortOrderTest extends zcInProcessFeatureTestCaseAdmin
{
    protected $runTestInSeparateProcess = true;
    protected $preserveGlobalState = false;

    /**
     * The success message for this action is built from SUCCESS_ATTRIBUTES_UPDATE, which has to be
     * defined by the language file this page loads. An undefined constant is fatal under PHP 8, so
     * completing the action at all is the regression being guarded.
     */
    public function testAttributesSortOrderUpdateRedirectsInsteadOfFailing(): void
    {
        $this->completeInitialAdminSetup();

        $product = TestDb::selectOne(
            'SELECT p.products_id, ptc.categories_id
               FROM products p
               JOIN products_to_categories ptc ON ptc.products_id = p.products_id
           ORDER BY p.products_id
              LIMIT 1'
        );
        $this->assertNotNull($product);

        $this->getAdmin(
            '/admin/index.php?cmd=category_product_listing&action=update_attributes_sort_order'
            . '&cPath=' . (int)$product['categories_id']
            . '&products_id=' . (int)$product['products_id']
        )->assertRedirect('cmd=category_product_listing');
    }
}
