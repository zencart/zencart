<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

declare(strict_types=1);

namespace Tests\FeatureAdmin\AdminEndpoints;

use Tests\Support\Database\TestDb;
use Tests\Support\zcInProcessFeatureTestCaseAdmin;

/**
 * Deleting a product deletes its main and additional image files, named by values stored in the database.
 * A stored name that points outside the images directory must not delete anything there, while a genuine
 * image is still deleted.
 */
#[\PHPUnit\Framework\Attributes\Group('parallel-candidate')]
class AdminImageDeletionContainmentTest extends zcInProcessFeatureTestCaseAdmin
{
    protected $runTestInSeparateProcess = true;
    protected $preserveGlobalState = false;

    private const PRODUCT_ID = 990201;
    private const CATEGORY_ID = 990201;
    private const MAIN_MARKER = 'cache/zctest_image_marker_main.txt';
    private const ADDITIONAL_MARKER = 'cache/zctest_image_marker_additional.txt';
    private const GENUINE_IMAGE = 'zctest_genuine_additional.jpg';

    public function setUp(): void
    {
        parent::setUp();
        $this->removeFixtures();

        foreach ([self::MAIN_MARKER, self::ADDITIONAL_MARKER] as $marker) {
            file_put_contents(DIR_FS_CATALOG . $marker, 'must not be deleted');
        }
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
        TestDb::insert(TABLE_PRODUCTS_ADDITIONAL_IMAGES, ['products_id' => self::PRODUCT_ID, 'additional_image' => '../' . self::ADDITIONAL_MARKER, 'sort_order' => 0]);
        TestDb::insert(TABLE_PRODUCTS_ADDITIONAL_IMAGES, ['products_id' => self::PRODUCT_ID, 'additional_image' => self::GENUINE_IMAGE, 'sort_order' => 1]);
    }

    public function tearDown(): void
    {
        $this->removeFixtures();
        parent::tearDown();
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function testDeletingProductOnlyDeletesImagesInsideImagesDirectory(): void
    {
        $this->completeInitialAdminSetup();
        $token = $this->getAdmin('/admin/index.php?cmd=users&action=add')->securityToken();
        $this->assertNotNull($token, 'No security token was rendered.');

        // no cPath: the admin redirects before any action when cPath names a category that does not exist
        $this->postAdmin('/admin/index.php?cmd=category_product_listing&action=delete_product_confirm', [
            'securityToken' => $token,
            'products_id' => (string)self::PRODUCT_ID,
            'product_categories' => [(string)self::CATEGORY_ID],
        ]);

        $this->assertSame(0, (int)TestDb::selectValue('SELECT COUNT(*) FROM ' . TABLE_PRODUCTS . ' WHERE products_id = :id', [':id' => self::PRODUCT_ID]), 'The product was not deleted.');
        $this->assertFileExists(DIR_FS_CATALOG . self::MAIN_MARKER, 'The main image name deleted a file outside the images directory.');
        $this->assertFileExists(DIR_FS_CATALOG . self::ADDITIONAL_MARKER, 'An additional image name deleted a file outside the images directory.');
        $this->assertFileDoesNotExist($this->genuineImagePath(), 'The genuine additional image was not deleted.');
    }

    private function genuineImagePath(): string
    {
        return DIR_FS_CATALOG . 'images/' . self::GENUINE_IMAGE;
    }

    private function removeFixtures(): void
    {
        foreach ([DIR_FS_CATALOG . self::MAIN_MARKER, DIR_FS_CATALOG . self::ADDITIONAL_MARKER, $this->genuineImagePath()] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        $pdo = TestDb::pdo();
        $id = (int)self::PRODUCT_ID;
        foreach ([TABLE_PRODUCTS_ADDITIONAL_IMAGES, TABLE_PRODUCTS_TO_CATEGORIES, TABLE_PRODUCTS_DESCRIPTION, TABLE_PRODUCTS] as $table) {
            $pdo->exec('DELETE FROM ' . $table . ' WHERE products_id = ' . $id);
        }
    }
}
