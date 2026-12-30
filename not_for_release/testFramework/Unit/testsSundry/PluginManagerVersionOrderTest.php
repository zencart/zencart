<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 *
 * The Plugin Manager's install and upgrade lists show the highest version first, and
 * preselect the first entry (zencart/zencart#8192).
 */

declare(strict_types=1);

namespace Tests\Unit\testsSundry;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\zcUnitTestCase;
use Zencart\DbRepositories\PluginControlRepository;
use Zencart\DbRepositories\PluginControlVersionRepository;
use Zencart\PluginManager\PluginManager;

#[AllowMockObjectsWithoutExpectations]
#[RunTestsInSeparateProcesses]
class PluginManagerVersionOrderTest extends zcUnitTestCase
{
    public static function versionProvider(): array
    {
        return [
            'two-digit patch' => [['1.0.11', '1.0.7', '1.0.9'], ['1.0.11', '1.0.9', '1.0.7']],
            'v prefix' => [['v1.0.7', 'v1.0.11', 'v1.0.9'], ['v1.0.11', 'v1.0.9', 'v1.0.7']],
            'two-digit minor' => [['1.1', '1.10', '1.9'], ['1.10', '1.9', '1.1']],
            'whole numbers' => [['2', '10', '9'], ['10', '9', '2']],
        ];
    }

    #[DataProvider('versionProvider')]
    public function testInstallListIsHighestFirstAndKeyedByVersion(array $stored, array $expected): void
    {
        $versions = $this->pluginManager($stored)->getPluginVersionsForPlugin('TestPlugin');

        $this->assertSame($expected, array_map('strval', array_keys($versions)));
        $this->assertSame($expected, array_column($versions, 'version'));
    }

    #[DataProvider('versionProvider')]
    public function testUpgradeListIsHighestFirstAndKeyedByVersion(array $stored, array $expected): void
    {
        $installed = str_starts_with($stored[0], 'v') ? 'v1.0.0' : '1.0.0';
        $versions = $this->pluginManager($stored)->getVersionsForUpgrade('TestPlugin', $installed);

        $this->assertSame($expected, array_map('strval', array_keys($versions)));
        $this->assertSame($expected, array_values($versions));
    }

    public function testUpgradeListLeavesOutTheInstalledVersionAndOlder(): void
    {
        $versions = $this->pluginManager(['1.0.7', '1.0.9', '1.0.10', '1.0.11'])->getVersionsForUpgrade('TestPlugin', '1.0.9');

        $this->assertSame(['1.0.11' => '1.0.11', '1.0.10' => '1.0.10'], $versions);
    }

    private function pluginManager(array $versions): PluginManager
    {
        $repository = $this->createMock(PluginControlVersionRepository::class);
        $repository->method('getByUniqueKey')->willReturn(
            array_map(static fn(string $version): array => ['unique_key' => 'TestPlugin', 'version' => $version], $versions)
        );

        return new PluginManager($this->createMock(PluginControlRepository::class), $repository);
    }
}
