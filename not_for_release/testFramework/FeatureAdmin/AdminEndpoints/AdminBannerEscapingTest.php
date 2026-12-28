<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

declare(strict_types=1);

namespace Tests\FeatureAdmin\AdminEndpoints;

use Tests\Support\Database\TestDb;
use Tests\Support\zcInProcessFeatureTestCaseAdmin;

/**
 * Banner titles reach the database through a filter that only removes a few known patterns, so every
 * admin page that shows a title must escape it. The banner group is escaped too, in case strict
 * sanitization is turned off, and must not break the SQL that looks up its display positions.
 */
#[\PHPUnit\Framework\Attributes\Group('parallel-candidate')]
class AdminBannerEscapingTest extends zcInProcessFeatureTestCaseAdmin
{
    protected $runTestInSeparateProcess = true;
    protected $preserveGlobalState = false;

    // passes the admin request filter for banner titles, which does not know "ontoggle"; the leading
    // </title> lets it escape the popup page's <title> element
    private const TITLE = '</title><details open ontoggle=alert(1)>T';
    private const TITLE_ESCAPED = '&lt;/title&gt;&lt;details open ontoggle=alert(1)&gt;T';
    private const GROUP = '<b>zctest</b>';
    private const GROUP_ESCAPED = '&lt;b&gt;zctest&lt;/b&gt;';
    private const QUOTE_GROUP = 'zc"test\\';

    private int $bannerId;
    private int $quoteBannerId;

    public function setUp(): void
    {
        parent::setUp();
        $this->removeFixtures();
        $this->bannerId = $this->insertBanner(self::TITLE, self::GROUP);
        $this->quoteBannerId = $this->insertBanner('Quote group banner', self::QUOTE_GROUP);
    }

    public function tearDown(): void
    {
        $this->removeFixtures();
        parent::tearDown();
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function testBannerManagerEscapesTitleAndGroup(): void
    {
        $this->completeInitialAdminSetup();

        foreach (['banner_manager&page=1&bID=' . $this->bannerId, 'banner_manager&page=1&bID=' . $this->bannerId . '&action=del'] as $page) {
            $content = $this->getAdminPage($page);
            $this->assertStringContainsString(self::TITLE_ESCAPED, $content, $page);
            $this->assertNoInjectedElement($content, $page);
        }

        $content = $this->getAdminPage('banner_manager&page=1');
        $this->assertStringContainsString(self::GROUP_ESCAPED, $content);
        $this->assertStringNotContainsString(self::GROUP, $content);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function testBannerStatisticsEscapesTitle(): void
    {
        $this->completeInitialAdminSetup();

        foreach (['', '&type=monthly', '&type=yearly'] as $type) {
            $content = $this->getAdminPage('banner_statistics&page=1&bID=' . $this->bannerId . $type);
            $this->assertStringContainsString(self::TITLE_ESCAPED, $content, "type '$type'");
            $this->assertNoInjectedElement($content, "type '$type'");
        }
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function testBannerPopupEscapesTitle(): void
    {
        $this->completeInitialAdminSetup();

        $content = $this->getAdminPage('popup_image&banner=' . $this->bannerId);

        $this->assertStringContainsString('<title>' . self::TITLE_ESCAPED . '</title>', $content);
        $this->assertNoInjectedElement($content, 'popup');
    }

    /**
     * The banner list looks up each group's display positions with the group name inside a SQL string.
     */
    #[\PHPUnit\Framework\Attributes\Test]
    public function testBannerListSurvivesGroupWithQuoteAndBackslash(): void
    {
        $this->completeInitialAdminSetup();

        $content = $this->getAdminPage('banner_manager&page=1');

        $this->assertContains($this->quoteBannerId, $this->statusLinkTargets($content), 'The banner list stopped at the banner whose group has a quote.');
    }

    private function getAdminPage(string $page): string
    {
        return $this->getAdmin('/admin/index.php?cmd=' . $page)->assertOk()->content;
    }

    private function assertNoInjectedElement(string $content, string $message): void
    {
        $this->assertStringNotContainsString('<details', $content, "The banner title was rendered as markup: $message");
    }

    /**
     * @return int[] ids of the banners whose status link was rendered, which happens after the position lookup
     */
    private function statusLinkTargets(string $content): array
    {
        $targets = [];
        preg_match_all('/href="([^"]+)"/', $content, $links);
        foreach ($links[1] as $href) {
            parse_str((string)parse_url(html_entity_decode($href), PHP_URL_QUERY), $query);
            if (($query['action'] ?? '') === 'setflag' && isset($query['bID'])) {
                $targets[] = (int)$query['bID'];
            }
        }

        return $targets;
    }

    private function insertBanner(string $title, string $group): int
    {
        return TestDb::insert(TABLE_BANNERS, [
            'banners_title' => $title,
            'banners_url' => '',
            'banners_image' => 'banners/125zen_logo.gif',
            'banners_group' => $group,
            'date_added' => date('Y-m-d H:i:s'),
            'status' => 1,
        ]);
    }

    private function removeFixtures(): void
    {
        $ids = TestDb::pdo()->prepare('SELECT banners_id FROM ' . TABLE_BANNERS . ' WHERE banners_group IN (:group, :quote_group)');
        $ids->execute([':group' => self::GROUP, ':quote_group' => self::QUOTE_GROUP]);
        foreach ($ids->fetchAll(\PDO::FETCH_COLUMN) as $id) {
            TestDb::pdo()->exec('DELETE FROM ' . TABLE_BANNERS_HISTORY . ' WHERE banners_id = ' . (int)$id);
            TestDb::pdo()->exec('DELETE FROM ' . TABLE_BANNERS . ' WHERE banners_id = ' . (int)$id);
        }
    }
}
