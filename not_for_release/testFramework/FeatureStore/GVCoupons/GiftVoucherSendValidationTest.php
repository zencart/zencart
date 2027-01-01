<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

declare(strict_types=1);

namespace Tests\FeatureStore\GVCoupons;

use Tests\Support\InProcess\FeatureResponse;
use Tests\Support\Traits\CustomerAccountConcerns;
use Tests\Support\Traits\LogFileConcerns;
use Tests\Support\zcInProcessFeatureTestCaseStore;

/**
 * The 'send' step of gv_send must reject missing or malformed fields itself; the form's "required" attributes don't bind the server.
 */
#[\PHPUnit\Framework\Attributes\Group('parallel-candidate')]
class GiftVoucherSendValidationTest extends zcInProcessFeatureTestCaseStore
{
    use CustomerAccountConcerns;
    use LogFileConcerns;

    private const VALID_FIELDS = ['to_name' => 'Tom Bombadil', 'email' => 'friend@example.com', 'amount' => '10', 'message' => ''];
    private const AMOUNT_ERROR = 'amount does not appear to be correct';

    protected $runTestInSeparateProcess = true;
    protected $preserveGlobalState = false;

    public function setUp(): void
    {
        parent::setUp();
        $this->setConfiguration('DEFAULT_CURRENCY', 'USD');
        $profile = $this->createCustomerAccountOrLogin('florida-basic1');
        $this->addGiftVoucherBalance($profile['email_address'], 100.0);

        foreach ($this->logFilesExists() as $log) {
            unlink($log);
        }
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function testSendVisitedWithoutPostingIsRejected(): void
    {
        $this->assertRejected($this->getSsl('/index.php?main_page=gv_send&action=send'), 'bare GET')
            ->assertSee(self::AMOUNT_ERROR);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function testSendRejectsUnsetRequiredFields(): void
    {
        foreach (['to_name', 'email', 'amount'] as $missing) {
            $fields = self::VALID_FIELDS;
            unset($fields[$missing]);
            $this->assertRejected($this->postSend($fields), "$missing unset");
        }
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function testSendRejectsMalformedAmounts(): void
    {
        foreach (['', '0', 'abc', '.', '$', '1.2.3', '1,000.00', '-5'] as $amount) {
            $this->assertRejected($this->postSend(['amount' => $amount] + self::VALID_FIELDS), "amount '$amount'")
                ->assertSee(self::AMOUNT_ERROR);
        }
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function testSendAcceptsUnsetMessageAndCurrencySymbol(): void
    {
        $fields = ['amount' => '$10.50'] + self::VALID_FIELDS;
        unset($fields['message']);
        $page = $this->postSend($fields);

        $page->assertOk();
        $this->assertNotNull($page->formAction('gv_send_process'), 'The confirmation form was not shown.');
        $this->assertSame('10.5', $page->formDefaults('gv_send_process')['amount']);
        $this->assertSame([], $this->logFilesExists());
    }

    /**
     * Post exactly these fields; submitGiftVoucherSendForm() would fill missing ones from the form's defaults.
     */
    private function postSend(array $fields): FeatureResponse
    {
        $token = $this->visitGiftVoucherSend()->assertOk()->securityToken();

        return $this->postSsl('/index.php?main_page=gv_send&action=send', $fields + ['securityToken' => $token]);
    }

    private function assertRejected(FeatureResponse $page, string $case): FeatureResponse
    {
        $this->assertSame(200, $page->statusCode, $case);
        $this->assertNull($page->formAction('gv_send_process'), "The confirmation form was shown: $case");
        $this->assertNotNull($page->formAction('gv_send_send'), $case);
        $this->assertSame([], $this->logFilesExists(), "gv_send logged an error: $case");

        return $page;
    }
}
