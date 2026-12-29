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
 *
 * The null test is identity (=== null), not emptiness, so several cases below pin the falsy
 * values that must keep rendering as quoted strings.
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
        /**
         * prepare_input() is declared `: string` and escapes through
         * mysqli_real_escape_string(), so it hands back a string even for the int and
         * float values zen_db_perform_language() passes it uncast. The double has to do
         * the same or it violates its own return type.
         */
        $db->method('prepare_input')->willReturnCallback(static fn($value): string => (string)$value);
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

    /**
     * Guards the identity test. Relaxing it to empty($value) or == null would send 0, '0', 0.0
     * and false to SQL NULL, which is a data-loss change for every NOT NULL numeric column.
     */
    public function testInsertLeavesFalsyNonNullValuesQuoted(): void
    {
        zen_db_perform('t', ['a' => 0, 'b' => '0', 'c' => 0.0, 'd' => false, 'e' => '']);

        $this->assertSame("INSERT INTO t (a, b, c, d, e) VALUES ('0', '0', '0', '', '')", $this->lastQuery);
    }

    public function testUpdateLeavesFalsyNonNullValuesQuoted(): void
    {
        zen_db_perform('t', ['a' => 0, 'b' => false], 'update', 'id = 1');

        $this->assertSame("UPDATE t SET a = '0', b = '' WHERE id = 1", $this->lastQuery);
    }

    public function testPerformLanguageLeavesFalsyNonNullValuesQuoted(): void
    {
        zen_db_perform_language('t', ['a' => 0, 'b' => false, 'c' => ''], 'k', 1, 1);

        $this->assertSame(
            "INSERT INTO t(k, languages_id, a, b, c) values (1, 1, '0', '', '')"
            . " ON DUPLICATE KEY UPDATE a = '0', b = '', c = ''",
            $this->lastQuery
        );
    }

    /**
     * The string sentinels are the pre-#8114 way of asking for SQL NULL and are still in use
     * (order.php's shipping_tax_rate, salemaker.php's sale_id), so both cases stay supported
     * in the UPDATE branch as well as the INSERT branch.
     */
    public function testUpdateHonorsTheNullStringSentinels(): void
    {
        zen_db_perform('t', ['a' => 'NULL', 'b' => 'null', 'c' => 1], 'update', 'id = 1');

        $this->assertSame("UPDATE t SET a = null, b = null, c = '1' WHERE id = 1", $this->lastQuery);
    }

    /**
     * Each branch appends its own ', ' separator that the surrounding substr($query, 0, -2)
     * then trims, so a null in the final position is where a mismatched separator would show up.
     */
    public function testTrailingNullDoesNotDisturbSeparatorTrimming(): void
    {
        zen_db_perform('t', ['a' => 1, 'b' => null]);
        $this->assertSame("INSERT INTO t (a, b) VALUES ('1', null)", $this->lastQuery);

        zen_db_perform('t', ['a' => 1, 'b' => null], 'update', 'id = 1');
        $this->assertSame("UPDATE t SET a = '1', b = null WHERE id = 1", $this->lastQuery);

        zen_db_perform('t', ['a' => null, 'b' => null, 'c' => null]);
        $this->assertSame("INSERT INTO t (a, b, c) VALUES (null, null, null)", $this->lastQuery);
    }

    /**
     * Documents a deliberate asymmetry rather than endorsing it: zen_db_perform() accepts both
     * 'NULL' and 'null' as the sentinel, zen_db_perform_language() only ever matched the
     * lowercase form and quotes the uppercase one. Adding the second case there would change
     * what existing callers store, so it is left alone and pinned here instead.
     */
    public function testPerformLanguageQuotesUppercaseNullStringUnlikeZenDbPerform(): void
    {
        zen_db_perform_language('t', ['a' => 'NULL'], 'k', 1, 1);

        $this->assertSame(
            "INSERT INTO t(k, languages_id, a) values (1, 1, 'NULL')"
            . " ON DUPLICATE KEY UPDATE a = 'NULL'",
            $this->lastQuery
        );
    }
}
