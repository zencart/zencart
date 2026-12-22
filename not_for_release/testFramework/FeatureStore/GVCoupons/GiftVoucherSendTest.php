<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

declare(strict_types=1);

namespace Tests\FeatureStore\GVCoupons;

use Tests\Support\Database\TestDb;
use Tests\Support\Traits\CustomerAccountConcerns;
use Tests\Support\zcFeatureTestCaseStore;

/**
 * gv_send: the 'send' step validates and shows a confirmation form; 'process' creates the voucher and emails it.
 * 'process' can be posted directly, so it must repeat every 'send' check itself.
 */
class GiftVoucherSendTest extends zcFeatureTestCaseStore
{
    use CustomerAccountConcerns;

    private const STARTING_BALANCE = 100.0;

    private string $customerEmail;

    public function setUp(): void
    {
        parent::setUp();
        $this->setConfiguration('DEFAULT_CURRENCY', 'USD');
        $profile = $this->createCustomerAccountOrLogin('florida-basic1');
        $this->customerEmail = $profile['email_address'];
        $this->addGiftVoucherBalance($this->customerEmail, self::STARTING_BALANCE);
    }

    public function testSendAndConfirmCreatesVoucherAndDebitsBalance(): void
    {
        $vouchersBefore = $this->giftVoucherCount();
        $trackBefore = $this->emailTrackCount();

        $this->submitSendForm(['to_name' => 'Tom Bombadil', 'email' => 'friend@example.com', 'amount' => '25', 'message' => 'Enjoy']);
        $this->browser->submitForm('Send Gift Certificate', []);

        $this->assertSame(200, $this->browser->getResponse()->getStatusCode());
        $this->assertSame($vouchersBefore + 1, $this->giftVoucherCount());
        $this->assertSame($trackBefore + 1, $this->emailTrackCount());
        $this->assertSame(1, $this->emailTrackCountFor('friend@example.com'));
        $this->assertEqualsWithDelta(self::STARTING_BALANCE - 25, (float)$this->getCouponBalanceCustomer($this->customerEmail), 0.001);
    }

    /**
     * The recipient's name is escaped once for display, so the confirm form carries it back unchanged, including through Edit.
     */
    public function testRecipientNameWithSpecialCharactersSurvivesConfirmAndEdit(): void
    {
        $name = 'Mr & Mrs <Smith>';
        $this->submitSendForm(['to_name' => $name, 'email' => 'friend@example.com', 'amount' => '5', 'message' => '']);

        $content = (string)$this->browser->getResponse()->getContent();
        $this->assertStringContainsString('Mr &amp; Mrs &lt;Smith&gt;', $content);
        $this->assertStringNotContainsString('&amp;amp;', $content);
        $this->assertSame($name, $this->browser->getCrawler()->filter('input[name="to_name"]')->attr('value'));

        $this->browser->submitForm('Edit');
        $this->assertSame($name, $this->browser->getCrawler()->filter('input[name="to_name"]')->attr('value'));
    }

    public function testProcessRejectsInvalidRecipientEmail(): void
    {
        foreach (['not-an-email', '"><script>alert(1)</script>@example.com', ''] as $badEmail) {
            $vouchersBefore = $this->giftVoucherCount();
            $trackBefore = $this->emailTrackCount();

            $this->submitSendForm(['to_name' => 'Tom Bombadil', 'email' => 'friend@example.com', 'amount' => '10', 'message' => '']);
            // tamper with the confirmation form before it is posted to the 'process' step
            $this->browser->submitForm('Send Gift Certificate', ['email' => $badEmail]);

            $this->assertSame(200, $this->browser->getResponse()->getStatusCode(), $badEmail);
            $this->assertSame($vouchersBefore, $this->giftVoucherCount(), $badEmail);
            $this->assertSame($trackBefore, $this->emailTrackCount(), $badEmail);
            $this->assertSame(0, $this->emailTrackCountFor($badEmail), $badEmail);
            $this->assertEqualsWithDelta(self::STARTING_BALANCE, (float)$this->getCouponBalanceCustomer($this->customerEmail), 0.001, $badEmail);
        }
    }

    public function testProcessRejectsMissingRecipientName(): void
    {
        $vouchersBefore = $this->giftVoucherCount();

        $this->submitSendForm(['to_name' => 'Tom Bombadil', 'email' => 'friend@example.com', 'amount' => '10', 'message' => '']);
        $this->browser->submitForm('Send Gift Certificate', ['to_name' => '   ']);

        $this->assertSame($vouchersBefore, $this->giftVoucherCount());
        $this->assertEqualsWithDelta(self::STARTING_BALANCE, (float)$this->getCouponBalanceCustomer($this->customerEmail), 0.001);
    }

    public function testProcessRejectsEmptyOrZeroAmount(): void
    {
        foreach (['', '0', '%', ','] as $badAmount) {
            $vouchersBefore = $this->giftVoucherCount();

            $this->submitSendForm(['to_name' => 'Tom Bombadil', 'email' => 'friend@example.com', 'amount' => '10', 'message' => '']);
            $this->browser->submitForm('Send Gift Certificate', ['amount' => $badAmount]);

            $this->assertSame(200, $this->browser->getResponse()->getStatusCode(), "amount '$badAmount'");
            $this->assertSame($vouchersBefore, $this->giftVoucherCount(), "amount '$badAmount'");
            $this->assertEqualsWithDelta(self::STARTING_BALANCE, (float)$this->getCouponBalanceCustomer($this->customerEmail), 0.001, "amount '$badAmount'");
        }
    }

    public function testProcessRejectsAmountAboveBalance(): void
    {
        $vouchersBefore = $this->giftVoucherCount();

        $this->submitSendForm(['to_name' => 'Tom Bombadil', 'email' => 'friend@example.com', 'amount' => '10', 'message' => '']);
        $this->browser->submitForm('Send Gift Certificate', ['amount' => '500']);

        $this->assertSame($vouchersBefore, $this->giftVoucherCount());
        $this->assertEqualsWithDelta(self::STARTING_BALANCE, (float)$this->getCouponBalanceCustomer($this->customerEmail), 0.001);
    }

    /**
     * Load the gv_send form and submit its 'send' step, which returns the confirmation page.
     */
    private function submitSendForm(array $fields): void
    {
        $this->browser->request('GET', HTTP_SERVER . '/index.php?main_page=gv_send');
        $this->browser->submitForm('Send Now', $fields);
        $this->assertStringContainsString('Send Gift Certificate', (string)$this->browser->getResponse()->getContent());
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
