<?php
declare(strict_types=1);

namespace Tests\Unit\testsPluginKit;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Filesystem\Filesystem;
use Tests\Support\zcUnitTestCase;
use ZipArchive;

/**
 * Runs build-release.sh on throwaway Git repositories, with a stand-in for docker that runs the
 * command here, with the container's paths replaced by the mounted folders.
 */
class PluginReleaseScriptTest extends zcUnitTestCase
{
    private string $work;

    private string $repo;

    public function setUp(): void
    {
        parent::setUp();
        $this->work = sys_get_temp_dir() . '/zckit-release-script-' . bin2hex(random_bytes(6));
        $this->repo = $this->work . '/repo';
        mkdir($this->work . '/bin', 0775, true);
        mkdir($this->repo, 0775, true);

        file_put_contents($this->work . '/bin/docker', <<<'BASH'
            #!/usr/bin/env bash
            [ "$1" = run ] || exit 0
            shift
            line="$*"
            echo "${line//$'\n'/ }" >> "$(dirname "$0")/../docker.log"
            from=() to=()
            while [[ "$1" != zencart-plugin-kit:* ]]; do
                if [ "$1" = -v ]; then
                    IFS=: read -r host inside mode <<< "$2"
                    from+=("$inside/") to+=("$host/")
                    shift
                fi
                shift
            done
            shift
            args=()
            for arg in "$@"; do
                for i in "${!from[@]}"; do arg="${arg//${from[$i]}/${to[$i]}}"; done
                args+=("$arg")
            done
            exec "${args[@]}"
            BASH);
        chmod($this->work . '/bin/docker', 0755);

        $this->git('init -q -b master');
        $this->commit([
            'manifest.php' => "<?php return ['pluginName' => 'My Plugin', 'pluginVersion' => 'v1.0.0'];",
            'admin/page.php' => '<?php',
            'tests/plugin-test.php' => "<?php return ['plugin' => 'MyPlugin'];",
            '.github/workflows/release.yml' => 'name: release',
            '.gitattributes' => "notes.md export-ignore\n",
            '.gitignore' => "/dist/\n",
            'notes.md' => 'not for stores',
        ]);
    }

    public function tearDown(): void
    {
        (new Filesystem())->remove($this->work);
        parent::tearDown();
    }

    public function testZipHoldsTheCommittedPluginAtItsInstallPath(): void
    {
        file_put_contents($this->repo . '/admin/uncommitted.php', '<?php');

        [$status, $output] = $this->build('--tag v1.0.0 --tested-on 2.2,3.x');

        $this->assertSame(0, $status, $output);
        $this->assertStringContainsString('WARNING: there are uncommitted changes', $output);
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($this->repo . '/dist/MyPlugin-v1.0.0.zip'));
        $files = [];
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $entry = $zip->getNameIndex($index);
            if (!str_ends_with($entry, '/')) {
                $files[] = $entry;
            }
        }
        sort($files);
        $this->assertSame(
            ['zc_plugins/MyPlugin/v1.0.0/admin/page.php', 'zc_plugins/MyPlugin/v1.0.0/manifest.php'],
            $files
        );

        $details = json_decode(file_get_contents($this->repo . '/dist/MyPlugin-v1.0.0.json'), true);
        $this->assertSame(['2.2', '3.x'], $details['testedOn']);
        $this->assertSame(hash_file('sha256', $this->repo . '/dist/MyPlugin-v1.0.0.zip'), $details['sha256']);
    }

    public function testPluginCodeRunsWithoutNetworkOrPrivileges(): void
    {
        $this->build();

        foreach (file($this->work . '/docker.log') as $call) {
            $this->assertStringContainsString('--network none', $call);
            $this->assertStringContainsString('--cap-drop ALL', $call);
            $this->assertStringContainsString(':/stage:ro', $call);
        }
    }

    public static function refusedProvider(): array
    {
        return [
            'syntax error' => [['admin/broken.php' => '<?php if ('], '', 'PHP syntax errors'],
            'symbolic link' => [['admin/link.php' => ['link' => 'page.php']], '', 'Symbolic links are not allowed'],
            'zc_plugins folder' => [['zc_plugins/x/y.php' => '<?php'], '', 'must not have a zc_plugins folder'],
            'another tag' => [[], '--tag v2.0.0', 'does not match'],
        ];
    }

    #[DataProvider('refusedProvider')]
    public function testNothingIsBuiltWhenACheckFails(array $files, string $arguments, string $message): void
    {
        $this->commit($files);

        [$status, $output] = $this->build($arguments);

        $this->assertNotSame(0, $status, $output);
        $this->assertStringContainsString($message, $output);
        $this->assertSame([], glob($this->repo . '/dist/*'));
    }

    public function testSubmoduleIsRefused(): void
    {
        $this->git('update-index --add --cacheinfo 160000,' . str_repeat('1', 40) . ',library');
        $this->git('commit -qm submodule');

        [$status, $output] = $this->build();

        $this->assertNotSame(0, $status, $output);
        $this->assertStringContainsString('submodules are not supported', $output);
    }

    public function testPluginBelowTheTopOfItsRepositoryIsRefused(): void
    {
        [$status, $output] = $this->build('', $this->repo . '/admin');

        $this->assertNotSame(0, $status, $output);
        $this->assertStringContainsString('at the top of its Git repository', $output);
    }

    private function build(string $arguments = '', ?string $plugin = null): array
    {
        $command = 'PATH=' . escapeshellarg($this->work . '/bin:' . dirname(PHP_BINARY)) . ':"$PATH"'
            . ' bash ' . escapeshellarg(__DIR__ . '/../../plugin-kit/release/build-release.sh')
            . ' ' . escapeshellarg($plugin ?? $this->repo) . ' ' . $arguments . ' 2>&1';
        exec($command, $output, $status);

        return [$status, implode("\n", $output)];
    }

    private function commit(array $files): void
    {
        if ($files === []) {
            return;
        }
        foreach ($files as $name => $contents) {
            $path = $this->repo . '/' . $name;
            (new Filesystem())->mkdir(dirname($path));
            is_array($contents) ? symlink($contents['link'], $path) : file_put_contents($path, $contents);
        }
        $this->git('add -A -f');
        $this->git('commit -qm change');
    }

    private function git(string $command): void
    {
        exec('git -C ' . escapeshellarg($this->repo)
            . ' -c user.name=test -c user.email=test@example.com -c commit.gpgsign=false ' . $command . ' 2>&1', $output, $status);
        $this->assertSame(0, $status, implode("\n", $output));
    }
}
