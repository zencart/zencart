<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

declare(strict_types=1);

namespace Tests\FeatureStore\CreateAccount;

use App\Models\Customer;
use Tests\Support\helpers\ProfileManager;
use Tests\Support\Traits\CustomerAccountConcerns;
use Tests\Support\zcFeatureTestCaseStore;

/**
 * An email address that differs from an existing one only by letter case belongs to the same mailbox, so it
 * cannot be used to open a second account.
 */
class CaseInsensitiveEmailTest extends zcFeatureTestCaseStore
{
    use CustomerAccountConcerns;

    public function testAddressDifferingOnlyByCaseIsRefused(): void
    {
        $profile = $this->createCustomerAccountOrLogin('florida-basic1');
        $this->logoutCustomer();

        $second = ProfileManager::getProfile('florida-basic1');
        $second['email_address'] = strtoupper($profile['email_address']);
        $this->assertNotSame($profile['email_address'], $second['email_address']);

        $this->browser->request('GET', HTTP_SERVER . '/index.php?main_page=create_account');
        $this->browser->submitForm('Submit the Information', $second);

        $this->assertStringContainsString('already has a record of that email address', (string)$this->browser->getResponse()->getContent());
        $this->assertSame(1, Customer::whereRaw('LOWER(customers_email_address) = ?', [strtolower($profile['email_address'])])->count());
    }
}
