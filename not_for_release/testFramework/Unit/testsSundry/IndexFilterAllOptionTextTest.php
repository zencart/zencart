<?php

declare(strict_types=1);
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 *
 * Regression coverage: the music product-type index filters both built the leading
 * "all" entry of their product-list dropdown from TEXT_ALL_MUSIC_GENRE, a constant no
 * language file defines, so as soon as a category offered more than one genre (or more
 * than one record company) building that dropdown raised an "Undefined constant" Error
 * on PHP 8 instead of rendering the listing.
 */

namespace Tests\Unit\testsSundry;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\zcUnitTestCase;

#[RunTestsInSeparateProcesses]
class IndexFilterAllOptionTextTest extends zcUnitTestCase
{
    public function setUp(): void
    {
        parent::setUp();

        require_once DIR_FS_CATALOG . 'includes/extra_datafiles/music_type_database_names.php';
        require_once DIR_FS_CATALOG . 'includes/classes/db/mysql/query_factory.php';

        /**
         * The filters read PRODUCT_LIST_FILTER via zen_config(), which falls back to a
         * same-named constant while no configuration repository is bootstrapped.
         */
        defined('PRODUCT_LIST_FILTER') || define('PRODUCT_LIST_FILTER', 1);

        /**
         * A handful of the catalog's language defines are built by calling zen_href_link()
         * and zen_image(), so the storefront's output helpers have to be in place before
         * the language file can be read for the dropdown's own text.
         */
        require_once DIR_FS_CATALOG . 'includes/functions/functions_general.php';
        require_once DIR_FS_CATALOG . 'includes/functions/functions_general_shared.php';
        require_once DIR_FS_CATALOG . 'includes/functions/functions_urls.php';
        require_once DIR_FS_CATALOG . 'includes/functions/functions_strings.php';
        require_once DIR_FS_CATALOG . 'includes/functions/html_output.php';
        defined('SEARCH_ENGINE_FRIENDLY_URLS') || define('SEARCH_ENGINE_FRIENDLY_URLS', 'false');
        defined('DIR_WS_TEMPLATE_ICONS') || define('DIR_WS_TEMPLATE_ICONS', DIR_WS_TEMPLATES . 'template_default/images/icons/');
        $GLOBALS['session_started'] = false;
        $GLOBALS['http_domain'] = zen_get_top_level_domain(HTTP_SERVER);

        foreach (require DIR_FS_CATALOG . 'includes/languages/lang.english.php' as $key => $text) {
            if (!defined($key)) {
                define($key, $text);
            }
        }
    }

    public static function musicIndexFilterProvider(): array
    {
        return [
            'music genre' => ['music_genre_filter.php', 'All Music Genres'],
            'record company' => ['record_company_filter.php', 'All Record Companies'],
        ];
    }

    #[DataProvider('musicIndexFilterProvider')]
    public function testUnfilteredDropdownLeadsWithAnAllEntry(string $filterFile, string $expectedText): void
    {
        $this->assertSame(
            [
                ['id' => '', 'text' => $expectedText],
                ['id' => '1', 'text' => 'Ambient'],
                ['id' => '2', 'text' => 'Bluegrass'],
            ],
            $this->buildFilterOptions($filterFile)
        );
    }

    /**
     * The index filters are procedural includes that run in the calling page's scope, so
     * the page variables they expect have to be local to the including method and the
     * services they reach for as bare globals have to be pulled in alongside them.
     */
    private function buildFilterOptions(string $filterFile): array
    {
        global $db, $zco_notifier;

        // No filter GET params: the dropdown is the unfiltered "all" listing.
        $_GET = [];
        $_SESSION['languages_id'] = 1;

        $db = $this->filterListStub();
        $current_category_id = 1;
        // Non-empty, so the filter has no need of the listing sort-order module.
        $default_sort_order = ' ORDER BY p.products_sort_order';

        require DIR_FS_CATALOG . 'includes/index_filters/' . $filterFile;

        return $options ?? [];
    }

    /**
     * A category whose products carry two different genres/record companies, which is
     * what makes the filter worth drawing at all.
     */
    private function filterListStub(): \queryFactory
    {
        $filterList = new \queryFactoryResult(null);
        $filterList->is_cached = true;
        $filterList->result = [
            ['id' => '1', 'name' => 'Ambient'],
            ['id' => '2', 'name' => 'Bluegrass'],
        ];

        $db = $this->createStub(\queryFactory::class);
        $db->method('Execute')->willReturn($filterList);

        return $db;
    }
}
