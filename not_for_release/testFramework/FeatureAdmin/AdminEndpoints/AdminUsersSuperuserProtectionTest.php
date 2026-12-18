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
 * Managing admin accounts is superuser-equivalent, so the admin users page is open only to superusers. A user whose
 * profile has been granted the page must be refused, however the request is built.
 */
class AdminUsersSuperuserProtectionTest extends zcFeatureTestCaseAdmin
{
    private const SUPERUSER_PROFILE_ID = 1;
    private const PROFILE_NAME = 'ZC test users page only';
    private const LIMITED_NAME = 'limiteduser';
    private const OTHER_NAME = 'otherlimited';
    private const NEW_SUPERUSER_NAME = 'sneakysuper';
    private const PASSWORD = 'password1';
    private const NEW_PASSWORD = 'NewPass123x';

    private array $superuser = [];
    private int $profileId;
    private int $limitedId;
    private int $otherId;

    public function setUp(): void
    {
        parent::setUp();
        $this->removeFixtures();

        $superuser = TestDb::selectOne(
            'SELECT * FROM ' . TABLE_ADMIN . ' WHERE admin_profile = :profile ORDER BY admin_id LIMIT 1',
            [':profile' => self::SUPERUSER_PROFILE_ID]
        );
        $this->assertNotNull($superuser, 'The test database has no superuser.');
        $this->superuser = $superuser;

        $this->profileId = TestDb::insert(TABLE_ADMIN_PROFILES, ['profile_name' => self::PROFILE_NAME]);
        TestDb::insert(TABLE_ADMIN_PAGES_TO_PROFILES, ['profile_id' => $this->profileId, 'page_key' => 'users']);
        $this->limitedId = $this->insertAdmin(self::LIMITED_NAME, $this->profileId);
        $this->otherId = $this->insertAdmin(self::OTHER_NAME, $this->profileId);
    }

    public function tearDown(): void
    {
        // put the superuser back exactly as it was, in case an unprotected request changed or deleted it
        if ($this->superuser !== []) {
            TestDb::pdo()->exec('DELETE FROM ' . TABLE_ADMIN . ' WHERE admin_id = ' . (int)$this->superuser['admin_id']);
            TestDb::insert(TABLE_ADMIN, $this->superuser);
        }
        $this->removeFixtures();
        parent::tearDown();
    }

    public function testLimitedUserCannotOpenUsersPage(): void
    {
        $this->loginAs(self::LIMITED_NAME);

        foreach (['', '&action=add', '&action=edit&user=' . $this->otherId, '&action=password&user=' . $this->otherId] as $query) {
            $this->browser->request('GET', $this->buildAdminLink('users' . $query));
            $this->assertDenied();
            $this->assertStringNotContainsString($this->superuser['admin_email'], (string)$this->browser->getResponse()->getContent());
        }
    }

    public function testLimitedUserCannotResetPasswords(): void
    {
        $this->loginAs(self::LIMITED_NAME);

        foreach ([$this->superuserId(), $this->otherId] as $target) {
            $before = $this->adminRow($target)['admin_pass'];
            $this->postUsers('', ['action' => 'reset', 'user' => $target, 'password' => self::NEW_PASSWORD, 'confirm' => self::NEW_PASSWORD]);
            $this->assertDenied();
            $this->assertSame($before, $this->adminRow($target)['admin_pass'], 'A password was changed.');
        }
    }

    public function testLimitedUserCannotEditUsers(): void
    {
        $this->loginAs(self::LIMITED_NAME);

        $this->postUsers('', ['action' => 'update', 'user' => $this->superuserId(), 'id' => $this->superuserId(), 'name' => $this->superuser['admin_name'], 'email' => 'attacker@example.com']);
        $this->assertDenied();
        $this->assertSame($this->superuser['admin_email'], $this->adminRow($this->superuserId())['admin_email'], 'The superuser email address was changed.');

        $this->postUsers('', ['action' => 'update', 'user' => $this->limitedId, 'id' => $this->limitedId, 'name' => self::LIMITED_NAME, 'email' => 'limited@example.com', 'profile' => self::SUPERUSER_PROFILE_ID]);
        $this->assertDenied();
        $this->assertSame($this->profileId, (int)$this->adminRow($this->limitedId)['admin_profile'], 'The user changed their own profile.');
    }

    public function testLimitedUserCannotDeleteUsers(): void
    {
        $this->loginAs(self::LIMITED_NAME);

        foreach ([$this->superuserId(), $this->otherId] as $target) {
            $this->postUsers('&action=delete_confirm', ['user' => $target]);
            $this->assertDenied();
            $this->assertNotNull($this->adminRow($target), 'An admin account was deleted.');
        }
    }

    public function testLimitedUserCannotCreateUsers(): void
    {
        $this->loginAs(self::LIMITED_NAME);

        $this->postUsers('', [
            'action' => 'insert',
            'name' => self::NEW_SUPERUSER_NAME,
            'email' => 'sneaky@example.com',
            'password' => self::NEW_PASSWORD,
            'confirm' => self::NEW_PASSWORD,
            'profile' => self::SUPERUSER_PROFILE_ID,
        ]);

        $this->assertDenied();
        $this->assertNull($this->adminRowByName(self::NEW_SUPERUSER_NAME), 'An admin account was created.');
    }

