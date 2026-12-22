<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

declare(strict_types=1);

namespace Tests\FeatureAdmin\AdminEndpoints;

use Tests\Support\zcFeatureTestCaseAdmin;

/**
 * A store upgraded to 2.2.3 has no TRUSTED_PROXIES in its configure.php files. Behind a proxy or CDN
 * it then records the proxy's address for every visitor, so the admin warns when a request carries
 * forwarded headers and TRUSTED_PROXIES is not defined. The test store's configure.php does not define it.
 */
class AdminTrustedProxiesWarningTest extends zcFeatureTestCaseAdmin
{
    private const WARNING = 'TRUSTED_PROXIES is not defined in admin/includes/configure.php';

    public function testWarningIsShownOnlyWhenARequestCarriesForwardedHeaders(): void
    {
        $this->browserAdminLogin();

        $this->browser->request('GET', $this->buildAdminLink('index'));
        $this->assertSame(200, $this->browser->getResponse()->getStatusCode());
        $this->assertStringNotContainsString(self::WARNING, $this->content(), 'The warning was shown for a direct request.');

        $this->browser->request('GET', $this->buildAdminLink('index'), [], [], ['HTTP_X_FORWARDED_FOR' => '203.0.113.9']);
        $this->assertSame(200, $this->browser->getResponse()->getStatusCode());
        $this->assertStringContainsString(self::WARNING, $this->content(), 'The warning was not shown for a forwarded request.');
    }

    private function content(): string
    {
        return (string)$this->browser->getResponse()->getContent();
    }
}
