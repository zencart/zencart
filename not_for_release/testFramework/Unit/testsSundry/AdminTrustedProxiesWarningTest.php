<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

declare(strict_types=1);

namespace Tests\Unit\testsSundry;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\zcUnitTestCase;

/**
 * A store upgraded to 2.2.3 has no TRUSTED_PROXIES in its configure.php files. Behind a proxy or CDN
 * it then records the proxy's address for every visitor, so the admin warns when a request carries
 * forwarded headers and TRUSTED_PROXIES is not defined.
 */
#[RunTestsInSeparateProcesses]
class AdminTrustedProxiesWarningTest extends zcUnitTestCase
{
    private const WARNING = 'trusted proxies warning';

    public static function forwardedHeaderProvider(): array
    {
        return [
            'X-Forwarded-For' => ['HTTP_X_FORWARDED_FOR'],
            'X-Forwarded-Proto' => ['HTTP_X_FORWARDED_PROTO'],
            'Forwarded' => ['HTTP_FORWARDED'],
            'CF-Connecting-IP' => ['HTTP_CF_CONNECTING_IP'],
        ];
    }

    #[DataProvider('forwardedHeaderProvider')]
    public function testForwardedRequestIsWarnedAbout(string $header): void
    {
        $_SERVER[$header] = '203.0.113.9';

        $this->assertContains(self::WARNING, $this->adminWarnings());
    }

    public function testDirectRequestIsNotWarnedAbout(): void
    {
        $this->assertNotContains(self::WARNING, $this->adminWarnings());
    }

    public function testNoWarningOnceTrustedProxiesIsDefined(): void
    {
        define('TRUSTED_PROXIES', []);
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '203.0.113.9';

        $this->assertNotContains(self::WARNING, $this->adminWarnings());
    }

    /**
     * Runs the admin's init_errors.php with every other check switched off or left to add its own message.
     *
     * @return string[] the messages added
     */
    private function adminWarnings(): array
    {
        if (!function_exists('zen_config')) {
            eval('function zen_config(string $key, $default = null) { return $default; }');
        }
        if (!function_exists('zen_define_default')) {
            eval('function zen_define_default(string $key, $value): void { defined($key) || define($key, $value); }');
        }

        foreach (['WARN_INSTALL_EXISTENCE', 'WARN_CONFIG_WRITEABLE', 'WARN_SQL_CACHE_DIRECTORY_NOT_WRITEABLE', 'WARN_SESSION_AUTO_START', 'WARN_DOWNLOAD_DIRECTORY_NOT_READABLE', 'WARN_DATABASE_VERSION_PROBLEM'] as $switch) {
            defined($switch) || define($switch, 'false');
        }
        foreach (['ERROR_NO_DEFAULT_CURRENCY_DEFINED', 'WARNING_EMAIL_SYSTEM_DISABLED', 'ERROR_PAYMENT_MODULES_NOT_DEFINED', 'ERROR_SHIPPING_MODULES_NOT_DEFINED'] as $text) {
            defined($text) || define($text, $text);
        }
        defined('WARNING_TRUSTED_PROXIES_NOT_DEFINED') || define('WARNING_TRUSTED_PROXIES_NOT_DEFINED', self::WARNING);
        defined('TABLE_ADMIN') || define('TABLE_ADMIN', 'admin');
        defined('FILENAME_DEFAULT') || define('FILENAME_DEFAULT', 'index');
        defined('DIR_WS_EDITORS') || define('DIR_WS_EDITORS', 'editors/');
        // init_errors.php deletes installer logs from DIR_FS_LOGS, so it gets an empty folder
        $logs = sys_get_temp_dir() . '/zc-init-errors-' . getmypid();
        is_dir($logs) || mkdir($logs);
        defined('DIR_FS_LOGS') || define('DIR_FS_LOGS', $logs);

        $db = new class {
            public function Execute(string $sql): object
            {
                return (object) ['EOF' => true];
            }
        };
        $messageStack = new class {
            public array $messages = [];

            public function add(string $message, string $type = 'error'): void
            {
                $this->messages[] = $message;
            }
        };
        $PHP_SELF = '/admin/configuration.php';

        require DIR_FS_CATALOG . 'admin/includes/init_includes/init_errors.php';

        return $messageStack->messages;
    }
}
