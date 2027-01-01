<?php
declare(strict_types=1);

namespace Tests\Unit\testsPluginKit;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Filesystem\Filesystem;
use Tests\Support\zcUnitTestCase;

/**
 * Runs run-plugin-kit.sh with a stand-in for docker, which plays the part of the target resolver.
 */
class PluginKitRunnerTest extends zcUnitTestCase
{
    private string $work;

    public function setUp(): void
    {
        parent::setUp();
        $this->work = sys_get_temp_dir() . '/zckit-runner-' . bin2hex(random_bytes(6));
        mkdir($this->work . '/bin', 0775, true);
        mkdir($this->work . '/plugin/vendor', 0775, true);
        mkdir($this->work . '/plugin/.git', 0775, true);
        file_put_contents($this->work . '/plugin/vendor/library.php', '<?php');
        file_put_contents($this->work . '/plugin/.git/config', 'secret');

        /**
         * Records every call. Answers the resolver from the "resolved" file, notes whether the plugin
         * was already in the checkout during the dependency install, and gives the tests the exit
         * status in the "status" file, after planting a git directory in the checkout.
         */
        $this->writeExecutable('bin/docker', <<<BASH
            #!/usr/bin/env bash
            work="{$this->work}"
            echo "\$*" >> "\$work/docker.log"
            [ "\$1" = compose ] && echo "internal=\$ZCKIT_INTERNAL_NETWORK gateway=\$ZCKIT_GATEWAY_MODE" >> "\$work/network.log"
            [ "\$1" != version ] || cat "\$work/docker-version" 2>/dev/null
            if [ "\$1" = run ]; then
                if [[ "\$*" == *resolve-targets.php* ]]; then
                    cat "\$work/resolved"
                else
                    cat >/dev/null
                    ls -d "\$work"/cache/core-*/checkout/zc_plugins/my-plugin 2>/dev/null >> "\$work/early-plugin"
                fi
            elif [[ "\$*" == *" exec "* ]]; then
                cat >/dev/null
                for core in "\$work"/cache/core-*/checkout; do mkdir -p "\$core/.git/hooks" "\$core/sub/.git"; done
                for core in "\$work"/cache/core-*/checkout; do
                    mkdir -p "\$core/c/objects" "\$core/c/refs" "\$core/sub/deep"
                    echo 'ref: refs/heads/master' > "\$core/HEAD"
                    echo c > "\$core/commondir"
                    ln -s ../../c/HEAD "\$core/sub/deep/head"
                    echo x > "\$core/planted" && chmod 6755 "\$core/planted"
                    chmod 755 "\$core"
                done
                exit "\$(cat "\$work/status" 2>/dev/null || echo 0)"
            elif [[ "\$*" == *" up "* ]]; then
                [ ! -f "\$work/up-fails" ] || { echo 'network driver refused the option'; exit 1; }
            elif [[ "\$*" == *" down "* ]]; then
                [ ! -f "\$work/down-fails" ] || exit 1
            fi
            exit 0
            BASH);
    }

    public function tearDown(): void
    {
        (new Filesystem())->remove($this->work);
        parent::tearDown();
    }

    public function testDryRunListsTheResolvedTargets(): void
    {
        [$status, $output] = $this->dryRun("plugin\tmy-plugin\tv1.0.0\ntarget\t3.x\tmaster\t8.3\t1\t1\n");

        $this->assertSame(0, $status, $output);
        $this->assertStringContainsString('my-plugin v1.0.0 on Zen Cart 3.x (master, PHP 8.3)', $output);
    }

    public static function forgedOutputProvider(): array
    {
        return [
            'name leaving zc_plugins' => ["plugin\t../../..\tv1\ntarget\t3.x\tmaster\t8.3\t1\t1\n"],
            'version with a slash' => ["plugin\tp\tv1/../..\ntarget\t3.x\tmaster\t8.3\t1\t1\n"],
            'line with a slash' => ["plugin\tp\tv1\ntarget\t../x\tmaster\t8.3\t1\t1\n"],
            'ref with a space' => ["plugin\tp\tv1\ntarget\t3.x\t--upload-pack=x y\t8.3\t1\t1\n"],
            'no plugin line' => ["target\t3.x\tmaster\t8.3\t1\t1\n"],
        ];
    }

