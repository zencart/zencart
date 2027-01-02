<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

namespace Tests\FeatureStore\StoreEndpoints;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\zcInProcessFeatureTestCaseStore;

/**
 * A malformed ?sort= value such as "01a" contains a valid "1a" but starts with "0".
 * The unanchored /[1-8][ad]/ check accepted it, so the listing read $column_list[-1]
 * and logged an "Undefined array key -1" warning. It must fall back to the default sort.
 */
#[Group('parallel-candidate')]
#[RunTestsInSeparateProcesses]
class ListingSortParameterInProcessTest extends zcInProcessFeatureTestCaseStore
{
    public static function malformedSortUris(): array
    {
        return [
            'category listing' => ['/index.php?main_page=index&cPath=1_4&sort=01a', 'Matrox G200 MMS'],
            'search results' => ['/index.php?main_page=search_result&keyword=Matrox&search_in_description=1&sort=01a', 'Matrox G200 MMS'],
        ];
    }

    #[DataProvider('malformedSortUris')]
    public function testMalformedSortFallsBackToDefaultWithoutWarnings(string $uri, string $expectedProduct): void
    {
        self::removeLogFiles();

        $this->get($uri)
            ->assertOk()
            ->assertSee($expectedProduct);

        foreach (glob(zc_test_config_log_directory(ROOTCWD) . '/myDEBUG*') ?: [] as $logFile) {
            $this->assertStringNotContainsString(
                'Undefined array key -1',
                (string)file_get_contents($logFile),
                'A malformed sort parameter logged an undefined-key warning.'
            );
        }
    }
}
