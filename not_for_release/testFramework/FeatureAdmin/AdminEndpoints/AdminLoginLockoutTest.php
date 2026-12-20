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
 * Admin login lockout (admin/includes/functions/admin_access.php, zen_validate_user_login()) and the
 * forgotten-password page. After too many failed logins the account is locked for
 * ADMIN_LOGIN_LOCKOUT_TIMER seconds. During a lockout even the correct password is refused and does
 * not end the lockout, and no password reset is issued.
 *
 * The expired-password change form (admin/login.php, handled by zen_validate_pwd_reset_request())
 * also takes an admin password, so it counts towards the same lockout and reports every failure
 * the same way. A failure there that trips the lockout redirects, because the lockout empties the
 * session. These tests post to that handler directly, since the form it belongs to is only
 * rendered after a login that reports an expired password.
 *
 * Each failed attempt sleeps for 4 seconds and a lockout for 15, so these tests take a couple of
 * minutes.
 */
class AdminLoginLockoutTest extends zcFeatureTestCaseAdmin
{
    private const ADMIN_NAME = 'Admin';
    private const ADMIN_EMAIL = 'admin@localhost';
    private const PASSWORD = 'password';
    // The defaults in admin/includes/init_includes/init_pci_settings.php.
    private const LOCKOUT_LIMIT = 6;
    private const LOCKOUT_SECONDS = 30 * 60;
    private const MAX_FORGOTTEN_PASSWORD_ATTEMPTS = 9;

    public function setUp(): void
    {
        parent::setUp();
        $this->runCustomSeeder('StoreWizardSeeder');
        $this->resetAdmin();
    }

    public function tearDown(): void
    {
        $this->resetAdmin();
        parent::tearDown();
    }

    public function testRepeatedWrongPasswordsLockTheAccount(): void
    {
        for ($attempt = 1; $attempt <= self::LOCKOUT_LIMIT; $attempt++) {
            $this->attemptLogin('wrong-password-' . $attempt);
        }
        $this->assertSame(0, $this->lockoutExpires(), 'The account was locked before the limit was passed.');

        $before = time();
        $this->attemptLogin('wrong-password-again');
        $after = time();

        $this->assertGreaterThanOrEqual($before + self::LOCKOUT_SECONDS, $this->lockoutExpires(), 'The account was not locked after the limit was passed.');
        $this->assertLessThanOrEqual($after + self::LOCKOUT_SECONDS, $this->lockoutExpires());
        $this->assertNotLoggedIn();
    }

    public function testCorrectPasswordDuringALockoutIsRefused(): void
    {
        $lockoutExpires = time() + self::LOCKOUT_SECONDS;
        $this->updateAdmin(['lockout_expires' => $lockoutExpires]);

        $this->attemptLogin(self::PASSWORD);

        $this->assertNotLoggedIn();
        $this->assertSame($lockoutExpires, $this->lockoutExpires(), 'The correct password changed or ended the lockout.');
    }

    public function testCorrectPasswordAfterTheLockoutEndsLogsIn(): void
    {
        $this->updateAdmin(['lockout_expires' => time() - 60, 'failed_logins' => self::LOCKOUT_LIMIT + 1]);

        $this->attemptLogin(self::PASSWORD);

        $this->browser->request('GET', $this->buildAdminLink('index'));
        $this->assertStringNotContainsString('Admin Login', $this->content(), 'The correct password was refused after the lockout ended.');
        $this->assertSame(0, $this->lockoutExpires());
        $this->assertSame(0, (int)$this->adminRow()['failed_logins'], 'The failed-login count was not reset by a successful login.');
    }

    public function testPasswordResetIsRefusedDuringALockout(): void
    {
        $this->updateAdmin(['lockout_expires' => time() + self::LOCKOUT_SECONDS]);

        $status = $this->requestPasswordReset(self::ADMIN_EMAIL);

        $this->assertSame(406, $status);
        $this->assertSame('', $this->adminRow()['reset_token'], 'A password reset was issued for a locked account.');
    }

    public function testPasswordResetIsIssuedWhenTheAccountIsNotLocked(): void
    {
        $status = $this->requestPasswordReset(self::ADMIN_EMAIL);

        $this->assertSame(200, $status);
        $this->assertNotSame('', $this->adminRow()['reset_token'], 'No password reset was issued.');
    }

    public function testPasswordResetPageStopsAfterRepeatedUnknownAddresses(): void
    {
        for ($attempt = 1; $attempt <= self::MAX_FORGOTTEN_PASSWORD_ATTEMPTS + 1; $attempt++) {
            $this->assertSame(200, $this->requestPasswordReset('unknown-' . $attempt . '@example.com'), "Attempt $attempt was refused too early.");
        }

        $this->assertSame(406, $this->requestPasswordReset(self::ADMIN_EMAIL));
        $this->assertSame('', $this->adminRow()['reset_token']);
    }