    /**
     * The resolver loads the plugin's manifest.php, which can print anything.
     */
    #[DataProvider('forgedOutputProvider')]
    public function testForgedResolverOutputIsRefused(string $resolved): void
    {
        [$status, $output] = $this->dryRun($resolved);

        $this->assertNotSame(0, $status, $output);
        $this->assertStringContainsString('Unexpected resolver output', $output);
    }

    public function testPassingAndFailingLinesSetTheExitStatus(): void
    {
        $repo = $this->coreRepository();
        $resolved = "plugin\tmy-plugin\tv1\ntarget\t2.2\tlatest-tag:v2.2\t8.3\t1\t1\n";

        [$status, $output] = $this->kit($resolved, '--core-repo ' . escapeshellarg($repo));
        $this->assertSame(0, $status, $output);
        $this->assertStringContainsString('PASS 2.2 (v2.2.10)', $output);

        file_put_contents($this->work . '/status', '1');
        [$status, $output] = $this->kit($resolved, '--core-repo ' . escapeshellarg($repo));
        $this->assertSame(1, $status, $output);
        $this->assertStringContainsString('FAIL 2.2 (v2.2.10)', $output);
        $this->assertSame([], glob($this->work . '/cache/core-*'));
    }

    public function testPluginCodeNeverSharesAContainerWithTheComposerCache(): void
    {
        [$status, $output] = $this->kit("plugin\tmy-plugin\tv1\ntarget\t3.x\tmaster\t8.3\t1\t1\n", '--core-repo ' . escapeshellarg($this->coreRepository()));

        $this->assertSame(0, $status, $output);
        $this->assertFileExists($this->work . '/early-plugin');
        $this->assertSame('', trim((string)file_get_contents($this->work . '/early-plugin')));
        $this->assertStringNotContainsString(
            'composer-cache',
            (string)file_get_contents(__DIR__ . '/../../plugin-kit/compose.yml')
        );
    }

    public function testResolverRunsWithoutNetworkOrPrivilegesOnACopyWithoutGitData(): void
    {
        $this->kit("plugin\tmy-plugin\tv1\ntarget\t3.x\tmaster\t8.3\t1\t1\n", '--dry-run');

        $calls = (string)file_get_contents($this->work . '/docker.log');
        $this->assertStringContainsString('--network none', $calls);
        $this->assertStringContainsString('--cap-drop ALL', $calls);
        $this->assertStringContainsString('--user ', $calls);
        $this->assertStringNotContainsString($this->work . '/plugin:', $calls);
    }

    public static function networkProvider(): array
    {
        return [
            'cut off by default' => ['', 'internal=true gateway=isolated'],
            'allowed on request' => ['--allow-network ', 'internal=false gateway=nat'],
        ];
    }

    #[DataProvider('networkProvider')]
    public function testNetworkAccessOfTheTests(string $option, string $expected): void
    {
        $this->kit(
            "plugin\tmy-plugin\tv1\ntarget\t3.x\tmaster\t8.3\t1\t1\n",
            $option . '--core-repo ' . escapeshellarg($this->coreRepository())
        );

        $this->assertStringContainsString($expected, (string)file_get_contents($this->work . '/network.log'));
    }

    public function testDockerWithoutIsolatedGatewaysStillGetsAnInternalNetwork(): void
    {
        file_put_contents($this->work . '/docker-version', '27.5.1');
        [$status, $output] = $this->kit(
            "plugin\tmy-plugin\tv1\ntarget\t3.x\tmaster\t8.3\t1\t1\n",
            '--core-repo ' . escapeshellarg($this->coreRepository())
        );

        $this->assertSame(0, $status, $output);
        $this->assertStringContainsString('WARNING: Docker older than 28', $output);
        $this->assertStringContainsString('internal=true gateway=nat', (string)file_get_contents($this->work . '/network.log'));
    }

