<?php
declare(strict_types=1);

/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 *
 * Coverage for the query-string checks in includes/query_string_checks.php, which
 * application_top.php's very-early inoculation block uses to reject (406) excessive
 * or malformed query strings and HTTP parameter pollution of scalar Zen Cart keys.
 */

namespace Tests\Unit\testsSundry;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\zcUnitTestCase;

class QueryStringChecksTest extends zcUnitTestCase
{
    /**
     * A representative subset of application_top.php's $paramsToCheck.
     */
    private const PROTECTED_KEYS = ['zenid', 'main_page', 'cPath', 'products_id', 'action', 'sort', 'page'];

    public function setUp(): void
    {
        parent::setUp();

        require_once DIR_FS_CATALOG . 'includes/query_string_checks.php';
    }

    // ---- zen_get_client_query_string() ----

    public function testClientQueryStringComesFromRequestUri(): void
    {
        $server = [
            'REQUEST_URI' => '/products_all.html?main_page=products_all&disp_order=3',
            'QUERY_STRING' => 'main_page=products_all.html&main_page=products_all&disp_order=3',
        ];
        $this->assertSame('main_page=products_all&disp_order=3', \zen_get_client_query_string($server));
    }

    public function testClientQueryStringIsEmptyWhenRequestUriHasNoQuery(): void
    {
        $server = ['REQUEST_URI' => '/specials.html', 'QUERY_STRING' => 'main_page=specials.html'];
        $this->assertSame('', \zen_get_client_query_string($server));
    }

    public function testClientQueryStringKeepsEverythingAfterFirstQuestionMark(): void
    {
        $server = ['REQUEST_URI' => '/index.php?main_page=index&q=a?b'];
        $this->assertSame('main_page=index&q=a?b', \zen_get_client_query_string($server));
    }

    public function testClientQueryStringFallsBackToQueryStringWithoutRequestUri(): void
    {
        $this->assertSame('main_page=index', \zen_get_client_query_string(['QUERY_STRING' => 'main_page=index']));
        $this->assertSame('', \zen_get_client_query_string([]));
    }

    // ---- zen_query_string_exceeds_limits() ----

    public function testEmptyQueryStringIsWithinLimits(): void
    {
        $this->assertFalse(\zen_query_string_exceeds_limits('', 'index'));
    }

    public function testNormalPagesAllowUpTo256Bytes(): void
    {
        $this->assertFalse(\zen_query_string_exceeds_limits(str_repeat('a', 256), 'index'));
        $this->assertTrue(\zen_query_string_exceeds_limits(str_repeat('a', 257), 'index'));
        $this->assertTrue(\zen_query_string_exceeds_limits(str_repeat('a', 257), ''));
    }

    #[DataProvider('longQueryPageProvider')]
    public function testCheckoutAndPaymentReturnPagesAllowUpTo2048Bytes(string $page): void
    {
        $this->assertFalse(\zen_query_string_exceeds_limits(str_repeat('a', 2048), $page));
        $this->assertTrue(\zen_query_string_exceeds_limits(str_repeat('a', 2049), $page));
    }

    public static function longQueryPageProvider(): array
    {
        return [
            ['checkout_process'],
            ['checkout_payment'],
            ['checkout'],
            ['checkout_one'],
            ['checkout_one_confirmation'],
            ['checkout_success'],
        ];
    }

    public function testLongAllowanceIsExactMatchOnly(): void
    {
        $this->assertTrue(\zen_query_string_exceeds_limits(str_repeat('a', 300), 'checkout_shipping'));
        $this->assertTrue(\zen_query_string_exceeds_limits(str_repeat('a', 300), 'CHECKOUT_PROCESS'));
    }

    #[DataProvider('rawByteProvider')]
    public function testRawControlAndNonAsciiBytesAreRejected(string $queryString): void
    {
        $this->assertTrue(\zen_query_string_exceeds_limits($queryString, 'index'));
    }

    public static function rawByteProvider(): array
    {
        return [
            'NUL' => ["main_page=index\x00"],
            'tab' => ["main_page=in\tdex"],
            'newline' => ["main_page=index\n"],
            'DEL' => ["main_page=index\x7F"],
            'raw UTF-8' => ["keyword=caf\xC3\xA9"],
            'currency sign' => ["main_page=\xC2\xA4"],
        ];
    }

    public function testPercentEncodedBytesAreLeftToLaterChecks(): void
    {
        // Only raw bytes are judged here; encoded forms are plain printable ASCII.
        $this->assertFalse(\zen_query_string_exceeds_limits('keyword=caf%C3%A9&x=%00', 'index'));
    }

    // ---- zen_query_string_has_polluted_keys() ----

    public function testOrdinaryQueryStringIsNotPolluted(): void
    {
        $this->assertFalse(\zen_query_string_has_polluted_keys(
            'main_page=product_info&cPath=1_2&products_id=3&utm_source=x',
            self::PROTECTED_KEYS
        ));
        $this->assertFalse(\zen_query_string_has_polluted_keys('', self::PROTECTED_KEYS));
    }

    public function testRepeatedProtectedKeyIsRejected(): void
    {
        $this->assertTrue(\zen_query_string_has_polluted_keys(
            'main_page=index&products_id=1&products_id=2',
            self::PROTECTED_KEYS
        ));
    }

