<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

declare(strict_types=1);

namespace Tests\FeatureStore\StoreEndpoints;

use Tests\Support\Database\TestDb;
use Tests\Support\Traits\CustomerAccountConcerns;
use Tests\Support\zcInProcessFeatureTestCaseStore;

/**
 * A download is served only while its order's status is within the Downloads Controller range
 * (DOWNLOADS_CONTROLLER_ORDERS_STATUS to DOWNLOADS_CONTROLLER_ORDERS_STATUS_END, 2 to 4 in the demo data),
 * so a Pending order, not yet paid, cannot be downloaded. The download page checks this itself, not
 * only the order pages that list the links. The day and count limits still apply.
 *
 * Orders are seeded for the test customer with the demo download, download/unreal.zip.
 *
 * The in-process runner does not capture a file streamed by the page, so a served download is shown by
 * its count going down. A refused download leaves the count as it was.
 */
#[\PHPUnit\Framework\Attributes\Group('parallel-candidate')]
class DownloadOrderStatusTest extends zcInProcessFeatureTestCaseStore
{
    use CustomerAccountConcerns;

    protected $runTestInSeparateProcess = true;
    protected $preserveGlobalState = false;

    private const PROFILE = 'florida-basic1';
    private const FILENAME = 'unreal.zip';
    private const MARKER = 'Download status test';
    private const PENDING = 1;
    private const PROCESSING = 2;

    private ?\Tests\Support\InProcess\FeatureResponse $response = null;
    private int $customerId;
    private string $email;

    public function setUp(): void
    {
        parent::setUp();
        $profile = $this->createCustomerAccountOrLogin(self::PROFILE);
        $this->email = $profile['email_address'];
        $this->customerId = (int)$this->getCustomerIdFromEmail($this->email);
        $this->removeOrders();
        // Stream the file rather than redirect to a link in pub/, so the response carries it.
        $this->setConfiguration('DOWNLOAD_BY_REDIRECT', 'false');
    }

    public function tearDown(): void
    {
        $this->removeOrders();
        $this->setConfiguration('DOWNLOAD_BY_REDIRECT', 'true');
        parent::tearDown();
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function testPendingOrderIsNotDownloaded(): void
    {
        [$orderId, $downloadId] = $this->addOrder(self::PENDING);

        $this->download($orderId, $downloadId);

        $this->assertNotServed();
        $this->assertSame(3, $this->downloadCount($downloadId), 'The download count changed for a Pending order.');
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function testOrderInTheDownloadRangeIsDownloaded(): void
    {
        [$orderId, $downloadId] = $this->addOrder(self::PROCESSING);

        $this->download($orderId, $downloadId);

        $this->assertFalse($this->response->isRedirect(), 'The download was redirected away.');
        $this->assertSame(2, $this->downloadCount($downloadId), 'The download count did not go down.');
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function testExpiredDownloadIsRefused(): void
    {
        [$orderId, $downloadId] = $this->addOrder(self::PROCESSING, date('Y-m-d H:i:s', strtotime('-30 days')));

        $this->download($orderId, $downloadId);

        $this->assertNotServed();
        $this->assertStringContainsString('download_time_out', (string)$this->response->redirectLocation());
        $this->assertSame(3, $this->downloadCount($downloadId));
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function testUsedUpDownloadIsRefused(): void
    {
        [$orderId, $downloadId] = $this->addOrder(self::PROCESSING, null, 0);

        $this->download($orderId, $downloadId);

        $this->assertNotServed();
        $this->assertSame(0, $this->downloadCount($downloadId));
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function testOrderPageLinksTheDownloadOnlyInTheDownloadRange(): void
    {
        [$pendingId] = $this->addOrder(self::PENDING);
        [$processingId] = $this->addOrder(self::PROCESSING);

        $pending = $this->getSslMainPage('account_history_info&order_id=' . $pendingId)->assertOk();
        $this->assertStringNotContainsString('main_page=download', $pending->content, 'A Pending order links its download.');

        $processing = $this->getSslMainPage('account_history_info&order_id=' . $processingId)->assertOk();
        $this->assertStringContainsString('main_page=download&amp;order=' . $processingId, $processing->content, 'A Processing order does not link its download.');
    }

    private function download(int $orderId, int $downloadId): void
    {
        $this->response = $this->get('/index.php?main_page=download&order=' . $orderId . '&id=' . $downloadId);
    }

    private function assertNotServed(): void
    {
        $this->assertNull($this->response->header('content-disposition'), 'The file was sent as a download.');
        $this->assertStringNotContainsString(file_get_contents(DIR_FS_CATALOG . 'download/' . self::FILENAME), $this->content(), 'The file was sent.');
    }

    /**
     * @return array{int, int} the order id and its download id
     */
    private function addOrder(int $status, ?string $datePurchased = null, int $downloadCount = 3): array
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
        $orderId = TestDb::insert(TABLE_ORDERS, $order + [
            'customers_id' => $this->customerId,
            'customers_email_address' => $this->email,
            'payment_method' => self::MARKER,
            'payment_module_code' => 'moneyorder',
            'date_purchased' => $datePurchased ?? date('Y-m-d H:i:s'),
            'orders_status' => $status,
            'currency' => 'USD',
            'currency_value' => 1,
            'order_total' => 10,
            'order_tax' => 0,
        ]);
        $ordersProductsId = TestDb::insert(TABLE_ORDERS_PRODUCTS, [
            'orders_id' => $orderId,
            'products_id' => 22,
            'products_model' => 'PC-UNTM',
            'products_name' => 'Unreal Tournament',
            'products_price' => 10,
            'final_price' => 10,
            'products_tax' => 0,
            'products_quantity' => 1,
            'products_prid' => '22',
        ]);
        $downloadId = TestDb::insert(TABLE_ORDERS_PRODUCTS_DOWNLOAD, [
            'orders_id' => $orderId,
            'orders_products_id' => $ordersProductsId,
            'orders_products_filename' => self::FILENAME,
            'download_maxdays' => 7,
            'download_count' => $downloadCount,
            'products_prid' => '22',
        ]);

        return [$orderId, $downloadId];
    }

    private function downloadCount(int $downloadId): int
    {
        return (int)TestDb::selectValue(
            'SELECT download_count FROM ' . TABLE_ORDERS_PRODUCTS_DOWNLOAD . ' WHERE orders_products_download_id = :id',
            [':id' => $downloadId]
        );
    }

    private function removeOrders(): void
    {
        $orderIds = TestDb::pdo()->prepare('SELECT orders_id FROM ' . TABLE_ORDERS . ' WHERE payment_method = :marker');
        $orderIds->execute([':marker' => self::MARKER]);
        foreach ($orderIds->fetchAll(\PDO::FETCH_COLUMN) as $orderId) {
            foreach ([TABLE_ORDERS_PRODUCTS_DOWNLOAD, TABLE_ORDERS_PRODUCTS, TABLE_ORDERS] as $table) {
                TestDb::pdo()->prepare('DELETE FROM ' . $table . ' WHERE orders_id = :id')->execute([':id' => $orderId]);
            }
        }
    }

    private function content(): string
    {
        return (string)$this->response?->content;
    }
}
