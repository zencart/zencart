<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license https://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 *
 * Customer::load() repairs an account whose customers_default_address_id isn't one of its own
 * address-book entries by pointing it at the first one. The address_book_id it passes comes from
 * the database as a string, and setDefaultAddressBookId() takes an int under strict_types, so the
 * repair threw a TypeError instead of running: loading such a customer (the admin customer list,
 * a delete) stopped with a fatal error.
 */

namespace Tests\Unit\testsSundry;

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\Traits\CustomerDbStubConcerns;
use Tests\Support\zcUnitTestCase;

#[RunTestsInSeparateProcesses]
class CustomerMissingDefaultAddressTest extends zcUnitTestCase
{
    use CustomerDbStubConcerns;

    public function setUp(): void
    {
        defined('IS_ADMIN_FLAG') || define('IS_ADMIN_FLAG', true);

        parent::setUp();

        $this->installCustomerDbStub();
        $this->addressBookRows = [$this->addressBookRow()];
    }

    public function tearDown(): void
    {
        $this->removeCustomerDbStub();
        parent::tearDown();
    }

    public function testAMissingDefaultAddressIsRepairedFromTheFirstAddress(): void
    {
        $this->customerRowOverrides = ['customers_default_address_id' => '0'];

        $customer = new \Customer(self::STUB_CUSTOMER_ID);

        $this->assertSame(self::STUB_ADDRESS_BOOK_ID, $customer->getData('customers_default_address_id'));
        $this->assertSame('1 Test Way', $customer->getData('street_address'));

        $updates = array_values(array_filter(
            $this->queries,
            static fn (string $sql): bool => str_contains($sql, 'SET customers_default_address_id')
        ));
        $this->assertCount(1, $updates);
        $this->assertStringContainsString('customers_default_address_id = ' . self::STUB_ADDRESS_BOOK_ID, $updates[0]);
    }

    public function testAValidDefaultAddressIsLeftAlone(): void
    {
        $customer = new \Customer(self::STUB_CUSTOMER_ID);

        $this->assertSame('1 Test Way', $customer->getData('street_address'));
        $this->assertSame(
            [],
            array_values(array_filter(
                $this->queries,
                static fn (string $sql): bool => str_contains($sql, 'SET customers_default_address_id')
            ))
        );
    }
}
