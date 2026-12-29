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
 * zen_delete_user() and zen_delete_profile() refuse to remove the last admin, the signed-in
 * admin, or a profile that still has users attached, and each refusal reads a language define.
 * While a define was missing the request died with "Undefined constant" instead of returning
 * to the listing with the row intact.
 */
#[\PHPUnit\Framework\Attributes\Group('parallel-candidate')]
class AdminAccessDeleteGuardsTest extends zcInProcessFeatureTestCaseAdmin
{
    public function testUserDeleteConfirmRefusesLastAdminAndSelf(): void
    {
        $this->completeInitialAdminSetup();

        $adminId = $this->signedInAdminId();
        $this->assertSame(1, $this->adminCount(), 'Initial setup is expected to leave a single admin.');

        /**
         * Only one admin exists, so this is both the last admin and the signed-in admin:
         * ERROR_CANNOT_DELETE_LAST_ADMIN.
         */
        $this->postUserDeleteConfirm($adminId)
            ->assertOk()
            ->assertSee('Admin Users');

        TestDb::insert('admin', [
            'admin_name' => 'SecondAdmin',
            'admin_email' => 'second-admin@example.com',
            'admin_profile' => $this->signedInAdminProfileId(),
            'admin_pass' => password_hash('Adminpass123', PASSWORD_DEFAULT),
        ]);

        /**
         * Another admin now remains, so deleting the signed-in admin is refused by the second
         * guard instead: ERROR_CANNOT_DELETE_SELF.
         */
        $this->postUserDeleteConfirm($adminId)
            ->assertOk()
            ->assertSee('Admin Users')
            ->assertSee('SecondAdmin');

        $this->assertSame(2, $this->adminCount(), 'Neither refusal may delete an admin.');
    }

    public function testProfileDeleteConfirmRefusesProfileWithUsersAttached(): void
    {
        $this->completeInitialAdminSetup();

        $profileId = $this->signedInAdminProfileId();
        $this->assertGreaterThan(0, $profileId);

        $response = $this->getAdmin('/admin/index.php?cmd=profiles&action=delete_confirm&profile=' . $profileId);

        $this->followAdminRedirect($response)
            ->assertOk()
            ->assertSee('User Profiles');

        $this->assertSame(
            '1',
            (string) TestDb::selectValue(
                'SELECT COUNT(*) FROM admin_profiles WHERE profile_id = :profile_id',
                [':profile_id' => $profileId]
            ),
            'The refusal may not delete a profile that still has users attached.'
        );
    }

    /**
     * The listing never draws a delete form for the signed-in admin, so these guards only ever
     * see a hand-built post; the admin security token still has to come from a real page.
     */
    private function postUserDeleteConfirm(int $userId): FeatureResponse
    {
        $securityToken = $this->getAdmin('/admin/index.php?cmd=users&action=add')
            ->assertOk()
            ->securityToken();
        $this->assertNotNull($securityToken);

        return $this->postAdmin('/admin/index.php?cmd=users&action=delete_confirm', [
            'securityToken' => $securityToken,
            'user' => (string) $userId,
        ]);
    }

    private function signedInAdminId(): int
    {
        return (int) TestDb::selectValue(
            'SELECT admin_id FROM admin WHERE admin_name = :name LIMIT 1',
            [':name' => 'Admin']
        );
    }

    private function signedInAdminProfileId(): int
    {
        return (int) TestDb::selectValue(
            'SELECT admin_profile FROM admin WHERE admin_id = :admin_id LIMIT 1',
            [':admin_id' => $this->signedInAdminId()]
        );
    }

    private function adminCount(): int
    {
        return (int) TestDb::selectValue('SELECT COUNT(*) FROM admin');
    }
}
