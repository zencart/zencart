<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

declare(strict_types=1);

namespace Tests\FeatureAdmin\AdminEndpoints;

use Tests\Support\Database\TestDb;
use Tests\Support\zcFeatureTestCaseAdmin;

/**
 * An admin who has entered a password but not yet finished the second-factor step is not logged in, so the
 * admin AJAX handler must treat the request as logged out.
 */
class AdminAjaxRequiresCompletedMfaTest extends zcFeatureTestCaseAdmin
{
    private const AJAX_URL = '/admin/ajax.php?act=AjaxAdminNotifications&method=forget';

    public function testLoggedOutRequestIsRefused(): void
    {
        $this->ajaxRequest(HTTP_SERVER . self::AJAX_URL);

        $this->assertStringContainsString('logged_out', $this->responseBody());
    }

    public function testFullyLoggedInAdminIsServed(): void
    {
        $this->browserAdminLogin();

        $this->ajaxRequest(HTTP_SERVER . self::AJAX_URL);

        $this->assertStringNotContainsString('logged_out', $this->responseBody());
    }

    public function testAdminWithTheSecondFactorPendingIsRefused(): void
    {
        $this->browserAdminLogin();
        $this->markMfaState('pending');

        $this->ajaxRequest(HTTP_SERVER . self::AJAX_URL);

        $this->assertStringContainsString('logged_out', $this->responseBody());
    }

    public function testAdminWhoMustSetUpTheSecondFactorIsRefused(): void
    {
        $this->browserAdminLogin();
        $this->markMfaState('setup_required');

        $this->ajaxRequest(HTTP_SERVER . self::AJAX_URL);

        $this->assertStringContainsString('logged_out', $this->responseBody());
    }

    /**
     * Put the logged-in admin's stored session into the state it has between the password and the second factor.
     */
    private function markMfaState(string $key): void
    {
        $changed = 0;
        $rows = TestDb::pdo()->query('SELECT sesskey, value FROM ' . TABLE_SESSIONS)->fetchAll();
        foreach ($rows as $row) {
            $data = (string)base64_decode((string)$row['value']);
            if (!str_contains($data, 'admin_id|')) {
                continue;
            }
            $data .= 'mfa|a:1:{s:' . strlen($key) . ':"' . $key . '";b:1;}';
            TestDb::update(
                TABLE_SESSIONS,
                ['value' => base64_encode($data)],
                'sesskey = :key',
                [':key' => $row['sesskey']]
            );
            $changed++;
        }
        $this->assertGreaterThan(0, $changed, 'No admin session was found to mark.');
    }

    private function responseBody(): string
    {
        return (string)$this->browser->getResponse()->getContent();
    }

    private function ajaxRequest(string $url): void
    {
        $this->browser->request('GET', $url, [], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
    }
}
