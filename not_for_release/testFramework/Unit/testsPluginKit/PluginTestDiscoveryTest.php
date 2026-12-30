<?php
declare(strict_types=1);

namespace Tests\Unit\testsPluginKit;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Filesystem\Filesystem;
use Tests\Support\zcUnitTestCase;

class PluginTestDiscoveryTest extends zcUnitTestCase
{
    private string $core;

    public function setUp(): void
    {
        parent::setUp();
        $core = sys_get_temp_dir() . '/zckit-discovery-' . bin2hex(random_bytes(6));
        mkdir($core . '/not_for_release/testFramework', 0775, true);
        // The kit prints paths as given; resolve symlinks (macOS /var -> /private/var) so both sides match.
        $this->core = realpath($core);
        mkdir($this->core . '/includes', 0775, true);
        copy(__DIR__ . '/../../run-plugin-tests.sh', $this->core . '/not_for_release/testFramework/run-plugin-tests.sh');

        $this->addTest('one/v1/tests/2.2/Unit/OldUnitTest.php');
        $this->addTest('one/v1/tests/2.2/Feature/OldStoreTest.php');
        $this->addTest('one/v1/tests/3.x/Unit/NewUnitTest.php');
        $this->addTest('one/v1/tests/3.x/Feature/NewStoreTest.php', 'extends zcInProcessFeatureTestCaseStore');
        $this->addTest('one/v1/tests/3.x/Feature/Admin/NewAdminTest.php', 'extends zcInProcessFeatureTestCaseAdmin');
        $this->addTest('one/v1/tests/Unit/StrayTest.php');
        $this->addTest('one/v1/tests/FeatureStore/StrayTest.php');
    }

    public function tearDown(): void
    {
        (new Filesystem())->remove($this->core);
        parent::tearDown();
    }

    public function testOnlyTheVersionsOwnFoldersRun(): void
    {
        $this->assertSame(
            [
                'one v1 3.x/Unit NewUnitTest.php',
                'one v1 3.x/Feature NewAdminTest.php',
                'one v1 3.x/Feature NewStoreTest.php',
            ],
            $this->discover('--zc 3.x')
        );
        $this->assertSame(
            ['one v1 2.2/Unit OldUnitTest.php', 'one v1 2.2/Feature OldStoreTest.php'],
            $this->discover('--zc 2.2')
        );
    }

    public static function featureSuiteProvider(): array
    {
        return [
            'admin' => ['FeatureAdmin', 'one v1 3.x/Feature NewAdminTest.php'],
            'store' => ['FeatureStore', 'one v1 3.x/Feature NewStoreTest.php'],
        ];
    }

    #[DataProvider('featureSuiteProvider')]
    public function testFeatureTestsAreSplitByTheClassTheyExtend(string $suite, string $expected): void
    {
        $this->assertSame([$expected], $this->discover('--zc 3.x --suite ' . $suite));
    }

    public static function versionProvider(): array
    {
        return [
            '2.1' => ['2', '1.0', '2.1'],
            '2.2' => ['2', '2.2', '2.2'],
            '3.x' => ['3', '1.0', '3.x'],
        ];
    }

    #[DataProvider('versionProvider')]
    public function testVersionDefaultsToTheCheckouts(string $major, string $minor, string $folder): void
    {
        file_put_contents(
            $this->core . '/includes/version.php',
            "<?php\ndefine('PROJECT_VERSION_MAJOR', '$major');\ndefine('PROJECT_VERSION_MINOR', '$minor');\n"
        );
        $this->addTest('two/v1/tests/' . $folder . '/Unit/MarkerTest.php');

        $this->assertContains('two v1 ' . $folder . '/Unit MarkerTest.php', $this->discover(''));
    }

    public function testListPrintsTheFilesThatWouldRun(): void
    {
        $script = $this->core . '/not_for_release/testFramework/run-plugin-tests.sh';
        exec('bash ' . escapeshellarg($script) . ' --list --zc 2.2 --suite Feature', $output, $status);

        $this->assertSame(0, $status);
        $this->assertSame([$this->core . '/zc_plugins/one/v1/tests/2.2/Feature/OldStoreTest.php'], $output);
    }

