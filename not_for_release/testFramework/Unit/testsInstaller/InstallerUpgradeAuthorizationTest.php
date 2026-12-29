<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

namespace Tests\Unit\testsInstaller;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\Support\zcUnitTestCase;

/**
 * Process isolation on the session tests is declared both as docblock annotations (PHPUnit 9.6,
 * this branch's composer.lock) and as attributes (PHPUnit 10+, master); each version ignores the
 * form it does not understand, so the file ports between branches unchanged. The annotation is
 * load-bearing, not decorative: without isolation, PHPUnit's own progress output has already been
 * written, so session_name() in zc_install_start_installer_session() raises "Session name cannot
 * be changed after headers have already been sent" and phpunit.xml's convertWarningsToExceptions
 * turns that into an error.
 */
class InstallerUpgradeAuthorizationTest extends zcUnitTestCase
{
    private array $versionArray = [
        '1.5.8' => ['required' => '1.5.7'],
        '2.0.0' => ['required' => '1.5.8'],
        '2.1.0' => ['required' => '2.0.0'],
        '2.2.0' => ['required' => '2.1.0'],
    ];

    public function setUp(): void
    {
        parent::setUp();
        require_once DIR_FS_CATALOG . 'zc_install/includes/functions/general.php';
        $_SESSION = [];
    }

    public function tearDown(): void
    {
        /**
         * The session tests below start a real session; destroying it removes the session file
         * rather than leaving it for the garbage collector. The guard keeps this a no-op for
         * every other test in the class, which only treats $_SESSION as a plain array.
         */
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
        $_SESSION = [];
        parent::tearDown();
    }

    public function testUpgradeVersionsForDbVersionReturnsRemainingBatch(): void
    {
        $this->assertSame(
            ['2.0.0', '2.1.0', '2.2.0'],
            zc_install_upgrade_versions_for_db_version('1.5.8', $this->versionArray)
        );
    }

    public function testUpgradeVersionsForUnknownDbVersionReturnsNoBatch(): void
    {
        $this->assertSame([], zc_install_upgrade_versions_for_db_version('1.5.6', $this->versionArray));
    }

    public function testMissingAuthorizationFails(): void
    {
        $this->assertFalse(zc_install_is_upgrade_request_authorized('missing', '2.0.0'));
    }

    public function testValidAuthorizationAllowsOnlyAllowedVersions(): void
    {
        $nonce = zc_install_create_upgrade_authorization(1, '1.5.8', $this->versionArray);

        $this->assertNotSame('', $nonce);
        $this->assertTrue(zc_install_is_upgrade_request_authorized($nonce, '2.0.0'));
        $this->assertFalse(zc_install_is_upgrade_request_authorized($nonce, '1.5.8'));
    }

    public function testInvalidNonceFails(): void
    {
        zc_install_create_upgrade_authorization(1, '1.5.8', $this->versionArray);

        $this->assertFalse(zc_install_is_upgrade_request_authorized('invalid', '2.0.0'));
    }

    public function testExpiredAuthorizationFails(): void
    {
        $nonce = zc_install_create_upgrade_authorization(1, '1.5.8', $this->versionArray);
        $_SESSION[ZC_INSTALL_UPGRADE_AUTH_SESSION_KEY]['expires_at'] = time() - 1;

        $this->assertFalse(zc_install_is_upgrade_request_authorized($nonce, '2.0.0'));
        $this->assertArrayNotHasKey(ZC_INSTALL_UPGRADE_AUTH_SESSION_KEY, $_SESSION);
    }

    public function testAnAuthorizedStepSlidesTheExpiry(): void
    {
        $nonce = zc_install_create_upgrade_authorization(1, '1.5.8', $this->versionArray);
        $_SESSION[ZC_INSTALL_UPGRADE_AUTH_SESSION_KEY]['expires_at'] = time() + 5;

        $this->assertTrue(zc_install_is_upgrade_request_authorized($nonce, '2.0.0'));

        $this->assertGreaterThan(time() + ZC_INSTALL_UPGRADE_AUTH_TTL - 5, $_SESSION[ZC_INSTALL_UPGRADE_AUTH_SESSION_KEY]['expires_at']);
    }

    public function testARejectedStepDoesNotSlideTheExpiry(): void
    {
        $nonce = zc_install_create_upgrade_authorization(1, '1.5.8', $this->versionArray);
        $expiresAt = time() + 5;
        $_SESSION[ZC_INSTALL_UPGRADE_AUTH_SESSION_KEY]['expires_at'] = $expiresAt;

        $this->assertFalse(zc_install_is_upgrade_request_authorized('invalid', '2.0.0'));
        $this->assertFalse(zc_install_is_upgrade_request_authorized($nonce, '1.5.8'));

        $this->assertSame($expiresAt, $_SESSION[ZC_INSTALL_UPGRADE_AUTH_SESSION_KEY]['expires_at']);
    }

