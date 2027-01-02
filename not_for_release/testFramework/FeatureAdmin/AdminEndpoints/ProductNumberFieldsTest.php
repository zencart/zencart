<?php

declare(strict_types=1);

/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

namespace Tests\FeatureAdmin\AdminEndpoints;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\Database\TestDb;
use Tests\Support\zcInProcessFeatureTestCaseAdmin;

/**
 * Number boxes that are left blank must not reach MySQL as '', which strict mode rejects for an integer column.
 */
#[Group('parallel-candidate')]
class ProductNumberFieldsTest extends zcInProcessFeatureTestCaseAdmin
{
    protected $runTestInSeparateProcess = true;
    protected $preserveGlobalState = false;

    /**
     * The store's defaults are 7 days and 5 downloads.
     */
    #[DataProvider('downloadLimits')]
    public function testDownloadsManagerSavesTheLimits(string $days, string $count, array $expected): void
    {
        $this->completeInitialAdminSetup();
        $id = (int)TestDb::selectValue('SELECT MIN(products_attributes_id) FROM products_attributes_download');
        TestDb::update(
            'products_attributes_download',
            ['products_attributes_maxdays' => 2, 'products_attributes_maxcount' => 3],
            'products_attributes_id = :id',
            [':id' => $id]
        );

        $page = $this->getAdmin('/admin/index.php?cmd=downloads_manager&page=1&padID=' . $id . '&action=edit')->assertOk();
        $this->submitAdminForm($page, 'products_downloads_edit', [
            'products_attributes_maxdays' => $days,
            'products_attributes_maxcount' => $count,
        ])->assertOk();

        $this->assertEquals(
            $expected,
            TestDb::selectOne(
                'SELECT products_attributes_maxdays AS days, products_attributes_maxcount AS count FROM products_attributes_download WHERE products_attributes_id = :id',
                [':id' => $id]
            )
        );
    }

    public static function downloadLimits(): array
    {
        return [
            'both blank' => ['', '', ['days' => 7, 'count' => 5]],
            'blank count' => ['30', '', ['days' => 30, 'count' => 5]],
            'entered, with 0 for no expiry' => ['0', '9', ['days' => 0, 'count' => 9]],
        ];
    }

    #[DataProvider('optionNumbers')]
    public function testOptionNameManagerSavesTheNumbers(array $entered, array $expected): void
    {
        $this->completeInitialAdminSetup();
        $option = TestDb::selectOne(
            "SELECT products_options_id, language_id FROM products_options WHERE products_options_name = 'Line 1' LIMIT 1"
        );
        $id = (int)$option['products_options_id'];
        $language = (int)$option['language_id'];

        $page = $this->getAdmin('/admin/index.php?cmd=options_name_manager&page=1&action=update_option&option_id=' . $id)->assertOk();
        $fields = $page->formDefaults('option');
        foreach ($entered as $name => $value) {
            $fields[$name . '[' . $language . ']'] = $value;
        }
        // As a browser submission would, turn names such as "products_options_size[1]" into arrays.
        parse_str(http_build_query($fields), $data);
        $this->postAdmin('/admin/index.php?cmd=options_name_manager&page=1&action=update_option_name', $data)->assertRedirect();

        $this->assertEquals(
            $expected,
            TestDb::selectOne(
                'SELECT products_options_length, products_options_size, products_options_comment_position FROM products_options WHERE products_options_id = :id AND language_id = :language',
                [':id' => $id, ':language' => $language]
            )
        );
    }

    public static function optionNumbers(): array
    {
        return [
            'blank' => [
                ['products_options_length' => '', 'products_options_size' => '', 'products_options_comment_position' => ''],
                ['products_options_length' => 32, 'products_options_size' => 32, 'products_options_comment_position' => 0],
            ],
            'entered' => [
                ['products_options_length' => '120', 'products_options_size' => '45', 'products_options_comment_position' => '1'],
                ['products_options_length' => 120, 'products_options_size' => 45, 'products_options_comment_position' => 1],
            ],
        ];
    }
}
