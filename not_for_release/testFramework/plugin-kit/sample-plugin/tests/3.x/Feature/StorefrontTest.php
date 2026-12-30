<?php
declare(strict_types=1);

namespace Tests\PluginLocal\PluginTestSample\V3\Feature;

use PHPUnit\Framework\Attributes\Group;
use Tests\Support\Traits\PluginLocalTestConcerns;
use Tests\Support\zcInProcessFeatureTestCaseStore;

#[Group('serial')]
#[Group('plugin-filesystem')]
class StorefrontTest extends zcInProcessFeatureTestCaseStore
{
    use PluginLocalTestConcerns;

    protected $runTestInSeparateProcess = true;
    protected $preserveGlobalState = false;

    public function setUp(): void
    {
        parent::setUp();
        $this->bootPluginLocalTest(__FILE__);
    }

    public function testHomePageCarriesThePluginsTag(): void
    {
        $this->installCurrentPluginThroughInstaller(__FILE__);

        $this->getMainPage('index')
            ->assertOk()
            ->assertSee('Plugin Test Sample is active in the storefront.');
    }
}
