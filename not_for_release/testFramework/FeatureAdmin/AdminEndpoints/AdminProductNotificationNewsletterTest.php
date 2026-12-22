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
 * The product notification newsletter (admin/includes/modules/newsletters/product_notification.php) goes to
 * the customers subscribed to the chosen products, or to every subscriber when sent globally. The chosen
 * product ids are posted by the admin's browser, so only whole numbers may reach the audience query.
 *
 * Emails are not sent in the test store (SEND_EMAILS is false), but the send step lists each recipient's
 * email address, and the confirm step shows the audience count.
 */
class AdminProductNotificationNewsletterTest extends zcFeatureTestCaseAdmin
{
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
        parent::tearDown();
    }

    public function testChosenProductReachesOnlyItsSubscribers(): void
    {
        $this->browserAdminLogin();

        $this->confirm(['chosen' => [(string)self::PRODUCT_A]]);
        $this->assertStringContainsString('Customers receiving this Product Notification: 1', $this->content());

        $this->send();
        $this->assertStringContainsString(self::EMAIL_A, $this->content());
        $this->assertStringNotContainsString(self::EMAIL_B, $this->content(), 'A subscriber to another product was included.');
        $this->assertStringContainsString('1 emails processed', $this->content());
    }

    public function testGlobalSendReachesEverySubscriber(): void
    {
        $this->browserAdminLogin();

        $this->browser->request('GET', $this->newsletterLink('confirm&global=true'));
        $this->assertStringContainsString('Customers receiving this Product Notification: 2', $this->content());

        $this->send();
        $this->assertStringContainsString(self::EMAIL_A, $this->content());
        $this->assertStringContainsString(self::EMAIL_B, $this->content());
    }

    public function testChosenValuesAreUsedOnlyAsProductIds(): void
    {
        $this->browserAdminLogin();

        $this->confirm(['chosen' => ['0) OR (1=1']]);
        $this->assertSame(200, $this->browser->getResponse()->getStatusCode());
        $this->assertStringContainsString('Customers receiving this Product Notification: 0', $this->content(), 'A posted value widened the audience.');

        // The confirm page offers no send button with an empty audience, so post the send step directly.
        $this->browser->request('POST', $this->newsletterLink('confirm_send'), [
            'securityToken' => $this->securityToken(),
            'chosen' => ['0) OR (1=1'],
        ]);
        $this->assertStringNotContainsString(self::EMAIL_A, $this->content(), 'A posted value widened the audience.');
        $this->assertStringNotContainsString(self::EMAIL_B, $this->content(), 'A posted value widened the audience.');
    }

    /**
     * Posts the choose-audience form, with the given values in place of the products the admin would move across.
     */
    private function confirm(array $values): void
    {
        $crawler = $this->browser->request('GET', $this->newsletterLink('send'));
        $form = $crawler->filter('form[name="notifications"]')->form();
        $this->browser->request('POST', $form->getUri(), array_merge($form->getPhpValues(), $values));
    }

    private function send(): void
    {
        $crawler = $this->browser->getCrawler();
        $this->browser->submit($crawler->filter('form[name="confirm"]')->form());
    }

    private function securityToken(): string
    {
        $crawler = $this->browser->request('GET', $this->newsletterLink('send'));

        return (string)$crawler->filter('form[name="notifications"] input[name="securityToken"]')->attr('value');
    }

    private function newsletterLink(string $action): string
    {
        return $this->buildAdminLink('newsletters&page=1&nID=' . $this->newsletterId . '&action=' . $action);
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
        $pdo->prepare('DELETE pn FROM ' . TABLE_PRODUCTS_NOTIFICATIONS . ' pn JOIN ' . TABLE_CUSTOMERS . ' c ON c.customers_id = pn.customers_id WHERE c.customers_email_address IN (:a, :b)')
            ->execute([':a' => self::EMAIL_A, ':b' => self::EMAIL_B]);
        $pdo->prepare('DELETE FROM ' . TABLE_CUSTOMERS . ' WHERE customers_email_address IN (:a, :b)')
            ->execute([':a' => self::EMAIL_A, ':b' => self::EMAIL_B]);
        $pdo->prepare('DELETE FROM ' . TABLE_NEWSLETTERS . ' WHERE title = :title')->execute([':title' => self::TITLE]);
    }

    private function content(): string
    {
        return (string)$this->browser->getResponse()->getContent();
    }
}
