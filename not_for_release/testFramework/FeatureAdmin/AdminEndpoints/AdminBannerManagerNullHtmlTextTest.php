<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

namespace Tests\FeatureAdmin\AdminEndpoints;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\Database\TestDb;
use Tests\Support\zcInProcessFeatureTestCaseAdmin;

/**
 * Regression test for #8118: editing a banner whose banners_html_text is NULL
 * must not pass null to htmlspecialchars() (deprecated since PHP 8.1).
 */
#[Group('parallel-candidate')]
#[RunTestsInSeparateProcesses]
class AdminBannerManagerNullHtmlTextTest extends zcInProcessFeatureTestCaseAdmin
{
    public function testEditingBannerWithNullHtmlTextLogsNoDeprecation(): void
    {
        $this->completeInitialAdminSetup();

        $bannerId = TestDb::insert('banners', [
            'banners_title' => 'Null Html Banner',
            'banners_url' => '',
            'banners_image' => '',
            'banners_group' => 'Wide-Banners',
            'banners_html_text' => null,
            'date_added' => '2026-01-01 00:00:00',
            'status' => 1,
        ]);

        $this->assertGreaterThan(0, $bannerId);
        $this->assertNull(TestDb::selectValue(
            'SELECT banners_html_text FROM banners WHERE banners_id = :banners_id',
            [':banners_id' => $bannerId]
        ));

        self::removeLogFiles();

        $this->getAdmin('/admin/index.php?cmd=banner_manager&page=1&bID=' . $bannerId . '&action=new')
            ->assertOk()
            ->assertSee('Null Html Banner');

        // Only look for the #8118 deprecation, so that unrelated warnings (e.g. the
        // TinyMCE release check failing on a host without network access) don't fail the test.
        foreach (glob(zc_test_config_log_directory(ROOTCWD) . '/myDEBUG-adm*') ?: [] as $logFile) {
            $this->assertStringNotContainsString(
                'htmlspecialchars(): Passing null',
                (string)file_get_contents($logFile),
                'Editing a banner with NULL banners_html_text logged a deprecation.'
            );
        }
    }
}
