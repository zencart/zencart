<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

declare(strict_types=1);

namespace Tests\FeatureStore\StoreEndpoints;

use Tests\Support\zcFeatureTestCaseStore;

/**
 * The alphabetical filter of the search results is a character code. Whatever character it stands for, the
 * search page has to build a valid query and show its results.
 */
class AlphaFilterTest extends zcFeatureTestCaseStore
{
    /**
     * @dataProvider characterCodes
     */
    public function testSearchWithAnyFilterCharacterShowsThePage(int $code): void
    {
        $this->browser->request('GET', HTTP_SERVER . '/index.php?main_page=search_result&keyword=a&search_in_description=1&alpha_filter_id=' . $code);

        $this->assertSame(200, $this->browser->getResponse()->getStatusCode());
        $content = (string)$this->browser->getResponse()->getContent();
        $this->assertStringNotContainsString('System Setup Required', $content);
        $this->assertStringNotContainsString('1064', $content);
    }

    public static function characterCodes(): array
    {
        return [
            'letter' => [65],
            'single quote' => [39],
            'backslash' => [92],
            'double quote' => [34],
        ];
    }
}
