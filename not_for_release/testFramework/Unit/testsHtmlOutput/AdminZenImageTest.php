<?php
declare(strict_types=1);

/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\zcUnitTestCase;

#[RunTestsInSeparateProcesses]
class AdminZenImageTest extends zcUnitTestCase
{
    public function setUp(): void
    {
        if (!defined('IS_ADMIN_FLAG')) {
            define('IS_ADMIN_FLAG', true);
        }
        parent::setUp();
        require_once DIR_FS_ADMIN . DIR_WS_FUNCTIONS . 'general.php';
        require_once DIR_FS_CATALOG . DIR_WS_FUNCTIONS . 'functions_strings.php';
        require_once DIR_FS_ADMIN . 'includes/functions/html_output.php';
        if (!defined('DIR_WS_CATALOG_IMAGES')) {
            define('DIR_WS_CATALOG_IMAGES', 'https://example.com' . DIR_WS_CATALOG . 'images/');
        }
    }

    public function testEmptyImagePathsReturnNothing(): void
    {
        $this->assertSame('', zen_image(DIR_WS_CATALOG_IMAGES, 'alt'));
        $this->assertSame('', zen_image(DIR_WS_CATALOG . DIR_WS_IMAGES, 'alt'));
    }

    public function testRealImageIsRendered(): void
    {
        $html = zen_image(DIR_WS_CATALOG . DIR_WS_IMAGES . 'product.jpg', 'alt', 100);
        $this->assertStringContainsString('<img src="' . DIR_WS_CATALOG . DIR_WS_IMAGES . 'product.jpg"', $html);
    }
}
