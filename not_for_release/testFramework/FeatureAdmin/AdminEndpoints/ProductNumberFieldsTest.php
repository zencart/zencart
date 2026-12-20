<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

namespace Tests\FeatureAdmin\AdminEndpoints;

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

    public function testDownloadsManagerSavesBlankLimitsAsZero(): void
    {
        $this->completeInitialAdminSetup();
        $id = (int)TestDb::selectValue('SELECT MIN(products_attributes_id) FROM products_attributes_download');

        $page = $this->getAdmin('/admin/index.php?cmd=downloads_manager&page=1&padID=' . $id . '&action=edit')->assertOk();
        $this->submitAdminForm($page, 'products_downloads_edit', [
            'products_attributes_maxdays' => '',
            'products_attributes_maxcount' => '',
        ])->assertOk();

        $this->assertEquals(
            ['products_attributes_maxdays' => 0, 'products_attributes_maxcount' => 0],
            TestDb::selectOne(
                'SELECT products_attributes_maxdays, products_attributes_maxcount FROM products_attributes_download WHERE products_attributes_id = :id',
                [':id' => $id]
            )
        );
    }

    public function testOptionNameManagerSavesBlankTextSizesAsTheDefault(): void
    {
        $this->assertOptionSizesAfterSaving(['length' => '', 'size' => ''], ['length' => 32, 'size' => 32]);
    }

    public function testOptionNameManagerSavesEnteredTextSizes(): void
    {
        $this->assertOptionSizesAfterSaving(['length' => '120', 'size' => '45'], ['length' => 120, 'size' => 45]);
    }

    private function assertOptionSizesAfterSaving(array $entered, array $expected): void
    {
        $this->completeInitialAdminSetup();
        $option = TestDb::selectOne(
            "SELECT products_options_id, language_id FROM products_options WHERE products_options_name = 'Line 1' LIMIT 1"
        );
        $id = (int)$option['products_options_id'];
        $language = (int)$option['language_id'];

        $page = $this->getAdmin('/admin/index.php?cmd=options_name_manager&page=1&action=update_option&option_id=' . $id)->assertOk();
        $fields = array_merge($page->formDefaults('option'), [
            'products_options_length[' . $language . ']' => $entered['length'],
            'products_options_size[' . $language . ']' => $entered['size'],
        ]);
        // As a browser submission would, turn names such as "products_options_size[1]" into arrays.
        parse_str(http_build_query($fields), $data);
        $this->postAdmin('/admin/index.php?cmd=options_name_manager&page=1&action=update_option_name', $data)->assertRedirect();

        $this->assertEquals(
            $expected,
            TestDb::selectOne(
                'SELECT products_options_length AS length, products_options_size AS size FROM products_options WHERE products_options_id = :id AND language_id = :language',
                [':id' => $id, ':language' => $language]
            )
        );
    }
}
