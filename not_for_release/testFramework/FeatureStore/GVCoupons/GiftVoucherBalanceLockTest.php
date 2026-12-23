<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

declare(strict_types=1);

namespace Tests\FeatureStore\GVCoupons;

use Tests\Support\Database\TestDb;
use Tests\Support\Traits\CustomerAccountConcerns;
use Tests\Support\zcInProcessFeatureTestCaseStore;

/**
 * Redeeming a gift certificate, spending a balance at checkout and sending one (gv_send) each check
 * the database, then write to it. Simultaneous requests could all pass the check: one certificate was
 * redeemed several times, and one balance paid for several orders.
 *
 * Each now holds a database lock (GET_LOCK) across its check and write: per certificate for a
 * redemption, per customer for spending a balance. The test server runs one request at a time, so
 * these tests hold the lock from the test's own database connection, as a simultaneous request
 * would, and check that the store refuses rather than going ahead without it. Each refusal waits for
 * the lock's timeout: 5 seconds for a redemption, 10 for a balance.
 */
#[\PHPUnit\Framework\Attributes\Group('parallel-candidate')]
class GiftVoucherBalanceLockTest extends zcInProcessFeatureTestCaseStore
{
    use CustomerAccountConcerns;

    protected $runTestInSeparateProcess = true;
    protected $preserveGlobalState = false;

    private const STARTING_BALANCE = 100.0;

    private string $customerEmail;
    private int $customerId;
    private array $heldLocks = [];

    public function setUp(): void
    {
        parent::setUp();
        $this->setConfiguration('DEFAULT_CURRENCY', 'USD');
        $profile = $this->createCustomerAccountOrLogin('florida-basic1');
        $this->customerEmail = $profile['email_address'];
        $this->customerId = (int)$this->getCustomerIdFromEmail($this->customerEmail);
        $this->addGiftVoucherBalance($this->customerEmail, self::STARTING_BALANCE);
    }

