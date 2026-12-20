<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

declare(strict_types=1);

namespace Tests\FeatureAdmin\AdminEndpoints;

use Tests\Support\Database\TestDb;
use Tests\Support\zcFeatureTestCaseAdmin;

class AdminGiftVoucherHistoryTest extends zcFeatureTestCaseAdmin
{
    public function testGiftVoucherHistoryShowsSentVoucher(): void
    {
        $this->browserAdminLogin();
        $couponId = $this->insertGiftVoucherCoupon('HISTORY-CODE-1', '45.0000');
        TestDb::insert('coupon_email_track', [
            'coupon_id' => $couponId,
            'customer_id_sent' => 0,
            'sent_firstname' => 'Voucher',
            'sent_lastname' => 'Sender',
            'emailed_to' => 'friend@example.com',
            'date_sent' => '2026-03-01 10:00:00',
        ]);

        $content = $this->getAdminPage('gv_sent&gid=' . $couponId . '&page=1');

        $this->assertStringContainsString('Voucher Sender', $content);
        $this->assertStringContainsString('HISTORY-CODE-1', $content);
        $this->assertStringContainsString('friend@example.com', $content);
    }

    public function testGiftVoucherHistoryAndRedemptionReportEscapeStoredValues(): void
    {
        $this->browserAdminLogin();
        $couponId = $this->insertGiftVoucherCoupon('XSS-CODE-1', '10.0000');
        TestDb::insert('coupons_description', [
            'coupon_id' => $couponId,
            'language_id' => 1,
            'coupon_name' => 'XSS voucher',
            'coupon_description' => '',
        ]);
        TestDb::insert('coupon_email_track', [
            'coupon_id' => $couponId,
            'customer_id_sent' => 0,
            'sent_firstname' => '<b>Evil</b>',
            'sent_lastname' => 'Sender',
            'emailed_to' => '"><img src=x onerror=alert(1)>',
            'date_sent' => '2026-03-01 10:00:00',
        ]);
        TestDb::insert('coupon_redeem_track', [
            'coupon_id' => $couponId,
            'customer_id' => 0,
            'redeem_date' => '2026-03-02 15:30:00',
            'redeem_ip' => '<script>alert(2)</script>',
            'order_id' => 0,
        ]);

        $history = $this->getAdminPage('gv_sent&gid=' . $couponId . '&page=1');

        $this->assertStringContainsString('&lt;b&gt;Evil&lt;/b&gt; Sender', $history);
        $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $history);
        $this->assertStringContainsString('&lt;script&gt;alert(2)&lt;/script&gt;', $history);
        $this->assertStringNotContainsString('<b>Evil</b>', $history);
        $this->assertStringNotContainsString('<img src=x onerror=alert(1)>', $history);
        $this->assertStringNotContainsString('<script>alert(2)</script>', $history);

        $report = $this->getAdminPage('coupon_admin&action=voucherreport&cid=' . $couponId . '&reports_page=1');

        $this->assertStringContainsString('&lt;script&gt;alert(2)&lt;/script&gt;', $report);
        $this->assertStringNotContainsString('<script>alert(2)</script>', $report);
    }

    private function getAdminPage(string $page): string
    {
        $this->browser->request('GET', $this->buildAdminLink($page));
        $response = $this->browser->getResponse();
        $this->assertSame(200, $response->getStatusCode());

        return (string)$response->getContent();
    }

    private function insertGiftVoucherCoupon(string $couponCode, string $amount): int
    {
        return TestDb::insert('coupons', [
            'coupon_type' => 'G',
            'coupon_code' => $couponCode,
            'coupon_amount' => $amount,
            'coupon_minimum_order' => '0.0000',
            'coupon_start_date' => '2026-01-01 00:00:00',
            'coupon_expire_date' => '2027-01-01 00:00:00',
            'uses_per_coupon' => 1,
            'uses_per_user' => 1,
            'coupon_active' => 'Y',
            'date_created' => '2026-03-01 09:00:00',
            'date_modified' => '2026-03-01 09:00:00',
        ]);
    }
}
