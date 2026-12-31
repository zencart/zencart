<?php
declare(strict_types=1);

namespace Tests\Unit\testsPluginKit;

use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\Filesystem\Filesystem;
use Tests\PluginKit\PluginReleaseBuilder;
use Tests\Support\zcUnitTestCase;
use ZipArchive;

require_once __DIR__ . '/../../plugin-kit/release/PluginReleaseBuilder.php';

class PluginReleaseBuilderTest extends zcUnitTestCase
{
    private const PREFIX = 'zc_plugins/MyPlugin/v1.0.0/';

    private string $work;

    public function setUp(): void
    {
        parent::setUp();
        $this->work = sys_get_temp_dir() . '/zckit-release-' . bin2hex(random_bytes(6));
        mkdir($this->work . '/tests', 0775, true);
    }

    public function tearDown(): void
    {
        (new Filesystem())->remove($this->work);
        parent::tearDown();
    }

    public function testDetailsComeFromTheManifest(): void
    {
        $this->manifest(['pluginVersion' => '1.0.0', 'pluginId' => 12, 'zcVersions' => ['v2.2.2', '', '3.0.0']]);

        $found = $this->builder()->inspect($this->work, 'MyPlugin', 'v1.0.0');

        $this->assertSame('MyPlugin', $found['name']);
        $this->assertSame('v1.0.0', $found['version']);
        $this->assertSame(12, $found['pluginId']);
        $this->assertSame(['v2.2.2', '3.0.0'], $found['zcVersions']);
        $this->assertSame(['8.3'], $found['php']);
    }

    public function testEachListedPhpVersionIsCheckedOrTheNewestWhenNoneIs(): void
    {
        $builder = new PluginReleaseBuilder(['2.1' => ['php' => '8.1'], '2.2' => ['php' => '8.3'], '3.x' => ['php' => '8.4']]);

        $this->manifest(['zcVersions' => ['3.0.0', '2.1.0']]);
        $this->assertSame(['8.1', '8.4'], $builder->inspect($this->work, 'MyPlugin')['php']);

        $this->manifest(['zcVersions' => ['1.5.8']]);
        $this->assertSame(['8.4'], $builder->inspect($this->work, 'MyPlugin')['php']);
    }

    public function testNameCanComeFromThePluginsTestSettings(): void
    {
        $this->manifest();
        $this->testSettings('MyPlugin');

        $this->assertSame('MyPlugin', $this->builder()->inspect($this->work)['name']);
    }

    public static function refusedProvider(): array
    {
        return [
            'no name anywhere' => [[], null, null, null, 'Unknown plugin name'],
            'two names' => [[], 'Other', 'MyPlugin', null, 'Two plugin names'],
            'name leaving zc_plugins' => [[], '../x', null, null, 'Invalid plugin name'],
            'no pluginName' => [['pluginName' => ''], 'MyPlugin', null, null, 'no pluginName'],
            'no pluginVersion' => [['pluginVersion' => ''], 'MyPlugin', null, null, 'no pluginVersion'],
            'version with a slash' => [['pluginVersion' => 'v1/..'], 'MyPlugin', null, null, 'Invalid pluginVersion'],
            'tag for another version' => [[], 'MyPlugin', null, 'v1.0.1', 'does not match'],
        ];
    }

    #[DataProvider('refusedProvider')]
    public function testPluginThatCannotBeReleasedIsExplained(array $manifest, ?string $given, ?string $declared, ?string $tag, string $message): void
    {
        $this->manifest($manifest);
        if ($declared !== null) {
            $this->testSettings($declared);
        }

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage($message);
        $this->builder()->inspect($this->work, $given, $tag);
    }

    public function testGoodZipGivesItsChecksum(): void
    {
        $path = $this->zip([self::PREFIX . 'manifest.php', self::PREFIX . 'docs/CHANGELOG.md']);

        $this->assertSame(hash_file('sha256', $path), $this->builder()->verify($path, 'MyPlugin', 'v1.0.0', './docs/CHANGELOG.md'));
    }

    public static function changelogNotAFileProvider(): array
    {
        return [
            'none' => [''],
            'web address' => ['https://example.com/releases'],
            'a sentence' => ['Fixed the totals on the invoice.'],
        ];
    }

    #[DataProvider('changelogNotAFileProvider')]
    public function testChangelogThatIsNotAFileNameIsNotLookedFor(string $changelog): void
    {
        $path = $this->zip([self::PREFIX . 'manifest.php']);

        $this->assertNotSame('', $this->builder()->verify($path, 'MyPlugin', 'v1.0.0', $changelog));
    }

    public static function badZipProvider(): array
    {
        return [
            'file outside the plugin' => [[self::PREFIX . 'manifest.php', 'includes/x.php'], '', 'is outside'],
            'path climbing out' => [[self::PREFIX . 'manifest.php', self::PREFIX . '../x.php'], '', 'Unsafe path'],
            'no manifest' => [[self::PREFIX . 'admin/x.php'], '', 'not in the zip'],
            'two manifests' => [[self::PREFIX . 'manifest.php', self::PREFIX . 'vendor/a/manifest.php'], '', 'only one manifest.php'],
            'missing changelog' => [[self::PREFIX . 'manifest.php'], 'docs/CHANGELOG.md', 'as the changelog'],
        ];
    }

    #[DataProvider('badZipProvider')]
    public function testZipThatShouldNotShipIsRefused(array $entries, string $changelog, string $message): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage($message);
        $this->builder()->verify($this->zip($entries), 'MyPlugin', 'v1.0.0', $changelog);
    }

    public function testReleaseNotesSayWhetherThePluginWasTested(): void
    {
        $tested = $this->builder()->releaseNotes('MyPlugin', 'v1.0.0', ['2.2', '3.x']);
        $untested = $this->builder()->releaseNotes('MyPlugin', 'v1.0.0', []);

        $this->assertStringContainsString('MyPlugin-v1.0.0.zip', $tested);
        $this->assertStringContainsString('Tested on Zen Cart 2.2, 3.x.', $tested);
        $this->assertStringContainsString('Released without tests.', $untested);
    }

    private function builder(): PluginReleaseBuilder
    {
        return new PluginReleaseBuilder(require __DIR__ . '/../../plugin-kit/lines.php');
    }

    private function manifest(array $values = []): void
    {
        $values += ['pluginName' => 'My Plugin', 'pluginVersion' => 'v1.0.0'];
        file_put_contents($this->work . '/manifest.php', '<?php return ' . var_export($values, true) . ';');
    }

    private function testSettings(string $name): void
    {
        file_put_contents($this->work . '/tests/plugin-test.php', '<?php return ' . var_export(['plugin' => $name], true) . ';');
    }

    private function zip(array $entries): string
    {
        $path = $this->work . '/plugin.zip';
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach ($entries as $entry) {
            $zip->addFromString($entry, '<?php');
        }
        $zip->close();

        return $path;
    }
}
