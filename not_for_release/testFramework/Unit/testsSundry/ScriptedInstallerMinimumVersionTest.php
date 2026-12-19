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
 * The installer-side pieces of the minimum-Zen-Cart-version support: how a MIN_ZC_VERSION
 * class constant is read, and the helper an installer's own validateInstall() can call.
 * Enforcement of the manifest's minZcVersion is covered by InstallerMinimumZcVersionTest.
 *
 * The test class must stay the first class in this file; see run-parallel-unit-tests.sh.
 */
class ScriptedInstallerMinimumVersionTest extends zcUnitTestCase
{
    private PluginErrorContainer $errorContainer;
    private queryFactory $db;

    public function setUp(): void
    {
        parent::setUp();
        require_once DIR_FS_CATALOG . 'includes/version.php';
        $languageDefines = require DIR_FS_ADMIN . 'includes/languages/english/lang.plugin_manager.php';
        foreach (['ERROR_PLUGIN_MINIMUM_ZC_VERSION', 'ERROR_PLUGIN_MINIMUM_ZC_VERSION_INVALID'] as $name) {
            if (!defined($name)) {
                define($name, $languageDefines[$name]);
            }
        }
        $this->errorContainer = new PluginErrorContainer();
        $this->db = $this->createStub(queryFactory::class);
    }

    public function testNoConstantMeansNoDeclaredMinimum(): void
    {
        $installer = new UndeclaredMinimumScriptedInstaller($this->db, $this->errorContainer);

        $this->assertNull($installer->getMinZcVersionConstant());
    }

    public function testProtectedConstantIsReadAsTheDeclaredMinimum(): void
    {
        $installer = new ProtectedMinimumScriptedInstaller($this->db, $this->errorContainer);

        $this->assertSame('2.2.0', $installer->getMinZcVersionConstant());
    }

    public function testPublicConstantIsReadAsTheDeclaredMinimum(): void
    {
        $installer = new PublicMinimumScriptedInstaller($this->db, $this->errorContainer);

        $this->assertSame('2.2.0', $installer->getMinZcVersionConstant());
    }

    public function testPrivateConstantIsNotVisibleToCore(): void
    {
        $installer = new PrivateMinimumScriptedInstaller($this->db, $this->errorContainer);

        $this->assertNull($installer->getMinZcVersionConstant());
    }

    public function testEmptyConstantMeansNoDeclaredMinimum(): void
    {
        $installer = new EmptyMinimumScriptedInstaller($this->db, $this->errorContainer);

        $this->assertNull($installer->getMinZcVersionConstant());
    }

    public function testDefaultValidationNeverBlocks(): void
    {
        $installer = new ProtectedMinimumScriptedInstaller($this->db, $this->errorContainer);

        $this->assertTrue($installer->doInstall());
        $this->assertTrue($installer->upgradeIsValid());
        $this->assertFalse($this->errorContainer->hasErrors());
    }

    public function testInstallerCanApplyItsOwnMinimumFromAValidationOverride(): void
    {
        $installer = new OverridingScriptedInstaller($this->db, $this->errorContainer);

        $this->assertFalse($installer->doInstall());
        $this->assertSame(
            ['This plugin requires Zen Cart v999.0.0 or later; this site is running v' . PROJECT_VERSION_MAJOR . '.' . PROJECT_VERSION_MINOR . '.'],
            array_values($this->errorContainer->getFriendlyErrors())
        );
    }

    public function testHelperPassesWhenTheSiteMeetsTheMinimum(): void
    {
        $installer = new OverridingScriptedInstaller($this->db, $this->errorContainer);
        $installer->minimum = '1.0.0';

        $this->assertTrue($installer->doInstall());
        $this->assertFalse($this->errorContainer->hasErrors());
    }
}

class UndeclaredMinimumScriptedInstaller extends ScriptedInstaller {}

class ProtectedMinimumScriptedInstaller extends ScriptedInstaller
{
    protected const MIN_ZC_VERSION = '2.2.0';

    public function upgradeIsValid(): bool
    {
        return $this->validateUpgrade('v1.0.0');
    }
}

class PublicMinimumScriptedInstaller extends ScriptedInstaller
{
    public const MIN_ZC_VERSION = '2.2.0';
}

/**
 * A plugin that declares its constant private, as POSM's guard did, is not seen by core.
 */
class PrivateMinimumScriptedInstaller extends ScriptedInstaller
{
    private const MIN_ZC_VERSION = '2.2.0';
}

class EmptyMinimumScriptedInstaller extends ScriptedInstaller
{
    protected const MIN_ZC_VERSION = '';
}

class OverridingScriptedInstaller extends ScriptedInstaller
{
    public string $minimum = '999.0.0';

    protected function validateInstall(): bool
    {
        return $this->meetsMinimumZcVersion($this->minimum);
    }
}