    public function testLimitedUserCannotChangeMfaSettings(): void
    {
        $mfa = json_encode(['exempt' => true]);
        TestDb::update(TABLE_ADMIN, ['mfa' => $mfa], 'admin_id = :id', [':id' => $this->superuserId()]);
        $this->loginAs(self::LIMITED_NAME);

        $this->postUsers('&action=deletemfa_confirm', ['user' => $this->superuserId()]);
        $this->assertDenied();
        $this->assertSame($mfa, $this->adminRow($this->superuserId())['mfa'], 'The superuser MFA setting was changed.');

        $this->postUsers('&action=exemptmfa_confirm', ['user' => $this->otherId]);
        $this->assertDenied();
        $this->assertNull($this->adminRow($this->otherId)['mfa'], 'Another user was exempted from MFA.');
    }

    public function testSuperuserCanStillManageUsers(): void
    {
        $this->browserAdminLogin();
        $this->assertStringContainsString('Admin Users', (string)$this->browser->request('GET', $this->buildAdminLink('users'))->html());

        $this->postUsers('', [
            'action' => 'insert',
            'name' => self::NEW_SUPERUSER_NAME,
            'email' => 'newsuper@example.com',
            'password' => self::NEW_PASSWORD,
            'confirm' => self::NEW_PASSWORD,
            'profile' => self::SUPERUSER_PROFILE_ID,
        ]);
        $created = $this->adminRowByName(self::NEW_SUPERUSER_NAME);
        $this->assertNotNull($created, 'The superuser could not create another superuser.');
        $this->assertSame(self::SUPERUSER_PROFILE_ID, (int)$created['admin_profile']);

        $this->postUsers('', ['action' => 'reset', 'user' => $this->otherId, 'password' => self::NEW_PASSWORD, 'confirm' => self::NEW_PASSWORD]);
        $this->assertTrue(password_verify(self::NEW_PASSWORD, $this->adminRow($this->otherId)['admin_pass']), 'The superuser could not reset a password.');
    }

    private function loginAs(string $name): void
    {
        self::runCustomSeeder('StoreWizardSeeder');
        $this->browser->request('GET', HTTP_SERVER . '/admin/index.php');
        $this->assertStringContainsString('Admin Login', (string)$this->browser->getResponse()->getContent());
        $this->browser->submitForm('Submit', ['admin_name' => $name, 'admin_pass' => self::PASSWORD]);
    }

    /**
     * Posts to the users page with a valid security token, taken from the admin account page that every admin may open.
     */
    private function postUsers(string $query, array $data): void
    {
        $crawler = $this->browser->request('GET', $this->buildAdminLink('admin_account'));
        $token = $crawler->filter('input[name="securityToken"]');
        $this->assertGreaterThan(0, $token->count(), 'The admin account page did not render a security token.');
        $data['securityToken'] = (string)$token->first()->attr('value');

        $this->browser->request('POST', $this->buildAdminLink('users' . $query), array_map('strval', $data));
    }

    private function assertDenied(): void
    {
        $this->assertStringContainsString('denied', $this->browser->getInternalRequest()->getUri(), 'The request was not refused.');
    }

    private function superuserId(): int
    {
        return (int)$this->superuser['admin_id'];
    }

    private function adminRow(int $adminId): ?array
    {
        return TestDb::selectOne('SELECT * FROM ' . TABLE_ADMIN . ' WHERE admin_id = :id', [':id' => $adminId]);
    }

    private function adminRowByName(string $name): ?array
    {
        return TestDb::selectOne('SELECT * FROM ' . TABLE_ADMIN . ' WHERE admin_name = :name', [':name' => $name]);
    }

    private function insertAdmin(string $name, int $profileId): int
    {
        $now = date('Y-m-d H:i:s');

        return TestDb::insert(TABLE_ADMIN, [
            'admin_name' => $name,
            'admin_email' => $name . '@example.com',
            'admin_profile' => $profileId,
            'admin_pass' => password_hash(self::PASSWORD, PASSWORD_DEFAULT),
            'last_modified' => $now,
            'last_login_date' => $now,
            'pwd_last_change_date' => $now,
        ]);
    }

    private function removeFixtures(): void
    {
        $pdo = TestDb::pdo();
        $names = "'" . self::LIMITED_NAME . "', '" . self::OTHER_NAME . "', '" . self::NEW_SUPERUSER_NAME . "'";
        $pdo->exec('DELETE FROM ' . TABLE_ADMIN . " WHERE admin_name IN ($names)");
        $profiles = "'" . self::PROFILE_NAME . "'";
        $pdo->exec('DELETE FROM ' . TABLE_ADMIN_PAGES_TO_PROFILES . ' WHERE profile_id IN (SELECT profile_id FROM ' . TABLE_ADMIN_PROFILES . " WHERE profile_name IN ($profiles))");
        $pdo->exec('DELETE FROM ' . TABLE_ADMIN_PROFILES . " WHERE profile_name IN ($profiles)");
    }
}
