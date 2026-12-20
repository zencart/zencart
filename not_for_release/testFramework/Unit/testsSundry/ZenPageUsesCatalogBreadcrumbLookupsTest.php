<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 *
 * Regression coverage for #7924 / #7921: zen_page_uses_catalog_breadcrumb_lookups() lets
 * init_add_crumbs.php and init_category_path.php skip their catalog lookups (cPath, products_id,
 * manufacturers_id and the other "get terms") on the pages that never use them: the shopping cart,
 * checkout and account pages, where bots spoof catalog params.
 *
 * It is a skip-list. Every other page keeps the lookups with no registration, including plugin
 * catalog pages: an allow-list could not be extended by a plugin's auto-loaded observer, because
 * init_category_path.php runs before observers are loaded.
 */

declare(strict_types=1);

namespace Tests\Unit\testsSundry;

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\zcUnitTestCase;

#[RunTestsInSeparateProcesses]
class ZenPageUsesCatalogBreadcrumbLookupsTest extends zcUnitTestCase
{
    public function setUp(): void
    {
        parent::setUp();

        defined('IS_ADMIN_FLAG') || define('IS_ADMIN_FLAG', false);

        require_once DIR_FS_CATALOG . 'includes/functions/functions_lookups.php';
        require_once DIR_FS_CATALOG . 'includes/classes/db/mysql/query_factory.php';

        $GLOBALS['db'] = $this->getMockBuilder(\queryFactory::class)->getMock();
    }

    public function testCatalogCorePagesAndPluginPagesKeepTheLookups(): void
    {
        $pages = [
            'index', 'search_result', 'specials', 'products_new', 'products_all', 'featured_products',
            'product_reviews', 'product_reviews_info', 'product_reviews_write',
            'product_info', 'product_music_info', 'document_general_info', 'document_product_info', 'product_free_shipping_info',
            'ask_a_question', 'popup_image', 'popup_image_additional', 'contact_us',
            'deals', 'a_plugin_catalog_page',
        ];
        foreach ($pages as $page) {
            $this->assertTrue(\zen_page_uses_catalog_breadcrumb_lookups($page), $page);
        }
    }

    public function testCartCheckoutAndAccountPagesSkipTheLookups(): void
    {
        $pages = [
            'shopping_cart', 'login', 'logoff', 'password_forgotten',
            'checkout_shipping', 'checkout_payment', 'checkout_confirmation', 'checkout_process', 'checkout_success',
            'checkout_one', 'checkout_one_confirmation',
            'account', 'account_edit', 'account_history', 'account_history_info', 'account_password',
            'address_book', 'address_book_process', 'create_account', 'create_account_success',
        ];
        foreach ($pages as $page) {
            $this->assertFalse(\zen_page_uses_catalog_breadcrumb_lookups($page), $page);
        }
    }

    public function testTheDecisionNeedsNoDatabaseQuery(): void
    {
        $GLOBALS['db']->expects($this->never())->method('Execute');

        \zen_page_uses_catalog_breadcrumb_lookups('shopping_cart');
        \zen_page_uses_catalog_breadcrumb_lookups('index');
        \zen_page_uses_catalog_breadcrumb_lookups('product_info');
    }
}
