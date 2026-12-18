<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

declare(strict_types=1);

namespace Tests\FeatureAdmin\AdminEndpoints;

use Tests\Support\Database\TestDb;
use Tests\Support\zcFeatureTestCaseAdmin;

/**
 * Editing profiles lets a user grant any page, so the admin profiles page is open only to superusers, and the users
 * and profiles pages can never be granted to a profile.
 */
class AdminProfilesSuperuserProtectionTest extends zcFeatureTestCaseAdmin
{
    private const PROFILE_NAME = 'ZC test profiles page only';
    private const NEW_PROFILE_NAME = 'ZC test new profile';
    private const LIMITED_NAME = 'limitedprofiles';
    private const PASSWORD = 'password1';

    private int $profileId;

    public function setUp(): void
    {
        parent::setUp();
        $this->removeFixtures();

        $this->profileId = TestDb::insert(TABLE_ADMIN_PROFILES, ['profile_name' => self::PROFILE_NAME]);
        TestDb::insert(TABLE_ADMIN_PAGES_TO_PROFILES, ['profile_id' => $this->profileId, 'page_key' => 'profiles']);
        $now = date('Y-m-d H:i:s');
        TestDb::insert(TABLE_ADMIN, [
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
        $this->loginAs(self::LIMITED_NAME);

        foreach (['', '&action=add', '&action=edit&profile=' . $this->profileId] as $query) {
            $this->browser->request('GET', $this->buildAdminLink('profiles' . $query));
            $this->assertDenied();
        }
    }

    public function testLimitedUserCannotGrantPagesToOwnProfile(): void
    {
        $this->loginAs(self::LIMITED_NAME);

        $this->postProfiles(['action' => 'update', 'profile' => $this->profileId, 'p' => ['profiles', 'sqlPatch', 'users']]);

        $this->assertDenied();
        $this->assertSame(['profiles'], $this->pagesForProfile($this->profileId), 'The user changed their own profile.');
    }

    public function testLimitedUserCannotCreateProfile(): void
    {
        $this->loginAs(self::LIMITED_NAME);

        $this->postProfiles(['action' => 'insert', 'name' => self::NEW_PROFILE_NAME, 'p' => ['sqlPatch']]);

        $this->assertDenied();
        $this->assertNull($this->profileByName(self::NEW_PROFILE_NAME), 'A profile was created.');
    }

    public function testSuperuserCannotGrantSuperuserOnlyPages(): void
    {
        $this->browserAdminLogin();

        $page = $this->browser->request('GET', $this->buildAdminLink('profiles&action=edit&profile=' . $this->profileId));
        $offered = $page->filter('input[name="p[]"]')->each(static fn($box) => (string)$box->attr('value'));
        $this->assertNotEmpty($offered, 'The profile editor offered no pages.');
        $this->assertContains('countries', $offered);
        foreach (['users', 'profiles', 'sqlPatch', 'definePagesEditor'] as $pageKey) {
            $this->assertNotContains($pageKey, $offered);
        }

        $this->postProfiles(['action' => 'update', 'profile' => $this->profileId, 'p' => ['users', 'profiles', 'sqlPatch', 'definePagesEditor', 'countries']]);
        $this->assertSame(['countries'], $this->pagesForProfile($this->profileId));
    }

    private function loginAs(string $name): void
    {
        self::runCustomSeeder('StoreWizardSeeder');
        $this->browser->request('GET', HTTP_SERVER . '/admin/index.php');
        $this->assertStringContainsString('Admin Login', (string)$this->browser->getResponse()->getContent());
        $this->browser->submitForm('Submit', ['admin_name' => $name, 'admin_pass' => self::PASSWORD]);
    }

    /**
     * Posts to the profiles page with a valid security token, taken from the admin account page that every admin may open.
     */
    private function postProfiles(array $data): void
    {
        $crawler = $this->browser->request('GET', $this->buildAdminLink('admin_account'));
        $token = $crawler->filter('input[name="securityToken"]');
        $this->assertGreaterThan(0, $token->count(), 'The admin account page did not render a security token.');
        $data['securityToken'] = (string)$token->first()->attr('value');

        $this->browser->request('POST', $this->buildAdminLink('profiles'), $data);
    }

    private function assertDenied(): void
    {
        $this->assertStringContainsString('denied', $this->browser->getInternalRequest()->getUri(), 'The request was not refused.');
    }

    /**
     * @return string[]
     */
    private function pagesForProfile(int $profileId): array
    {
        $rows = TestDb::pdo()->query('SELECT page_key FROM ' . TABLE_ADMIN_PAGES_TO_PROFILES . ' WHERE profile_id = ' . $profileId . ' ORDER BY page_key')->fetchAll(\PDO::FETCH_COLUMN);

        return array_map('strval', $rows);
    }

    private function profileByName(string $name): ?array
    {
        return TestDb::selectOne('SELECT * FROM ' . TABLE_ADMIN_PROFILES . ' WHERE profile_name = :name', [':name' => $name]);
    }

    private function removeFixtures(): void
    {
        $pdo = TestDb::pdo();
        $pdo->exec('DELETE FROM ' . TABLE_ADMIN . " WHERE admin_name = '" . self::LIMITED_NAME . "'");
        $profiles = "'" . self::PROFILE_NAME . "', '" . self::NEW_PROFILE_NAME . "'";
        $pdo->exec('DELETE FROM ' . TABLE_ADMIN_PAGES_TO_PROFILES . ' WHERE profile_id IN (SELECT profile_id FROM ' . TABLE_ADMIN_PROFILES . " WHERE profile_name IN ($profiles))");
        $pdo->exec('DELETE FROM ' . TABLE_ADMIN_PROFILES . " WHERE profile_name IN ($profiles)");
    }
}
