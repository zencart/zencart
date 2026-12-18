<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

declare(strict_types=1);

namespace Tests\FeatureStore\StoreEndpoints;

use Tests\Support\zcFeatureTestCaseStore;

/**
 * ajax.php must only call the methods an AJAX class lists in ALLOWED_METHODS. A public method that the class
 * inherits (such as base::notify) exists, but it is not one the page is meant to request.
 */
class AjaxMethodRestrictionTest extends zcFeatureTestCaseStore
{
    /**
     * @dataProvider inheritedMethods
     */
    public function testInheritedMethodIsRefused(string $method): void
    {
        $this->ajaxRequest(HTTP_SERVER . '/ajax.php?act=AjaxPayment&method=' . $method);

        $status = $this->browser->getResponse()->getStatusCode();
        $this->assertContains($status, [400, 422], 'The method ' . $method . ' was not refused (status ' . $status . ').');
        $this->assertStringContainsString('class method error', $this->responseBody());
    }

    public static function inheritedMethods(): array
    {
        return [
            'notify' => ['notify'],
            'attach' => ['attach'],
            'detach' => ['detach'],
        ];
    }

    /**
     * The listed method needs a payment module chosen in the checkout, so a bare request ends in an error of its
     * own. The point here is only that the allowlist does not turn it away.
     */
    public function testListedMethodIsNotRefusedByTheAllowlist(): void
    {
        $this->ajaxRequest(HTTP_SERVER . '/ajax.php?act=AjaxPayment&method=doesCollectsCardDataOnsite');

        $this->assertStringNotContainsString('class method error', $this->responseBody());
        $this->assertNotContains($this->browser->getResponse()->getStatusCode(), [400, 422]);
    }

    private function responseBody(): string
    {
        return (string)$this->browser->getResponse()->getContent();
    }

    private function ajaxRequest(string $url): void
    {
        $this->browser->request('GET', $url, [], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
    }
}
