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
 * The expired-password change form (admin/login.php, handled by zen_validate_pwd_reset_request()) takes an
 * admin password, so a failure there counts towards the same lockout as the login form, through
 * zen_record_admin_login_failure(), and every failure is reported the same way. A failure that trips the
 * lockout redirects, because the lockout empties the session. These tests post to that handler directly,
 * since the form it belongs to is only rendered after a login that reports an expired password.
 *
 * Each failed attempt sleeps for 4 seconds and a lockout for 15, so these tests take a minute or so.
 */
#[\PHPUnit\Framework\Attributes\Group('parallel-candidate')]
class AdminLoginLockoutTest extends zcInProcessFeatureTestCaseAdmin
{
    protected $runTestInSeparateProcess = true;
    protected $preserveGlobalState = false;

    private const ADMIN_NAME = 'Admin';
    private const PASSWORD = 'password';
    // The default in admin/includes/init_includes/init_pci_settings.php.
    private const LOCKOUT_LIMIT = 6;
    private const LOCKOUT_SECONDS = 30 * 60;
    private const WRONG_LOGIN = 'You entered the wrong username or password.';

    public function setUp(): void
    {
        parent::setUp();
        $this->completeInitialAdminSetup();
        $this->resetAdmin();
    }

    public function tearDown(): void
    {
        $this->resetAdmin();
        parent::tearDown();
    }

    public function testAWrongPasswordOnTheResetFormIsCounted(): void
    {
        $content = $this->attemptPasswordChange('wrong-old-password');

        $this->assertStringContainsString(self::WRONG_LOGIN, $content, 'The reply names the password rules instead of the generic failure.');
        $this->assertSame(1, (int) $this->adminRow()['failed_logins'], 'A wrong password on the reset form was not counted.');
        $this->assertSame(0, $this->lockoutExpires());
    }

    public function testTheResetFormLocksTheAccountOnceTheLimitIsPassed(): void
    {
        $this->updateAdmin(['failed_logins' => self::LOCKOUT_LIMIT + 1]);

        $before = time();
        $this->attemptPasswordChange('wrong-old-password');
        $after = time();

        $this->assertGreaterThanOrEqual($before + self::LOCKOUT_SECONDS, $this->lockoutExpires(), 'The reset form did not lock the account.');
        $this->assertLessThanOrEqual($after + self::LOCKOUT_SECONDS, $this->lockoutExpires());
    }

    public function testTheResetFormReportsEveryFailureTheSameWay(): void
    {
        $this->updateAdmin(['reset_token' => (time() + 3600) . '}' . password_hash('temporary-password', PASSWORD_DEFAULT)]);

        $content = $this->attemptPasswordChange('wrong-old-password');

        $this->assertStringContainsString(self::WRONG_LOGIN, $content);
        $this->assertStringNotContainsString('Sorry, your new password was rejected.', $content, 'The reply differs when the account holds a reset token.');
        $this->assertSame(1, (int) $this->adminRow()['failed_logins'], 'A wrong password was not counted for an account holding a reset token.');
        $this->assertNotSame('', $this->adminRow()['reset_token'], 'A failed guess cleared the live reset token.');
    }

    public function testTheResetFormRefusesTheCorrectPasswordDuringALockout(): void
    {
        $lockoutExpires = time() + self::LOCKOUT_SECONDS;
        $this->updateAdmin(['lockout_expires' => $lockoutExpires]);
        $passwordHash = $this->adminRow()['admin_pass'];

        $content = $this->attemptPasswordChange(self::PASSWORD);

        $this->assertSame($passwordHash, $this->adminRow()['admin_pass'], 'The password was changed during a lockout.');
        $this->assertSame($lockoutExpires, $this->lockoutExpires(), 'The correct password changed or ended the lockout.');
        $this->assertStringContainsString(self::WRONG_LOGIN, $content, 'A locked account is reported differently from any other failure.');
    }

    /**
     * Only a rejected *credential* counts. A new password that fails the password rules is not a
     * failed login, or an admin changing their own password could lock themselves out.
     */
    public function testARejectedNewPasswordIsNotCounted(): void
    {
        $passwordHash = $this->adminRow()['admin_pass'];

        // Shorter than ADMIN_PASSWORD_MIN_LENGTH, which is never below 7.
        $this->attemptPasswordChange(self::PASSWORD, 'short1');

        $this->assertSame($passwordHash, $this->adminRow()['admin_pass'], 'The new password was accepted, so nothing was rejected.');
        $this->assertSame(0, (int) $this->adminRow()['failed_logins'], 'A rejected new password was counted as a failed login.');
        $this->assertSame(0, $this->lockoutExpires());
    }

    /**
     * Post the expired-password change form, without going through the expired login that
     * normally renders it. Returns the page that comes back.
     */
    private function attemptPasswordChange(string $oldPassword, string $newPassword = 'NewPassword1'): string
    {
        // a logged-out visit, so the login page supplies the security token
        $this->getAdmin('/admin/index.php?cmd=logoff');
        $login = $this->visitAdminHome()->assertOk();
        $token = (string) ($login->securityToken() ?? ($login->formDefaults('loginForm')['securityToken'] ?? ''));
        $this->assertNotSame('', $token, 'The login page did not render a security token.');

        $response = $this->postAdmin('/admin/index.php?cmd=login', [
            'securityToken' => $token,
            'action' => 'rs' . $token,
            'admin_name-' . $token => self::ADMIN_NAME,
            'oldpwd-' . $token => $oldPassword,
            'newpwd-' . $token => $newPassword,
            'confpwd-' . $token => $newPassword,
        ]);

        return $response->content;
    }

    private function lockoutExpires(): int
    {
        return (int) $this->adminRow()['lockout_expires'];
    }

    private function adminRow(): array
    {
        return TestDb::selectOne('SELECT * FROM admin WHERE admin_name = :name', [':name' => self::ADMIN_NAME]);
    }

    private function updateAdmin(array $values): void
    {
        TestDb::update('admin', $values, 'admin_name = :name', [':name' => self::ADMIN_NAME]);
    }

    private function resetAdmin(): void
    {
        $this->updateAdmin(['failed_logins' => 0, 'lockout_expires' => 0, 'reset_token' => '']);
    }
}
