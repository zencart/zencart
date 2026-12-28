<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

declare(strict_types=1);

namespace Tests\FeatureAdmin\AdminEndpoints;

use Tests\Support\Database\TestDb;
use Tests\Support\InProcess\FeatureResponse;
use Tests\Support\zcInProcessFeatureTestCaseAdmin;

/**
 * Managing admin accounts is superuser-equivalent, so the admin users page is open only to superusers. A user whose
 * profile has been granted the page must be refused, however the request is built.
 */
#[\PHPUnit\Framework\Attributes\Group('parallel-candidate')]
class AdminUsersSuperuserProtectionTest extends zcInProcessFeatureTestCaseAdmin
{
    protected $runTestInSeparateProcess = true;
    protected $preserveGlobalState = false;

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
        $this->completeInitialAdminSetup();

        $superuser = TestDb::selectOne(
            'SELECT * FROM admin WHERE admin_profile = :profile ORDER BY admin_id LIMIT 1',
            [':profile' => self::SUPERUSER_PROFILE_ID]
        );
        $this->assertNotNull($superuser, 'The test database has no superuser.');
        $this->superuser = $superuser;

        $this->profileId = TestDb::insert('admin_profiles', ['profile_name' => self::PROFILE_NAME]);
        TestDb::insert('admin_pages_to_profiles', ['profile_id' => $this->profileId, 'page_key' => 'users']);
        $this->limitedId = $this->insertAdmin(self::LIMITED_NAME, $this->profileId);
        $this->otherId = $this->insertAdmin(self::OTHER_NAME, $this->profileId);
    }

    public function tearDown(): void
    {
        // put the superuser back exactly as it was, in case an unprotected request changed or deleted it
        if ($this->superuser !== []) {
            TestDb::pdo()->exec('DELETE FROM admin WHERE admin_id = ' . (int)$this->superuser['admin_id']);
            TestDb::insert('admin', $this->superuser);
        }
        $this->removeFixtures();
        parent::tearDown();
    }

    public function testLimitedUserCannotOpenUsersPage(): void
    {
        $this->loginAs(self::LIMITED_NAME);

        foreach (['', '&action=add', '&action=edit&user=' . $this->otherId, '&action=password&user=' . $this->otherId] as $query) {
            $response = $this->getAdmin('/admin/index.php?cmd=users' . $query);
            $this->assertDenied($response);
            $this->assertStringNotContainsString($this->superuser['admin_email'], $response->content);
        }
    }

    public function testLimitedUserCannotResetPasswords(): void
    {
        $this->loginAs(self::LIMITED_NAME);

        foreach ([$this->superuserId(), $this->otherId] as $target) {
            $before = $this->adminRow($target)['admin_pass'];
            $response = $this->postUsers('', ['action' => 'reset', 'user' => $target, 'password' => self::NEW_PASSWORD, 'confirm' => self::NEW_PASSWORD]);
            $this->assertDenied($response);
            $this->assertSame($before, $this->adminRow($target)['admin_pass'], 'A password was changed.');
        }
    }

    public function testLimitedUserCannotEditUsers(): void
    {
        $this->loginAs(self::LIMITED_NAME);

        $response = $this->postUsers('', ['action' => 'update', 'user' => $this->superuserId(), 'id' => $this->superuserId(), 'name' => $this->superuser['admin_name'], 'email' => 'attacker@example.com']);
        $this->assertDenied($response);
        $this->assertSame($this->superuser['admin_email'], $this->adminRow($this->superuserId())['admin_email'], 'The superuser email address was changed.');

        $response = $this->postUsers('', ['action' => 'update', 'user' => $this->limitedId, 'id' => $this->limitedId, 'name' => self::LIMITED_NAME, 'email' => 'limited@example.com', 'profile' => self::SUPERUSER_PROFILE_ID]);
        $this->assertDenied($response);
        $this->assertSame($this->profileId, (int)$this->adminRow($this->limitedId)['admin_profile'], 'The user changed their own profile.');
    }

    public function testLimitedUserCannotDeleteUsers(): void
    {
        $this->loginAs(self::LIMITED_NAME);

        foreach ([$this->superuserId(), $this->otherId] as $target) {
            $response = $this->postUsers('&action=delete_confirm', ['user' => $target]);
            $this->assertDenied($response);
            $this->assertNotNull($this->adminRow($target), 'An admin account was deleted.');
        }
    }

    public function testLimitedUserCannotCreateUsers(): void
    {
        $this->loginAs(self::LIMITED_NAME);

        $response = $this->postUsers('', [
            'action' => 'insert',
            'name' => self::NEW_SUPERUSER_NAME,
            'email' => 'sneaky@example.com',
            'password' => self::NEW_PASSWORD,
            'confirm' => self::NEW_PASSWORD,
            'profile' => self::SUPERUSER_PROFILE_ID,
        ]);

        $this->assertDenied($response);
        $this->assertNull($this->adminRowByName(self::NEW_SUPERUSER_NAME), 'An admin account was created.');
    }

    public function testLimitedUserCannotChangeMfaSettings(): void
    {
        $mfa = json_encode(['exempt' => true]);
        TestDb::update('admin', ['mfa' => $mfa], 'admin_id = :id', [':id' => $this->superuserId()]);
        $this->loginAs(self::LIMITED_NAME);

        $response = $this->postUsers('&action=deletemfa_confirm', ['user' => $this->superuserId()]);
        $this->assertDenied($response);
        $this->assertSame($mfa, $this->adminRow($this->superuserId())['mfa'], 'The superuser MFA setting was changed.');

        $response = $this->postUsers('&action=exemptmfa_confirm', ['user' => $this->otherId]);
        $this->assertDenied($response);
        $this->assertNull($this->adminRow($this->otherId)['mfa'], 'Another user was exempted from MFA.');
    }

    public function testSuperuserCanStillManageUsers(): void
    {
        $this->assertStringContainsString('Admin Users', $this->getAdmin('/admin/index.php?cmd=users')->assertOk()->content);

        $response = $this->postUsers('', [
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

        $response = $this->postUsers('', ['action' => 'reset', 'user' => $this->otherId, 'password' => self::NEW_PASSWORD, 'confirm' => self::NEW_PASSWORD]);
        $this->assertTrue(password_verify(self::NEW_PASSWORD, $this->adminRow($this->otherId)['admin_pass']), 'The superuser could not reset a password.');
    }

    private function loginAs(string $name): void
    {
        // drop the superuser session that completeInitialAdminSetup() left behind
        $this->getAdmin('/admin/index.php?cmd=logoff');
        $this->submitAdminLogin(['admin_name' => $name, 'admin_pass' => self::PASSWORD]);
    }

    /**
     * Posts to the users page with a valid security token, taken from the admin account page that every admin may open.
     */
    private function postUsers(string $query, array $data): FeatureResponse
    {
        $token = $this->getAdmin('/admin/index.php?cmd=admin_account')->securityToken();
        $this->assertNotNull($token, 'The admin account page did not render a security token.');
        $data['securityToken'] = $token;

        return $this->postAdmin('/admin/index.php?cmd=users' . $query, array_map('strval', $data));
    }

    private function assertDenied(FeatureResponse $response): void
    {
        $response->assertRedirect('cmd=denied');
    }

    private function superuserId(): int
    {
        return (int)$this->superuser['admin_id'];
    }

    private function adminRow(int $adminId): ?array
    {
        return TestDb::selectOne('SELECT * FROM admin WHERE admin_id = :id', [':id' => $adminId]);
    }

    private function adminRowByName(string $name): ?array
    {
        return TestDb::selectOne('SELECT * FROM admin WHERE admin_name = :name', [':name' => $name]);
    }

    private function insertAdmin(string $name, int $profileId): int
    {
        $now = date('Y-m-d H:i:s');

        return TestDb::insert('admin', [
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
        $pdo->exec("DELETE FROM admin WHERE admin_name IN ($names)");
        $profiles = "'" . self::PROFILE_NAME . "'";
        $pdo->exec("DELETE FROM admin_pages_to_profiles WHERE profile_id IN (SELECT profile_id FROM admin_profiles WHERE profile_name IN ($profiles))");
        $pdo->exec("DELETE FROM admin_profiles WHERE profile_name IN ($profiles)");
    }
}
