<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

declare(strict_types=1);

namespace Tests\FeatureStore\StoreEndpoints;

use Tests\Support\zcFeatureTestCaseStore;

/**
 * The additional image pop-up shows the image named in the request. It must only show an image file that
 * lives in the images folder. For any other path, the page must not show it, or tell the visitor that it
 * exists.
 */
class PopupImageAdditionalPathTest extends zcFeatureTestCaseStore
{
    private string $image = '';

    public function tearDown(): void
    {
        if ($this->image !== '' && is_file(DIR_FS_CATALOG . $this->image)) {
            unlink(DIR_FS_CATALOG . $this->image);
        }
        parent::tearDown();
    }

    public static function blockedPaths(): array
    {
        return [
            'configuration file' => ['includes/configure.php'],
            'configuration file by way of the images folder' => ['images/../includes/configure.php'],
            'file that is not an image' => ['images/.htaccess'],
            'folder' => ['includes'],
            'image folder itself' => ['images/'],
        ];
    }

    public function testImageInTheImagesFolderIsShown(): void
    {
        /**
         * The page shows images/no_picture.gif when it rejects a path, so the test needs an image of its own.
         */
        $this->image = 'images/popup_path_test_' . bin2hex(random_bytes(4)) . '.gif';
        $this->assertTrue(copy(DIR_FS_CATALOG . 'images/no_picture.gif', DIR_FS_CATALOG . $this->image));

        $content = $this->requestPopup($this->image);

        $this->assertStringContainsString('src="' . $this->image . '"', $content);
    }

    /**
     * @dataProvider blockedPaths
     */
    public function testOtherPathsAreNotShown(string $path): void
    {
        $content = $this->requestPopup($path);

        $this->assertStringNotContainsString('src="' . $path . '"', $content, "The page showed '$path'.");
    }

    private function requestPopup(string $path): string
    {
        $this->browser->request('GET', HTTP_SERVER . '/index.php?main_page=popup_image_additional&pID=1&products_image_large_additional=' . rawurlencode($path));
        $this->assertSame(200, $this->browser->getResponse()->getStatusCode());

        return (string)$this->browser->getResponse()->getContent();
    }
}
