<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

declare(strict_types=1);

namespace Tests\FeatureStore\GVCoupons;

use Tests\Support\Database\TestDb;
use Tests\Support\Traits\CustomerAccountConcerns;
use Tests\Support\Traits\LogFileConcerns;
use Tests\Support\zcInProcessFeatureTestCaseStore;

/**
 * gv_send: the 'send' step validates and shows a confirmation form; 'process' creates the voucher and emails it.
 * 'process' can be posted directly, so it must repeat every 'send' check itself.
 */
#[\PHPUnit\Framework\Attributes\Group('parallel-candidate')]
class GiftVoucherSendTest extends zcInProcessFeatureTestCaseStore
{
    use CustomerAccountConcerns;
    use LogFileConcerns;

    private const STARTING_BALANCE = 100.0;

    protected $runTestInSeparateProcess = true;
    protected $preserveGlobalState = false;

    private string $customerEmail;

    public function setUp(): void
    {
        parent::setUp();
        $this->setConfiguration('DEFAULT_CURRENCY', 'USD');
        $profile = $this->createCustomerAccountOrLogin('florida-basic1');
        $this->customerEmail = $profile['email_address'];
        $this->addGiftVoucherBalance($this->customerEmail, self::STARTING_BALANCE);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function testSendAndConfirmCreatesVoucherAndDebitsBalance(): void
    {
        $vouchersBefore = $this->giftVoucherCount();
        $trackBefore = $this->emailTrackCount();

        $page = $this->submitSendForm(['to_name' => 'Tom Bombadil', 'email' => 'friend@example.com', 'amount' => '25', 'message' => 'Enjoy']);
        $response = $this->confirmGiftVoucherSend($page);

        $this->assertSame(200, $response->statusCode);
        $this->assertSame($vouchersBefore + 1, $this->giftVoucherCount());
        $this->assertSame($trackBefore + 1, $this->emailTrackCount());
        $this->assertSame(1, $this->emailTrackCountFor('friend@example.com'));
        $this->assertEqualsWithDelta(self::STARTING_BALANCE - 25, (float)$this->getCouponBalanceCustomer($this->customerEmail), 0.001);
    }

    /**
     * The recipient's name is escaped once for display, so the confirm form carries it back unchanged, including through Edit.
     */
    #[\PHPUnit\Framework\Attributes\Test]
    public function testRecipientNameWithSpecialCharactersSurvivesConfirmAndEdit(): void
    {
        $name = 'Mr & Mrs <Smith>';
        $page = $this->submitSendForm(['to_name' => $name, 'email' => 'friend@example.com', 'amount' => '5', 'message' => '']);

        $this->assertStringContainsString('Mr &amp; Mrs &lt;Smith&gt;', $page->content);
        $this->assertStringNotContainsString('&amp;amp;', $page->content);
        $this->assertSame($name, $page->formDefaults('gv_send_process')['to_name']);

        $edited = $this->postSsl(
            $this->normalizeRelativeUri($page->formAction('gv_send_process') ?? '/index.php?main_page=gv_send&action=process'),
            array_merge($page->formDefaults('gv_send_process'), ['edit_x' => '1', 'edit_y' => '1'])
        );
        $this->assertSame($name, $edited->formDefaults('gv_send_send')['to_name']);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function testProcessRejectsInvalidRecipientEmail(): void
    {
        foreach (['not-an-email', '"><script>alert(1)</script>@example.com', ''] as $badEmail) {
            $vouchersBefore = $this->giftVoucherCount();
            $trackBefore = $this->emailTrackCount();

            $page = $this->submitSendForm(['to_name' => 'Tom Bombadil', 'email' => 'friend@example.com', 'amount' => '10', 'message' => '']);
            // tamper with the confirmation form before it is posted to the 'process' step
            $response = $this->confirmGiftVoucherSend($page, ['email' => $badEmail]);

            $this->assertSame(200, $response->statusCode, $badEmail);
            $this->assertSame($vouchersBefore, $this->giftVoucherCount(), $badEmail);
            $this->assertSame($trackBefore, $this->emailTrackCount(), $badEmail);
            $this->assertSame(0, $this->emailTrackCountFor($badEmail), $badEmail);
            $this->assertEqualsWithDelta(self::STARTING_BALANCE, (float)$this->getCouponBalanceCustomer($this->customerEmail), 0.001, $badEmail);
        }
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function testProcessRejectsMissingRecipientName(): void
    {
        $vouchersBefore = $this->giftVoucherCount();

        $page = $this->submitSendForm(['to_name' => 'Tom Bombadil', 'email' => 'friend@example.com', 'amount' => '10', 'message' => '']);
        $this->confirmGiftVoucherSend($page, ['to_name' => '   ']);

        $this->assertSame($vouchersBefore, $this->giftVoucherCount());
        $this->assertEqualsWithDelta(self::STARTING_BALANCE, (float)$this->getCouponBalanceCustomer($this->customerEmail), 0.001);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function testProcessRejectsEmptyOrZeroAmount(): void
    {
        foreach (['', '0', '%', ','] as $badAmount) {
            $vouchersBefore = $this->giftVoucherCount();

            $page = $this->submitSendForm(['to_name' => 'Tom Bombadil', 'email' => 'friend@example.com', 'amount' => '10', 'message' => '']);
            $response = $this->confirmGiftVoucherSend($page, ['amount' => $badAmount]);

            $this->assertSame(200, $response->statusCode, "amount '$badAmount'");
            $this->assertSame($vouchersBefore, $this->giftVoucherCount(), "amount '$badAmount'");
            $this->assertEqualsWithDelta(self::STARTING_BALANCE, (float)$this->getCouponBalanceCustomer($this->customerEmail), 0.001, "amount '$badAmount'");
        }
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function testProcessRejectsAmountAboveBalance(): void
    {
        $vouchersBefore = $this->giftVoucherCount();

        $page = $this->submitSendForm(['to_name' => 'Tom Bombadil', 'email' => 'friend@example.com', 'amount' => '10', 'message' => '']);
        $this->confirmGiftVoucherSend($page, ['amount' => '500']);

        $this->assertSame($vouchersBefore, $this->giftVoucherCount());
        $this->assertEqualsWithDelta(self::STARTING_BALANCE, (float)$this->getCouponBalanceCustomer($this->customerEmail), 0.001);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function testSendRejectsWhitespaceOnlyRecipientName(): void
    {
        $page = $this->submitSendForm(['to_name' => '   ', 'email' => 'friend@example.com', 'amount' => '10', 'message' => '']);

        $page->assertSee('We did not get the Recipient');
        $this->assertNull($page->formAction('gv_send_process'), 'The confirmation form was shown for a blank recipient name.');
        $this->assertNotNull($page->formAction('gv_send_send'));
    }

    /**
     * A customer who has never held a gift voucher balance has no coupon_gv_customer row at all.
     */
    #[\PHPUnit\Framework\Attributes\Test]
    public function testCustomerWithoutBalanceRowIsRejectedWithoutWarnings(): void
    {
        $customerId = $this->getCustomerIdFromEmail($this->customerEmail);
        TestDb::pdo()->prepare('DELETE FROM coupon_gv_customer WHERE customer_id = ?')->execute([$customerId]);
        $vouchersBefore = $this->giftVoucherCount();
        $fields = ['to_name' => 'Tom Bombadil', 'email' => 'friend@example.com', 'amount' => '10', 'message' => ''];

        foreach ($this->logFilesExists() as $log) {
            unlink($log);
        }

        $page = $this->submitSendForm($fields);
        $page->assertSee('amount does not appear to be correct');
        $this->assertNull($page->formAction('gv_send_process'), 'The confirmation form was shown without a balance.');

        // the 'process' step can be posted directly; there is no confirmation form here to supply the token
        $this->confirmGiftVoucherSend($page, $fields + ['securityToken' => $page->securityToken()])
            ->assertSee('amount does not appear to be correct');

        $this->assertSame($vouchersBefore, $this->giftVoucherCount());
        $this->assertSame([], $this->logFilesExists(), 'gv_send logged a PHP warning for a customer with no balance row.');
    }

    /**
     * Load the gv_send form and submit its 'send' step, which returns the confirmation page.
     */
    private function submitSendForm(array $fields): \Tests\Support\InProcess\FeatureResponse
    {
        $page = $this->submitGiftVoucherSendForm($fields);
        $page->assertOk()->assertSee('Send Gift Certificate');

        return $page;
    }

    private function giftVoucherCount(): int
    {
        return (int)TestDb::selectValue("SELECT COUNT(*) FROM coupons WHERE coupon_type = 'G'");
    }

    private function emailTrackCount(): int
    {
        return (int)TestDb::selectValue('SELECT COUNT(*) FROM coupon_email_track');
    }

    private function emailTrackCountFor(string $email): int
    {
        return (int)TestDb::selectValue('SELECT COUNT(*) FROM coupon_email_track WHERE emailed_to = :email', [':email' => $email]);
    }
}
