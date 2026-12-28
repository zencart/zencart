<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

declare(strict_types=1);

namespace Tests\Unit\testsSundry;

use PHPUnit\Framework\TestCase;
use Tests\Support\UnitTestBootstrap;

/**
 * Pins the message type of the max_input_vars warning on admin/products_to_categories.php.
 *
 * The closing parenthesis of the sprintf() call sat one place too late, so 'caution' was
 * consumed by sprintf() - which has only two placeholders and therefore ignored it - and
 * messageStack::add() fell back to its default 'error' type. Advice about a PHP setting
 * was shown to the admin in the styling reserved for errors.
 *
 * The branch needs more subcategories than max_input_vars permits, and max_input_vars is
 * PHP_INI_PERDIR, so no feature test can reach it. The call itself is pinned here instead.
 */
class ProductsToCategoriesMaxInputVarsWarningTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        UnitTestBootstrap::initialize();
    }

    public function testWarningIsHandedToTheMessageStackAsACaution(): void
    {
        $lines = file(DIR_FS_ADMIN . 'products_to_categories.php', FILE_IGNORE_NEW_LINES) ?: [];
        $calls = array_values(array_filter(
            $lines,
            static fn (string $line): bool => str_contains($line, 'WARNING_MAX_INPUT_VARS_LIMIT')
        ));

        $this->assertCount(1, $calls, 'Expected one max_input_vars warning on products_to_categories.php.');
        $this->assertMatchesRegularExpression(
            '/\$messageStack->add\(\s*sprintf\(\s*WARNING_MAX_INPUT_VARS_LIMIT\b.+\)\s*,\s*\'caution\'\s*\)\s*;/',
            rtrim($calls[0]),
            "The max_input_vars warning must pass 'caution' to messageStack::add(), not to sprintf()."
        );
    }
}
