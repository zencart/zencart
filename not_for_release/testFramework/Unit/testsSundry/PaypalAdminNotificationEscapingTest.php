<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

declare(strict_types=1);

namespace Tests\Unit\testsSundry;

use Tests\Support\zcUnitTestCase;

/**
 * The PayPal status table on the admin Orders page is built from the "paypal" table, whose name, address and
 * memo fields come from the payer. Every such value has to be escaped before it goes into the page.
 */
class PaypalAdminNotificationEscapingTest extends zcUnitTestCase
{
    private const PAYLOAD = '<script>alert(1)</script>';

    protected $preserveGlobalState = false;
    protected $runTestInSeparateProcess = true;

    private function file(string $name): string
    {
        return DIR_FS_CATALOG . 'includes/modules/payment/paypal/' . $name;
    }

    public function testPayerFieldsAreEscapedInTheOrdersPageTable(): void
    {
        $source = (string)file_get_contents($this->file('paypal_admin_notification.php'));
        preg_match_all('/\b[A-Z][A-Z0-9_]{6,}\b/', $source, $matches);
        foreach (array_unique($matches[0]) as $constant) {
            if (!defined($constant) && !in_array($constant, ['PHP_EOL'], true)) {
                define($constant, $constant);
            }
        }
        /**
         * The table also formats dates; those helpers belong to the admin and are not under test here.
         */
        preg_match_all('/\b(zen_[a-z_]+)\(/', $source, $helpers);
        foreach (array_unique($helpers[1]) as $helper) {
            if (!function_exists($helper)) {
                eval('function ' . $helper . '($value = \'\') { return $value; }');
            }
        }
        preg_match_all("/\\\$ipn->fields\\['([a-z_0-9]+)'\\]/", $source, $keys);
        $fields = [];
        foreach (array_unique($keys[1]) as $key) {
            $fields[$key] = self::PAYLOAD;
        }
        $ipn = (object)['fields' => $fields];
        $output = '';

        include $this->file('paypal_admin_notification.php');

        $this->assertStringNotContainsString('<script>', $output, 'A payer-supplied value reached the page unescaped.');
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $output);
    }

    /**
     * @dataProvider notificationFiles
     */
    public function testNoPayerValueIsAppendedWithoutEscaping(string $name): void
    {
        $unescaped = [];
        foreach (file($this->file($name), FILE_IGNORE_NEW_LINES) as $number => $line) {
            if (preg_match('/\$output\w*\s*\.=\s*\$(ipn->fields|response)\[/', $line)) {
                $unescaped[] = ($number + 1) . ': ' . trim($line);
            }
        }
        $this->assertSame([], $unescaped, 'Values appended to the page without $esc() in ' . $name);
    }

    public static function notificationFiles(): array
    {
        return [
            'paypal_admin_notification' => ['paypal_admin_notification.php'],
            'paypalwpp_admin_notification' => ['paypalwpp_admin_notification.php'],
        ];
    }
}