    public function testKeptCheckoutHasNoGitDataAndTheFullPlugin(): void
    {
        [$status, $output] = $this->kit(
            "plugin\tmy-plugin\tv1\ntarget\t2.2\tlatest-tag:v2.2\t8.3\t1\t1\n",
            '--keep --core-repo ' . escapeshellarg($this->coreRepository())
        );

        $this->assertSame(0, $status, $output);
        $core = glob($this->work . '/cache/core-*/checkout')[0];
        $this->assertDirectoryDoesNotExist($core . '/.git');
        $this->assertDirectoryDoesNotExist($core . '/sub/.git');
        $this->assertFileDoesNotExist($core . '/HEAD');
        $this->assertFalse(is_link($core . '/sub/deep/head'));
        clearstatcache();
        $this->assertSame(0, fileperms($core . '/planted') & 06000, 'setuid or setgid bit left');
        $this->assertSame(0700, fileperms(dirname($core)) & 07777, 'folder around the checkout');
        $this->assertFileExists($core . '/zc_plugins/my-plugin/v1/vendor/library.php');
        $this->assertDirectoryDoesNotExist($core . '/zc_plugins/my-plugin/v1/.git');
        $this->assertFileExists($core . '/not_for_release/testFramework/run-plugin-tests.sh');
        $this->assertFileExists($core . '/not_for_release/testFramework/Support/Traits/PluginLocalTestConcerns.php');
        $this->assertStringContainsString(
            '/var/www/html/',
            (string)file_get_contents($core . '/not_for_release/testFramework/Support/configs/runner.store.configure.php')
        );
    }

    public static function overriddenRequestProvider(): array
    {
        return [
            'another name' => ['--name my-plugin', "plugin\tother\tv1\ntarget\t3.x\tmaster\t8.3\t1\t1\n"],
            'another version' => ['--zc 3.x', "plugin\tmy-plugin\tv1\ntarget\t2.2\tmaster\t8.3\t1\t1\n"],
        ];
    }

    #[DataProvider('overriddenRequestProvider')]
    public function testPluginCannotOverrideWhatWasAskedFor(string $arguments, string $resolved): void
    {
        [$status, $output] = $this->kit($resolved, $arguments . ' --dry-run');

        $this->assertNotSame(0, $status, $output);
        $this->assertStringContainsString('Unexpected resolver output', $output);
    }

    public function testMissingOptionValueIsExplained(): void
    {
        [$status, $output] = $this->kit('', '--zc');

        $this->assertNotSame(0, $status);
        $this->assertStringContainsString('--zc needs a value', $output);
    }

    public function testRelativeCacheDirectoryIsMadeAbsolute(): void
    {
        [$status, $output] = $this->kit(
            "plugin\tmy-plugin\tv1\ntarget\t3.x\tmaster\t8.3\t1\t1\n",
            '--core-repo ' . escapeshellarg($this->coreRepository()),
            'cache'
        );

        $this->assertSame(0, $status, $output);
        $this->assertStringContainsString($this->work . '/cache/composer:/composer-cache', (string)file_get_contents($this->work . '/docker.log'));
    }

    public function testListedVersionWithoutTestsFailsWhileOthersRun(): void
    {
        [$status, $output] = $this->kit(
            "plugin\tmy-plugin\tv1\ntarget\t2.1\tlatest-tag:v2.1\t8.3\t0\t0\ntarget\t3.x\tmaster\t8.3\t1\t0\n",
            '--core-repo ' . escapeshellarg($this->coreRepository())
        );

        $this->assertSame(1, $status, $output);
        $this->assertStringContainsString('FAIL 2.1 (no tests in tests/2.1/Unit or tests/2.1/Feature)', $output);
        $this->assertStringContainsString('PASS 3.x (master)', $output);
    }

