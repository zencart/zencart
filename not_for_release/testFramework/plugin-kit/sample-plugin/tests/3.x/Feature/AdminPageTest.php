<?php
declare(strict_types=1);

namespace Tests\PluginLocal\PluginTestSample\V3\Feature;

use PHPUnit\Framework\Attributes\Group;
use Tests\Support\Traits\PluginLocalTestConcerns;
use Tests\Support\zcInProcessFeatureTestCaseAdmin;

#[Group('serial')]
#[Group('custom-seeder')]
#[Group('plugin-filesystem')]
class AdminPageTest extends zcInProcessFeatureTestCaseAdmin
{
    use PluginLocalTestConcerns;

    protected $runTestInSeparateProcess = true;
    protected $preserveGlobalState = false;

    public function setUp(): void
    {
        parent::setUp();
        $this->bootPluginLocalTest(__FILE__);
    }

    public function testAdminPageLoads(): void
    {
        $this->runCustomSeeder('StoreWizardSeeder');
        $this->installCurrentPluginThroughInstaller(__FILE__);
        $this->submitAdminLogin(['admin_name' => 'Admin', 'admin_pass' => 'password'])->assertOk();

        $this->visitAdminCommand('plugin_test_sample')
            ->assertOk()
            ->assertSee('Plugin Test Sample is active in the admin.');
    }
}
