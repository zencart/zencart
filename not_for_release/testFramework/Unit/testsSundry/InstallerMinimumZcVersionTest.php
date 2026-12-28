<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

declare(strict_types=1);

namespace Tests\Unit\testsSundry;

use Tests\Support\zcUnitTestCase;
use Zencart\PluginSupport\Installer;
use Zencart\PluginSupport\PluginErrorContainer;
use Zencart\PluginSupport\ScriptedInstaller;
use Zencart\PluginSupport\ScriptedInstallerFactory;
use Zencart\PluginSupport\SqlPatchInstaller;
use queryFactory;

/**
 * Core refuses an install or upgrade before running any installer when the plugin's
 * manifest 'minZcVersion' (or, failing that, a MIN_ZC_VERSION constant on its
 * ScriptedInstaller) is newer than the running Zen Cart.
 *
 * Each test builds a throw-away plugins root under the system temp directory.
 * The test class must stay the first class in this file; see run-parallel-unit-tests.sh.
 */
class InstallerMinimumZcVersionTest extends zcUnitTestCase
{
    private string $pluginsRoot;
    private PluginErrorContainer $errorContainer;
    private ?RecordingScriptedInstaller $scripted = null;
    private string $pluginDir = '';

    public function setUp(): void
    {
        parent::setUp();
        $languageDefines = require DIR_FS_ADMIN . 'includes/languages/english/lang.plugin_manager.php';
        foreach (['ERROR_PLUGIN_MINIMUM_ZC_VERSION', 'ERROR_PLUGIN_MINIMUM_ZC_VERSION_INVALID', 'PLUGIN_INSTALL_SQL_FAILURE'] as $name) {
            if (!defined($name)) {
                define($name, $languageDefines[$name] ?? 'one or more database errors occurred');
            }
        }

        $this->pluginsRoot = sys_get_temp_dir() . '/zc_installer_min_version_test_' . bin2hex(random_bytes(4));
        mkdir($this->pluginsRoot, 0777, true);
        $this->errorContainer = new PluginErrorContainer();
    }

    public function tearDown(): void
    {
        $this->removeDirectory($this->pluginsRoot);
        parent::tearDown();
    }

    public function testManifestMinimumNewerThanTheSiteBlocksTheInstall(): void
    {
        $installer = $this->makeInstaller(RecordingScriptedInstaller::class, '2.2.1', "'minZcVersion' => 'v3.0.0'");

        $this->assertFalse($installer->executeInstallers($this->pluginDir));
        $this->assertFalse($this->scripted->installed, 'the plugin installer must not run');
        $this->assertSame(
            ['This plugin requires Zen Cart v3.0.0 or later; this site is running v2.2.1.'],
            array_values($this->errorContainer->getFriendlyErrors())
        );
    }

    public function testManifestMinimumTheSiteMeetsAllowsTheInstall(): void
    {
        $installer = $this->makeInstaller(RecordingScriptedInstaller::class, '3.0.0', "'minZcVersion' => '3.0.0'");

        $this->assertTrue($installer->executeInstallers($this->pluginDir));
        $this->assertTrue($this->scripted->installed);
        $this->assertFalse($this->errorContainer->hasErrors());
    }

    public function testPreReleaseSiteMeetsAMinimumOfItsRelease(): void
    {
        $installer = $this->makeInstaller(RecordingScriptedInstaller::class, '3.0.0-dev', "'minZcVersion' => '3.0.0'");

        $this->assertTrue($installer->executeInstallers($this->pluginDir));
    }

    public function testManifestMinimumIsEnforcedOnUpgrade(): void
    {
        $installer = $this->makeInstaller(RecordingScriptedInstaller::class, '2.2.1', "'minZcVersion' => '3.0.0'");

        $this->assertFalse($installer->executeUpgraders($this->pluginDir, 'v0.9.0'));
        $this->assertFalse($this->scripted->upgraded, 'the plugin upgrader must not run');
        $this->assertTrue($this->errorContainer->hasFriendlyErrors());
    }

    public function testManifestMinimumIsMetOnUpgrade(): void
    {
        $installer = $this->makeInstaller(RecordingScriptedInstaller::class, '3.0.0', "'minZcVersion' => '3.0.0'");

        $this->assertTrue($installer->executeUpgraders($this->pluginDir, 'v0.9.0'));
        $this->assertTrue($this->scripted->upgraded);
    }

    public function testMinimumIsEnforcedForAPluginWithoutAScriptedInstaller(): void
    {
        $patchInstaller = $this->createMock(SqlPatchInstaller::class);
        $patchInstaller->expects($this->never())->method('parse');
        $installer = $this->makeInstaller(RecordingScriptedInstaller::class, '2.2.1', "'minZcVersion' => '3.0.0'", withScriptedInstaller: false, withSql: true, patchInstaller: $patchInstaller);

        $this->assertFalse($installer->executeInstallers($this->pluginDir));
        $this->assertTrue($this->errorContainer->hasFriendlyErrors());
    }

    public function testAMalformedManifestMinimumBlocksTheInstall(): void
    {
        $installer = $this->makeInstaller(RecordingScriptedInstaller::class, '3.0.0', "'minZcVersion' => 'v221'");

        $this->assertFalse($installer->executeInstallers($this->pluginDir));
        $this->assertFalse($this->scripted->installed);
        $this->assertStringContainsString('invalid minimum Zen Cart version (v221)', implode('', $this->errorContainer->getFriendlyErrors()));
    }

