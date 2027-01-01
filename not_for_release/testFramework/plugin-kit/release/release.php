<?php
declare(strict_types=1);

/**
 * The PHP half of build-release.sh.
 *
 * release.php inspect <plugin-dir> [name] [tag]
 *     prints, tab separated:  plugin <name> <version>,  php <version>...,  meta <json>
 *
 * release.php verify <zip> <json from inspect> [tested-on, comma separated]
 *     checks the zip and prints the release's JSON file
 */

use Tests\PluginKit\PluginReleaseBuilder;

require __DIR__ . '/PluginReleaseBuilder.php';

try {
    $builder = new PluginReleaseBuilder(require __DIR__ . '/../lines.php');

    switch ($argv[1] ?? '') {
        case 'inspect':
            $found = $builder->inspect(rtrim($argv[2] ?? '', '/'), ($argv[3] ?? '') ?: null, ($argv[4] ?? '') ?: null);
            echo implode("\t", ['plugin', $found['name'], $found['version']]), PHP_EOL;
            foreach ($found['php'] as $php) {
                echo "php\t", $php, PHP_EOL;
            }
            echo "meta\t", json_encode($found, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), PHP_EOL;
            break;

        case 'verify':
            $found = json_decode($argv[3] ?? '', true, 16, JSON_THROW_ON_ERROR);
            $sha256 = $builder->verify($argv[2] ?? '', $found['name'], $found['version'], $found['changelog']);
            echo json_encode([
                'name' => $found['name'],
                'version' => $found['version'],
                'pluginId' => $found['pluginId'],
                'zcVersions' => $found['zcVersions'],
                'testedOn' => array_values(array_filter(explode(',', $argv[4] ?? ''))),
                'sha256' => $sha256,
            ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
            break;

        default:
            throw new RuntimeException('Usage: release.php inspect|verify ...');
    }
} catch (RuntimeException | JsonException $exception) {
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);
    exit(1);
}
