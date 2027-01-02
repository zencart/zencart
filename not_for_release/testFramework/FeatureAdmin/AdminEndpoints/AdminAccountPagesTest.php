<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

namespace Tests\FeatureAdmin\AdminEndpoints;

use Tests\Support\Database\TestDb;
use Tests\Support\zcInProcessFeatureTestCaseAdmin;

#[\PHPUnit\Framework\Attributes\Group('parallel-candidate')]
class AdminAccountPagesTest extends zcInProcessFeatureTestCaseAdmin
{
    protected $runTestInSeparateProcess = true;
    protected $preserveGlobalState = false;

    public function testAdminAccountPageIsReachableAfterInitialSetup(): void
    {
        $this->completeInitialAdminSetup();

        $this->visitAdminCommand('admin_account')
            ->assertOk()
            ->assertSee('Admin Account')
            ->assertSee('Pwd Last Change');
    }

    public function testRejectedEmailAddressRedisplaysTheForm(): void
    {
        $this->completeInitialAdminSetup();
        $email = TestDb::selectValue('SELECT admin_email FROM admin WHERE admin_name = :name', [':name' => 'Admin']);

        $this->postAdmin('/admin/index.php?cmd=admin_account', [
            'securityToken' => $this->visitAdminCommand('admin_account')->assertOk()->securityToken(),
            'action' => 'update',
            'email' => '',
        ])->assertOk()->assertSee('name="email"');

        $this->assertSame(
            $email,
            TestDb::selectValue('SELECT admin_email FROM admin WHERE admin_name = :name', [':name' => 'Admin']),
            'A rejected address may not be saved.'
        );
    }
}