    public function testNoDeclaredMinimumLeavesTheInstallUnrestricted(): void
    {
        $installer = $this->makeInstaller(RecordingScriptedInstaller::class, '2.2.1', "'zcVersions' => ['v1.0.0']");

        $this->assertTrue($installer->executeInstallers($this->pluginDir));
        $this->assertFalse($this->errorContainer->hasErrors());
    }

    public function testManifestZcVersionsIsNotUsedAsAMinimum(): void
    {
        $installer = $this->makeInstaller(RecordingScriptedInstaller::class, '3.0.0', "'zcVersions' => ['v9.9.9']");

        $this->assertTrue($installer->executeInstallers($this->pluginDir));
    }

    public function testConstantIsHonoredWhenTheManifestHasNoMinimum(): void
    {
        $installer = $this->makeInstaller(NeedsThreeScriptedInstaller::class, '2.2.1', "'zcVersions' => []");

        $this->assertFalse($installer->executeInstallers($this->pluginDir));
        $this->assertFalse($this->scripted->installed);
        $this->assertSame(
            ['This plugin requires Zen Cart v3.0.0 or later; this site is running v2.2.1.'],
            array_values($this->errorContainer->getFriendlyErrors())
        );
    }

    public function testConstantIsHonoredOnUpgradeToo(): void
    {
        $installer = $this->makeInstaller(NeedsThreeScriptedInstaller::class, '2.2.1', "'zcVersions' => []");

        $this->assertFalse($installer->executeUpgraders($this->pluginDir, 'v0.9.0'));
        $this->assertFalse($this->scripted->upgraded);
    }

    public function testConstantTheSiteMeetsAllowsTheInstall(): void
    {
        $installer = $this->makeInstaller(NeedsTwoTwoScriptedInstaller::class, '2.2.1', "'zcVersions' => []");

        $this->assertTrue($installer->executeInstallers($this->pluginDir));
    }

    public function testManifestTakesPrecedenceOverTheConstant(): void
    {
        $installer = $this->makeInstaller(NeedsNineScriptedInstaller::class, '3.0.0', "'minZcVersion' => '2.2.0'");

        $this->assertTrue($installer->executeInstallers($this->pluginDir));
        $this->assertFalse($this->errorContainer->hasErrors());
    }

    public function testAnEmptyManifestMinimumFallsBackToTheConstant(): void
    {
        $installer = $this->makeInstaller(NeedsThreeScriptedInstaller::class, '2.2.1', "'minZcVersion' => ''");

        $this->assertFalse($installer->executeInstallers($this->pluginDir));
    }

    /**
     * @param class-string<RecordingScriptedInstaller> $installerClass the plugin's ScriptedInstaller; the fixtures differ in MIN_ZC_VERSION
     * @param string $running the Zen Cart version the installer should believe it is running on
     * @param string $manifestExtras extra entries for the plugin's manifest.php
     */
    private function makeInstaller(
        string $installerClass,
        string $running,
        string $manifestExtras,
        bool $withScriptedInstaller = true,
        bool $withSql = false,
        ?SqlPatchInstaller $patchInstaller = null
    ): Installer {
        $this->pluginDir = $this->pluginsRoot . '/Sample/v1.0.0';
        mkdir($this->pluginDir . '/Installer', 0777, true);
        file_put_contents(
            $this->pluginDir . '/manifest.php',
            "<?php\nreturn ['pluginVersion' => 'v1.0.0', 'pluginName' => 'Sample', $manifestExtras];\n"
        );
        if ($withScriptedInstaller) {
            file_put_contents($this->pluginDir . '/Installer/ScriptedInstaller.php', "<?php\n");
        }
        if ($withSql) {
            file_put_contents($this->pluginDir . '/Installer/install.sql', "INSERT INTO configuration VALUES (1);\n");
        }

        $db = $this->createStub(queryFactory::class);
        $this->scripted = new $installerClass($db, $this->errorContainer);

        $factory = $this->createStub(ScriptedInstallerFactory::class);
        $factory->method('make')->willReturn($this->scripted);

        $installer = new RunningVersionInstaller(
            $patchInstaller ?? $this->createStub(SqlPatchInstaller::class),
            $factory,
            $this->errorContainer
        );
        $installer->runningVersion = $running;
        $installer->setVersions($this->pluginDir, 'Sample', 'v1.0.0', 'v0.9.0');
        return $installer;
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }
        foreach (scandir($directory) as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $directory . '/' . $entry;
            is_dir($path) ? $this->removeDirectory($path) : unlink($path);
        }
        rmdir($directory);
    }
}

class RunningVersionInstaller extends Installer
{
    public string $runningVersion = '';

    protected function getRunningZcVersion(): string
    {
        return $this->runningVersion;
    }
}

class RecordingScriptedInstaller extends ScriptedInstaller
{
    public bool $installed = false;
    public bool $upgraded = false;

    protected function executeInstall()
    {
        $this->installed = true;
        return true;
    }

    protected function executeUpgrade($oldVersion)
    {
        $this->upgraded = true;
        return true;
    }
}

/**
 * These declare MIN_ZC_VERSION the way a plugin does, as a class constant.
 * A constant's value is fixed at class declaration, so each value needs its own class.
 */
class NeedsThreeScriptedInstaller extends RecordingScriptedInstaller
{
    protected const MIN_ZC_VERSION = '3.0.0';
}

class NeedsTwoTwoScriptedInstaller extends RecordingScriptedInstaller
{
    protected const MIN_ZC_VERSION = '2.2.0';
}

class NeedsNineScriptedInstaller extends RecordingScriptedInstaller
{
    protected const MIN_ZC_VERSION = '9.0.0';
}
