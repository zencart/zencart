<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

declare(strict_types=1);

namespace Tests\FeatureAdmin\AdminEndpoints;

use Tests\Support\Database\TestDb;
use Tests\Support\InProcess\FeatureResponse;
use Tests\Support\zcInProcessFeatureTestCaseAdmin;

/**
 * The product notification newsletter (admin/includes/modules/newsletters/product_notification.php) goes to
 * the customers subscribed to the chosen products, or to every subscriber when sent globally. The chosen
 * product ids are posted by the admin's browser, so only whole numbers may reach the audience query.
 *
 * The test store sends no email (SEND_EMAILS is false), so the send step switches sending and archiving on and
 * reads the archive to see who was mailed. The confirm step shows the audience count.
 */
#[\PHPUnit\Framework\Attributes\Group('parallel-candidate')]
class AdminProductNotificationNewsletterTest extends zcInProcessFeatureTestCaseAdmin
{
    protected $runTestInSeparateProcess = true;
    protected $preserveGlobalState = false;

    private const TITLE = 'Product notification test';
    private const PRODUCT_A = 3;
    private const PRODUCT_B = 8;
    private const EMAIL_A = 'notify-a@example.com';
    private const EMAIL_B = 'notify-b@example.com';

    private int $newsletterId;

    public function setUp(): void
    {
        parent::setUp();
        $this->removeFixtures();
        $this->setEmailSetting('SEND_EMAILS', 'true');
        $this->setEmailSetting('EMAIL_ARCHIVE', 'true');

        $customerA = $this->addCustomer(self::EMAIL_A);
        $customerB = $this->addCustomer(self::EMAIL_B);
        $this->subscribe($customerA, self::PRODUCT_A);
        $this->subscribe($customerB, self::PRODUCT_B);
        $this->newsletterId = TestDb::insert(TABLE_NEWSLETTERS, [
            'title' => self::TITLE,
            'content' => 'Text content',
            'content_html' => '<p>HTML content</p>',
            'module' => 'product_notification',
            'date_added' => date('Y-m-d H:i:s'),
            'status' => 0,
            'locked' => 0,
        ]);
    }

    public function tearDown(): void
    {
        $this->removeFixtures();
        $this->setEmailSetting('SEND_EMAILS', 'false');
        $this->setEmailSetting('EMAIL_ARCHIVE', 'false');
        parent::tearDown();
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function testChosenProductReachesOnlyItsSubscribers(): void
    {
        $this->completeInitialAdminSetup();

        $confirmation = $this->confirm(['chosen' => [(string)self::PRODUCT_A]]);
        $this->assertStringContainsString('Customers receiving this Product Notification: 1', $confirmation->content);

        $this->send(['chosen' => [(string)self::PRODUCT_A]]);
        $this->assertSame(1, $this->emailsSentTo(self::EMAIL_A));
        $this->assertSame(0, $this->emailsSentTo(self::EMAIL_B), 'A subscriber to another product was included.');
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function testGlobalSendReachesEverySubscriber(): void
    {
        $this->completeInitialAdminSetup();

        $confirmation = $this->getAdmin($this->newsletterLink('confirm&global=true'))->assertOk();
        $this->assertStringContainsString('Customers receiving this Product Notification: 2', $confirmation->content);

        $this->send(['global' => 'true']);
        $this->assertSame(1, $this->emailsSentTo(self::EMAIL_A));
        $this->assertSame(1, $this->emailsSentTo(self::EMAIL_B));
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function testChosenValuesAreUsedOnlyAsProductIds(): void
    {
        $this->completeInitialAdminSetup();

        $confirmation = $this->confirm(['chosen' => ['0) OR (1=1']]);
        $confirmation->assertOk();
        $this->assertStringContainsString('Customers receiving this Product Notification: 0', $confirmation->content, 'A posted value widened the audience.');

        // The confirm page offers no send button with an empty audience, so post the send step directly.
        $this->postAdmin($this->newsletterLink('confirm_send'), [
            'securityToken' => $this->securityToken(),
            'chosen' => ['0) OR (1=1'],
        ]);
        $this->assertSame(0, $this->emailsSentTo(self::EMAIL_A), 'A posted value widened the audience.');
        $this->assertSame(0, $this->emailsSentTo(self::EMAIL_B), 'A posted value widened the audience.');
    }

    /**
     * Posts the choose-audience form, with the given values in place of the products the admin would move across.
     */
    private function confirm(array $values): FeatureResponse
    {
        $page = $this->getAdmin($this->newsletterLink('send'))->assertOk();

        return $this->postAdmin(
            (string)$page->formAction('notifications'),
            array_merge($page->formDefaults('notifications'), $values)
        );
    }

    /**
     * Posts the send step with the audience the confirm page would carry across as hidden fields.
     */
    private function send(array $audience): FeatureResponse
    {
        return $this->postAdmin($this->newsletterLink('confirm_send'), array_merge(['securityToken' => $this->securityToken()], $audience));
    }

    private function securityToken(): string
    {
        $token = $this->getAdmin($this->newsletterLink('send'))->formDefaults('notifications')['securityToken'] ?? null;
        $this->assertNotNull($token, 'The audience form did not render a security token.');

        return (string)$token;
    }

    private function newsletterLink(string $action): string
    {
        return '/admin/index.php?cmd=newsletters&page=1&nID=' . $this->newsletterId . '&action=' . $action;
    }

    private function emailsSentTo(string $email): int
    {
        return (int)TestDb::selectValue('SELECT COUNT(*) FROM email_archive WHERE email_to_address = :email', [':email' => $email]);
    }

    private function setEmailSetting(string $key, string $value): void
    {
        TestDb::update('configuration', ['configuration_value' => $value], 'configuration_key = :key', [':key' => $key]);
    }

    private function addCustomer(string $email): int
    {
        return TestDb::insert(TABLE_CUSTOMERS, [
            'customers_firstname' => 'Notify',
            'customers_lastname' => 'Test',
            'customers_email_address' => $email,
            'customers_password' => '',
        ]);
    }

    private function subscribe(int $customerId, int $productId): void
    {
        TestDb::insert(TABLE_PRODUCTS_NOTIFICATIONS, [
            'products_id' => $productId,
            'customers_id' => $customerId,
            'date_added' => date('Y-m-d H:i:s'),
        ]);
    }

    private function removeFixtures(): void
    {
        $pdo = TestDb::pdo();
        $pdo->prepare('DELETE FROM email_archive WHERE email_to_address IN (:a, :b)')->execute([':a' => self::EMAIL_A, ':b' => self::EMAIL_B]);
        $pdo->prepare('DELETE pn FROM ' . TABLE_PRODUCTS_NOTIFICATIONS . ' pn JOIN ' . TABLE_CUSTOMERS . ' c ON c.customers_id = pn.customers_id WHERE c.customers_email_address IN (:a, :b)')
            ->execute([':a' => self::EMAIL_A, ':b' => self::EMAIL_B]);
        $pdo->prepare('DELETE FROM ' . TABLE_CUSTOMERS . ' WHERE customers_email_address IN (:a, :b)')
            ->execute([':a' => self::EMAIL_A, ':b' => self::EMAIL_B]);
        $pdo->prepare('DELETE FROM ' . TABLE_NEWSLETTERS . ' WHERE title = :title')->execute([':title' => self::TITLE]);
    }
}
