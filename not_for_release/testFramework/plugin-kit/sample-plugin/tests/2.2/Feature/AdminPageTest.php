<?php
declare(strict_types=1);

namespace Tests\PluginLocal\PluginTestSample\V22\Feature;

use Tests\Support\Traits\PluginLocalTestConcerns;
use Tests\Support\zcFeatureTestCaseAdmin;

class AdminPageTest extends zcFeatureTestCaseAdmin
{
    use PluginLocalTestConcerns;

    public function testAdminPageLoads(): void
    {
        $this->installCurrentPluginThroughInstaller(__FILE__);
        $this->browserAdminLogin();

        $this->browser->request('GET', HTTP_SERVER . '/admin/index.php?cmd=plugin_test_sample');

        $this->assertStringContainsString(
            'Plugin Test Sample is active in the admin.',
            (string)$this->browser->getResponse()->getContent()
        );
    }
}
