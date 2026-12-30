<?php
declare(strict_types=1);

/**
 * Prints, tab separated, what run-plugin-kit.sh needs to know about a plugin:
 *
 *   plugin  <name>  <version>
 *   target  <version>  <ref>  <php>  <unit test files>  <feature test files>
 *
 * Usage: resolve-targets.php <plugin-dir> [name] [line]
 */

use Tests\PluginKit\PluginTargetResolver;

require __DIR__ . '/PluginTargetResolver.php';

try {
    $pluginDir = rtrim($argv[1] ?? '', '/');
    $resolver = new PluginTargetResolver(require __DIR__ . '/lines.php');
    $name = $resolver->pluginName($pluginDir, ($argv[2] ?? '') ?: null);
    $targets = $resolver->resolve($pluginDir, ($argv[3] ?? '') ?: null);

    echo implode("\t", ['plugin', $name, $resolver->pluginVersion($pluginDir)]), PHP_EOL;
    foreach ($targets as $target) {
        echo implode("\t", ['target', $target['line'], $target['ref'], $target['php'], $target['unitTests'], $target['featureTests']]), PHP_EOL;
        foreach ($target['warnings'] as $warning) {
            fwrite(STDERR, 'WARNING: ' . $warning . PHP_EOL);
        }
    }
} catch (RuntimeException $exception) {
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);
    exit(1);
}
