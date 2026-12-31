<?php
declare(strict_types=1);

/**
 * Prints, tab separated, what run-plugin-kit.sh needs to know about a plugin:
 *
 *   plugin  <name>  <version>
 *   target  <version>  <ref>  <php>  <unit test files>  <feature test files>
 *
 * or, when untested versions are skipped and no version has tests, the single line "untested".
 *
 * Usage: resolve-targets.php <plugin-dir> [name] [line] [skip-untested: 0|1]
 */

use Tests\PluginKit\PluginTargetResolver;

require __DIR__ . '/PluginTargetResolver.php';

try {
    $pluginDir = rtrim($argv[1] ?? '', '/');
    $resolver = new PluginTargetResolver(require __DIR__ . '/lines.php');
    $notes = [];
    $targets = $resolver->resolve($pluginDir, ($argv[3] ?? '') ?: null, ($argv[4] ?? '') === '1', $notes);
    if ($targets === []) {
        /** Nothing will be run, so the plugin needs no name. */
        foreach ($notes as $note) {
            fwrite(STDERR, 'WARNING: ' . $note . PHP_EOL);
        }
        echo 'untested', PHP_EOL;
        exit(0);
    }
    $name = $resolver->pluginName($pluginDir, ($argv[2] ?? '') ?: null);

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