    public function tearDown(): void
    {
        // the test connection outlives the test, so a lock left held would block later tests
        foreach (array_keys($this->heldLocks) as $lockName) {
            $this->releaseLock($lockName);
        }
        parent::tearDown();
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function testRedeemIsRefusedWhileTheCertificateIsLocked(): void
    {
        $this->addGiftVoucherBalance($this->customerEmail, 0);
        [$couponId, $code] = $this->createGiftCertificate(10);

        $this->holdLock($this->lockName('redeem', $couponId));
        $this->visitGiftVoucherRedeem($code)
            ->assertOk()
            ->assertSee('may be invalid or has already been redeemed');
        $this->assertSame(0, $this->redemptionCount($couponId), 'The certificate was redeemed while another request held its lock.');
        $this->assertEqualsWithDelta(0.0, $this->balance(), 0.001);

        $this->releaseLock($this->lockName('redeem', $couponId));
        $this->visitGiftVoucherRedeem($code)
            ->assertOk()
            ->assertSee('Congratulations, you have redeemed a Gift Certificate worth $10.00.');
        $this->assertSame(1, $this->redemptionCount($couponId));
        $this->assertEqualsWithDelta(10.0, $this->balance(), 0.001);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function testRedeemAtCheckoutIsRefusedWhileTheCertificateIsLocked(): void
    {
        [$couponId, $code] = $this->createGiftCertificate(10);

        $this->goToPaymentPage();
        $this->holdLock($this->lockName('redeem', $couponId));
        $this->continueCheckoutPayment(['payment' => 'moneyorder', 'gv_redeem_code' => $code]);
        $this->assertSame(0, $this->redemptionCount($couponId), 'The certificate was redeemed while another request held its lock.');
        $this->assertEqualsWithDelta(self::STARTING_BALANCE, $this->balance(), 0.001);

        $this->releaseLock($this->lockName('redeem', $couponId));
        $this->continueCheckoutPayment(['payment' => 'moneyorder', 'gv_redeem_code' => $code]);
        $this->assertSame(1, $this->redemptionCount($couponId));
        $this->assertEqualsWithDelta(self::STARTING_BALANCE + 10, $this->balance(), 0.001);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function testCheckoutIsRefusedWhileTheBalanceIsLocked(): void
    {
        $ordersBefore = $this->orderCount();
        $this->goToPaymentPage();
        $this->continueCheckoutPayment(['payment' => 'moneyorder', 'cot_gv' => '10.00'])
            ->assertOk()
            ->assertSee('Order Confirmation');

        $this->holdLock($this->lockName('balance', $this->customerId));
        $refused = $this->confirmCheckoutOrder();
        $this->assertTrue($refused->isRedirect(), 'The checkout was not redirected.');
        $this->assertStringContainsString('checkout_payment', (string)$refused->redirectLocation(), 'The checkout was not sent back to the payment page.');
        $this->assertSame($ordersBefore, $this->orderCount(), 'An order was placed while another request held the balance lock.');
        $this->assertEqualsWithDelta(self::STARTING_BALANCE, $this->balance(), 0.001);

        // once the lock is free, the same checkout goes through and takes exactly the deduction
        $this->releaseLock($this->lockName('balance', $this->customerId));
        $this->continueCheckoutPayment(['payment' => 'moneyorder', 'cot_gv' => '10.00']);
        $accepted = $this->confirmCheckoutOrder();
        $this->assertTrue($accepted->isRedirect(), 'The order was not accepted.');
        $this->assertStringContainsString('checkout_success', (string)$accepted->redirectLocation());
        $this->assertSame($ordersBefore + 1, $this->orderCount());
        $this->assertEqualsWithDelta(self::STARTING_BALANCE - 10, $this->balance(), 0.001);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function testSendIsRefusedWhileTheBalanceIsLocked(): void
    {
        $vouchersBefore = $this->giftVoucherCount();
        $page = $this->submitGiftVoucherSendForm(['to_name' => 'Tom Bombadil', 'email' => 'friend@example.com', 'amount' => '25', 'message' => '']);

        $this->holdLock($this->lockName('balance', $this->customerId));
        $this->confirmGiftVoucherSend($page);
        $this->assertSame($vouchersBefore, $this->giftVoucherCount(), 'A certificate was sent while another request held the balance lock.');
        $this->assertEqualsWithDelta(self::STARTING_BALANCE, $this->balance(), 0.001);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function testRedeemedCertificateIsNotCreditedAgain(): void
    {
        [$couponId, $code] = $this->createGiftCertificate(10);

        $this->visitGiftVoucherRedeem($code)->assertOk()->assertSee('you have redeemed a Gift Certificate worth $10.00.');
        $this->assertEqualsWithDelta(self::STARTING_BALANCE + 10, $this->balance(), 0.001);

        $this->visitGiftVoucherRedeem($code)->assertOk()->assertSee('may be invalid or has already been redeemed');
        $this->assertSame(1, $this->redemptionCount($couponId));
        $this->assertEqualsWithDelta(self::STARTING_BALANCE + 10, $this->balance(), 0.001, 'The certificate was credited a second time.');
    }

    /**
     * With a blank message, zen_mail() fills the HTML message slot from the text body, which holds the
     * recipient name as typed. The name must reach the archived HTML only in its escaped form.
     */
    #[\PHPUnit\Framework\Attributes\Test]
    public function testBlankMessageDoesNotPutTheRawRecipientNameInTheHtmlEmail(): void
    {
        // the test database neither sends nor builds HTML email, and archives only what it sends
        $this->setConfiguration('SEND_EMAILS', 'true');
        $this->setConfiguration('EMAIL_USE_HTML', 'true');
        $this->setConfiguration('EMAIL_ARCHIVE', 'true');
        TestDb::pdo()->exec("DELETE FROM email_archive WHERE module = 'gv_send'");
        $name = '<u>ZCNAMETEST</u>';

        try {
            $page = $this->submitGiftVoucherSendForm(['to_name' => $name, 'email' => 'friend@example.com', 'amount' => '25', 'message' => '']);
            $this->confirmGiftVoucherSend($page);

            $html = (string)TestDb::selectValue("SELECT email_html FROM email_archive WHERE module = 'gv_send' ORDER BY archive_id DESC LIMIT 1");
            $this->assertNotSame('', $html, 'The gift certificate email was not archived.');
            $this->assertStringNotContainsString('<u>ZCNAMETEST</u>', $html, 'The recipient name reached the HTML email unescaped.');
        } finally {
            TestDb::pdo()->exec("DELETE FROM email_archive WHERE module = 'gv_send'");
            $this->setConfiguration('EMAIL_ARCHIVE', 'false');
            $this->setConfiguration('SEND_EMAILS', 'false');
            $this->setConfiguration('EMAIL_USE_HTML', 'false');
        }
    }

    /**
     * As the store names it: marked with its database and table prefix.
     */
    private function lockName(string $kind, int $id): string
    {
        return 'zc_gv_' . $kind . '_' . substr(md5(DB_DATABASE . '|' . DB_PREFIX), 0, 12) . '_' . $id;
    }

    private function goToPaymentPage(): void
    {
        $this->emptyCart();
        $this->addProductToCart(3, '1_9');
        $this->continueCheckoutShipping()
            ->assertOk()
            ->assertSee('Payment Information');
    }

    /**
     * @return array{0: int, 1: string} coupon id and code
     */
    private function createGiftCertificate(float $amount): array
    {
        $code = 'LOCK' . strtoupper(bin2hex(random_bytes(4)));
        $couponId = TestDb::insert('coupons', ['coupon_type' => 'G', 'coupon_code' => $code, 'coupon_amount' => $amount, 'date_created' => date('Y-m-d H:i:s')]);
        TestDb::insert('coupon_email_track', ['coupon_id' => $couponId, 'customer_id_sent' => 0, 'date_sent' => date('Y-m-d H:i:s')]);
        return [$couponId, $code];
    }

    private function holdLock(string $lockName): void
    {
        $this->assertSame(1, (int)TestDb::selectValue('SELECT GET_LOCK(:name, 0)', [':name' => $lockName]), "The test could not take lock $lockName.");
        $this->heldLocks[$lockName] = true;
    }

    private function releaseLock(string $lockName): void
    {
        TestDb::selectValue('SELECT RELEASE_LOCK(:name)', [':name' => $lockName]);
        unset($this->heldLocks[$lockName]);
    }

    private function balance(): float
    {
        return (float)$this->getCouponBalanceCustomer($this->customerEmail);
    }

    private function redemptionCount(int $couponId): int
    {
        return (int)TestDb::selectValue('SELECT COUNT(*) FROM coupon_redeem_track WHERE coupon_id = :id', [':id' => $couponId]);
    }

    private function giftVoucherCount(): int
    {
        return (int)TestDb::selectValue("SELECT COUNT(*) FROM coupons WHERE coupon_type = 'G'");
    }

    private function orderCount(): int
    {
        return (int)TestDb::selectValue('SELECT COUNT(*) FROM orders WHERE customers_id = :id', [':id' => $this->customerId]);
    }
}
