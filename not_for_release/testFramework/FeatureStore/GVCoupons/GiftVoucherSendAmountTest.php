<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

namespace Tests\FeatureStore\GVCoupons;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\InProcess\FeatureResponse;
use Tests\Support\Traits\CustomerAccountConcerns;
use Tests\Support\Traits\LogFileConcerns;
use Tests\Support\zcInProcessFeatureTestCaseStore;

#[Group('parallel-candidate')]
class GiftVoucherSendAmountTest extends zcInProcessFeatureTestCaseStore
{
    use CustomerAccountConcerns;
    use LogFileConcerns;

    protected $runTestInSeparateProcess = true;
    protected $preserveGlobalState = false;

    private const AMOUNT_ERROR = 'The Gift Certificate amount does not appear to be correct. Please try again.';

    #[DataProvider('invalidAmountProvider')]
    public function testInvalidAmountShowsTheFormAgainWithAMessage(string $amount): void
    {
        $page = $this->submitAmount($amount, 50)->assertOk()->assertSee(self::AMOUNT_ERROR);

        $this->assertNotNull($page->formAction('gv_send_send'));
        $this->assertSame(1, substr_count($page->content, self::AMOUNT_ERROR));
        $this->assertSame([], $this->logFilesExists());
    }

    public static function invalidAmountProvider(): array
    {
        return [
            'blank' => [''],
            'currency symbol only' => ['$'],
            'letters' => ['abc'],
            'comma in a currency that uses a dot' => ['5,00'],
            'two decimal points' => ['1.2.3'],
            'negative' => ['-5'],
            'zero' => ['0.00'],
            'more than the balance' => ['50.01'],
        ];
    }

    #[DataProvider('validAmountProvider')]
    public function testValidAmountIsShownForConfirmation(string $amount, string $shown): void
    {
        $page = $this->submitAmount($amount, 50)->assertOk()->assertSee($shown);

        $this->assertNotNull($page->formAction('gv_send_process'));
        $this->assertSame([], $this->logFilesExists());
    }

    public static function validAmountProvider(): array
    {
        return [
            'whole number' => ['10', '$10.00'],
            'decimals' => ['10.50', '$10.50'],
            'currency symbol and spaces' => [' $10 ', '$10.00'],
            'no leading zero' => ['.75', '$0.75'],
            'the whole balance' => ['50', '$50.00'],
        ];
    }

    public function testCustomerWithoutABalanceCanOpenThePage(): void
    {
        $this->createCustomerAccountOrLogin('US-not-florida-basic');

        $this->visitGiftVoucherSend()->assertOk()->assertSeeIn('#gvSendDefaultBalance', '$0.00');

        $this->assertSame([], $this->logFilesExists());
    }

    private function submitAmount(string $amount, float $balance): FeatureResponse
    {
        $profile = $this->createCustomerAccountOrLogin('florida-basic1');
        $this->addGiftVoucherBalance($profile['email_address'], $balance);

        return $this->submitGiftVoucherSendForm([
            'to_name' => 'Pat Recipient',
            'email' => 'pat@example.com',
            'amount' => $amount,
            'message' => 'Enjoy',
        ]);
    }
}
