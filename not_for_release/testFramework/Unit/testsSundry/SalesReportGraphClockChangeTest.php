<?php
declare(strict_types=1);

/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license https://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 *
 * A day on which the clocks change lasts 23 or 25 hours, so the sales report cannot count or step
 * through days in blocks of 24 hours. In 2026 the clocks change on 8 March and 1 November in New York,
 * and on 29 March and 25 October in Berlin. Tokyo has no clock changes.
 */

namespace Tests\Unit\testsSundry;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\zcUnitTestCase;

#[RunTestsInSeparateProcesses]
class SalesReportGraphClockChangeTest extends zcUnitTestCase
{
    public function setUp(): void
    {
        parent::setUp();

        require_once DIR_FS_CATALOG . DIR_WS_CLASSES . 'class.base.php';
        require_once DIR_FS_CATALOG . 'includes/classes/db/mysql/query_factory.php';
        require_once DIR_FS_CATALOG . 'includes/functions/database.php';
        require_once DIR_FS_ADMIN . 'includes/functions/general.php';
        require_once DIR_FS_ADMIN . 'includes/classes/stats_sales_report_graph.php';

        $_SESSION['languages_id'] = 1;

        $db = $this->createStub(\queryFactory::class);
        $db->method('prepare_input')->willReturnArgument(0);
        $db->method('Execute')->willReturnCallback(function (string $sql): \queryFactoryResult {
            $result = new \queryFactoryResult(null);
            $result->EOF = true;
            if (str_contains($sql, 'MIN(date_purchased)')) {
                $result->fields = ['first' => (string)strtotime('2020-01-15')];
            } elseif (!str_contains($sql, TABLE_ORDERS_STATUS)) {
                $result->fields = ['value' => '10.0000', 'avg' => '10.0000', 'count' => '1', 'shipping' => '0.0000'];
            }
            return $result;
        });
        $GLOBALS['db'] = $db;
    }

    public function tearDown(): void
    {
        unset($GLOBALS['db']);
        date_default_timezone_set('UTC');
        parent::tearDown();
    }

    /**
     * Each range is given as [first day, last day], as are the ranges expected behind the two links.
     */
    #[DataProvider('dailyRangeProvider')]
    public function testDailyViewListsEachDayAndLinksToTheAdjoiningWeeks(string $timezone, array $range, array $previous, array $next): void
    {
        date_default_timezone_set($timezone);
        $report = $this->report(\statsSalesReportGraph::DAILY_VIEW, strtotime($range[0]), strtotime($range[1]));

        $this->assertSame(7, $report->size);
        $this->assertSame($range, $this->daysShown($report));
        $this->assertSame($previous, $this->daysShown($this->follow($report->previous)));
        $this->assertSame($next, $this->daysShown($this->follow($report->next)));
    }

    public static function dailyRangeProvider(): array
    {
        return [
            'New York, 25-hour day in range' => ['America/New_York', ['2026-11-01', '2026-11-07'], ['2026-10-25', '2026-10-31'], ['2026-11-08', '2026-11-14']],
            'New York, 23-hour day in range' => ['America/New_York', ['2026-03-08', '2026-03-14'], ['2026-03-01', '2026-03-07'], ['2026-03-15', '2026-03-21']],
            'New York, 25-hour day in the next week' => ['America/New_York', ['2026-10-25', '2026-10-31'], ['2026-10-18', '2026-10-24'], ['2026-11-01', '2026-11-07']],
            'New York, 23-hour day in the previous week' => ['America/New_York', ['2026-03-15', '2026-03-21'], ['2026-03-08', '2026-03-14'], ['2026-03-22', '2026-03-28']],
            'Berlin, 25-hour day in range' => ['Europe/Berlin', ['2026-10-25', '2026-10-31'], ['2026-10-18', '2026-10-24'], ['2026-11-01', '2026-11-07']],
            'Berlin, 23-hour day in range' => ['Europe/Berlin', ['2026-03-29', '2026-04-04'], ['2026-03-22', '2026-03-28'], ['2026-04-05', '2026-04-11']],
            'Tokyo, no clock change' => ['Asia/Tokyo', ['2026-11-01', '2026-11-07'], ['2026-10-25', '2026-10-31'], ['2026-11-08', '2026-11-14']],
        ];
    }

