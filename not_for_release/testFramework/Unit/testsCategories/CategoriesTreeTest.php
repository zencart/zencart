<?php
/**
 * @copyright Copyright 2003-2020 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

namespace Tests\Unit\testsCategories;

use Tests\Support\zcUnitTestCase;

/**
 * Unit Tests for password hashing rules
 */
class CategoriesTreeTest extends zcUnitTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        require DIR_FS_CATALOG . 'includes/functions/functions_general.php';
        require_once(DIR_FS_CATALOG . DIR_WS_CLASSES . 'category_tree.php');
    }

    /**
     * @test
     */
    public function it_builds_a_category_tree_for_the_legacy_category_sidebox()
    {
        $this->markTestIncomplete(
            'This test has not been implemented yet.'
        );
    }

    /**
     * Ensure category sidebox queries don't overreach when encountering an invalid language_id.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testNoTopLevelCategoriesInTheSessionLanguageGivesAnEmptyBox(): void
    {
        defined('TOPMOST_CATEGORY_PARENT_ID') || define('TOPMOST_CATEGORY_PARENT_ID', '0');
        require_once DIR_FS_CATALOG . 'includes/classes/db/mysql/query_factory.php';
        require_once DIR_FS_CATALOG . 'includes/functions/functions_strings.php';
        $_SESSION['languages_id'] = 2;
        $GLOBALS['cPath'] = '';
        $GLOBALS['cPath_array'] = [];

        $db = $this->createStub(\queryFactory::class);
        $db->method('Execute')->willReturnCallback(static function (string $sql): \queryFactoryResult {
            $result = new \queryFactoryResult(null);
            if (str_contains($sql, 'type_master_type')) {
                $result->fields = ['type_master_type' => 3];
                $result->EOF = false;
            }
            return $result;
        });
        $GLOBALS['db'] = $db;

        set_error_handler(static function (int $errno, string $errstr, string $errfile, int $errline): bool {
            throw new \ErrorException($errstr, 0, $errno, $errfile, $errline);
        });
        try {
            $unfiltered = (new \category_tree())->zen_category_tree();
            $documents = (new \category_tree())->zen_category_tree(3);
        } finally {
            restore_error_handler();
        }

        $this->assertSame([], $unfiltered);
        $this->assertSame([], $documents);
    }
}
