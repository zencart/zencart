<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

declare(strict_types=1);

namespace Tests\Unit\testsSundry;

use Tests\Support\zcUnitTestCase;

/**
 * zen_mail() refuses to send when a header field holds a line break, which would let a visitor add headers
 * of their own. The reply-to address and name are header fields too.
 */
class MailHeaderInjectionTest extends zcUnitTestCase
{
    protected $preserveGlobalState = false;
    protected $runTestInSeparateProcess = true;

    /**
     * @dataProvider headerFields
     */
    public function testLineBreakInAHeaderFieldIsRefused(string $field): void
    {
        $reached = $this->sendWith($field, "attacker@example.com\r\nBcc: victim@example.com");
        $this->assertFalse($reached, 'A line break in "' . $field . '" was not refused.');

        $reached = $this->sendWith($field, "attacker@example.com\nBcc: victim@example.com");
        $this->assertFalse($reached, 'A bare line feed in "' . $field . '" was not refused.');
    }

    /**
     * @dataProvider headerFields
     */
    public function testCleanHeaderFieldsGetPastTheCheck(string $field): void
    {
        $this->assertTrue($this->sendWith($field, 'person@example.com'), 'A clean "' . $field . '" was refused.');
    }

    public static function headerFields(): array
    {
        return [
            'reply-to address' => ['reply_to_address'],
            'reply-to name' => ['reply_to_name'],
            'from name' => ['from_name'],
            'to name' => ['to_name'],
            'subject' => ['subject'],
        ];
    }

    /**
     * Returns true when zen_mail() got past the header check, which is the point where it announces the first
     * recipient. The observer stops the send there, so no mail is ever built.
     */
    private function sendWith(string $field, string $value): bool
    {
        global $zco_notifier;
        $zco_notifier = new \notifier();
        if (!defined('SEND_EMAILS')) {
            define('SEND_EMAILS', 'true');
        }
        if (!defined('STORE_NAME')) {
            define('STORE_NAME', 'Test Store');
        }
        require_once DIR_FS_CATALOG . 'includes/functions/functions_email.php';

        $observer = new class extends \base {
            public bool $reached = false;

            public function __construct()
            {
                $this->attach($this, ['NOTIFY_EMAIL_ADDRESS_TEST']);
            }

            public function update(&$callingClass, $notifier, $paramsArray)
            {
                $this->reached = true;
                throw new \RuntimeException('stop');
            }
        };

        $args = [
            'to_name' => 'Customer',
            'subject' => 'Subject',
            'from_name' => 'Store',
            'reply_to_name' => 'Reply Name',
            'reply_to_address' => 'reply@example.com',
        ];
        $args[$field] = $value;

        try {
            zen_mail($args['to_name'], 'customer@example.com', $args['subject'], 'Body text', $args['from_name'], 'store@example.com', [], 'default', '', $args['reply_to_name'], $args['reply_to_address']);
        } catch (\RuntimeException $e) {
            // the observer stopped the send
        }

        return $observer->reached;
    }
}
