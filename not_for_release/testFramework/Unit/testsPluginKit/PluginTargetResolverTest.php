<?php
declare(strict_types=1);

namespace Tests\Unit\testsPluginKit;

use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\Filesystem\Filesystem;
use Tests\PluginKit\PluginTargetResolver;
use Tests\Support\zcUnitTestCase;

require_once __DIR__ . '/../../plugin-kit/PluginTargetResolver.php';

class PluginTargetResolverTest extends zcUnitTestCase
{
    private string $plugin;

    public function setUp(): void
    {
        parent::setUp();
        $this->plugin = sys_get_temp_dir() . '/zckit-resolver-' . bin2hex(random_bytes(6));
        mkdir($this->plugin . '/tests', 0775, true);
    }

    public function tearDown(): void
    {
        (new Filesystem())->remove($this->plugin);
        parent::tearDown();
    }

    public function testTargetsComeFromManifestVersionsReducedToFolders(): void
    {
        $this->manifest(['v3.0.0', 'v2.2.1', '2.2.2', 'v2.1.0']);
        $this->addTest('2.1/Unit');
        $this->addTest('2.2/Unit');
        $this->addTest('2.2/Feature');
        $this->addTest('3.x/Feature/Admin');

        $targets = $this->resolve();

        $this->assertSame(['2.1', '2.2', '3.x'], array_column($targets, 'line'));
        $this->assertSame([1, 1, 0], array_column($targets, 'unitTests'));
        $this->assertSame([0, 1, 1], array_column($targets, 'featureTests'));
        $this->assertSame(['No 2.1 feature tests.'], $targets[0]['warnings']);
        $this->assertSame([], $targets[1]['warnings']);
        $this->assertSame(['No 3.x unit tests.'], $targets[2]['warnings']);
    }

    public function testEveryThreeReleaseUsesTheSameFolder(): void
    {
        $this->manifest(['3.0.0', 'v3.1.2']);
        $this->addTest('3.x/Unit');

        $this->assertSame(['3.x'], array_column($this->resolve(), 'line'));
    }

    public function testSingleVersionMayBeAString(): void
    {
        file_put_contents($this->plugin . '/manifest.php', "<?php return ['zcVersions' => '2.2.2'];");
        $this->addTest('2.2/Unit');

        $this->assertSame(['2.2'], array_column($this->resolve(), 'line'));
    }

    public function testUndeclaredVersionsAreTheFoldersPresent(): void
    {
        $this->manifest([]);
        $this->addTest('2.1/Unit');
        $this->addTest('3.x/Feature');
        $this->addTest('2.0/Unit');

        $this->assertSame(['2.1', '3.x'], array_column($this->resolve(), 'line'));
    }

    public function testListedVersionWithoutTestsIsReportedWithNone(): void
    {
        $this->manifest(['2.1.0', '2.2.2']);
        $this->addTest('2.2/Unit');

        $targets = $this->resolve();

        $this->assertSame([0, 1], array_column($targets, 'unitTests'));
        $this->assertSame([0, 0], array_column($targets, 'featureTests'));
    }

    public function testUntestedVersionsCanBeSkipped(): void
    {
        $this->manifest(['2.1.0', '2.2.2']);
        $this->addTest('2.2/Unit');

        $notes = [];
        $targets = $this->resolveSkippingUntested(null, $notes);

        $this->assertSame(['2.2'], array_column($targets, 'line'));
        $this->assertSame(['No tests for Zen Cart 2.1.'], $notes);
        $this->assertSame('No tests for Zen Cart 2.1.', $targets[0]['warnings'][0]);
    }

    public function testAskingForAnUntestedVersionWhileSkippingGivesNothing(): void
    {
        $this->manifest(['2.1.0', '2.2.2']);
        $this->addTest('2.2/Unit');

        $this->assertSame([], $this->resolveSkippingUntested('2.1'));
    }

    public function testSkippingDoesNotAllowAnUntargetedVersion(): void
    {
        $this->manifest(['2.2.2']);
        $this->addTest('2.2/Unit');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('does not target 3.x');
        $this->resolveSkippingUntested('3.x');
    }

    public static function nothingToTestProvider(): array
    {
        return [
            'no versions, no version folders' => [[], 'Unit', 'Ignoring 1 test file(s)'],
            'only unsupported versions' => [['1.5.8'], 'Unit', 'Skipping unsupported Zen Cart versions: 1.5.8.'],
            'tests only for an unlisted version' => [['2.2.2'], '3.x/Unit', 'Not running tests/3.x'],
        ];
    }

    #[DataProvider('nothingToTestProvider')]
    public function testNothingToTestIsNotAnErrorWhenSkipping(array $zcVersions, string $folder, string $note): void
    {
        $this->manifest($zcVersions);
        $this->addTest($folder);

        $notes = [];

        $this->assertSame([], $this->resolveSkippingUntested(null, $notes));
        $this->assertStringContainsString($note, implode(' ', $notes));
    }

    public function testTestsOutsideTheLayoutAreNamedAndNotCounted(): void
    {
        $this->manifest(['2.2.2']);
        $this->addTest('2.2/Unit');
        $this->addTest('Unit');
        $this->addTest('FeatureStore');

        $target = $this->resolve()[0];

        $this->assertSame(1, $target['unitTests']);
        $this->assertSame(0, $target['featureTests']);
        $this->assertSame(
            'Ignoring 2 test file(s) outside tests/<version>/Unit or Feature, such as tests/FeatureStore/ExampleTest.php.',
            $target['warnings'][0]
        );
    }

