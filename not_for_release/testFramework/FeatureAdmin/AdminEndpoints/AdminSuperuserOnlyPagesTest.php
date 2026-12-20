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
 * The SQL patch tool and the define pages editor let their user make themselves a superuser, so they are refused to
 * every other user, even one whose profile was granted them before they became superuser-only.
 */
class AdminSuperuserOnlyPagesTest extends zcFeatureTestCaseAdmin
{
    private const PROFILE_NAME = 'ZC test superuser-only pages';
    private const LIMITED_NAME = 'limitedtools';
    private const PASSWORD = 'password1';
    private const SUPERUSER_ONLY_PAGES = ['sqlPatch' => 'sqlpatch', 'definePagesEditor' => 'define_pages_editor'];

    private array $superuser = [];

    public function setUp(): void
    {
        parent::setUp();
        $this->removeFixtures();

        $this->superuser = TestDb::selectOne('SELECT * FROM ' . TABLE_ADMIN . ' WHERE admin_profile = 1 ORDER BY admin_id LIMIT 1') ?? [];
        $this->assertNotSame([], $this->superuser, 'The test database has no superuser.');

        // grants made before these pages became superuser-only, plus one ordinary page
        $profileId = TestDb::insert(TABLE_ADMIN_PROFILES, ['profile_name' => self::PROFILE_NAME]);
        foreach (['sqlPatch', 'definePagesEditor', 'countries'] as $pageKey) {
            TestDb::insert(TABLE_ADMIN_PAGES_TO_PROFILES, ['profile_id' => $profileId, 'page_key' => $pageKey]);
        }
        $now = date('Y-m-d H:i:s');
        TestDb::insert(TABLE_ADMIN, [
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
        $this->loginAs(self::LIMITED_NAME);

        foreach (self::SUPERUSER_ONLY_PAGES as $cmd) {
            $this->browser->request('GET', $this->buildAdminLink($cmd));
            $this->assertDenied();
        }

        // an ordinary page granted to the same profile still opens
        $this->browser->request('GET', $this->buildAdminLink('countries'));
        $this->assertStringNotContainsString('denied', $this->browser->getInternalRequest()->getUri());
    }

    /**
     * On a case-insensitive filesystem these run the lowercase page, so they are refused everywhere.
     */
    public function testLimitedUserIsRefusedSuperuserOnlyPagesWhateverTheCase(): void
    {
        $this->loginAs(self::LIMITED_NAME);

        foreach (['sqlPatch', 'SQLPATCH', 'Define_Pages_Editor'] as $cmd) {
            $this->browser->request('GET', $this->buildAdminLink($cmd));
            $this->assertDenied();
        }
    }

    public function testLimitedUserCannotRunSqlPatch(): void
    {
        $this->loginAs(self::LIMITED_NAME);
        $token = $this->securityToken();

        $this->browser->request('POST', $this->buildAdminLink('sqlpatch&action=execute'), [
            'securityToken' => $token,
            'query_string' => 'UPDATE ' . TABLE_ADMIN . " SET admin_profile = 1 WHERE admin_name = '" . self::LIMITED_NAME . "';",
        ]);

        $this->assertDenied();
        $this->assertNotSame(1, (int)TestDb::selectOne('SELECT admin_profile FROM ' . TABLE_ADMIN . ' WHERE admin_name = :name', [':name' => self::LIMITED_NAME])['admin_profile'], 'The SQL patch ran.');
    }

    public function testLimitedUserMenuOmitsSuperuserOnlyPages(): void
    {
        $this->loginAs(self::LIMITED_NAME);

        $html = (string)$this->browser->request('GET', $this->buildAdminLink('countries'))->html();
        foreach (self::SUPERUSER_ONLY_PAGES as $cmd) {
            $this->assertStringNotContainsString('cmd=' . $cmd, $html, 'The menu linked to ' . $cmd . '.');
        }
    }

    public function testSuperuserCanOpenSuperuserOnlyPages(): void
    {
        $this->browserAdminLogin();

        foreach (self::SUPERUSER_ONLY_PAGES as $cmd) {
            $this->browser->request('GET', $this->buildAdminLink($cmd));
            $this->assertStringNotContainsString('denied', $this->browser->getInternalRequest()->getUri(), 'The superuser was refused ' . $cmd . '.');
        }
    }

    private function loginAs(string $name): void
    {
        self::runCustomSeeder('StoreWizardSeeder');
        $this->browser->request('GET', HTTP_SERVER . '/admin/index.php');
        $this->assertStringContainsString('Admin Login', (string)$this->browser->getResponse()->getContent());
        $this->browser->submitForm('Submit', ['admin_name' => $name, 'admin_pass' => self::PASSWORD]);
    }

    private function securityToken(): string
    {
        $token = $this->browser->request('GET', $this->buildAdminLink('admin_account'))->filter('input[name="securityToken"]');
        $this->assertGreaterThan(0, $token->count(), 'The admin account page did not render a security token.');

        return (string)$token->first()->attr('value');
    }

    private function assertDenied(): void
    {
        $this->assertStringContainsString('denied', $this->browser->getInternalRequest()->getUri(), 'The request was not refused.');
    }

    private function removeFixtures(): void
    {
        $pdo = TestDb::pdo();
        $pdo->exec('DELETE FROM ' . TABLE_ADMIN . " WHERE admin_name = '" . self::LIMITED_NAME . "'");
        $pdo->exec('DELETE FROM ' . TABLE_ADMIN_PAGES_TO_PROFILES . ' WHERE profile_id IN (SELECT profile_id FROM ' . TABLE_ADMIN_PROFILES . " WHERE profile_name = '" . self::PROFILE_NAME . "')");
        $pdo->exec('DELETE FROM ' . TABLE_ADMIN_PROFILES . " WHERE profile_name = '" . self::PROFILE_NAME . "'");
    }
}
