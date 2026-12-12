<?php

declare(strict_types=1);
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 *
 * Regression coverage for #8114: zen_db_perform() cast every value to a string, so a PHP null
 * (e.g. a NULL datetime column read from the database when copying a product's special)
 * was written as '' instead of NULL, which MySQL rejects for datetime columns.
 *
 * zen_db_perform_language() carried the same defect and is covered here too, since callers
 * move between the two functions and expect the same value handling from both.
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

        $db = $this->createStub(\queryFactory::class);
        $db->method('prepare_input')->willReturnArgument(0);
        $db->method('Execute')->willReturnCallback(function (string $query) {
            $this->lastQuery = $query;
            return $this->createStub(\queryFactoryResult::class);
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

    public function testPerformLanguageWritesPhpNullAsSqlNull(): void
    {
        zen_db_perform_language(
            'record_artists_info',
            ['artists_url' => null, 'url_clicked' => 3],
            'artists_id',
            7,
            1
        );

        $this->assertSame(
            "INSERT INTO record_artists_info(artists_id, languages_id, artists_url, url_clicked)"
            . " values (7, 1, null, '3')"
            . " ON DUPLICATE KEY UPDATE artists_url = null, url_clicked = '3'",
            $this->lastQuery
        );
    }

    /**
     * Two adjacent nulls specifically: the ON DUPLICATE KEY UPDATE branch used to append to the
     * loop's own key variable ($sql .= $columns .= ' = null, '), which made the second column's
     * rendering look like it could inherit the first's.
     */
    public function testPerformLanguageRendersConsecutiveNullsIndependently(): void
    {
        zen_db_perform_language('t', ['a' => null, 'b' => null], 'k', 2, 1);

        $this->assertSame(
            "INSERT INTO t(k, languages_id, a, b) values (2, 1, null, null)"
            . " ON DUPLICATE KEY UPDATE a = null, b = null",
            $this->lastQuery
        );
    }

    public function testPerformLanguageLeavesEmptyStringAndNowKeywordAlone(): void
    {
        zen_db_perform_language('t', ['a' => '', 'b' => 'now()', 'c' => 'null'], 'k', 2, 1);

        $this->assertSame(
            "INSERT INTO t(k, languages_id, a, b, c) values (2, 1, '', now(), null)"
            . " ON DUPLICATE KEY UPDATE a = '', b = now(), c = null",
            $this->lastQuery
        );
    }
}
