<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

declare(strict_types=1);

namespace Tests\FeatureAdmin\AdminEndpoints;

use Tests\Support\zcFeatureTestCaseAdmin;

/**
 * admin/home.php shows the setup wizard (index_setup_wizard.php) or the dashboard (index_dashboard.php)
 * after application_top.php has checked for a logged-in admin. admin/index.php can also load either file
 * by name, before that check runs, so each file must refuse to run without a logged-in admin itself.
 */
class AdminHomeRequiresLoginTest extends zcFeatureTestCaseAdmin
{
    private const CHANGED_VALUE = 'Changed without a login';
    private const CHANGED_EMAIL = 'changed-without-login@example.com';

    public function setUp(): void
    {
        parent::setUp();
        $this->runCustomSeeder('StoreWizardSeeder');
    }

    public function tearDown(): void
    {
        $this->runCustomSeeder('StoreWizardSeeder');
        parent::tearDown();
    }

    public function testSetupWizardRefusesAVisitorWhoIsNotLoggedIn(): void
    {
        $storeName = $this->getConfigurationSetting('STORE_NAME');
        $ownerEmail = $this->getConfigurationSetting('STORE_OWNER_EMAIL_ADDRESS');

        $this->browser->request('POST', HTTP_SERVER . '/admin/index.php?cmd=index_setup_wizard&action=update', [
            'store_name' => self::CHANGED_VALUE,
            'store_owner' => self::CHANGED_VALUE,
            'store_owner_email' => self::CHANGED_EMAIL,
            'zone_country_id' => '223',
            'zone_id' => '18',
            'store_address' => self::CHANGED_VALUE,
        ]);

        $this->assertStringContainsString('Illegal Access', $this->content());
        $this->assertSame($storeName, $this->getConfigurationSetting('STORE_NAME'), 'The store name was changed without a login.');
        $this->assertSame($ownerEmail, $this->getConfigurationSetting('STORE_OWNER_EMAIL_ADDRESS'), 'The owner email was changed without a login.');
    }

    public function testDashboardRefusesAVisitorWhoIsNotLoggedIn(): void
    {
        $this->browser->request('GET', HTTP_SERVER . '/admin/index.php?cmd=index_dashboard');

        $this->assertStringContainsString('Illegal Access', $this->content());
    }

    public function testSetupWizardStillSavesForALoggedInAdmin(): void
    {
        $this->browserAdminLogin();
        $this->setConfiguration('STORE_NAME', '');

        $this->browser->request('GET', $this->buildAdminLink('index'));
        $this->assertStringContainsString('setupWizardForm', $this->content(), 'The setup wizard was not shown while the store name was empty.');

        $this->browser->submitForm('Update', [
            'store_name' => 'Wizard Store',
            'store_owner' => 'Wizard Owner',
            'store_owner_email' => 'wizard@example.com',
            'store_address' => 'Wizard Store, 1 Main St',
        ]);

        $this->assertSame('Wizard Store', $this->getConfigurationSetting('STORE_NAME'));
        $this->assertSame('Wizard Owner', $this->getConfigurationSetting('STORE_OWNER'));
        $this->assertSame('wizard@example.com', $this->getConfigurationSetting('STORE_OWNER_EMAIL_ADDRESS'));
        $this->assertStringNotContainsString('setupWizardForm', $this->content(), 'The setup wizard was shown again after it saved.');
    }

    private function content(): string
    {
        return (string)$this->browser->getResponse()->getContent();
    }
}