    /**
     * The route an admin takes: the weekly report for November, then its first row.
     */
    public function testFirstWeekOfTheNovemberReportOpens(): void
    {
        date_default_timezone_set('America/New_York');
        $weekly = $this->report(\statsSalesReportGraph::WEEKLY_VIEW, strtotime('2026-11-01'), strtotime('2026-11-30'));

        $this->assertSame(['2026-11-01', '2026-11-07'], $this->daysShown($this->follow($weekly->info[0]['link'])));
    }

    #[DataProvider('hourlyDayProvider')]
    public function testHourlyViewLinksToTheAdjoiningDays(string $day, string $previous, string $next): void
    {
        date_default_timezone_set('America/New_York');
        $report = $this->report(\statsSalesReportGraph::HOURLY_VIEW, strtotime($day), strtotime($day));

        $this->assertSame(24, $report->size);
        $this->assertSame([$previous, $previous], $this->daysShown($this->follow($report->previous)));
        $this->assertSame([$next, $next], $this->daysShown($this->follow($report->next)));
    }

    public static function hourlyDayProvider(): array
    {
        return [
            '25-hour day' => ['2026-11-01', '2026-10-31', '2026-11-02'],
            'day after the 25-hour day' => ['2026-11-02', '2026-11-01', '2026-11-03'],
            '23-hour day' => ['2026-03-08', '2026-03-07', '2026-03-09'],
            'day after the 23-hour day' => ['2026-03-09', '2026-03-08', '2026-03-10'],
        ];
    }

    /**
     * The weekly links step back or forward by 30 days, or by a multiple of a longer range. For these months
     * the days they name must be the ones a timezone without clock changes gives.
     */
    #[DataProvider('timezoneProvider')]
    public function testClockChangeDoesNotShiftTheWeeklyLinks(string $timezone): void
    {
        date_default_timezone_set($timezone);
        $report = $this->report(\statsSalesReportGraph::WEEKLY_VIEW, strtotime('2026-10-01'), strtotime('2026-10-31'));
        $this->assertSame(['2026-07-19', '2026-09-21'], $this->linkedDays($report->previous));

        $report = $this->report(\statsSalesReportGraph::WEEKLY_VIEW, strtotime('2026-03-01'), strtotime('2026-03-31'));
        $this->assertSame(['2025-12-29', '2026-02-22'], $this->linkedDays($report->previous));
        $this->assertSame(['2026-04-01', '2026-05-26'], $this->linkedDays($report->next));

        $report = $this->report(\statsSalesReportGraph::WEEKLY_VIEW, strtotime('2026-11-01'), strtotime('2026-11-30'));
        $this->assertSame(['2026-10-02', '2026-10-26'], $this->linkedDays($report->previous));
    }

    public static function timezoneProvider(): array
    {
        return [
            'Tokyo' => ['Asia/Tokyo'],
            'New York' => ['America/New_York'],
            'Berlin' => ['Europe/Berlin'],
        ];
    }

    private function report(int $view, int $startDate, int $endDate): \statsSalesReportGraph
    {
        return new \statsSalesReportGraph($view, (string)$startDate, (string)$endDate);
    }

    /**
     * Opens a link the way the report page does, with the dates as the strings found in the URL.
     */
    private function follow(string $link): \statsSalesReportGraph
    {
        parse_str($link, $params);
        return new \statsSalesReportGraph((int)$params['report'], $params['startDate'], $params['endDate']);
    }

    private function daysShown(\statsSalesReportGraph $report): array
    {
        $last = $report->info[$report->size - 1];
        return [date('Y-m-d', $report->info[0]['startDates']), date('Y-m-d', $last['endDates'] - 1)];
    }

    private function linkedDays(string $link): array
    {
        parse_str($link, $params);
        $this->assertTrue(ctype_digit($params['startDate']) && ctype_digit($params['endDate']), 'The link must hold whole timestamps: ' . $link);
        return [date('Y-m-d', (int)$params['startDate']), date('Y-m-d', (int)$params['endDate'])];
    }
}