    public function testVersionWithoutTheRequestedSuiteIsSkipped(): void
    {
        $resolved = "plugin\tmy-plugin\tv1\ntarget\t2.2\tlatest-tag:v2.2\t8.3\t1\t0\ntarget\t3.x\tmaster\t8.3\t1\t1\n";
        $repo = '--core-repo ' . escapeshellarg($this->coreRepository());

        [$status, $output] = $this->kit($resolved, '--suite feature ' . $repo);

        $this->assertSame(0, $status, $output);
        $this->assertStringContainsString('SKIP 2.2 (no feature tests)', $output);
        $this->assertStringContainsString('PASS 3.x (master)', $output);
    }

    public function testRunningNothingIsAFailure(): void
    {
        [$status, $output] = $this->kit("plugin\tmy-plugin\tv1\ntarget\t3.x\tmaster\t8.3\t1\t0\n", '--suite feature');

        $this->assertNotSame(0, $status, $output);
        $this->assertStringContainsString('Nothing was run', $output);
    }

    public function testVersionsAreListedAsJson(): void
    {
        [$status, $output] = $this->kit(
            "plugin\tmy-plugin\tv1\ntarget\t2.1\tlatest-tag:v2.1\t8.3\t0\t0\ntarget\t3.x\tmaster\t8.3\t1\t1\n",
            '--list-versions'
        );

        $this->assertSame(0, $status, $output);
        $this->assertSame('["2.1","3.x"]', $output);
    }

    public static function nothingToTestProvider(): array
    {
        return [
            'running' => ['--skip-untested', 'No tests to run.'],
            'listing' => ['--skip-untested --list-versions', '[]'],
        ];
    }

    #[DataProvider('nothingToTestProvider')]
    public function testPluginWithNothingToTestPassesWhenSkipping(string $arguments, string $expected): void
    {
        [$status, $output] = $this->kit("untested\n", $arguments);

        $this->assertSame(0, $status, $output);
        $this->assertSame($expected, $output);
    }

    public function testResolverCannotSkipTestsUnasked(): void
    {
        [$status, $output] = $this->dryRun("untested\n");

        $this->assertNotSame(0, $status, $output);
        $this->assertStringContainsString('Unexpected resolver output', $output);
    }

    public function testSuiteAndFilterReachTheTests(): void
    {
        $this->kit(
            "plugin\tmy-plugin\tv1\ntarget\t3.x\tmaster\t8.3\t1\t1\n",
            '--suite unit --filter Queue --core-repo ' . escapeshellarg($this->coreRepository())
        );

        $this->assertStringContainsString(
            'bash -s -- my-plugin 3.x unit Queue',
            (string)file_get_contents($this->work . '/docker.log')
        );
    }

    public function testCheckoutIsNotKeptWhenTheContainersCannotBeStopped(): void
    {
        touch($this->work . '/down-fails');
        [, $output] = $this->kit(
            "plugin\tmy-plugin\tv1\ntarget\t3.x\tmaster\t8.3\t1\t1\n",
            '--keep --core-repo ' . escapeshellarg($this->coreRepository())
        );

        $this->assertStringContainsString('not keeping it', $output);
        $this->assertSame([], glob($this->work . '/cache/core-*'));
    }

    /**
     * A stand-in for a command that cleanup runs, to disturb the cleanup.
     */
    public static function disturbedCleanupProvider(): array
    {
        return [
            'told to stop while cleaning' => ['chmod', "kill -TERM \$PPID\nexec /bin/chmod \"\$@\"", true],
            'git data that cannot be removed' => ['find', 'exit 1', false],
        ];
    }

