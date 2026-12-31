<?php
declare(strict_types=1);

namespace Tests\PluginKit;

use RuntimeException;

/**
 * Decides which Zen Cart versions a plugin's tests run against. A test belongs to the version
 * whose folder it is in: tests/<version>/Unit or tests/<version>/Feature.
 */
final class PluginTargetResolver
{
    private const SAFE_NAME = '/^[A-Za-z0-9][A-Za-z0-9._-]*$/';

    public function __construct(private readonly array $lines)
    {
    }

    /**
     * @param bool $skipUntested leave out versions that have no tests, so the result may be empty
     * @param list<string> $notes receives the warnings about the plugin as a whole
     * @return list<array{line: string, ref: string, php: string, unitTests: int, featureTests: int, warnings: list<string>}>
     */
    public function resolve(string $pluginDir, ?string $onlyLine = null, bool $skipUntested = false, array &$notes = []): array
    {
        $skipped = [];
        $targets = $this->targetLines($pluginDir, $skipped, $skipUntested);
        $unlisted = [];
        foreach (array_keys($this->lines) as $line) {
            if (!in_array($line, $targets, true) && $this->testFiles($pluginDir . '/tests/' . $line) !== []) {
                $unlisted[] = 'tests/' . $line;
            }
        }

        if ($onlyLine !== null && $targets !== []) {
            if (!in_array($onlyLine, $targets, true)) {
                throw new RuntimeException(sprintf(
                    'This plugin does not target %s. It targets: %s.',
                    $onlyLine,
                    implode(', ', $targets)
                ));
            }
            $targets = [$onlyLine];
        }

        $resolved = [];
        $untested = [];
        foreach ($targets as $line) {
            $unitTests = count($this->testFiles($pluginDir . '/tests/' . $line . '/Unit'));
            $featureTests = count($this->testFiles($pluginDir . '/tests/' . $line . '/Feature'));
            if ($skipUntested && $unitTests + $featureTests === 0) {
                $untested[] = $line;
                continue;
            }
            $warnings = [];
            if ($unitTests === 0 && $featureTests > 0) {
                $warnings[] = sprintf('No %s unit tests.', $line);
            }
            if ($featureTests === 0 && $unitTests > 0) {
                $warnings[] = sprintf('No %s feature tests.', $line);
            }

            $resolved[] = [
                'line' => $line,
                'ref' => $this->lines[$line]['ref'],
                'php' => $this->lines[$line]['php'],
                'unitTests' => $unitTests,
                'featureTests' => $featureTests,
                'warnings' => $warnings,
            ];
        }

        $general = [];
        if ($skipped !== []) {
            $general[] = sprintf('Skipping unsupported Zen Cart versions: %s.', implode(', ', $skipped));
        }
        if ($unlisted !== []) {
            $general[] = sprintf('Not running %s: the manifest does not list that version.', implode(', ', $unlisted));
        }
        $strays = $this->strayTests($pluginDir);
        if ($strays !== []) {
            $general[] = sprintf(
                'Ignoring %d test file(s) outside tests/<version>/Unit or Feature, such as %s.',
                count($strays),
                $strays[0]
            );
        }
        if ($untested !== []) {
            $general[] = sprintf('No tests for Zen Cart %s.', implode(', ', $untested));
        }
        $notes = $general;
        if ($resolved !== []) {
            $resolved[0]['warnings'] = array_merge($general, $resolved[0]['warnings']);
        }

        return $resolved;
    }

    public function pluginName(string $pluginDir, ?string $given = null): string
    {
        $name = $given ?? $this->metadata($pluginDir)['plugin'] ?? null;
        $realPath = realpath($pluginDir) ?: $pluginDir;

        if ($name === null && basename(dirname($realPath, 2)) === 'zc_plugins') {
            $name = basename(dirname($realPath));
        }

        if ($name === null) {
            throw new RuntimeException(
                "Unknown plugin name. Pass --name, or return ['plugin' => '<name>'] from tests/plugin-test.php."
            );
        }

        return $this->safeName((string)$name, 'plugin name');
    }

