<?php

declare(strict_types=1);

/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

namespace Tests\FeatureStore\StoreEndpoints;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\Database\TestDb;
use Tests\Support\zcInProcessFeatureTestCaseStore;

/**
 * The Featured Categories page lists its categories, whether or not each has an image. The picture itself is
 * not checked: this test harness replaces zen_image() with a stub.
 */
#[Group('parallel-candidate')]
class FeaturedCategoriesMissingImageInProcessTest extends zcInProcessFeatureTestCaseStore
{
    protected $runTestInSeparateProcess = true;
    protected $preserveGlobalState = false;

    // Featured in the demo store.
    private const CATEGORY_ID = 34;

    private string $originalImage;

    public function setUp(): void
    {
        parent::setUp();
        $this->originalImage = (string)TestDb::selectValue(
            'SELECT categories_image FROM categories WHERE categories_id = :id',
            [':id' => self::CATEGORY_ID]
        );
    }

    protected function tearDown(): void
    {
        $this->setCategoryImage($this->originalImage);
        parent::tearDown();
    }

    #[DataProvider('missingImages')]
    public function testCategoryWithoutAnImageIsStillListed(string $image): void
    {
        $this->setCategoryImage($image);
        $name = (string)TestDb::selectValue(
            'SELECT categories_name FROM categories_description WHERE categories_id = :id AND language_id = 1',
            [':id' => self::CATEGORY_ID]
        );
        $this->assertNotSame('', $name);

        $this->getMainPage('featured_categories')
            ->assertOk()
            ->assertSee('<div class="categoryName">' . $name . '</div>');
    }

    public static function missingImages(): array
    {
        return [
            'no image set' => [''],
            'image file does not exist' => ['categories/no_such_file.gif'],
        ];
    }

    private function setCategoryImage(string $image): void
    {
        TestDb::update('categories', ['categories_image' => $image], 'categories_id = :id', [':id' => self::CATEGORY_ID]);
    }
}
