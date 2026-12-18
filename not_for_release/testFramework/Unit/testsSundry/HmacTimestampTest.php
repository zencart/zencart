<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

declare(strict_types=1);

namespace Tests\Unit\testsSundry;

use Tests\Support\zcUnitTestCase;

/**
 * The signed timestamp posted for an admin "login as customer" request is only valid for a short time after it
 * was issued. A timestamp in the future must not stay valid for as long as the sender likes: only a few
 * seconds of clock difference between the two servers are tolerated.
 */
class HmacTimestampTest extends zcUnitTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        require_once DIR_FS_CATALOG . 'includes/functions/functions_customers.php';
    }

    public function tearDown(): void
    {
        unset($_POST['timestamp']);
        parent::tearDown();
    }

    /**
     * @dataProvider timestampAges
     */
    public function testTimestampAgeIsChecked(int $ageInSeconds, bool $expected): void
    {
        $_POST['timestamp'] = (string)(time() - $ageInSeconds);

        $this->assertSame($expected, zen_validate_hmac_timestamp());
    }

    public static function timestampAges(): array
    {
        return [
            'issued just now' => [0, true],
            'issued ten seconds ago' => [10, true],
            'issued a few seconds ahead (clock difference)' => [-3, true],
            'expired' => [60, false],
            'long expired' => [86400, false],
            'issued far in the future' => [-3600, false],
            'issued a day in the future' => [-86400, false],
        ];
    }

    public function testMissingTimestampIsRefused(): void
    {
        unset($_POST['timestamp']);

        $this->assertFalse(zen_validate_hmac_timestamp());
    }
}
