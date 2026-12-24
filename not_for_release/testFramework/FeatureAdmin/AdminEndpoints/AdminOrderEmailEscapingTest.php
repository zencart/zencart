<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

declare(strict_types=1);

namespace Tests\FeatureAdmin\AdminEndpoints;

use Tests\Support\Database\TestDb;
use Tests\Support\zcInProcessFeatureTestCaseAdmin;

/**
 * The order screen, invoice and packing slip show the customer's email address inside a mailto link.
 * The address is copied from the customer record when the order is placed, and a quoted address such as
 * `" autofocus onfocus=x"@a.co` passes the address validation with its quote and spaces intact, so the
 * pages must escape it. Otherwise the quote closes the href and adds attributes to the link.
 */
#[\PHPUnit\Framework\Attributes\Group('parallel-candidate')]
class AdminOrderEmailEscapingTest extends zcInProcessFeatureTestCaseAdmin
{
    protected $runTestInSeparateProcess = true;
    protected $preserveGlobalState = false;

    private const MARKER = 'order-email-escaping-test';
    private const EMAIL = '" autofocus onfocus=x"@a.co';

    public function setUp(): void
    {
        parent::setUp();
        $this->removeFixtures();
    }

    public function tearDown(): void
    {
        $this->removeFixtures();
        parent::tearDown();
    }

    public static function orderPages(): array
    {
        return [
            'order screen' => ['orders&action=edit&oID='],
            'invoice' => ['invoice&oID='],
            'packing slip' => ['packingslip&oID='],
        ];
    }

    #[\PHPUnit\Framework\Attributes\Test]
    #[\PHPUnit\Framework\Attributes\DataProvider('orderPages')]
    public function testCustomerEmailIsEscaped(string $page): void
    {
        $this->completeInitialAdminSetup();
        $orderId = $this->addOrder();

        $content = $this->getAdmin('/admin/index.php?cmd=' . $page . $orderId)->assertOk()->content;

        $this->assertStringContainsString('href="mailto:&quot; autofocus onfocus=x&quot;@a.co"', $content);
        $this->assertStringNotContainsString('href="mailto:" autofocus', $content, 'The address broke out of the href.');
        $this->assertStringNotContainsString(self::EMAIL, $content, 'The address was printed unescaped.');
    }

    private function addOrder(): int
    {
        $address = [
            'name' => 'Dirk Gently',
            'street_address' => '1234 Main St',
            'city' => 'Miami',
            'postcode' => '33101',
            'state' => 'Florida',
            'country' => 'United States',
            'address_format_id' => 2,
        ];
        $order = [];
        foreach (['customers', 'delivery', 'billing'] as $prefix) {
            foreach ($address as $field => $value) {
                $order[$prefix . '_' . $field] = $value;
            }
        }

        return TestDb::insert(TABLE_ORDERS, $order + [
            'customers_id' => 0,
            'customers_email_address' => self::EMAIL,
            'payment_method' => self::MARKER,
            'payment_module_code' => 'moneyorder',
            'date_purchased' => date('Y-m-d H:i:s'),
            'orders_status' => 1,
            'currency' => 'USD',
            'currency_value' => 1,
            'order_total' => 10,
            'order_tax' => 0,
        ]);
    }

    private function removeFixtures(): void
    {
        TestDb::pdo()->prepare('DELETE FROM ' . TABLE_ORDERS . ' WHERE payment_method = :marker')->execute([':marker' => self::MARKER]);
    }
}
