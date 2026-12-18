<?php

declare(strict_types=1);
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

namespace Zencart\PluginSupport;

/**
 * Compares the running Zen Cart version with the minimum a plugin declares.
 *
 * A pre-release build of a release (-dev, -alpha, -beta, -rc) satisfies a minimum of that release,
 * so a plugin that supports 3.0.0 can be exercised on 3.0.0-dev. Only those four suffixes count as
 * pre-release. Others (-pl, -hotfix, letter suffixes) follow the release, so they are not stripped
 * from a declared minimum, which makes such a minimum invalid.
 *
 * @since ZC v3.0.0
 */
final class MinimumZcVersion
{
    private const PRE_RELEASE_SUFFIX = '/-(?:dev|alpha|beta|rc)[0-9]*$/i';

    /**
     * @since ZC v3.0.0
     */
    public static function runningVersion(): string
    {
        return PROJECT_VERSION_MAJOR . '.' . PROJECT_VERSION_MINOR;
    }

    /**
     * Returns a declared minimum as 'X.Y.Z', or null if it is not a usable version.
     * At least major.minor is required, so a shorthand such as 'v221' is rejected rather
     * than being read as major version 221.
     *
     * @since ZC v3.0.0
     */
    public static function normalizeRequired(string $version): ?string
    {
        $version = preg_replace('/^v/i', '', trim($version));
        $version = preg_replace(self::PRE_RELEASE_SUFFIX, '', $version);
        if (!preg_match('/^\d+\.\d+(?:\.\d+)?$/', $version)) {
            return null;
        }
        return self::pad($version);
    }

    /**
     * Returns the numeric part of the running version as 'X.Y.Z', ignoring any suffix.
     * A pre-release suffix is ignored on purpose, and a post-release one (-pl, -hotfix) only
     * ever makes the build newer than its numeric part, so ignoring it cannot wrongly pass a check.
     *
     * @since ZC v3.0.0
     */
    public static function normalizeRunning(string $version): ?string
    {
        if (!preg_match('/^v?(\d+(?:\.\d+){0,2})/i', trim($version), $matches)) {
            return null;
        }
        return self::pad($matches[1]);
    }

    /**
     * Returns true if the running Zen Cart meets $required; otherwise records an error and returns false.
     * An unusable $required is an error too, so a typo cannot silently disable the guard.
     *
     * @since ZC v3.0.0
     */
    public static function check(string $required, PluginErrorContainer $errorContainer, ?string $runningVersion = null): bool
    {
        $minimum = self::normalizeRequired($required);
        if ($minimum === null) {
            $message = sprintf(ERROR_PLUGIN_MINIMUM_ZC_VERSION_INVALID, htmlspecialchars($required, ENT_QUOTES));
            $errorContainer->addError(0, $message, true);
            return false;
        }

        $runningVersion ??= self::runningVersion();
        $running = self::normalizeRunning($runningVersion);
        if ($running === null || version_compare($running, $minimum, '>=')) {
            return true;
        }

        $message = sprintf(ERROR_PLUGIN_MINIMUM_ZC_VERSION, $minimum, $runningVersion);
        $errorContainer->addError(0, $message, true);
        return false;
    }

    private static function pad(string $version): string
    {
        $parts = explode('.', $version);
        while (count($parts) < 3) {
            $parts[] = '0';
        }
        return implode('.', $parts);
    }
}
