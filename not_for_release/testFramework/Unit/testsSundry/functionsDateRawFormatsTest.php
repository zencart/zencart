<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\zcUnitTestCase;

/**
 * zen_date_raw() against non-US DATE_FORMAT values. Each data set runs in its own
 * process, so DATE_FORMAT can be defined per case (functionsDatesTest fixes it at m/d/Y).
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class functionsDateRawFormatsTest extends zcUnitTestCase
{
    #[DataProvider('dateFormatProvider')]
    public function testDateRawHonorsDateFormatSeparators(string $dateFormat, string $date, string $expected, string $expectedReverse): void
    {
        define('DATE_FORMAT', $dateFormat);
        require_once DIR_FS_CATALOG . 'includes/functions/functions_dates.php';

        $this->assertSame($expected, zen_date_raw($date));
        $this->assertSame($expectedReverse, zen_date_raw($date, true));
    }

    public static function dateFormatProvider(): array
    {
        return [
            'd.m.Y' => ['d.m.Y', '23.11.2026', '20261123', '23112026'],
            'd. m. Y' => ['d. m. Y', '23. 11. 2026', '20261123', '23112026'],
            'Y.m.d' => ['Y.m.d', '2026.11.23', '20261123', '23112026'],
            'd/m/Y' => ['d/m/Y', '23/11/2026', '20261123', '23112026'],
            'Y-m-d' => ['Y-m-d', '2026-11-23', '20261123', '23112026'],
            'm/d/Y' => ['m/d/Y', '11/23/2026', '20261123', '23112026'],
        ];
    }
}
