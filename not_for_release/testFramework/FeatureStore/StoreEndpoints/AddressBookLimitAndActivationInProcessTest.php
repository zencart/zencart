<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

declare(strict_types=1);

namespace Tests\FeatureStore\StoreEndpoints;

use Tests\Support\Database\TestDb;
use Tests\Support\helpers\ProfileManager;
use Tests\Support\Traits\CustomerAccountConcerns;
use Tests\Support\zcInProcessFeatureTestCaseStore;

/**
 * The add-address form is hidden once the address book is full, but the POST can still be sent
 * directly, so the page must refuse it. An account whose email address has not been confirmed
 * may reach the activation page and little else. Status 2 (can browse, pending approval) is used because
 * status 1 already sends every page to the authorization page.
 */
#[\PHPUnit\Framework\Attributes\Group('parallel-candidate')]
class AddressBookLimitAndActivationInProcessTest extends zcInProcessFeatureTestCaseStore
{
    use CustomerAccountConcerns;

    protected $runTestInSeparateProcess = true;
    protected $preserveGlobalState = false;

    #[\PHPUnit\Framework\Attributes\Test]
    public function testAddingAnAddressIsRefusedOnceTheAddressBookIsFull(): void
    {
        $this->setConfiguration('MAX_ADDRESS_BOOK_ENTRIES', '5');
        $profile = $this->createCustomerAccountOrLogin('florida-basic2');
        $customerId = (int)$this->getCustomerIdFromEmail($profile['email_address']);
        $newAddress = ProfileManager::getProfile('US-not-florida-basic');

        $page = $this->getSslMainPage('address_book_process')->assertOk();
        $entriesBefore = $this->addressCount($customerId);
        $this->setConfiguration('MAX_ADDRESS_BOOK_ENTRIES', (string)$entriesBefore);

        $response = $this->postSslMainPage('address_book_process', array_merge(
            $page->formDefaults('addressbook'),
            [
                'action' => 'process',
                'firstname' => 'Overflow',
                'lastname' => 'Address',
                'street_address' => $newAddress['street_address'],
                'city' => $newAddress['city'],
                'state' => $newAddress['state'],
                'zone_id' => $newAddress['zone_id'],
                'postcode' => $newAddress['postcode'],
                'zone_country_id' => $newAddress['zone_country_id'],
            ]
        ));

        $response->assertRedirect('main_page=address_book');
        $this->followRedirect($response)
            ->assertOk()
            ->assertSee('Your address book is full.');
        $this->assertSame($entriesBefore, $this->addressCount($customerId), 'An address was added to a full address book.');
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function testAddingAnAddressStillWorksBelowTheLimit(): void
    {
        $this->setConfiguration('MAX_ADDRESS_BOOK_ENTRIES', '5');
        $profile = $this->createCustomerAccountOrLogin('florida-basic2');
        $customerId = (int)$this->getCustomerIdFromEmail($profile['email_address']);
        $newAddress = ProfileManager::getProfile('US-not-florida-basic');

        $page = $this->getSslMainPage('address_book_process')->assertOk();
        $entriesBefore = $this->addressCount($customerId);
        $this->setConfiguration('MAX_ADDRESS_BOOK_ENTRIES', (string)($entriesBefore + 1));

        $this->postSslMainPage('address_book_process', array_merge(
            $page->formDefaults('addressbook'),
            [
                'action' => 'process',
                'firstname' => 'Allowed',
                'lastname' => 'Address',
                'street_address' => $newAddress['street_address'],
                'city' => $newAddress['city'],
                'state' => $newAddress['state'],
                'zone_id' => $newAddress['zone_id'],
                'postcode' => $newAddress['postcode'],
                'zone_country_id' => $newAddress['zone_country_id'],
            ]
        ))->assertRedirect('main_page=address_book');

        $this->assertSame($entriesBefore + 1, $this->addressCount($customerId));
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function testAnAccountAwaitingActivationIsSentToTheAuthorizationPage(): void
    {
        $profile = $this->createCustomerAccountOrLogin('florida-basic1');
        $customerId = (int)$this->getCustomerIdFromEmail($profile['email_address']);

        TestDb::update('customers', ['activation_required' => 1, 'customers_authorization' => 2], 'customers_id = ' . $customerId);

        $this->getMainPage('shopping_cart')->assertRedirect('main_page=customers_authorization');
        $edit = $this->getSslMainPage('account_edit');
        $this->assertFalse($edit->isRedirect(), 'account_edit redirected to ' . $edit->redirectLocation());
    }

    private function addressCount(int $customerId): int
    {
        return (int)TestDb::selectValue('SELECT COUNT(*) FROM address_book WHERE customers_id = :id', [':id' => $customerId]);
    }
}
