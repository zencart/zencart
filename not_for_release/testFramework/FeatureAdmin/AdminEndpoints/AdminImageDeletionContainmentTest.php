<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

declare(strict_types=1);

namespace Tests\FeatureAdmin\AdminEndpoints;

use Tests\Support\Database\TestDb;
use Tests\Support\zcFeatureTestCaseAdmin;

/**
 * Deleting a product deletes its image files, named by values stored in the database.
 * A stored name that points outside the images directory must not delete anything there, while a genuine
 * image is still deleted.
 */
class AdminImageDeletionContainmentTest extends zcFeatureTestCaseAdmin
{
    private const PRODUCT_ID = 990201;
    private const GENUINE_PRODUCT_ID = 990202;
    private const CATEGORY_ID = 990201;
    private const MAIN_MARKER = 'cache/zctest_image_marker_main.txt';
    private const GENUINE_IMAGE = 'zctest_genuine_main.jpg';

    public function setUp(): void
    {
        parent::setUp();
        $this->removeFixtures();

        file_put_contents(DIR_FS_CATALOG . self::MAIN_MARKER, 'must not be deleted');
        file_put_contents($this->genuineImagePath(), 'image');

        TestDb::insert(TABLE_PRODUCTS, [
            'products_id' => self::PRODUCT_ID,
            'products_type' => 1,
            'products_image' => '../' . self::MAIN_MARKER,
            'products_status' => 1,
            'master_categories_id' => self::CATEGORY_ID,
            'products_date_added' => date('Y-m-d H:i:s'),
        ]);
        TestDb::insert(TABLE_PRODUCTS_DESCRIPTION, [
            'products_id' => self::PRODUCT_ID,
            'language_id' => 1,
            'products_name' => 'Image deletion test',
        ]);
        TestDb::insert(TABLE_PRODUCTS_TO_CATEGORIES, ['products_id' => self::PRODUCT_ID, 'categories_id' => self::CATEGORY_ID]);

        TestDb::insert(TABLE_PRODUCTS, [
            'products_id' => self::GENUINE_PRODUCT_ID,
            'products_type' => 1,
            'products_image' => self::GENUINE_IMAGE,
            'products_status' => 1,
            'master_categories_id' => self::CATEGORY_ID,
            'products_date_added' => date('Y-m-d H:i:s'),
        ]);
        TestDb::insert(TABLE_PRODUCTS_DESCRIPTION, [
            'products_id' => self::GENUINE_PRODUCT_ID,
            'language_id' => 1,
            'products_name' => 'Genuine image deletion test',
        ]);
        TestDb::insert(TABLE_PRODUCTS_TO_CATEGORIES, ['products_id' => self::GENUINE_PRODUCT_ID, 'categories_id' => self::CATEGORY_ID]);
    }

    public function tearDown(): void
    {
        $this->removeFixtures();
        parent::tearDown();
    }

    public function testDeletingProductOnlyDeletesImagesInsideImagesDirectory(): void
    {
        $this->browserAdminLogin();
        $token = $this->browser->request('GET', $this->buildAdminLink('users&action=add'))->filter('input[name="securityToken"]');
        $this->assertGreaterThan(0, $token->count(), 'No security token was rendered.');

        // no cPath: the admin redirects before any action when cPath names a category that does not exist
        foreach ([self::PRODUCT_ID, self::GENUINE_PRODUCT_ID] as $productId) {
            $this->browser->request('POST', $this->buildAdminLink('category_product_listing&action=delete_product_confirm'), [
                'securityToken' => (string)$token->first()->attr('value'),
                'products_id' => (string)$productId,
                'product_categories' => [(string)self::CATEGORY_ID],
            ]);
        }

        $this->assertSame(0, (int)TestDb::selectValue('SELECT COUNT(*) FROM ' . TABLE_PRODUCTS . ' WHERE products_id = :id', [':id' => self::PRODUCT_ID]), 'The product was not deleted.');
        $this->assertFileExists(DIR_FS_CATALOG . self::MAIN_MARKER, 'The main image name deleted a file outside the images directory.');
        $this->assertFileDoesNotExist($this->genuineImagePath(), 'The genuine image was not deleted.');
    }

    private function genuineImagePath(): string
    {
        return DIR_FS_CATALOG . 'images/' . self::GENUINE_IMAGE;
    }

    private function removeFixtures(): void
    {
        foreach ([DIR_FS_CATALOG . self::MAIN_MARKER, $this->genuineImagePath()] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        $pdo = TestDb::pdo();
        $ids = (int)self::PRODUCT_ID . ', ' . (int)self::GENUINE_PRODUCT_ID;
        foreach ([TABLE_PRODUCTS_TO_CATEGORIES, TABLE_PRODUCTS_DESCRIPTION, TABLE_PRODUCTS] as $table) {
            $pdo->exec('DELETE FROM ' . $table . ' WHERE products_id IN (' . $ids . ')');
        }
    }
}
