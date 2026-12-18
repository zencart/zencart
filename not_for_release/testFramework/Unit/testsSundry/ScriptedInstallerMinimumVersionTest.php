<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

declare(strict_types=1);

namespace Tests\Unit\testsSundry;

use Tests\Support\zcUnitTestCase;
use Zencart\PluginSupport\PluginErrorContainer;
use Zencart\PluginSupport\ScriptedInstaller;
use queryFactory;

/**
 * The test class must stay the first class declared in this file:
 * run-parallel-unit-tests.sh derives its `--filter` from the first `class` line it finds,
 * so a fixture class placed above it would make PHPUnit report "No tests executed!".
 */
class ScriptedInstallerMinimumVersionTest extends zcUnitTestCase
{
    private PluginErrorContainer $errorContainer;
    private queryFactory $db;

    public function setUp(): void
    {
        parent::setUp();
        require_once DIR_FS_CATALOG . 'includes/version.php';
        if (!defined('ERROR_PLUGIN_MINIMUM_ZC_VERSION')) {
            $languageDefines = require DIR_FS_ADMIN . 'includes/languages/english/lang.plugin_manager.php';
            define('ERROR_PLUGIN_MINIMUM_ZC_VERSION', $languageDefines['ERROR_PLUGIN_MINIMUM_ZC_VERSION']);
        }
        $this->errorContainer = new PluginErrorContainer();
        $this->db = $this->createStub(queryFactory::class);
    }

    public function testInstallerWithoutConstraintRemainsSupported(): void
    {
        $installer = new UnconstrainedScriptedInstaller($this->db, $this->errorContainer);

        $this->assertTrue($installer->doInstall());
        $this->assertFalse($this->errorContainer->hasErrors());
    }

    public function testSupportedMinimumVersionAllowsInstall(): void
    {
        $installer = new SupportedScriptedInstaller($this->db, $this->errorContainer);

        $this->assertTrue($installer->doInstall());
        $this->assertFalse($this->errorContainer->hasErrors());
    }

    public function testUnsupportedMinimumVersionRejectsInstallWithFriendlyError(): void
    {
        $installer = new UnsupportedScriptedInstaller($this->db, $this->errorContainer);

        $this->assertFalse($installer->doInstall());
        $this->assertSame(
            ['This plugin requires Zen Cart v999.0.0 or later; this site is running v' . PROJECT_VERSION_MAJOR . '.' . PROJECT_VERSION_MINOR . '.'],
            array_values($this->errorContainer->getFriendlyErrors())
        );
    }

    public function testUnsupportedMinimumVersionRejectsUpgrade(): void
    {
        $installer = new UnsupportedScriptedInstaller($this->db, $this->errorContainer);

        $this->assertFalse($installer->doUpgrade('1.0.0'));
        $this->assertTrue($this->errorContainer->hasFriendlyErrors());
    }

    public function testCustomValidationCanChainToMinimumVersionCheck(): void
    {
        $installer = new CustomValidationScriptedInstaller($this->db, $this->errorContainer);

        $this->assertFalse($installer->doInstall());
        $this->assertTrue($installer->customValidationRan);
        $this->assertTrue($this->errorContainer->hasFriendlyErrors());
    }
}

class UnconstrainedScriptedInstaller extends ScriptedInstaller {}

class SupportedScriptedInstaller extends ScriptedInstaller
{
    protected const MIN_ZC_VERSION = '1.0.0';
}

class UnsupportedScriptedInstaller extends ScriptedInstaller
{
    protected const MIN_ZC_VERSION = '999.0.0';
}

class CustomValidationScriptedInstaller extends UnsupportedScriptedInstaller
{
    public bool $customValidationRan = false;

    protected function validateInstall(): bool
    {
        $this->customValidationRan = true;
        return parent::validateInstall();
    }
}