    #[DataProvider('disturbedCleanupProvider')]
    public function testKeptCheckoutIsNeverLeftWithGitData(string $command, string $script, bool $kept): void
    {
        $this->writeExecutable('bin/' . $command, "#!/usr/bin/env bash\n" . $script . "\n");
        $this->kit(
            "plugin\tmy-plugin\tv1\ntarget\t3.x\tmaster\t8.3\t1\t1\n",
            '--keep --core-repo ' . escapeshellarg($this->coreRepository())
        );

        $checkouts = glob($this->work . '/cache/core-*/checkout');
        $this->assertCount($kept ? 1 : 0, $checkouts);
        foreach ($checkouts as $checkout) {
            $this->assertFileDoesNotExist($checkout . '/HEAD');
            $this->assertDirectoryDoesNotExist($checkout . '/.git');
        }
    }

    public function testReasonTheContainersDidNotStartIsShown(): void
    {
        touch($this->work . '/up-fails');
        [$status, $output] = $this->kit(
            "plugin\tmy-plugin\tv1\ntarget\t3.x\tmaster\t8.3\t1\t1\n",
            '--core-repo ' . escapeshellarg($this->coreRepository())
        );

        $this->assertSame(1, $status, $output);
        $this->assertStringContainsString('network driver refused the option', $output);
    }

    public function testVersionWithNoFileMatchingTheFilterIsSkipped(): void
    {
        file_put_contents($this->work . '/status', '42');
        [$status, $output] = $this->kit(
            "plugin\tmy-plugin\tv1\ntarget\t3.x\tmaster\t8.3\t1\t1\n",
            '--filter Nothing --core-repo ' . escapeshellarg($this->coreRepository())
        );

        $this->assertStringContainsString('SKIP 3.x (no test file matches Nothing)', $output);
        $this->assertStringContainsString('Nothing was run', $output);
        $this->assertSame(1, $status, $output);
    }

    public function testResolverIgnoresThePhpVersionAskedForTheTests(): void
    {
        $this->kit("plugin\tmy-plugin\tv1\ntarget\t2.1\tlatest-tag:v2.1\t8.3\t1\t1\n", '--php 8.0 --dry-run');

        $calls = (string)file_get_contents($this->work . '/docker.log');
        $this->assertStringContainsString('zencart-plugin-kit:php-8.3 php /kit/resolve-targets.php', $calls);
    }

    public function testUnknownSuiteIsRefused(): void
    {
        [$status, $output] = $this->kit('', '--suite other');

        $this->assertNotSame(0, $status);
        $this->assertStringContainsString('--suite is unit or feature', $output);
    }

    public function testDebugOutputIsRemovedFromTheTestBootstrap(): void
    {
        $repo = $this->coreRepository();
        $bootstrap = '/not_for_release/testFramework/Support/application_testing.php';
        file_put_contents($repo . $bootstrap, "<?php\necho 'This branch family = ' . 'none' . PHP_EOL;\nrequire 'config.php';\n");
        $git = 'git -C ' . escapeshellarg($repo) . ' -c user.name=test -c user.email=test@example.com -c commit.gpgsign=false ';
        exec($git . 'add -A && ' . $git . 'commit -qm bootstrap', $output, $status);
        $this->assertSame(0, $status);

        $this->kit("plugin\tmy-plugin\tv1\ntarget\t3.x\tmaster\t8.3\t1\t1\n", '--keep --core-repo ' . escapeshellarg($repo));

        $this->assertSame(
            "<?php\nrequire 'config.php';\n",
            file_get_contents(glob($this->work . '/cache/core-*/checkout')[0] . $bootstrap)
        );
    }

    public function testAnOlderHelperInTheCheckoutIsReplaced(): void
    {
        $repo = $this->coreRepository();
        $helper = '/not_for_release/testFramework/Support/Traits/PluginLocalTestConcerns.php';
        file_put_contents($repo . $helper, 'old helper');
        $git = 'git -C ' . escapeshellarg($repo) . ' -c user.name=test -c user.email=test@example.com -c commit.gpgsign=false ';
        exec($git . 'add -A && ' . $git . 'commit -qm helper', $output, $status);
        $this->assertSame(0, $status);

        $this->kit("plugin\tmy-plugin\tv1\ntarget\t3.x\tmaster\t8.3\t1\t1\n", '--keep --core-repo ' . escapeshellarg($repo));

        $this->assertFileEquals(__DIR__ . '/../..' . str_replace('/not_for_release/testFramework', '', $helper), glob($this->work . '/cache/core-*/checkout')[0] . $helper);
    }

