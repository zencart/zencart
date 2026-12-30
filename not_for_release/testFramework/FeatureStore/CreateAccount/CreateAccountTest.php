<?php

namespace Tests\FeatureStore\CreateAccount;

use Tests\Support\Database\TestDb;
use Tests\Support\helpers\ProfileManager;
use Tests\Support\zcInProcessFeatureTestCaseStore;

#[\PHPUnit\Framework\Attributes\Group('parallel-candidate')]
class CreateAccountTest extends zcInProcessFeatureTestCaseStore
{
    protected $runTestInSeparateProcess = true;
    protected $preserveGlobalState = false;

    public function testCreateAccountNoDropdown(): void
    {
        $profile = ProfileManager::getProfile('florida-basic1');

        $response = $this->submitCreateAccountForm($profile)
            ->assertRedirect('main_page=create_account_success');

        $this->followRedirect($response)
            ->assertOk()
            ->assertSee('Your Account Has Been Created!');

        $this->assertCustomerWasCreated($profile, 18);
    }

    public function testCreateAccountWithDropdown(): void
    {
        $profile = ProfileManager::getProfile('florida-basic2');

        $response = $this->submitCreateAccountForm($profile)
            ->assertRedirect('main_page=create_account_success');

        $this->followRedirect($response)
            ->assertOk()
            ->assertSee('Your Account Has Been Created!');

        $this->assertCustomerWasCreated($profile, (int) $profile['zone_id']);
    }

    public function testSuccessPageOffersDeleteOnlyForNonPrimaryAddresses(): void
    {
        $profile = ProfileManager::getProfile('florida-basic1');
        // Own email, so this new account doesn't collide with the one created by an earlier test.
        $profile['email_address'] = 'primary-address@example.com';

        $response = $this->submitCreateAccountForm($profile)
            ->assertRedirect('main_page=create_account_success');

        $page = $this->followRedirect($response)
            ->assertOk()
            ->assertSee('Your Account Has Been Created!');

        $customer = TestDb::selectOne(
            'SELECT customers_id, customers_default_address_id FROM customers WHERE customers_email_address = :email LIMIT 1',
            [':email' => $profile['email_address']]
        );
        $this->assertNotNull($customer);
        $primaryId = (int) $customer['customers_default_address_id'];

        $this->assertSame([$primaryId], $this->addressLinkIds($page->content, 'edit'));
        $this->assertSame([], $this->addressLinkIds($page->content, 'delete'));

        $secondaryId = (int) TestDb::insert('address_book', [
            'customers_id' => (int) $customer['customers_id'],
            'entry_firstname' => 'Second',
            'entry_lastname' => 'Address',
            'entry_street_address' => '456 Secondary St',
            'entry_postcode' => '87101',
            'entry_city' => 'Albuquerque',
            'entry_country_id' => 223,
            'entry_zone_id' => 42,
            'entry_state' => '',
            'entry_gender' => 'm',
            'entry_company' => '',
            'entry_suburb' => '',
        ]);

        $page = $this->getSslMainPage('create_account_success')
            ->assertOk()
            ->assertSee('Second Address');

        $editIds = $this->addressLinkIds($page->content, 'edit');
        sort($editIds);
        $this->assertSame([$primaryId, $secondaryId], $editIds);
        $this->assertSame([$secondaryId], $this->addressLinkIds($page->content, 'delete'));
    }

    /**
     * Address-book ids linked from the page for the given address_book_process action (edit or delete).
     */
    private function addressLinkIds(string $html, string $action): array
    {
        preg_match_all('/main_page=address_book_process(?:&amp;|&)' . $action . '=(\d+)/', $html, $matches);

        return array_map('intval', $matches[1]);
    }

    private function assertCustomerWasCreated(array $profile, int $expectedZoneId): void
    {
        $customer = TestDb::selectOne(
            'SELECT customers_id, customers_firstname FROM customers WHERE customers_email_address = :email LIMIT 1',
            [':email' => $profile['email_address']]
        );
        $this->assertNotNull($customer);
        $this->assertEquals($profile['firstname'], $customer['customers_firstname']);

        $address = TestDb::selectOne(
            'SELECT entry_street_address, entry_zone_id FROM address_book WHERE customers_id = :customer_id ORDER BY address_book_id ASC LIMIT 1',
            [':customer_id' => (int) $customer['customers_id']]
        );
        $this->assertNotNull($address);
        $this->assertEquals($profile['street_address'], $address['entry_street_address']);
        $this->assertEquals($expectedZoneId, (int) $address['entry_zone_id']);
    }
}
