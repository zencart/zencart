<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

declare(strict_types=1);

namespace Tests\Unit\testsSundry;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\zcUnitTestCase;

/**
 * The additional image pop-up shows the image named in the request. It must only show an image file that
 * lives in the images folder. For any other path, the page must not show it, or tell the visitor that it
 * exists.
 *
 * The in-process storefront runner replaces zen_image() with a stub that returns nothing, so the rendered
 * page cannot show which image was chosen. This test runs the page module's header instead, with the
 * database and notifier faked, and reads the request value it leaves for the template.
 */
class PopupImageAdditionalPathTest extends zcUnitTestCase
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

    #[Test]
    #[RunInSeparateProcess]
    public function testImageInTheImagesFolderIsShown(): void
    {
        /**
         * The page shows images/no_picture.gif when it rejects a path, so the test needs an image of its own.
         */
        $this->image = 'images/popup_path_test_' . bin2hex(random_bytes(4)) . '.gif';
        $this->assertTrue(copy(DIR_FS_CATALOG . 'images/no_picture.gif', DIR_FS_CATALOG . $this->image));

        $this->assertSame($this->image, $this->requestedImageAfterHeader($this->image));
    }

    #[Test]
    #[RunInSeparateProcess]
    #[DataProvider('blockedPaths')]
    public function testOtherPathsAreNotShown(string $path): void
    {
        $this->assertSame('', $this->requestedImageAfterHeader($path), "The page accepted '$path'.");
    }

    /**
     * Runs the page module's header and returns what it leaves in the request value the template reads.
     */
    private function requestedImageAfterHeader(string $path): string
    {
        chdir(DIR_FS_CATALOG);
        if (!defined('DIR_WS_IMAGES')) {
            define('DIR_WS_IMAGES', 'images/');
        }
        $_GET = ['pID' => '1', 'products_image_large_additional' => $path];
        $_SESSION = [
            'languages_id' => 1,
            'navigation' => new class {
                public function remove_current_page(): void
                {
                }
            },
        ];
        $db = new class {
            public function bindVars(string $sql, string $name, $value, string $type): string
            {
                return $sql;
            }

            public function Execute(string $sql): object
            {
                return (object)['EOF' => true, 'fields' => []];
            }
        };
        $zco_notifier = new class {
            public function notify(...$arguments): void
            {
            }
        };

        require DIR_FS_CATALOG . 'includes/modules/pages/popup_image_additional/header_php.php';

        return (string)$_GET['products_image_large_additional'];
    }
}
