<?php
declare(strict_types=1);

namespace Tests\PluginKit;

use RuntimeException;
use ZipArchive;

/**
 * The checks a plugin must pass to be released, and what is written about the release.
 *
 * inspect() reads the manifest, which runs the plugin's code. verify() only reads the zip.
 */
final class PluginReleaseBuilder
{
    private const SAFE_NAME = '/^[A-Za-z0-9][A-Za-z0-9._-]*$/';

    private const SAFE_VERSION = '/^[0-9][A-Za-z0-9._-]*$/';

    public function __construct(private readonly array $lines)
    {
    }

    /**
     * @param string $pluginDir the committed files, including tests/plugin-test.php if there is one
     * @return array{name: string, version: string, pluginId: int, zcVersions: list<string>, changelog: string, php: list<string>}
     */
    public function inspect(string $pluginDir, ?string $givenName = null, ?string $tag = null): array
    {
        if (!is_file($pluginDir . '/manifest.php')) {
            throw new RuntimeException('No manifest.php at the top of the repository.');
        }
        $manifest = $this->load($pluginDir . '/manifest.php', 'manifest.php');

        foreach (['pluginName', 'pluginVersion'] as $key) {
            if (!is_string($manifest[$key] ?? null) || trim($manifest[$key]) === '') {
                throw new RuntimeException(sprintf('manifest.php has no %s.', $key));
            }
        }

        $version = $this->bareVersion($manifest['pluginVersion']);
        if (preg_match(self::SAFE_VERSION, $version) !== 1) {
            throw new RuntimeException(sprintf('Invalid pluginVersion: "%s".', $manifest['pluginVersion']));
        }
        if ($tag !== null && $this->bareVersion($tag) !== $version) {
            throw new RuntimeException(sprintf(
                'The tag %s does not match the pluginVersion in manifest.php, %s.',
                $tag,
                $manifest['pluginVersion']
            ));
        }

        $zcVersions = array_values(array_filter(
            array_map(static fn ($value): string => trim((string)$value), (array)($manifest['zcVersions'] ?? [])),
            static fn (string $value): bool => $value !== ''
        ));

        return [
            'name' => $this->pluginName($pluginDir, $givenName),
            'version' => 'v' . $version,
            'pluginId' => (int)($manifest['pluginId'] ?? 0),
            'zcVersions' => $zcVersions,
            'changelog' => trim((string)($manifest['changelog'] ?? '')),
            'php' => $this->phpVersions($zcVersions),
        ];
    }

    /**
     * Checks a built zip and returns the SHA-256 of it.
     */
    public function verify(string $zipPath, string $name, string $version, string $changelog = ''): string
    {
        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('The zip could not be opened.');
        }

        $prefix = 'zc_plugins/' . $name . '/' . $version . '/';
        $entries = [];
        $manifests = [];
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $entry = (string)$zip->getNameIndex($index);
            if (!str_starts_with($entry, $prefix)) {
                throw new RuntimeException(sprintf('"%s" is outside %s.', $entry, $prefix));
            }
            if (str_contains($entry, '\\') || in_array('..', explode('/', $entry), true)) {
                throw new RuntimeException(sprintf('Unsafe path in the zip: "%s".', $entry));
            }
            if ($zip->getExternalAttributesIndex($index, $system, $attributes)
                && $system === ZipArchive::OPSYS_UNIX
                && (($attributes >> 16) & 0170000) === 0120000
            ) {
                throw new RuntimeException(sprintf('Symbolic links are not allowed: "%s".', substr($entry, strlen($prefix))));
            }
            $entries[$entry] = true;
            if (strtolower(basename($entry)) === 'manifest.php') {
                $manifests[] = substr($entry, strlen($prefix));
            }
        }
        $zip->close();

        if (!isset($entries[$prefix . 'manifest.php'])) {
            throw new RuntimeException('manifest.php is not in the zip. Is it marked export-ignore?');
        }
        if (count($manifests) > 1) {
            throw new RuntimeException(sprintf(
                'The zip may hold only one manifest.php. Found: %s.',
                implode(', ', $manifests)
            ));
        }

        /**
         * A changelog may be a web address, and some plugins write a sentence there. Only a single
         * word is taken to be a file name, relative to the manifest.
         */
        if (preg_match('/^\S+$/', $changelog) === 1 && !str_contains($changelog, '://')) {
            $file = preg_replace('#^(\./|/)+#', '', $changelog);
            if (!isset($entries[$prefix . $file])) {
                throw new RuntimeException(sprintf(
                    'manifest.php names "%s" as the changelog, but it is not in the zip. Is it committed?',
                    $changelog
                ));
            }
        }

        return (string)hash_file('sha256', $zipPath);
    }

    /**
     * @param list<string> $testedOn
     */
    public function releaseNotes(string $name, string $version, array $testedOn): string
    {
        $tested = $testedOn !== []
            ? 'Tested on Zen Cart ' . implode(', ', $testedOn) . '.'
            : 'Released without tests. [How to add them]'
                . '(https://github.com/zencart/zencart/tree/master/not_for_release/testFramework/plugin-kit).';

        return implode("\n", [
            sprintf(
                'Download **%s-%s.zip** below, unzip it at the top of your store, then install the plugin in'
                . ' Admin > Modules > Plugin Manager.',
                $name,
                $version
            ),
            '',
            'The "Source code" downloads cannot be installed this way.',
            '',
            $tested,
        ]) . "\n";
    }

    private function pluginName(string $pluginDir, ?string $given): string
    {
        $path = $pluginDir . '/tests/plugin-test.php';
        $declared = is_file($path) ? ($this->load($path, 'tests/plugin-test.php')['plugin'] ?? null) : null;

        if ($given !== null && $declared !== null && $given !== (string)$declared) {
            throw new RuntimeException(sprintf(
                'Two plugin names: "%s" was given and tests/plugin-test.php says "%s".',
                $given,
                $declared
            ));
        }

        $name = $given ?? $declared;
        if ($name === null) {
            throw new RuntimeException(
                "Unknown plugin name. Pass --name, or return ['plugin' => '<name>'] from tests/plugin-test.php."
            );
        }
        if (preg_match(self::SAFE_NAME, (string)$name) !== 1) {
            throw new RuntimeException(sprintf('Invalid plugin name: "%s".', $name));
        }

        return (string)$name;
    }

    /**
     * The PHP versions the test kit uses for the listed Zen Cart versions, or else the newest.
     *
     * @param list<string> $zcVersions
     * @return list<string>
     */
    private function phpVersions(array $zcVersions): array
    {
        $found = [];
        foreach ($zcVersions as $version) {
            if (preg_match('/^v?(\d+)\.(\d+)/', $version, $matches) !== 1) {
                continue;
            }
            $line = $matches[1] === '3' ? '3.x' : $matches[1] . '.' . $matches[2];
            if (isset($this->lines[$line])) {
                $found[] = $this->lines[$line]['php'];
            }
        }

        if ($found === []) {
            $all = array_column($this->lines, 'php');
            usort($all, 'version_compare');
            $found = [end($all)];
        }
        $found = array_unique($found);
        usort($found, 'version_compare');

        return $found;
    }

    private function bareVersion(string $version): string
    {
        return preg_replace('/^[vV]/', '', trim($version));
    }

    /**
     * Anything a plugin file prints is discarded: the shell script parses this process's output.
     */
    private function load(string $path, string $label): array
    {
        ob_start();
        try {
            return (array)require $path;
        } catch (\Throwable $error) {
            throw new RuntimeException(sprintf('%s could not be loaded: %s', $label, $error->getMessage()));
        } finally {
            ob_end_clean();
        }
    }
}