    public static function endOfRunProvider(): array
    {
        return [
            'finished' => ['echo "<testsuites/>" > "$report"', 0],
            'ended by exit()' => ['true', 1],
            'failed' => ['echo "<testsuites/>" > "$report"; exit 2', 2],
        ];
    }

    /**
     * A stand-in for PHPUnit, which writes its report only when it gets to the end.
     */
    #[DataProvider('endOfRunProvider')]
    public function testAFileMustFinishToPass(string $ending, int $expected): void
    {
        mkdir($this->core . '/vendor/bin', 0775, true);
        file_put_contents(
            $this->core . '/vendor/bin/phpunit',
            "#!/usr/bin/env bash\nwhile [ \"\$1\" != --log-junit ]; do shift; done\nreport=\"\$2\"\n$ending\n"
        );
        chmod($this->core . '/vendor/bin/phpunit', 0755);

        exec('bash ' . escapeshellarg($this->core . '/not_for_release/testFramework/run-plugin-tests.sh') . ' --zc 2.2 2>&1', $output, $status);

        $this->assertSame($expected, $status, implode("\n", $output));
        $this->assertSame($expected === 0 ? 2 : 1, count(preg_grep('/^RUN /', $output)));
    }

    public static function phpunitOptionProvider(): array
    {
        $empty = 'echo "<testsuites/>" > "$report"; exit 1';

        return [
            'no test matches the filter' => ['--filter testOne', $empty, 0, 2],
            'no test at all' => ['', $empty, 1, 1],
            'no test in the group' => ['--group slow', $empty, 0, 2],
            'every test in the excluded group' => ['--exclude-group=slow', $empty, 0, 2],
            'a filtered test fails' => ['--filter testOne', 'echo "<testcase/>" > "$report"; exit 1', 1, 1],
            'listing runs nothing' => ['--list-tests', 'true', 0, 2],
        ];
    }

    #[DataProvider('phpunitOptionProvider')]
    public function testPhpunitOptionsThatRunNoTest(string $option, string $behaviour, int $expected, int $files): void
    {
        mkdir($this->core . '/vendor/bin', 0775, true);
        file_put_contents(
            $this->core . '/vendor/bin/phpunit',
            "#!/usr/bin/env bash\nwhile [ \"\$1\" != --log-junit ]; do shift; done\nreport=\"\$2\"\n$behaviour\n"
        );
        chmod($this->core . '/vendor/bin/phpunit', 0755);

        exec(
            'bash ' . escapeshellarg($this->core . '/not_for_release/testFramework/run-plugin-tests.sh') . " --zc 2.2 --files '' $option 2>&1",
            $output,
            $status
        );

        $this->assertSame($expected, $status, implode("\n", $output));
        $this->assertCount($files, preg_grep('/^RUN /', $output));
    }

    public function testFilesPicksByPathAndLeavesThePhpunitFilterAlone(): void
    {
        $this->assertSame(['one v1 3.x/Feature NewAdminTest.php'], $this->discover('--zc 3.x --files Admin/'));
        $this->assertCount(3, $this->discover('--zc 3.x --files "" --filter testSomething'));
    }

    private function discover(string $arguments): array
    {
        $script = $this->core . '/not_for_release/testFramework/run-plugin-tests.sh';
        exec('bash ' . escapeshellarg($script) . ' --dry-run ' . $arguments . ' 2>&1', $output, $status);
        $this->assertSame(0, $status, implode("\n", $output));

        $found = [];
        foreach ($output as $line) {
            if (str_starts_with($line, 'DRY   [plugin-local] ')) {
                $found[] = substr($line, strlen('DRY   [plugin-local] '));
            }
        }

        return $found;
    }

    private function addTest(string $relative, string $declaration = ''): void
    {
        $path = $this->core . '/zc_plugins/' . $relative;
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0775, true);
        }
        file_put_contents($path, "<?php\nclass Example $declaration {}\n");
    }
}