    public function testAuthorizationDoesNotConsumeVersionsSoFailedStepsCanBeRetried(): void
    {
        $nonce = zc_install_create_upgrade_authorization(1, '1.5.8', $this->versionArray);

        $this->assertTrue(zc_install_is_upgrade_request_authorized($nonce, '2.0.0'));
        $this->assertTrue(zc_install_is_upgrade_request_authorized($nonce, '2.0.0'));
        $this->assertTrue(zc_install_is_upgrade_request_authorized($nonce, '2.1.0'));
    }

    /**
     * Each version's SQL file runs in its own serial request under one nonce, so the window
     * has to survive the whole run rather than only the steps that fit in the first TTL.
     */
    public function testAuthorizedStepSlidesTheExpiryWindow(): void
    {
        $nonce = zc_install_create_upgrade_authorization(1, '1.5.8', $this->versionArray);
        $_SESSION[ZC_INSTALL_UPGRADE_AUTH_SESSION_KEY]['expires_at'] = time() + 5;

        $this->assertTrue(zc_install_is_upgrade_request_authorized($nonce, '2.0.0'));
        $this->assertGreaterThanOrEqual(
            time() + ZC_INSTALL_UPGRADE_AUTH_TTL - 1,
            $_SESSION[ZC_INSTALL_UPGRADE_AUTH_SESSION_KEY]['expires_at']
        );
    }

    public function testRejectedVersionDoesNotSlideTheExpiryWindow(): void
    {
        $nonce = zc_install_create_upgrade_authorization(1, '1.5.8', $this->versionArray);
        $nearExpiry = time() + 5;
        $_SESSION[ZC_INSTALL_UPGRADE_AUTH_SESSION_KEY]['expires_at'] = $nearExpiry;

        /** In this test setup, 1.5.8 is the current database version, so it is not in the allowed set. */
        $this->assertFalse(zc_install_is_upgrade_request_authorized($nonce, '1.5.8'));
        $this->assertSame($nearExpiry, $_SESSION[ZC_INSTALL_UPGRADE_AUTH_SESSION_KEY]['expires_at']);
    }

    public function testInvalidNonceDoesNotSlideTheExpiryWindow(): void
    {
        zc_install_create_upgrade_authorization(1, '1.5.8', $this->versionArray);
        $nearExpiry = time() + 5;
        $_SESSION[ZC_INSTALL_UPGRADE_AUTH_SESSION_KEY]['expires_at'] = $nearExpiry;

        $this->assertFalse(zc_install_is_upgrade_request_authorized('invalid', '2.0.0'));
        $this->assertSame($nearExpiry, $_SESSION[ZC_INSTALL_UPGRADE_AUTH_SESSION_KEY]['expires_at']);
    }

    /**
     * Admin credentials have just been accepted, so the id the browser arrived with must not be
     * the one the nonce is bound to (session fixation). The nonce must still validate afterwards,
     * because the upgrade page sends it on every batch request after this point.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAuthorizationRotatesTheSessionId(): void
    {
        $this->assertTrue(zc_install_start_installer_session());
        $this->assertSame(PHP_SESSION_ACTIVE, session_status());
        $originalId = session_id();
        $this->assertNotSame('', $originalId);

        $nonce = zc_install_create_upgrade_authorization(1, '1.5.8', $this->versionArray);

        $this->assertNotSame('', $nonce, 'authorization failed, so the session id was not regenerated');
        $this->assertNotSame($originalId, session_id());
        $this->assertTrue(zc_install_is_upgrade_request_authorized($nonce, '2.0.0'));
    }

    /**
     * Pins the `true` argument to session_regenerate_id(): the superseded session must be gone,
     * not left on disk for the garbage collector to reap at some later point.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAuthorizationDeletesTheSupersededSession(): void
    {
        if (ini_get('session.save_handler') !== 'files') {
            $this->markTestSkipped('Superseded-session removal is only observable on the files save handler.');
        }
        $savePath = session_save_path() !== '' ? session_save_path() : sys_get_temp_dir();

        /**
         * Write and close once, so the first session is committed to disk before it is replaced;
         * an uncommitted session has no file for the assertions below to be about.
         */
        $this->assertTrue(zc_install_start_installer_session());
        $originalId = session_id();
        $_SESSION['probe'] = 'written';
        session_write_close();
        $this->assertTrue(zc_install_start_installer_session());

        $supersededFile = $savePath . '/sess_' . $originalId;
        $this->assertFileExists($supersededFile, 'precondition: the first session was never written to disk');

        $this->assertNotSame('', zc_install_create_upgrade_authorization(1, '1.5.8', $this->versionArray));

        clearstatcache(true, $supersededFile);
        $this->assertFileDoesNotExist($supersededFile);
        $this->assertNotSame($originalId, session_id());
    }
}
