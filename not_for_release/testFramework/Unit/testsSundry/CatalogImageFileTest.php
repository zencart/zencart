<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

declare(strict_types=1);

namespace Tests\Unit\testsSundry;

use Tests\Support\zcUnitTestCase;

/**
 * zen_get_catalog_image_file() decides which stored image names may be deleted, so it must only ever return
 * a file inside the catalog images directory.
 */
class CatalogImageFileTest extends zcUnitTestCase
{
    private string $root;

    public function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir() . '/zc_catalog_image_file_test';
        if (!defined('DIR_FS_CATALOG_IMAGES')) {
            define('DIR_FS_CATALOG_IMAGES', $this->root . '/images/');
        }
        require_once DIR_FS_CATALOG . 'includes/functions/functions_files.php';

        $this->removeDirectory($this->root);
        foreach (['images/sub', 'outside', 'images_evil', 'storage/products'] as $dir) {
            mkdir($this->root . '/' . $dir, 0777, true);
        }
        foreach (['images/a.jpg', 'images/sub/b.jpg', 'outside/marker.txt', 'images_evil/c.jpg', 'storage/products/p.jpg'] as $file) {
            file_put_contents($this->root . '/' . $file, 'x');
        }
    }

    public function tearDown(): void
    {
        $this->removeDirectory($this->root);
        parent::tearDown();
    }

    public function testImagesInsideTheImagesDirectoryAreReturned(): void
    {
        $this->assertSame(realpath(DIR_FS_CATALOG_IMAGES . 'a.jpg'), zen_get_catalog_image_file('a.jpg'));
        $this->assertSame(realpath(DIR_FS_CATALOG_IMAGES . 'sub/b.jpg'), zen_get_catalog_image_file('sub/b.jpg'));
    }

    /**
     * Deleting a product builds its medium and large image names from pathinfo(), which gives "." as the
     * folder of an image at the top of the images directory, e.g. "sub/./b.jpg".
     */
    public function testSingleDotSegmentsAreAccepted(): void
    {
        $file = zen_get_catalog_image_file('sub/./b.jpg');
        $this->assertNotFalse($file);
        $this->assertSame(realpath(DIR_FS_CATALOG_IMAGES . 'sub/b.jpg'), realpath($file));
    }

    public function testNamesThatLeaveTheImagesDirectoryAreRefused(): void
    {
        $names = [
            '../outside/marker.txt',
            'sub/../../outside/marker.txt',
            '../images_evil/c.jpg',
            '..\\outside\\marker.txt',
            'sub\\..\\..\\outside\\marker.txt',
            'sub/../a.jpg',
            realpath($this->root . '/outside/marker.txt'),
            'C:/outside/marker.txt',
        ];
        foreach ($names as $name) {
            $this->assertFalse(zen_get_catalog_image_file($name), (string)$name);
        }
    }

    public function testEmptyMissingNulAndDirectoryNamesAreRefused(): void
    {
        foreach (['', null, "a.jpg\0", 'missing.jpg', 'sub', 'sub/', '.'] as $name) {
            $this->assertFalse(zen_get_catalog_image_file($name), var_export($name, true));
        }
    }

    /**
     * A folder under the images directory may be a symbolic link to shared or mounted storage.
     */
    public function testFilesInASymlinkedFolderAreReturned(): void
    {
        if (!@symlink($this->root . '/storage/products', DIR_FS_CATALOG_IMAGES . 'products')) {
            $this->markTestSkipped('Symbolic links are not available.');
        }

        $file = zen_get_catalog_image_file('products/p.jpg');
        $this->assertSame(realpath(DIR_FS_CATALOG_IMAGES) . DIRECTORY_SEPARATOR . 'products/p.jpg', $file);
        $this->assertFalse(zen_get_catalog_image_file('products/../../outside/marker.txt'));

        unlink($file);
        $this->assertFileDoesNotExist($this->root . '/storage/products/p.jpg');
    }

    /**
     * A symbolic link to a file is returned as the link, so deleting it leaves the file it points to.
     */
    public function testSymlinkedFileIsReturnedAsTheLinkNotItsTarget(): void
    {
        if (!@symlink($this->root . '/outside/marker.txt', DIR_FS_CATALOG_IMAGES . 'link.jpg')) {
            $this->markTestSkipped('Symbolic links are not available.');
        }

        $file = zen_get_catalog_image_file('link.jpg');
        $this->assertSame(realpath(DIR_FS_CATALOG_IMAGES) . DIRECTORY_SEPARATOR . 'link.jpg', $file);
        $this->assertTrue(is_link($file));

        unlink($file);
        $this->assertFileExists($this->root . '/outside/marker.txt');
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir) || is_link($dir)) {
            return;
        }
        foreach (array_diff(scandir($dir), ['.', '..']) as $item) {
            $path = $dir . '/' . $item;
            (is_dir($path) && !is_link($path)) ? $this->removeDirectory($path) : unlink($path);
        }
        rmdir($dir);
    }
}
