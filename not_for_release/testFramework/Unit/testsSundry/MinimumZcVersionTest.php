<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

declare(strict_types=1);

namespace Tests\Unit\testsSundry;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\zcUnitTestCase;
use Zencart\PluginSupport\MinimumZcVersion;
use Zencart\PluginSupport\PluginErrorContainer;

/**
 * The rules for comparing the running Zen Cart version with a plugin's declared minimum.
 * Data providers are declared as both annotations and attributes, like the other tests
 * in this directory, so the file ports between PHPUnit versions.
 */
class MinimumZcVersionTest extends zcUnitTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $languageDefines = require DIR_FS_ADMIN . 'includes/languages/english/lang.plugin_manager.php';
        foreach (['ERROR_PLUGIN_MINIMUM_ZC_VERSION', 'ERROR_PLUGIN_MINIMUM_ZC_VERSION_INVALID'] as $name) {
            if (!defined($name)) {
                define($name, $languageDefines[$name]);
            }
        }
    }

    public static function requiredVersionProvider(): array
    {
        return [
            'full version' => ['2.2.0', '2.2.0'],
            'leading v' => ['v2.2.0', '2.2.0'],
            'uppercase V' => ['V2.2.0', '2.2.0'],
            'major.minor is padded' => ['2.2', '2.2.0'],
            'surrounding whitespace' => [' 3.0.1 ', '3.0.1'],
            '-dev is treated as the release' => ['3.0.0-dev', '3.0.0'],
            '-alpha' => ['3.0.0-alpha', '3.0.0'],
            '-alpha with number' => ['3.0.0-alpha2', '3.0.0'],
            '-beta' => ['3.0.0-beta1', '3.0.0'],
            '-rc' => ['v3.0.0-rc1', '3.0.0'],
            'suffix is case-insensitive' => ['3.0.0-RC1', '3.0.0'],
            'two-digit parts are not compared as text' => ['2.10.0', '2.10.0'],

            'shorthand without dots' => ['v221', null],
            'major only' => ['2', null],
            'empty' => ['', null],
            'prose' => ['Zen Cart 2.2', null],
            'post-release suffix -pl is not pre-release' => ['3.0.0-pl1', null],
            'post-release suffix -hotfix' => ['1.5.3-hotfix1', null],
            'post-release letter suffix' => ['1.5.8a', null],
            'four parts' => ['2.2.0.1', null],
            'wildcard' => ['2.2.*', null],
        ];
    }

    /**
     * @dataProvider requiredVersionProvider
     */
    #[DataProvider('requiredVersionProvider')]
    public function testNormalizeRequired(string $declared, ?string $expected): void
    {
        $this->assertSame($expected, MinimumZcVersion::normalizeRequired($declared));
    }

    public static function runningVersionProvider(): array
    {
        return [
            'release' => ['2.2.0', '2.2.0'],
            'patch release' => ['2.2.1', '2.2.1'],
            'dev build' => ['3.0.0-dev', '3.0.0'],
            'alpha build' => ['3.0.0-alpha2', '3.0.0'],
            'rc build' => ['3.0.0-rc1', '3.0.0'],
            'post-release suffix is not stripped from the meaning' => ['3.0.0-pl1', '3.0.0'],
            'legacy letter release' => ['1.5.8a', '1.5.8'],
            'two parts are padded' => ['2.2', '2.2.0'],
            'leading v' => ['v2.2.0', '2.2.0'],
            'no digits' => ['unknown', null],
        ];
    }

    /**
     * @dataProvider runningVersionProvider
     */
    #[DataProvider('runningVersionProvider')]
    public function testNormalizeRunning(string $running, ?string $expected): void
    {
        $this->assertSame($expected, MinimumZcVersion::normalizeRunning($running));
    }

    /**
     * Each case is (declared minimum, running Zen Cart version, whether the check passes).
     */
    public static function checkProvider(): array
    {
        return [
            'equal' => ['2.2.0', '2.2.0', true],
            'newer patch' => ['2.2.0', '2.2.1', true],
            'newer minor' => ['2.2.0', '2.3.0', true],
            'newer major' => ['2.2.0', '3.0.0', true],
            'older patch' => ['2.2.1', '2.2.0', false],
            'older minor' => ['2.2.0', '2.1.0', false],
            'older major' => ['3.0.0', '2.9.9', false],
            'two-digit minor is numeric' => ['2.9.0', '2.10.0', true],
            'two-digit minor, too old' => ['2.10.0', '2.9.0', false],
            'two-part minimum equals the .0 release' => ['2.2', '2.2.0', true],

            'dev build meets a minimum of its release' => ['3.0.0', '3.0.0-dev', true],
            'alpha build meets a minimum of its release' => ['3.0.0', '3.0.0-alpha2', true],
            'beta build meets a minimum of its release' => ['3.0.0', '3.0.0-beta1', true],
            'rc build meets a minimum of its release' => ['3.0.0', '3.0.0-rc1', true],
            'dev build meets a pre-release minimum' => ['3.0.0-rc1', '3.0.0-dev', true],
            'dev build of an older release still fails' => ['3.0.0', '2.2.1-dev', false],
            'dev build of the previous patch still fails' => ['2.2.1', '2.2.0-rc1', false],

            'patch-level build meets its release' => ['3.0.0', '3.0.0-pl1', true],
            'patch-level build does not meet the next release' => ['3.0.1', '3.0.0-pl1', false],
            'legacy letter release meets its number' => ['1.5.8', '1.5.8a', true],
        ];
    }

    /**
     * @dataProvider checkProvider
     */
    #[DataProvider('checkProvider')]
    public function testCheck(string $declared, string $running, bool $expected): void
    {
        $errors = new PluginErrorContainer();

        $this->assertSame($expected, MinimumZcVersion::check($declared, $errors, $running));
        $this->assertSame(!$expected, $errors->hasFriendlyErrors());
    }

    public function testRejectionMessageNamesTheNormalizedMinimumAndTheRunningVersion(): void
    {
        $errors = new PluginErrorContainer();

        $this->assertFalse(MinimumZcVersion::check('v3.0.0-rc1', $errors, '2.2.1'));
        $this->assertSame(
            ['This plugin requires Zen Cart v3.0.0 or later; this site is running v2.2.1.'],
            array_values($errors->getFriendlyErrors())
        );
    }

    public function testAnUnusableMinimumBlocksInsteadOfPassingSilently(): void
    {
        $errors = new PluginErrorContainer();

        $this->assertFalse(MinimumZcVersion::check('v221', $errors, '3.0.0'));
        $this->assertSame(
            ['This plugin declares an invalid minimum Zen Cart version (v221), so it cannot be installed. Please contact the plugin author.'],
            array_values($errors->getFriendlyErrors())
        );
    }

    public function testAnInvalidMinimumIsEscapedInTheMessage(): void
    {
        $errors = new PluginErrorContainer();

        $this->assertFalse(MinimumZcVersion::check('<script>x</script>', $errors, '3.0.0'));
        $this->assertStringNotContainsString('<script>', implode('', $errors->getFriendlyErrors()));
    }

    public function testAnUnreadableRunningVersionDoesNotBlock(): void
    {
        $errors = new PluginErrorContainer();

        $this->assertTrue(MinimumZcVersion::check('2.2.0', $errors, 'unknown'));
        $this->assertFalse($errors->hasErrors());
    }
}
