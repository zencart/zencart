<?php

declare(strict_types=1);
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 *
 * Regression coverage for #7512: zen_parse_search_string() used a loose `== false` on
 * strpos($piece, '('), so a token starting with '(' (strpos() === 0), such as "(6u7)",
 * had its trailing ')' split off, leaving the parentheses unbalanced and the search
 * rejected as "Invalid keywords".
 */

namespace Tests\Unit\testsSundry;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\zcUnitTestCase;

#[RunTestsInSeparateProcesses]
class ParseSearchStringTest extends zcUnitTestCase
{
    public function setUp(): void
    {
        parent::setUp();

        if (!defined('ADVANCED_SEARCH_DEFAULT_OPERATOR')) {
            define('ADVANCED_SEARCH_DEFAULT_OPERATOR', 'and');
        }
        if (!function_exists('zen_config')) {
            require_once DIR_FS_CATALOG . 'includes/functions/zen_config.php';
        }
        require_once DIR_FS_CATALOG . 'includes/functions/functions_search.php';
    }

    #[DataProvider('searchStringProvider')]
    public function testParseSearchString(string $search, bool $expectedResult, ?array $expectedObjects): void
    {
        $objects = [];
        $result = zen_parse_search_string($search, $objects);

        $this->assertSame($expectedResult, $result);
        if ($expectedObjects !== null) {
            $this->assertSame($expectedObjects, $objects);
        }
    }

    public static function searchStringProvider(): array
    {
        return [
            'keyword followed by parenthesised token' => ['cork2 (6u7)', true, ['cork2', 'and', '(6u7)']],
            'single parenthesised token' => ['(6u7)', true, ['(6u7)']],
            'embedded parentheses kept literal' => ['foo(bar)', true, ['foo(bar)']],
            'grouping parentheses split out' => [
                'microsoft and (keyboard or mouse)',
                true,
                ['microsoft', 'and', '(', 'keyboard', 'or', 'mouse', ')'],
            ],
            'unbalanced closing parenthesis rejected' => ['foo )', false, null],
        ];
    }
}
