<?php
declare(strict_types=1);

namespace Tests\PluginLocal\PluginTestSample\V22\Feature;

use Tests\Support\Traits\PluginLocalTestConcerns;
use Tests\Support\zcFeatureTestCaseStore;

class StorefrontTest extends zcFeatureTestCaseStore
{
    use PluginLocalTestConcerns;

    public function testHomePageCarriesThePluginsTag(): void
    {
        $this->installCurrentPluginThroughInstaller(__FILE__);

        $this->browser->request('GET', HTTP_SERVER . '/index.php?main_page=index');

        $this->assertStringContainsString(
            'Plugin Test Sample is active in the storefront.',
            (string)$this->browser->getResponse()->getContent()
        );
    }
}
