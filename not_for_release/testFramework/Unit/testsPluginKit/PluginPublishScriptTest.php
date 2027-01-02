<?php
declare(strict_types=1);

namespace Tests\Unit\testsPluginKit;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Filesystem\Filesystem;
use Tests\Support\zcUnitTestCase;

/**
 * Runs publish-release.sh with a stand-in for gh.
 */
class PluginPublishScriptTest extends zcUnitTestCase
{
    private string $work;

    public function setUp(): void
    {
        parent::setUp();
        $this->work = sys_get_temp_dir() . '/zckit-publish-' . bin2hex(random_bytes(6));
        mkdir($this->work . '/bin', 0775, true);
        mkdir($this->work . '/release', 0775, true);
        file_put_contents($this->work . '/release/MyPlugin-v1.0.0.zip', 'zip');
        file_put_contents(
            $this->work . '/release/MyPlugin-v1.0.0.json',
            '{"name":"MyPlugin","version":"v1.0.0","testedOn":[]}'
        );
        /** "release view" answers from the "draft" file, and fails when there is none. */
        file_put_contents($this->work . '/bin/gh', <<<'BASH'
            #!/usr/bin/env bash
            work="$(dirname "$0")/.."
            echo "$1 $2 $3 ${*:4}" >> "$work/gh.log"
            [ "$2" != view ] || cat "$work/draft" 2>/dev/null
            BASH);
        chmod($this->work . '/bin/gh', 0755);
    }

    public function tearDown(): void
    {
        (new Filesystem())->remove($this->work);
        parent::tearDown();
    }

    public function testNewTagGetsADraftReleaseWithBothFiles(): void
    {
        [$status, $output] = $this->publish('["2.2","3.x"]');

        $this->assertSame(0, $status, $output);
        $calls = file_get_contents($this->work . '/gh.log');
        $this->assertStringContainsString('release create v1.0.0', $calls);
        $this->assertStringContainsString('--draft --verify-tag', $calls);
        $this->assertStringContainsString('MyPlugin-v1.0.0.zip', $calls);
        $this->assertStringContainsString('MyPlugin-v1.0.0.json', $calls);
        $details = json_decode(file_get_contents($this->work . '/release/MyPlugin-v1.0.0.json'), true);
        $this->assertSame(['2.2', '3.x'], $details['testedOn']);
    }

    public static function existingReleaseProvider(): array
    {
        return [
            'draft gets new files' => ['true', 0, 'release upload v1.0.0'],
            'published is left alone' => ['false', 1, 'release view v1.0.0'],
        ];
    }

    #[DataProvider('existingReleaseProvider')]
    public function testExistingRelease(string $draft, int $expected, string $lastCall): void
    {
        file_put_contents($this->work . '/draft', $draft);

        [$status, $output] = $this->publish('[]');

        $this->assertSame($expected, $status, $output);
        $calls = file($this->work . '/gh.log');
        $this->assertStringStartsWith($lastCall, end($calls));
    }

    private function publish(string $testedOn): array
    {
        $command = 'PATH=' . escapeshellarg($this->work . '/bin:' . dirname(PHP_BINARY)) . ':"$PATH"'
            . ' TAG=v1.0.0 GITHUB_STEP_SUMMARY= TESTED_ON=' . escapeshellarg($testedOn)
            . ' bash ' . escapeshellarg(__DIR__ . '/../../plugin-kit/release/publish-release.sh')
            . ' ' . escapeshellarg($this->work . '/release') . ' 2>&1';
        exec($command, $output, $status);

        return [$status, implode("\n", $output)];
    }
}