    public function testFoldersOfOtherVersionsAreNamed(): void
    {
        $this->manifest(['2.2.2']);
        $this->addTest('2.2/Unit');
        $this->addTest('3.x/Unit');
        $this->addTest('2.3/Unit');

        $warnings = $this->resolve()[0]['warnings'];

        $this->assertContains('Not running tests/3.x: the manifest does not list that version.', $warnings);
        $this->assertContains('Ignoring 1 test file(s) outside tests/<version>/Unit or Feature, such as tests/2.3/Unit/ExampleTest.php.', $warnings);
    }

    public function testBlankVersionIsTheSameAsNone(): void
    {
        $this->manifest(['']);
        $this->addTest('2.2/Unit');

        $this->assertSame(['2.2'], array_column($this->resolve(), 'line'));
    }

    public function testPluginWithoutVersionsOrFoldersFails(): void
    {
        $this->manifest([]);
        $this->addTest('Unit');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('No tests found');
        $this->resolve();
    }

    public static function unsupportedVersionProvider(): array
    {
        return [['2.0.1'], ['1.5.8a'], ['2.3.0'], ['4.0.0'], ['nonsense']];
    }

    #[DataProvider('unsupportedVersionProvider')]
    public function testUnsupportedVersionFails(string $version): void
    {
        $this->manifest([$version]);
        $this->addTest('2.2/Unit');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('not supported');
        $this->resolve();
    }

    public function testUnsupportedVersionsBesideSupportedOnesAreSkipped(): void
    {
        $this->manifest(['2.0.1', '2.2.2', '2.3.0']);
        $this->addTest('2.2/Unit');
        $this->addTest('2.2/Feature');

        $targets = $this->resolve();

        $this->assertSame(['2.2'], array_column($targets, 'line'));
        $this->assertSame(['Skipping unsupported Zen Cart versions: 2.0.1, 2.3.0.'], $targets[0]['warnings']);
    }

    public function testOutputFromPluginFilesIsDiscarded(): void
    {
        file_put_contents($this->plugin . '/manifest.php', "<?php echo 'noise'; return ['zcVersions' => ['3.0.0']];");
        $this->addTest('3.x/Unit');

        ob_start();
        $this->resolve();

        $this->assertSame('', ob_get_clean());
    }

    public function testOneVersionCanBeSelected(): void
    {
        $this->manifest(['2.2.2', '3.0.0']);
        $this->addTest('3.x/Unit');

        $this->assertSame(['3.x'], array_column($this->resolve('3.x'), 'line'));
    }

    public function testSelectingAnUnlistedVersionFails(): void
    {
        $this->manifest(['2.2.2']);
        $this->addTest('2.2/Unit');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('does not target 3.x');
        $this->resolve('3.x');
    }

    public function testSamplePluginHasUnitAndFeatureTestsForEveryVersion(): void
    {
        $lines = require __DIR__ . '/../../plugin-kit/lines.php';
        $targets = (new PluginTargetResolver($lines))->resolve(__DIR__ . '/../../plugin-kit/sample-plugin');

        $this->assertSame(array_keys($lines), array_column($targets, 'line'));
        $this->assertSame([1, 1, 1], array_column($targets, 'unitTests'));
        $this->assertSame([2, 2, 2], array_column($targets, 'featureTests'));
        $this->assertSame([[], [], []], array_column($targets, 'warnings'));
    }

    public function testNameAndVersionAreResolved(): void
    {
        $this->manifest([]);
        file_put_contents($this->plugin . '/tests/plugin-test.php', "<?php return ['plugin' => 'my-plugin'];");

        $resolver = new PluginTargetResolver([]);

        $this->assertSame('my-plugin', $resolver->pluginName($this->plugin));
        $this->assertSame('given', $resolver->pluginName($this->plugin, 'given'));
        $this->assertSame('v1.2.3', $resolver->pluginVersion($this->plugin));
    }

    public function testNameThatCouldEscapeThePluginDirectoryFails(): void
    {
        $this->manifest([]);

        $this->expectException(RuntimeException::class);
        (new PluginTargetResolver([]))->pluginName($this->plugin, '../core');
    }

    private function resolve(?string $line = null): array
    {
        $lines = require __DIR__ . '/../../plugin-kit/lines.php';

        return (new PluginTargetResolver($lines))->resolve($this->plugin, $line);
    }

    private function manifest(array $zcVersions): void
    {
        file_put_contents(
            $this->plugin . '/manifest.php',
            '<?php return ' . var_export(['pluginVersion' => 'v1.2.3', 'zcVersions' => $zcVersions], true) . ';'
        );
    }

    private function resolveSkippingUntested(?string $onlyLine = null, array &$notes = []): array
    {
        $lines = require __DIR__ . '/../../plugin-kit/lines.php';

        return (new PluginTargetResolver($lines))->resolve($this->plugin, $onlyLine, true, $notes);
    }

    private function addTest(string $folder): void
    {
        mkdir($this->plugin . '/tests/' . $folder, 0775, true);
        file_put_contents($this->plugin . '/tests/' . $folder . '/ExampleTest.php', '<?php');
    }
}
