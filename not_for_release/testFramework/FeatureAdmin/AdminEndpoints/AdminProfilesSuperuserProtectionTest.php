<?php

declare(strict_types=1);

/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

namespace Tests\FeatureAdmin\AdminEndpoints;

use Tests\Support\Database\TestDb;
use Tests\Support\zcInProcessFeatureTestCaseAdmin;

/**
 * Editing profiles lets a user grant any page, so the admin profiles page is open only to superusers, and the users
 * and profiles pages can never be granted to a profile.
 */
#[\PHPUnit\Framework\Attributes\Group('parallel-candidate')]
class AdminProfilesSuperuserProtectionTest extends zcInProcessFeatureTestCaseAdmin
{
    protected $runTestInSeparateProcess = true;
    protected $preserveGlobalState = false;

    private const PROFILE_NAME = 'ZC test profiles page only';
    private const NEW_PROFILE_NAME = 'ZC test new profile';
    private const LIMITED_NAME = 'limitedprofiles';
    private const PASSWORD = 'password1';

    private int $profileId;

    public function setUp(): void
    {
        parent::setUp();
        $this->removeFixtures();
        $this->completeInitialAdminSetup();

        $this->profileId = TestDb::insert('admin_profiles', ['profile_name' => self::PROFILE_NAME]);
        TestDb::insert('admin_pages_to_profiles', ['profile_id' => $this->profileId, 'page_key' => 'profiles']);
        $now = date('Y-m-d H:i:s');
        TestDb::insert('admin', [
            'admin_name' => self::LIMITED_NAME,
            'admin_email' => self::LIMITED_NAME . '@example.com',
            'admin_profile' => $this->profileId,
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

    public function testLimitedUserCannotOpenProfilesPage(): void
    {
        $this->loginAsLimitedUser();

        foreach (['', '&action=add', '&action=edit&profile=' . $this->profileId] as $query) {
            $this->getAdmin('/admin/index.php?cmd=profiles' . $query)->assertRedirect('cmd=denied');
        }
    }

    public function testLimitedUserCannotGrantPagesToOwnProfile(): void
    {
        $this->loginAsLimitedUser();

        $this->postProfiles(['action' => 'update', 'profile' => $this->profileId, 'p' => ['profiles', 'sqlPatch', 'users']])
            ->assertRedirect('cmd=denied');

        $this->assertSame(['profiles'], $this->pagesForProfile($this->profileId), 'The user changed their own profile.');
    }

    public function testLimitedUserCannotCreateProfile(): void
    {
        $this->loginAsLimitedUser();

        $this->postProfiles(['action' => 'insert', 'name' => self::NEW_PROFILE_NAME, 'p' => ['sqlPatch']])
            ->assertRedirect('cmd=denied');

        $this->assertNull($this->profileByName(self::NEW_PROFILE_NAME), 'A profile was created.');
    }

    public function testSuperuserCannotGrantSuperuserOnlyPages(): void
    {
        $page = $this->getAdmin('/admin/index.php?cmd=profiles&action=edit&profile=' . $this->profileId)->assertOk();
        preg_match_all('/<input\b[^>]*name="p\[\]"[^>]*>/i', $page->content, $boxes);
        $offered = [];
        foreach ($boxes[0] as $box) {
            if (preg_match('/value="([^"]*)"/', $box, $value) === 1) {
                $offered[] = $value[1];
            }
        }
        $this->assertNotEmpty($offered, 'The profile editor offered no pages.');
        $this->assertContains('countries', $offered);
        foreach (['users', 'profiles', 'sqlPatch', 'definePagesEditor'] as $pageKey) {
            $this->assertNotContains($pageKey, $offered);
        }

        $this->postProfiles(['action' => 'update', 'profile' => $this->profileId, 'p' => ['users', 'profiles', 'sqlPatch', 'definePagesEditor', 'countries']]);
        $this->assertSame(['countries'], $this->pagesForProfile($this->profileId));
    }

    private function loginAsLimitedUser(): void
    {
        // drop the superuser session that completeInitialAdminSetup() left behind
        $this->getAdmin('/admin/index.php?cmd=logoff');
        $this->submitAdminLogin(['admin_name' => self::LIMITED_NAME, 'admin_pass' => self::PASSWORD]);
    }

    /**
     * Posts to the profiles page with a valid security token, taken from the admin account page that every admin may open.
     */
    private function postProfiles(array $data): \Tests\Support\InProcess\FeatureResponse
    {
        $token = $this->getAdmin('/admin/index.php?cmd=admin_account')->securityToken();
        $this->assertNotNull($token, 'The admin account page did not render a security token.');
        $data['securityToken'] = $token;

        return $this->postAdmin('/admin/index.php?cmd=profiles', $data);
    }

    /**
     * @return string[]
     */
    private function pagesForProfile(int $profileId): array
    {
        $rows = TestDb::pdo()->query('SELECT page_key FROM admin_pages_to_profiles WHERE profile_id = ' . $profileId . ' ORDER BY page_key')->fetchAll(\PDO::FETCH_COLUMN);

        return array_map('strval', $rows);
    }

    private function profileByName(string $name): ?array
    {
        return TestDb::selectOne('SELECT * FROM admin_profiles WHERE profile_name = :name', [':name' => $name]);
    }

    private function removeFixtures(): void
    {
        $pdo = TestDb::pdo();
        $pdo->exec("DELETE FROM admin WHERE admin_name = '" . self::LIMITED_NAME . "'");
        $profiles = "'" . self::PROFILE_NAME . "', '" . self::NEW_PROFILE_NAME . "'";
        $pdo->exec("DELETE FROM admin_pages_to_profiles WHERE profile_id IN (SELECT profile_id FROM admin_profiles WHERE profile_name IN ($profiles))");
        $pdo->exec("DELETE FROM admin_profiles WHERE profile_name IN ($profiles)");
    }
}
