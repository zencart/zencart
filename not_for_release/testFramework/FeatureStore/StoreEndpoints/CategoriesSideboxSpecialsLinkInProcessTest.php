<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

namespace Tests\FeatureStore\StoreEndpoints;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DomCrawler\Crawler;
use Tests\Support\Database\TestDb;
use Tests\Support\zcInProcessFeatureTestCaseStore;

#[Group('parallel-candidate')]
class CategoriesSideboxSpecialsLinkInProcessTest extends zcInProcessFeatureTestCaseStore
{
    #[DataProvider('sideboxTemplateProvider')]
    public function testSpecialsLinkIsShownWhileASpecialIsActive(string $templateDir): void
    {
        $this->selectTemplate($templateDir);
        TestDb::update('specials', ['status' => 1], '1 = 1');

        $this->assertStringContainsString(
            'main_page=specials',
            $this->categoriesSideboxLinks(),
            'The categories sidebox must link to Specials while the store has an active special.'
        );
    }

    #[DataProvider('sideboxTemplateProvider')]
    public function testSpecialsLinkIsHiddenWhileNoSpecialIsActive(string $templateDir): void
    {
        $this->selectTemplate($templateDir);
        TestDb::update('specials', ['status' => 0], '1 = 1');

        $this->assertStringNotContainsString(
            'main_page=specials',
            $this->categoriesSideboxLinks(),
            'The categories sidebox must not link to Specials while the store has no active special.'
        );
    }

    public static function sideboxTemplateProvider(): array
    {
        return [
            'responsive_classic' => ['responsive_classic'],
            'template_default' => ['template_default'],
        ];
    }

    private function selectTemplate(string $templateDir): void
    {
        TestDb::update('template_select', ['template_dir' => $templateDir], '1 = 1');
    }

    /**
     * The hrefs of the link block that the categories sidebox appends below the category tree
     * (Specials, New Products, Featured Products, Featured Categories, All Products).
     */
    private function categoriesSideboxLinks(): string
    {
        $links = (new Crawler($this->getMainPage('index')->assertOk()->content))
            ->filter('#categoriesContent a.category-links')
            ->each(static fn (Crawler $link): string => (string) $link->attr('href'));

        return implode("\n", $links);
    }
}