    public function testAWrongPasswordOnTheResetFormIsCounted(): void
    {
        $this->attemptPasswordChange('wrong-old-password');

        $this->assertStringContainsString('You entered the wrong username or password.', $this->content(), 'The reply names the password rules instead of the generic failure.');
        $this->assertSame(1, (int)$this->adminRow()['failed_logins'], 'A wrong password on the reset form was not counted.');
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

        $this->attemptPasswordChange('wrong-old-password');

        $this->assertStringContainsString('You entered the wrong username or password.', $this->content());
        $this->assertStringNotContainsString('Sorry, your new password was rejected.', $this->content(), 'The reply differs when the account holds a reset token.');
        $this->assertSame(1, (int)$this->adminRow()['failed_logins'], 'A wrong password was not counted for an account holding a reset token.');
        $this->assertNotSame('', $this->adminRow()['reset_token'], 'A failed guess cleared the live reset token.');
    }

    /**
     * The lockout empties the session, so whatever renders next has no language set. The login
     * form redirects at that point; the reset form has to do the same.
     */
    public function testALockoutOnTheResetFormDoesNotRenderFromTheEmptiedSession(): void
    {
        $this->updateAdmin(['failed_logins' => self::LOCKOUT_LIMIT + 1]);
        $before = $this->adminDebugLogs();

        $this->attemptPasswordChange('wrong-old-password');

        $complaints = [];
        foreach (array_diff($this->adminDebugLogs(), $before) as $log) {
            if (str_contains((string)file_get_contents($log), 'languages_code')) {
                $complaints[] = basename($log);
            }
        }
        $this->assertSame([], $complaints, 'The reset form rendered from the emptied session: ' . implode(', ', $complaints));
    }

    public function testTheResetFormRefusesTheCorrectPasswordDuringALockout(): void
    {
        $lockoutExpires = time() + self::LOCKOUT_SECONDS;
        $this->updateAdmin(['lockout_expires' => $lockoutExpires]);
        $passwordHash = $this->adminRow()['admin_pass'];

        $this->attemptPasswordChange(self::PASSWORD);

        $this->assertSame($passwordHash, $this->adminRow()['admin_pass'], 'The password was changed during a lockout.');
        $this->assertSame($lockoutExpires, $this->lockoutExpires(), 'The correct password changed or ended the lockout.');
        $this->assertStringContainsString('You entered the wrong username or password.', $this->content(), 'A locked account is reported differently from any other failure.');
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
        $this->assertSame(0, (int)$this->adminRow()['failed_logins'], 'A rejected new password was counted as a failed login.');
        $this->assertSame(0, $this->lockoutExpires());
    }

    private function attemptLogin(string $password): void
    {
        $this->browser->request('GET', HTTP_SERVER . '/admin/index.php');
        $this->assertStringContainsString('Admin Login', $this->content());
        $this->browser->submitForm('Submit', [
            'admin_name' => self::ADMIN_NAME,
            'admin_pass' => $password,
        ]);
    }

    /**
     * Post the expired-password change form, without going through the expired login that
     * normally renders it.
     */
    private function attemptPasswordChange(string $oldPassword, string $newPassword = 'NewPassword1'): void
    {
        $crawler = $this->browser->request('GET', HTTP_SERVER . '/admin/index.php');
        $token = (string)$crawler->filter('input[name="securityToken"]')->first()->attr('value');

        $this->browser->request('POST', HTTP_SERVER . '/admin/login.php', [
            'securityToken' => $token,
            'action' => 'rs' . $token,
            'admin_name-' . $token => self::ADMIN_NAME,
            'oldpwd-' . $token => $oldPassword,
            'newpwd-' . $token => $newPassword,
            'confpwd-' . $token => $newPassword,
        ]);
    }

    /**
     * The admin debug logs, written by the web request rather than by this process.
     */
    private function adminDebugLogs(): array
    {
        return glob(DIR_FS_CATALOG . 'logs/myDEBUG-adm-*') ?: [];
    }

    private function assertNotLoggedIn(): void
    {
        $this->browser->request('GET', $this->buildAdminLink('index'));
        $this->assertStringContainsString('Admin Login', $this->content(), 'The admin was logged in.');
    }

    /**
     * Returns the response status, or the status of the form page if it was refused.
     */
    private function requestPasswordReset(string $email): int
    {
        $this->browser->request('GET', $this->buildAdminLink('password_forgotten'));
        if ($this->browser->getResponse()->getStatusCode() !== 200) {
            return $this->browser->getResponse()->getStatusCode();
        }
        $this->browser->submitForm('Request Reset', ['admin_email' => $email]);

        return $this->browser->getResponse()->getStatusCode();
    }

    private function lockoutExpires(): int
    {
        return (int)$this->adminRow()['lockout_expires'];
    }

    private function adminRow(): array
    {
        return TestDb::selectOne('SELECT * FROM ' . TABLE_ADMIN . ' WHERE admin_name = :name', [':name' => self::ADMIN_NAME]);
    }

    private function updateAdmin(array $values): void
    {
        TestDb::update(TABLE_ADMIN, $values, 'admin_name = :name', [':name' => self::ADMIN_NAME]);
    }

    private function resetAdmin(): void
    {
        $this->updateAdmin(['failed_logins' => 0, 'lockout_expires' => 0, 'reset_token' => '']);
    }

    private function content(): string
    {
        return (string)$this->browser->getResponse()->getContent();
    }
}
