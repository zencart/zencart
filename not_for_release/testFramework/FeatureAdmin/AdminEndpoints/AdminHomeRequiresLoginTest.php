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
 * admin/home.php shows the setup wizard (index_setup_wizard.php) or the dashboard (index_dashboard.php)
 * after application_top.php has checked for a logged-in admin. admin/index.php can also load either file
 * by name, before that check runs, so each file must refuse to run without a logged-in admin itself.
 */
#[\PHPUnit\Framework\Attributes\Group('parallel-candidate')]
class AdminHomeRequiresLoginTest extends zcInProcessFeatureTestCaseAdmin
{
    protected $runTestInSeparateProcess = true;
    protected $preserveGlobalState = false;

    private const CHANGED_VALUE = 'Changed without a login';
    private const CHANGED_EMAIL = 'changed-without-login@example.com';

    public function testSetupWizardRefusesAVisitorWhoIsNotLoggedIn(): void
    {
        $storeName = $this->configurationValue('STORE_NAME');
        $ownerEmail = $this->configurationValue('STORE_OWNER_EMAIL_ADDRESS');

        $response = $this->postAdmin('/admin/index.php?cmd=index_setup_wizard&action=update', [
            'store_name' => self::CHANGED_VALUE,
            'store_owner' => self::CHANGED_VALUE,
            'store_owner_email' => self::CHANGED_EMAIL,
            'zone_country_id' => '223',
            'zone_id' => '18',
            'store_address' => self::CHANGED_VALUE,
        ]);

        $response->assertSee('Illegal Access');
        $this->assertSame($storeName, $this->configurationValue('STORE_NAME'), 'The store name was changed without a login.');
        $this->assertSame($ownerEmail, $this->configurationValue('STORE_OWNER_EMAIL_ADDRESS'), 'The owner email was changed without a login.');
    }

    public function testDashboardRefusesAVisitorWhoIsNotLoggedIn(): void
    {
        $this->getAdmin('/admin/index.php?cmd=index_dashboard')
            ->assertSee('Illegal Access');
    }

    public function testDashboardStillShowsForALoggedInAdmin(): void
    {
        $this->completeInitialAdminSetup();

        $this->visitAdminHome()
            ->assertOk()
            ->assertSee('Admin Home');
    }

    private function configurationValue(string $key): string
    {
        return (string) TestDb::selectValue(
            'SELECT configuration_value FROM configuration WHERE configuration_key = :key',
            [':key' => $key]
        );
    }
}