    public function testRepeatedProtectedKeyIsRejectedEvenWithIdenticalValues(): void
    {
        $this->assertTrue(\zen_query_string_has_polluted_keys('page=2&page=2', self::PROTECTED_KEYS));
    }

    public function testProtectedKeyMatchingIsCaseInsensitive(): void
    {
        $this->assertTrue(\zen_query_string_has_polluted_keys('cPath=1&CPATH=2', self::PROTECTED_KEYS));
        $this->assertTrue(\zen_query_string_has_polluted_keys('Main_Page=index&main_page=login', self::PROTECTED_KEYS));
    }

    public function testArrayFormOfProtectedKeyIsRejected(): void
    {
        $this->assertTrue(\zen_query_string_has_polluted_keys('products_id[]=1', self::PROTECTED_KEYS));
        $this->assertTrue(\zen_query_string_has_polluted_keys('action[x]=buy_now', self::PROTECTED_KEYS));
        $this->assertTrue(\zen_query_string_has_polluted_keys('products_id%5B%5D=1', self::PROTECTED_KEYS));
    }

    public function testRepeatedUnknownKeysAreAllowedForPlugins(): void
    {
        $this->assertFalse(\zen_query_string_has_polluted_keys(
            'main_page=index&filter[]=red&filter[]=blue&tag=a&tag=b',
            self::PROTECTED_KEYS
        ));
    }

    public function testEncodedKeyIsDecodedBeforeMatching(): void
    {
        // %6D = 'm', so this is main_page twice.
        $this->assertTrue(\zen_query_string_has_polluted_keys('main_page=index&%6Dain_page=login', self::PROTECTED_KEYS));
    }

    public function testDotAndSpaceAreNormalizedLikePhp(): void
    {
        // PHP turns "main.page" and "main page" into "main_page" in $_GET.
        $this->assertTrue(\zen_query_string_has_polluted_keys('main_page=index&main.page=login', self::PROTECTED_KEYS));
        $this->assertTrue(\zen_query_string_has_polluted_keys('main_page=index&main%20page=login', self::PROTECTED_KEYS));
        $this->assertTrue(\zen_query_string_has_polluted_keys('main_page=index&main+page=login', self::PROTECTED_KEYS));
    }

    public function testLeadingSpacesAreIgnoredLikePhp(): void
    {
        // PHP strips leading spaces from parameter names.
        $this->assertTrue(\zen_query_string_has_polluted_keys('page=1&%20page=2', self::PROTECTED_KEYS));
        $this->assertTrue(\zen_query_string_has_polluted_keys('page=1&++page=2', self::PROTECTED_KEYS));
    }

    #[DataProvider('encodedControlKeyProvider')]
    public function testDecodedControlBytesInAnyKeyAreRejected(string $queryString): void
    {
        $this->assertTrue(\zen_query_string_has_polluted_keys($queryString, self::PROTECTED_KEYS));
    }

    public static function encodedControlKeyProvider(): array
    {
        return [
            'NUL truncation of protected key' => ['main_page=index&main_page%00junk=login'],
            'NUL in unknown key' => ['foo%00=1'],
            'newline' => ['foo%0A=1'],
            'DEL' => ['foo%7F=1'],
        ];
    }

    public function testControlBytesInValuesAreNotJudgedHere(): void
    {
        $this->assertFalse(\zen_query_string_has_polluted_keys('keyword=a%00b', self::PROTECTED_KEYS));
    }

    public function testEmptyPairsAndKeylessValuesAreSkipped(): void
    {
        $this->assertFalse(\zen_query_string_has_polluted_keys('&&main_page=index&&=x&', self::PROTECTED_KEYS));
    }

    public function testKeyWithoutValueStillCounts(): void
    {
        $this->assertTrue(\zen_query_string_has_polluted_keys('action&action=buy_now', self::PROTECTED_KEYS));
    }

    public function testCustomArgSeparatorsAreHonoured(): void
    {
        $this->assertTrue(\zen_query_string_has_polluted_keys('page=1;page=2', self::PROTECTED_KEYS, '&;'));
        $this->assertFalse(\zen_query_string_has_polluted_keys('page=1;page=2', self::PROTECTED_KEYS, '&'));
    }

    public function testEmptySeparatorFallsBackToAmpersand(): void
    {
        $this->assertTrue(\zen_query_string_has_polluted_keys('page=1&page=2', self::PROTECTED_KEYS, ''));
    }

    /**
     * The SEO-URL rewrite case end to end: the post-rewrite QUERY_STRING repeats
     * main_page, but the client's own query string does not.
     */
    public function testSeoRewriteDuplicateIsNotTreatedAsPollution(): void
    {
        $server = [
            'REQUEST_URI' => '/products_all.html?main_page=products_all&disp_order=3',
            'QUERY_STRING' => 'main_page=products_all.html&main_page=products_all&disp_order=3',
        ];
        $clientQueryString = \zen_get_client_query_string($server);

        $this->assertFalse(\zen_query_string_has_polluted_keys($clientQueryString, self::PROTECTED_KEYS));
        $this->assertTrue(\zen_query_string_has_polluted_keys($server['QUERY_STRING'], self::PROTECTED_KEYS));
    }
}
