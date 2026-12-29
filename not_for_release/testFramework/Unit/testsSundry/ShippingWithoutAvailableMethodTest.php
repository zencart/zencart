<?php

declare(strict_types=1);

/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

namespace Tests\Unit\testsSundry;

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\zcUnitTestCase;

/**
 * If no shipping method is available for an address, shipping::cheapest() returns false, and the checkout keeps that in
 * the session as the chosen method. The customer can then go back to PayPal and choose another address.
 */
#[RunTestsInSeparateProcesses]
class ShippingWithoutAvailableMethodTest extends zcUnitTestCase
{
    public function testInstalledModulesAreLoadedForTheNextAddress(): void
    {
        require_once DIR_FS_CATALOG . 'includes/functions/functions_general_shared.php';
        require_once DIR_FS_CATALOG . 'includes/classes/shipping.php';

        define('MODULE_SHIPPING_INSTALLED', 'flat.php');
        define('MODULE_SHIPPING_FLAT_TEXT_TITLE', 'Flat Rate');
        define('MODULE_SHIPPING_FLAT_TEXT_DESCRIPTION', 'Flat Rate');
        define('MODULE_SHIPPING_FLAT_STATUS', 'True');
        define('MODULE_SHIPPING_FLAT_SORT_ORDER', '0');
        define('MODULE_SHIPPING_FLAT_TAX_CLASS', '0');
        define('MODULE_SHIPPING_FLAT_TAX_BASIS', 'Shipping');
        define('MODULE_SHIPPING_FLAT_ZONE', '0');
        $GLOBALS['installedPlugins'] = [];
        $GLOBALS['languageLoader'] = new class {
            public function loadModuleLanguageFile(string $fileName, string $moduleType): bool
            {
                return true;
            }
        };

        $shipping = new \shipping(false);

        $this->assertSame(['flat'], $shipping->getInitializedModules());
    }
}