    public function testTestsAreNotRunWhenTheWebServerRunsAsAnotherUser(): void
    {
        mkdir($this->work . '/core/not_for_release/testFramework', 0775, true);
        $this->writeStandInWebServer('another');
        $this->writeExecutable('core/not_for_release/testFramework/run-plugin-tests.sh', "#!/usr/bin/env bash\necho ran\n");

        exec(
            'PATH=' . escapeshellarg($this->work . '/bin') . ':"$PATH" ZCKIT_ROOT=' . escapeshellarg($this->work . '/core')
            . ' bash ' . escapeshellarg(__DIR__ . '/../../plugin-kit/in-container.sh') . ' my-plugin 3.x all "" 2>&1',
            $output,
            $status
        );

        $this->assertSame(1, $status, implode("\n", $output));
        $this->assertStringContainsString("The web server runs as user 'another'", implode("\n", $output));
        $this->assertNotContains('ran', $output);
        $this->assertSame([], glob($this->work . '/core/zckit-probe-*'));
    }

    public static function inContainerProvider(): array
    {
        return [
            'tests pass' => ['echo "OK (1 test, 1 assertion)"', 0],
            'tests fail' => ['echo FAILURES; exit 1', 1],
            'a file with no tests' => ['echo "No tests found in class"', 1],
            'nothing executed' => ['echo "No tests executed!"', 1],
            'one file without the method asked for' => ['echo "No tests executed!"; echo "OK (1 test, 1 assertion)"', 0, '"" --filter testOne'],
            'a coloured summary' => ['echo "No tests executed!"; printf "\\033[30;42mOK (1 test, 1 assertion)\\033[0m\\n"', 0, '"" --filter testOne'],
            'no file with the method asked for' => ['echo "No tests executed!"', 1, '"" --filter testOne'],
            'one file outside the group asked for' => ['echo "No tests executed!"; echo "OK (1 test, 1 assertion)"', 0, '"" --group slow'],
            'every test in the excluded group' => ['echo "No tests executed!"', 1, '"" --exclude-group=slow'],
        ];
    }

    #[DataProvider('inContainerProvider')]
    public function testInContainerStatus(string $testRun, int $expected, string $arguments = '""'): void
    {
        mkdir($this->work . '/core/not_for_release/testFramework', 0775, true);
        $this->writeStandInWebServer('$(id -u)');
        $this->writeExecutable('core/not_for_release/testFramework/run-plugin-tests.sh', <<<BASH
            #!/usr/bin/env bash
            [[ "\$*" == *"--suite Unit"* ]] || exit 1
            [[ "\$*" == *--dry-run* ]] && exit 0
            {$testRun}
            BASH);

        exec(
            'PATH=' . escapeshellarg($this->work . '/bin') . ':"$PATH" ZCKIT_ROOT=' . escapeshellarg($this->work . '/core')
            . ' bash -s -- my-plugin 3.x all ' . $arguments . ' < ' . escapeshellarg(__DIR__ . '/../../plugin-kit/in-container.sh') . ' 2>&1',
            $output,
            $status
        );

        $this->assertSame($expected, $status, implode("\n", $output));
    }

    public function testAMethodInOneSuiteOnlyIsEnough(): void
    {
        mkdir($this->work . '/core/not_for_release/testFramework', 0775, true);
        $this->writeStandInWebServer('$(id -u)');
        $this->writeExecutable('core/not_for_release/testFramework/run-plugin-tests.sh', <<<BASH
            #!/usr/bin/env bash
            [[ "\$*" == *--dry-run* ]] && exit 0
            if [[ "\$*" == *"--suite Unit"* ]]; then echo "OK (1 test, 1 assertion)"; else echo "No tests executed!"; fi
            BASH);

        exec(
            'PATH=' . escapeshellarg($this->work . '/bin') . ':"$PATH" ZCKIT_ROOT=' . escapeshellarg($this->work . '/core')
            . ' bash -s -- my-plugin 3.x all "" --filter testOne < ' . escapeshellarg(__DIR__ . '/../../plugin-kit/in-container.sh') . ' 2>&1',
            $output,
            $status
        );

        $this->assertSame(0, $status, implode("\n", $output));
    }

