<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

declare(strict_types=1);

namespace Tests\FeatureStore\StoreEndpoints;

use Tests\Support\Database\TestDb;
use Tests\Support\zcInProcessFeatureTestCaseStore;

/**
 * A banner with a link shows its title in the link's aria-label attribute. The title must be escaped there,
 * so it cannot add attributes such as event handlers to the storefront link.
 */
#[\PHPUnit\Framework\Attributes\Group('parallel-candidate')]
class BannerTitleEscapingTest extends zcInProcessFeatureTestCaseStore
{
    protected $runTestInSeparateProcess = true;
    protected $preserveGlobalState = false;

    private const GROUP = 'zctestgroup';
    private const TITLE = 'x" onmouseover="alert(1)';

    private string $originalGroupSetting = '';

    public function setUp(): void
    {
        parent::setUp();
        $this->removeFixtures();
        $this->originalGroupSetting = $this->getConfigurationSetting('SHOW_BANNERS_GROUP_SET1');
        TestDb::insert(TABLE_BANNERS, [
            'banners_title' => self::TITLE,
            'banners_url' => 'https://www.example.com/',
            'banners_image' => 'banners/125zen_logo.gif',
            'banners_group' => self::GROUP,
            'date_added' => date('Y-m-d H:i:s'),
            'status' => 1,
        ]);
        $this->setConfiguration('SHOW_BANNERS_GROUP_SET1', self::GROUP);
    }

    public function tearDown(): void
    {
        $this->setConfiguration('SHOW_BANNERS_GROUP_SET1', $this->originalGroupSetting);
        $this->removeFixtures();
        parent::tearDown();
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function testLinkedBannerTitleCannotAddAttributes(): void
    {
        $content = $this->get('/index.php')->assertOk()->content;

        $this->assertStringContainsString('aria-label="' . htmlspecialchars(self::TITLE, ENT_COMPAT) . '"', $content, 'The banner title was not escaped inside aria-label.');
        $this->assertStringNotContainsString(' onmouseover="alert(1)"', $content, 'The banner title added an event handler to the link.');
    }

    private function removeFixtures(): void
    {
        $ids = TestDb::pdo()->prepare('SELECT banners_id FROM ' . TABLE_BANNERS . ' WHERE banners_group = :group');
        $ids->execute([':group' => self::GROUP]);
        foreach ($ids->fetchAll(\PDO::FETCH_COLUMN) as $id) {
            TestDb::pdo()->exec('DELETE FROM ' . TABLE_BANNERS_HISTORY . ' WHERE banners_id = ' . (int)$id);
            TestDb::pdo()->exec('DELETE FROM ' . TABLE_BANNERS . ' WHERE banners_id = ' . (int)$id);
        }
    }
}
