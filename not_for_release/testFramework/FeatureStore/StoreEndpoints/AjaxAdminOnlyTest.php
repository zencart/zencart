<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

declare(strict_types=1);

namespace Tests\FeatureStore\StoreEndpoints;

use Tests\Support\zcFeatureTestCaseStore;

/**
 * The storefront ajax.php loads the same AJAX classes as the admin. A class meant for the admin has to refuse a
 * request that does not come from it, and a class that works on the cart has to refuse a visitor with no cart.
 */
class AjaxAdminOnlyTest extends zcFeatureTestCaseStore
{
    public function testVisitorCannotDismissAdminNotifications(): void
    {
        $this->post('AjaxAdminNotifications', 'forget', ['key' => 'visitor-probe', 'admin_id' => 1]);

        $this->assertSame(200, $this->browser->getResponse()->getStatusCode());
        $this->assertSame(['data' => false], json_decode((string)$this->browser->getResponse()->getContent(), true));
    }

    public function testVisitorWithNoCartGetsNoPaymentModuleDetails(): void
    {
        $this->post('AjaxPayment', 'doesCollectsCardDataOnsite', ['paymentValue' => 'cod']);

        $this->assertSame(200, $this->browser->getResponse()->getStatusCode());
        $this->assertSame(['data' => false], json_decode((string)$this->browser->getResponse()->getContent(), true));
    }

    private function post(string $act, string $method, array $fields): void
    {
        $this->browser->request('POST', HTTP_SERVER . '/ajax.php?act=' . $act . '&method=' . $method, $fields, [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
    }
}
