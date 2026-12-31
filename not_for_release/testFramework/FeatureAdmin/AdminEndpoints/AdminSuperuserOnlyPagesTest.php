<?php

declare(strict_types=1);

/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

namespace Tests\FeatureAdmin\AdminEndpoints;

use Tests\Support\Database\TestDb;
use Tests\Support\InProcess\FeatureResponse;
use Tests\Support\zcInProcessFeatureTestCaseAdmin;

/**
 * The SQL patch tool and the define pages editor let their user make themselves a superuser, so they are refused to
 * every other user, even one whose profile was granted them before they became superuser-only.
 */
#[\PHPUnit\Framework\Attributes\Group('parallel-candidate')]
class AdminSuperuserOnlyPagesTest extends zcInProcessFeatureTestCaseAdmin
{
    protected $runTestInSeparateProcess = true;
    protected $preserveGlobalState = false;

    private const PROFILE_NAME = 'ZC test superuser-only pages';
    private const LIMITED_NAME = 'limitedtools';
    private const PASSWORD = 'password1';
    private const SUPERUSER_ONLY_PAGES = ['sqlPatch' => 'sqlpatch', 'definePagesEditor' => 'define_pages_editor'];

    public function setUp(): void
    {
        parent::setUp();
        $this->removeFixtures();
        $this->completeInitialAdminSetup();
        $this->removeFixtures();

        // grants made before these pages became superuser-only, plus one ordinary page
        $profileId = TestDb::insert('admin_profiles', ['profile_name' => self::PROFILE_NAME]);
        foreach (['sqlPatch', 'definePagesEditor', 'countries'] as $pageKey) {
            TestDb::insert('admin_pages_to_profiles', ['profile_id' => $profileId, 'page_key' => $pageKey]);
        }
        $now = date('Y-m-d H:i:s');
        TestDb::insert('admin', [
            'admin_name' => self::LIMITED_NAME,
            'admin_email' => self::LIMITED_NAME . '@example.com',
            'admin_profile' => $profileId,
            'admin_pass' => password_hash(self::PASSWORD, PASSWORD_DEFAULT),
            'last_modified' => $now,
            'last_login_date' => $now,
            'pwd_last_change_date' => $now,
        ]);
    }

    public function tearDown(): void
    {
        $this->removeFixtures();
        parent::tearDown();
    }

    public function testLimitedUserIsRefusedSuperuserOnlyPages(): void
    {
        $this->loginAsLimitedUser();

        foreach (self::SUPERUSER_ONLY_PAGES as $cmd) {
            $this->getAdmin('/admin/index.php?cmd=' . $cmd)->assertRedirect('cmd=denied');
        }

        // an ordinary page granted to the same profile still opens
        $this->getAdmin('/admin/index.php?cmd=countries')->assertOk();
    }

    /**
     * On a case-insensitive filesystem these run the lowercase page, so they are refused everywhere.
     */
    public function testLimitedUserIsRefusedSuperuserOnlyPagesWhateverTheCase(): void
    {
        $this->loginAsLimitedUser();

        foreach (['sqlPatch', 'SQLPATCH', 'Define_Pages_Editor'] as $cmd) {
            $this->getAdmin('/admin/index.php?cmd=' . $cmd)->assertRedirect('cmd=denied');
        }
    }

    public function testLimitedUserCannotRunSqlPatch(): void
    {
        $this->loginAsLimitedUser();
        $token = $this->getAdmin('/admin/index.php?cmd=admin_account')->securityToken();
        $this->assertNotNull($token, 'The admin account page did not render a security token.');

        $this->postAdmin('/admin/index.php?cmd=sqlpatch&action=execute', [
            'securityToken' => $token,
            'query_string' => 'UPDATE admin SET admin_profile = 1 WHERE admin_name = \'' . self::LIMITED_NAME . '\';',
        ])->assertRedirect('cmd=denied');

        $profile = TestDb::selectValue('SELECT admin_profile FROM admin WHERE admin_name = :name', [':name' => self::LIMITED_NAME]);
        $this->assertNotSame(1, (int) $profile, 'The SQL patch ran.');
    }

    public function testLimitedUserMenuOmitsSuperuserOnlyPages(): void
    {
        $this->loginAsLimitedUser();

        $html = $this->getAdmin('/admin/index.php?cmd=countries')->assertOk()->content;
        foreach (self::SUPERUSER_ONLY_PAGES as $cmd) {
            $this->assertStringNotContainsString('cmd=' . $cmd, $html, 'The menu linked to ' . $cmd . '.');
        }
    }

    public function testSuperuserCanOpenSuperuserOnlyPages(): void
    {
        foreach (self::SUPERUSER_ONLY_PAGES as $cmd) {
            $response = $this->getAdmin('/admin/index.php?cmd=' . $cmd);
            $this->assertFalse(
                $response->isRedirect() && str_contains((string) $response->redirectLocation(), 'cmd=denied'),
                'The superuser was refused ' . $cmd . '.'
            );
        }
    }

    private function loginAsLimitedUser(): FeatureResponse
    {
        // drop the superuser session that completeInitialAdminSetup() left behind
        $this->getAdmin('/admin/index.php?cmd=logoff');

        return $this->submitAdminLogin(['admin_name' => self::LIMITED_NAME, 'admin_pass' => self::PASSWORD]);
    }

    private function removeFixtures(): void
    {
        $pdo = TestDb::pdo();
        $pdo->exec("DELETE FROM admin WHERE admin_name = '" . self::LIMITED_NAME . "'");
        $pdo->exec("DELETE FROM admin_pages_to_profiles WHERE profile_id IN (SELECT profile_id FROM admin_profiles WHERE profile_name = '" . self::PROFILE_NAME . "')");
        $pdo->exec("DELETE FROM admin_profiles WHERE profile_name = '" . self::PROFILE_NAME . "'");
    }
}