    public function pluginVersion(string $pluginDir): string
    {
        return $this->safeName((string)($this->manifest($pluginDir)['pluginVersion'] ?? ''), 'pluginVersion');
    }

    /**
     * The manifest's zcVersions, or, when it lists none, the version folders the plugin has. Finding
     * none is an error unless untested versions are being skipped.
     *
     * @param list<string> $skipped
     * @return list<string>
     */
    private function targetLines(string $pluginDir, array &$skipped, bool $skipUntested): array
    {
        $declared = array_filter(
            (array)($this->manifest($pluginDir)['zcVersions'] ?? []),
            static fn ($version): bool => trim((string)$version) !== ''
        );

        if ($declared === []) {
            $lines = [];
            foreach (array_keys($this->lines) as $line) {
                if (is_dir($pluginDir . '/tests/' . $line)) {
                    $lines[] = (string)$line;
                }
            }
            if ($lines === [] && !$skipUntested) {
                throw new RuntimeException(sprintf(
                    'No tests found. Put them under tests/<version>/Unit or tests/<version>/Feature, where <version> is %s.',
                    implode(', ', array_keys($this->lines))
                ));
            }

            return $lines;
        }

        $lines = [];
        foreach ($declared as $version) {
            $line = preg_match('/^v?(\d+)\.(\d+)/', (string)$version, $matches) === 1
                ? $matches[1] . '.' . $matches[2]
                : (string)$version;
            /** Every 3.x release shares the 3.x folder. */
            if (str_starts_with($line, '3.')) {
                $line = '3.x';
            }
            if (!isset($this->lines[$line])) {
                $skipped[] = (string)$version;
                continue;
            }
            $lines[$line] = $line;
        }

        if ($lines === [] && !$skipUntested) {
            throw new RuntimeException(sprintf(
                'Zen Cart %s is not supported. Supported versions: %s.',
                implode(', ', $skipped),
                implode(', ', array_keys($this->lines))
            ));
        }
        uksort($lines, 'version_compare');

        return array_values($lines);
    }

    /**
     * @return list<string> test files that no version will run, relative to the plugin
     */
    private function strayTests(string $pluginDir): array
    {
        $strays = [];
        $folders = implode('|', array_map(static fn ($line): string => preg_quote((string)$line, '#'), array_keys($this->lines)));
        foreach ($this->testFiles($pluginDir . '/tests') as $file) {
            $relative = substr($file, strlen($pluginDir) + 1);
            if (preg_match('#^tests/(' . $folders . ')/(Unit|Feature)/#', $relative) !== 1) {
                $strays[] = $relative;
            }
        }
        sort($strays);

        return $strays;
    }

    private function testFiles(string $folder): array
    {
        if (!is_dir($folder)) {
            return [];
        }

        $found = [];
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($files as $file) {
            if (str_ends_with($file->getFilename(), 'Test.php')) {
                $found[] = $file->getPathname();
            }
        }

        return $found;
    }

    private function manifest(string $pluginDir): array
    {
        $path = $pluginDir . '/manifest.php';
        if (!is_file($path)) {
            throw new RuntimeException('No manifest.php in the plugin directory.');
        }

        return $this->load($path);
    }

    private function metadata(string $pluginDir): array
    {
        $path = $pluginDir . '/tests/plugin-test.php';

        return is_file($path) ? $this->load($path) : [];
    }

    /**
     * Anything a plugin file prints is discarded: the shell script parses this process's output.
     */
    private function load(string $path): array
    {
        ob_start();
        try {
            return (array)require $path;
        } finally {
            ob_end_clean();
        }
    }

    private function safeName(string $value, string $label): string
    {
        if (preg_match(self::SAFE_NAME, $value) !== 1) {
            throw new RuntimeException(sprintf('Invalid %s: "%s".', $label, $value));
        }

        return $value;
    }
}