    public function testInContainerSaysWhenTheFileFilterMatchesNothing(): void
    {
        mkdir($this->work . '/core/not_for_release/testFramework', 0775, true);
        $this->writeStandInWebServer('$(id -u)');
        $this->writeExecutable('core/not_for_release/testFramework/run-plugin-tests.sh', "#!/usr/bin/env bash\nexit 1\n");

        exec(
            'PATH=' . escapeshellarg($this->work . '/bin') . ':"$PATH" ZCKIT_ROOT=' . escapeshellarg($this->work . '/core')
            . ' bash -s -- my-plugin 3.x all Nothing < ' . escapeshellarg(__DIR__ . '/../../plugin-kit/in-container.sh') . ' 2>&1',
            $output,
            $status
        );

        $this->assertSame(42, $status, implode("\n", $output));
    }

    private function dryRun(string $resolved): array
    {
        return $this->kit($resolved, '--dry-run');
    }

    private function kit(string $resolved, string $arguments, ?string $cache = null): array
    {
        file_put_contents($this->work . '/resolved', $resolved);
        $command = 'cd ' . escapeshellarg($this->work) . ' &&'
            . ' PATH=' . escapeshellarg($this->work . '/bin') . ':"$PATH"'
            . ' ZCKIT_CACHE_DIR=' . escapeshellarg($cache ?? $this->work . '/cache')
            . ' bash ' . escapeshellarg(__DIR__ . '/../../plugin-kit/run-plugin-kit.sh')
            . ' ' . escapeshellarg($this->work . '/plugin') . ' ' . $arguments . ' 2>&1';
        exec($command, $output, $status);

        return [$status, implode("\n", $output)];
    }

    /**
     * A local repository standing in for Zen Cart, with the few files the overlay touches.
     */
    /**
     * A stand-in for curl, answering the request that asks which user the web server runs as.
     */
    private function writeStandInWebServer(string $user): void
    {
        $this->writeExecutable('bin/curl', "#!/usr/bin/env bash\n[[ \"\$*\" != *zckit-probe* ]] || echo \"$user\"\n");
    }

    private function coreRepository(): string
    {
        $repo = $this->work . '/core-repo';
        if (is_dir($repo)) {
            return $repo;
        }

        mkdir($repo . '/not_for_release/testFramework/Support/Traits', 0775, true);
        mkdir($repo . '/not_for_release/testFramework/Support/configs', 0775, true);
        file_put_contents($repo . '/not_for_release/testFramework/Support/Traits/.keep', '');
        file_put_contents(
            $repo . '/not_for_release/testFramework/Support/configs/runner.store.configure.php',
            "<?php define('DIR_FS_CATALOG', '/home/runner/work/zencart/zencart/');"
        );

        $git = 'git -C ' . escapeshellarg($repo) . ' -c user.name=test -c user.email=test@example.com -c commit.gpgsign=false -c tag.gpgsign=false ';
        exec($git . 'init -q -b master && ' . $git . 'add -A && ' . $git . 'commit -qm core', $output, $status);
        $this->assertSame(0, $status);
        foreach (['v2.2.2', 'v2.2.9', 'v2.2.10', 'v2.2.11-alpha'] as $tag) {
            exec($git . 'tag ' . $tag);
        }

        return $repo;
    }

    private function writeExecutable(string $path, string $contents): void
    {
        file_put_contents($this->work . '/' . $path, $contents);
        chmod($this->work . '/' . $path, 0755);
    }
}
