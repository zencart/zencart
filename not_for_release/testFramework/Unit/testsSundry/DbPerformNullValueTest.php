<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 *
 * Regression coverage for #8114: zen_db_perform() cast every value to a string, so a PHP null
 * (e.g. a NULL datetime column read from the database when copying a product's special)
 * was written as '' instead of NULL, which MySQL rejects for datetime columns.
 */

namespace Tests\Unit\testsSundry;

use Tests\Support\zcUnitTestCase;

class DbPerformNullValueTest extends zcUnitTestCase
{
    private string $lastQuery = '';

    public function setUp(): void
    {
        parent::setUp();

        require_once DIR_FS_CATALOG . 'includes/functions/database.php';
        require_once DIR_FS_CATALOG . 'includes/classes/db/mysql/query_factory.php';

        $db = $this->getMockBuilder(\queryFactory::class)->getMock();
        $db->method('prepare_input')->willReturnArgument(0);
        $db->method('Execute')->willReturnCallback(function (string $query) {
            $this->lastQuery = $query;
            return $this->createMock(\queryFactoryResult::class);
        });
        $GLOBALS['db'] = $db;
    }

    public function testInsertWritesPhpNullAsSqlNull(): void
    {
        zen_db_perform('specials', ['products_id' => 5, 'specials_last_modified' => null, 'expires_date' => '0001-01-01']);

        $this->assertSame(
            "INSERT INTO specials (products_id, specials_last_modified, expires_date) VALUES ('5', null, '0001-01-01')",
            $this->lastQuery
        );
    }

    public function testUpdateWritesPhpNullAsSqlNull(): void
    {
        zen_db_perform('specials', ['status' => 0, 'date_status_change' => null], 'update', 'specials_id = 3');

        $this->assertSame(
            "UPDATE specials SET status = '0', date_status_change = null WHERE specials_id = 3",
            $this->lastQuery
        );
    }

    public function testEmptyStringAndNowKeywordsAreUnchanged(): void
    {
        zen_db_perform('specials', ['a' => '', 'b' => 'now()', 'c' => 'NULL']);

        $this->assertSame("INSERT INTO specials (a, b, c) VALUES ('', now(), null)", $this->lastQuery);
    }
}
