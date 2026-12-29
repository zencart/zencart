<?php

declare(strict_types=1);
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 *
 * Regression coverage for #6746: a quoted search with a space after the opening quote
 * (e.g. '" life"') was split into the keywords '"' and 'life"', which matched nothing.
 * A single quoted word (e.g. '"life"') was likewise searched with its quotes still on.
 * A quote that does not surround anything is part of the search: it is usually an inch mark.
 */

namespace Tests\Unit\testsSundry;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\zcUnitTestCase;

#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
class ParseSearchStringQuotesTest extends zcUnitTestCase
{
    public function setUp(): void
    {
        parent::setUp();

        defined('ADVANCED_SEARCH_DEFAULT_OPERATOR') || define('ADVANCED_SEARCH_DEFAULT_OPERATOR', 'and');
        require_once DIR_FS_CATALOG . 'includes/functions/functions_search.php';
    }

    public static function searchStringProvider(): array
    {
        return [
            'space after opening quote (#6746)' => ['" life"', ['life']],
            'single quoted word' => ['"life"', ['life']],
            'single quoted word ending in an inch mark' => ['"12""', ['12"']],
            'inch mark' => ['12" ruler', ['12"', 'and', 'ruler']],
            'inch mark after a space' => ['12 " ruler', ['12', 'and', '"', 'and', 'ruler']],
            'two inch marks after a space' => ['12 " x 24 "', ['12', 'and', '"', 'and', 'x', 'and', '24', 'and', '"']],
            'inch mark after a space, then a quoted phrase' => ['24 " "stainless steel"', ['24', 'and', '"', 'and', 'stainless steel']],
            'empty phrase' => ['life " "', ['life']],
            'space after opening quote, in brackets' => ['(" life")', ['(', 'life', ')']],
            'quoted phrase' => ['"bug\'s life"', ["bug's life"]],
            'quoted phrase with space before closing quote' => ['"bug\'s life "', ["bug's life"]],
            'unquoted words' => ['bug life', ['bug', 'and', 'life']],
            'word then quoted phrase' => ['bug "a life"', ['bug', 'and', 'a life']],
            'space after opening quote then word' => ['" life" bug', ['life', 'and', 'bug']],
        ];
    }

    #[DataProvider('searchStringProvider')]
    public function testParsesSearchString(string $input, array $expected): void
    {
        $objects = [];
        $this->assertTrue(zen_parse_search_string($input, $objects));
        $this->assertSame($expected, $objects);
    }
}
