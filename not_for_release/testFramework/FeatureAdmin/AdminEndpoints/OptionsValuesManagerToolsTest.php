<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

namespace Tests\FeatureAdmin\AdminEndpoints;

use PHPUnit\Framework\Attributes\Group;
use Tests\Support\Database\TestDb;
use Tests\Support\Traits\LogFileConcerns;
use Tests\Support\zcInProcessFeatureTestCaseAdmin;

#[Group('parallel-candidate')]
class OptionsValuesManagerToolsTest extends zcInProcessFeatureTestCaseAdmin
{
    use LogFileConcerns;

    protected $runTestInSeparateProcess = true;
    protected $preserveGlobalState = false;

    private const COLOR_OPTION_ID = 1;
    private const PURPLE_VALUE_ID = 27;

    public function testCopyFromAProductKeepsTheAttributeImage(): void
    {
        $this->completeInitialAdminSetup();
        $source = TestDb::selectOne(
            'SELECT products_id, attributes_image FROM products_attributes WHERE options_id = :option AND options_values_id = :value',
            [':option' => self::COLOR_OPTION_ID, ':value' => self::PURPLE_VALUE_ID]
        );
        $this->assertNotSame('', $source['attributes_image']);

        $this->runTool('copy_options_values_one_to_another_options_id', [
            'options_id_from' => self::COLOR_OPTION_ID,
            'options_values_values_id_from' => self::PURPLE_VALUE_ID,
            'copy_from_products_id' => $source['products_id'],
            'options_id_to' => self::COLOR_OPTION_ID,
            'copy_to_categories_id' => '',
            'copy_attributes' => 'copy_attributes_ignore',
        ]);

        $this->assertSame(
            [$source['attributes_image'] => $this->countProductsWithColor()],
            $this->countImages(self::PURPLE_VALUE_ID)
        );
    }

    public function testCopyWithoutAProductAddsAttributesWithNoDefaults(): void
    {
        $this->completeInitialAdminSetup();
        $valueId = $this->createColor('Teal');

        $this->runTool('copy_options_values_one_to_another_options_id', [
            'options_id_from' => self::COLOR_OPTION_ID,
            'options_values_values_id_from' => $valueId,
            'copy_from_products_id' => '',
            'options_id_to' => self::COLOR_OPTION_ID,
            'copy_to_categories_id' => '',
            'copy_attributes' => 'copy_attributes_ignore',
        ]);

        $this->assertSame(['' => $this->countProductsWithColor()], $this->countImages($valueId));
        $logs = implode('', array_map('file_get_contents', $this->logFilesExists()));
        $this->assertStringNotContainsString('Undefined variable $attributes_', $logs);
    }

    public function testDeletingAValueThatNoProductUsesDoesNotCrash(): void
    {
        $this->completeInitialAdminSetup();
        $before = $this->countProductsWithColor();

        $this->runTool('delete_options_values_of_option_name', [
            'options_id_from' => self::COLOR_OPTION_ID,
            'options_values_values_id_from' => $this->createColor('Maroon'),
            'copy_to_categories_id' => '',
        ]);

        $this->assertSame($before, $this->countProductsWithColor());
    }

    private function runTool(string $action, array $data): void
    {
        $page = $this->visitAdminCommand('options_values_manager')->assertOk();

        $this->postAdmin(
            '/admin/index.php?cmd=options_values_manager&action=' . $action,
            array_merge(['securityToken' => $page->securityToken()], $data)
        )->assertOk();
    }

    private function createColor(string $name): int
    {
        $valueId = 1 + (int)TestDb::selectValue('SELECT MAX(products_options_values_id) FROM products_options_values');
        TestDb::insert('products_options_values', [
            'products_options_values_id' => $valueId,
            'language_id' => 1,
            'products_options_values_name' => $name,
        ]);
        TestDb::insert('products_options_values_to_products_options', [
            'products_options_id' => self::COLOR_OPTION_ID,
            'products_options_values_id' => $valueId,
        ]);

        return $valueId;
    }

    private function countProductsWithColor(): int
    {
        return (int)TestDb::selectValue(
            'SELECT COUNT(DISTINCT products_id) FROM products_attributes WHERE options_id = :option',
            [':option' => self::COLOR_OPTION_ID]
        );
    }

    private function countImages(int $valueId): array
    {
        $statement = TestDb::pdo()->prepare(
            'SELECT attributes_image, COUNT(*) AS products FROM products_attributes WHERE options_id = :option AND options_values_id = :value GROUP BY attributes_image'
        );
        $statement->execute([':option' => self::COLOR_OPTION_ID, ':value' => $valueId]);

        return array_map('intval', array_column($statement->fetchAll(), 'products', 'attributes_image'));
    }
}
