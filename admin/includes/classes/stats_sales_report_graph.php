<?php

declare(strict_types=1);

/**
 * @copyright Copyright 2003-2025 Zen Cart Development Team
 * @author inspired from sales_report_graphs.php,v 0.01 2002/11/27 19:02:22 cwi Exp  Released under the GNU General Public License $
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 * @version $Id: lat9 2025 Oct 09 Modified in v2.2.0 $
 * @since ZC v1.5.6
 */

class statsSalesReportGraph
{
    public const int HOURLY_VIEW = 1;
    public const int DAILY_VIEW = 2;
    public const int WEEKLY_VIEW = 3;
    public const int MONTHLY_VIEW = 4;
    public const int QUARTERLY_VIEW = 6;
    public const int YEARLY_VIEW = 5;

    /** @var int Number of years to look backward in yearly mode */
    public const int LOOKBACK_YEARS = 10;

    protected int $mode = self::MONTHLY_VIEW;
    protected int|false $globalStartDate;
    protected int|false $startDate;
    protected int|false $endDate;
    protected array $startDates = [];
    protected array $endDates = [];

    public array $info = [];
    public string $previous = '';
    public string $next = '';
    public string $filter = '';
    public string $filter_link;
    public string $filter_sql = '';
    public array $status_available = [];
    public int $status_available_size = 0;
    public int $size = 0;

    /**
     * statsSalesReportGraph constructor.
     *
     * startDate and endDate have to be a unix timestamp. Use mktime or strtotime!
     * if set then both have to be valid startDate and endDate
     *
     * @param int $mode number indicating report format
     * @param int|string $startDate, a UNIX timestamp (either as an integer or string)
     * @param int|string $endDate, a UNIX timestamp (either as an integer or a string)
     * @param string $filter filter string
     */
    public function __construct(int $mode, int|string $startDate = '', int|string $endDate = '', string $filter = '')
    {
        global $db;

        $this->mode = $mode;
        // get date of first sale
        $first = $db->Execute("SELECT UNIX_TIMESTAMP(MIN(date_purchased)) as first FROM " . TABLE_ORDERS);
        $first_timestamp = (int)$first->fields['first'];
        $this->globalStartDate = $this->mktime(0, 0, 0, date('m', $first_timestamp), date('d', $first_timestamp), date('Y', $first_timestamp));

        // get all possible status for filter
        $ordersStatus = zen_getOrdersStatuses();
        $this->status_available = $ordersStatus['orders_statuses'];
        $this->status_available_size = count($ordersStatus['orders_statuses']);

        // -----
        // If supplied, the $startDate and $endDate are expected to be either:
        //
        // - UNIX-timestamp-formatted integer-strings, as specified by the 'link' parameter returned by this class' 'query' method.
        // - Integer values, as submitted by the SalesReportDashboardWidget.  In this case, the value must be >= 0.
        //
        // If neither, the report starts with all times today and earlier.
        //
        if ($this->validDateInput($startDate) === false || $this->validDateInput($endDate) === false) {
            // set startDate to nothing
            $dateGiven = false;
            $startDate = 0;
            // endDate is today
            $this->endDate = $this->mktime(0, 0, 0, date('m'), date('d'), date('Y'));
        } else {
            $dateGiven = true;
            $startDate = (int)$startDate;
            $endDate = (int)$endDate;
            if ($endDate > $this->mktime(0, 0, 0, date('m'), date('d'), date('Y'))) {
                $this->endDate = $this->mktime(0, 0, 0, date('m'), (int)date('d') + 1, date('Y'));
            } else {
                // set endDate to the given Date with "round" on days
                $this->endDate = $this->mktime(0, 0, 0, date('m', $endDate), (int)date('d', $endDate) + 1, date('Y', $endDate));
            }
        }
        switch ($this->mode) {
            case self::HOURLY_VIEW:
                if ($dateGiven === true) {
                    // "round" to midnight
                    $this->startDate = $this->mktime(0, 0, 0, date('m', $startDate), date('d', $startDate), date('Y', $startDate));
                    $this->endDate = $this->mktime(0, 0, 0, date('m', $startDate), (int)date('d', $startDate) + 1, date('Y', $startDate));
                    // size to number of hours
                    $this->size = 24;
                } else {
                    // startDate to start of this day
                    $this->startDate = $this->mktime(0, 0, 0, date('m'), date('d'), date('Y'));
                    $this->endDate = $this->mktime((int)date('G') + 1, 0, 0, date('m'), date('d'), date('Y'));
                    // size to number of hours
                    $this->size = (int)date('G') + 1;
                    if ($this->startDate < $this->globalStartDate) {
                        $this->startDate = $this->globalStartDate;
                    }
                }
                for ($i = 0; $i < $this->size; $i++) {
                    $this->startDates[$i] = $this->mktime($i, 0, 0, date('m', $this->startDate), date('d', $this->startDate), date('Y', $this->startDate));
                    $this->endDates[$i] = $this->mktime($i + 1, 0, 0, date('m', $this->startDate), date('d', $this->startDate), date('Y', $this->startDate));
                }
                break;

            case self::DAILY_VIEW:
                if ($dateGiven === true) {
                    // "round" to day
                    $this->startDate = $this->mktime(0, 0, 0, date('m', $startDate), date('d', $startDate), date('Y', $startDate));
                    // size to number of days
                    $this->size = $this->countDays($this->startDate, $this->endDate);
                } else {
                    // startDate to start of this week
                    $this->startDate = $this->mktime(0, 0, 0, date('m'), date('d') - date('w'), date('Y'));
                    $this->endDate = $this->mktime(0, 0, 0, date('m'), (int)date('d') + 1, date('Y'));
                    // size to number of days
                    $this->size = (int)date('w') + 1;
                    if ($this->startDate < $this->globalStartDate) {
                        $this->startDate = $this->globalStartDate;
                    }
                }
                for ($i = 0; $i < $this->size; $i++) {
                    $this->startDates[$i] = $this->mktime(0, 0, 0, date('m', $this->startDate), (int)date('d', $this->startDate) + $i, date('Y', $this->startDate));
                    $this->endDates[$i] = $this->mktime(0, 0, 0, date('m', $this->startDate), (int)date('d', $this->startDate) + $i + 1, date('Y', $this->startDate));
                }
                break;

            case self::WEEKLY_VIEW:
                if ($dateGiven === true) {
                    $this->startDate = $this->mktime(0, 0, 0, date('m', $startDate), date('d', $startDate) - date('w', $startDate), date('Y', $startDate));
                } else {
                    // startDate to beginning of first week of this month
                    $firstDayOfMonth = $this->mktime(0, 0, 0, date('m'), 1, date('Y'));
                    $this->startDate = $this->mktime(0, 0, 0, date('m'), 1 - date('w', $firstDayOfMonth), date('Y'));
                }
                if ($this->startDate < $this->globalStartDate) {
                    $this->startDate = $this->globalStartDate;
                }
                // size to the number of weeks in this month till endDate
                $this->size = (int)ceil((($this->endDate - $this->startDate + 1) / (60 * 60 * 24)) / 7);
                for ($i = 0; $i < $this->size; $i++) {
                    $this->startDates[$i] = $this->mktime(0, 0, 0, date('m', $this->startDate), (int)date('d', $this->startDate) +  $i * 7, date('Y', $this->startDate));
                    $this->endDates[$i] = $this->mktime(0, 0, 0, date('m', $this->startDate), (int)date('d', $this->startDate) + ($i + 1) * 7, date('Y', $this->startDate));
                }
                break;

            case self::MONTHLY_VIEW:
                if ($dateGiven === true) {
                    $this->startDate = $this->mktime(0, 0, 0, date('m', $startDate), 1, date('Y', $startDate));
                    // size to number of days
                } else {
                    // startDate to first day of the first month of this year
                    $this->startDate = $this->mktime(0, 0, 0, 1, 1, date('Y'));
                    // size to number of months in this year
                }
                if ($this->startDate < $this->globalStartDate) {
                    $this->startDate = $this->mktime(0, 0, 0, date('m', $this->globalStartDate), 1, date('Y', $this->globalStartDate));
                }
                $this->size = ((int)date('Y', $this->endDate) - (int)date('Y', $this->startDate)) * 12 + ((int)date('m', $this->endDate) - (int)date('m', $this->startDate)) + 1;
                $tmpMonth = (int)date('m', $this->startDate);
                $tmpYear = (int)date('Y', $this->startDate);
                for ($i = 0; $i < $this->size; $i++) {
                    // the first of the $tmpMonth + $i
                    $this->startDates[$i] = $this->mktime(0, 0, 0, $tmpMonth + $i, 1, $tmpYear);
                    // the first of the $tmpMonth + $i + 1 month
                    $this->endDates[$i] = $this->mktime(0, 0, 0, $tmpMonth + $i + 1, 1, $tmpYear);
                }
                break;

            case self::YEARLY_VIEW:
                if ($dateGiven === true) {
                    $this->startDate = $this->mktime(0, 0, 0, 1, 1, (int)date('Y', $startDate));
                    $this->endDate = $this->mktime(0, 0, 0, 1, 1, (int)date('Y', $endDate) + 1);
                } else {
                    // startDate to first of current year minus self::LOOKBACK_YEARS
                    $this->startDate = $this->mktime(0, 0, 0, 1, 1, (int)date('Y') - self::LOOKBACK_YEARS);
                    // endDate to today
                    $this->endDate = $this->mktime(0, 0, 0, date('m'), date('d'), date('Y'));
                }
                if ($this->startDate < $this->globalStartDate) {
                    $this->startDate = $this->globalStartDate;
                }
                $this->size = (int)date('Y', $this->endDate) - (int)date('Y', $this->startDate) + 1;
                $tmpYear = (int)date('Y', $this->startDate);
                for ($i = 0; $i < $this->size; $i++) {
                    $this->startDates[$i] = $this->mktime(0, 0, 0, 1, 1, $tmpYear + $i);
                    $this->endDates[$i] = $this->mktime(0, 0, 0, 1, 1, $tmpYear + $i + 1);
                }
                break;
        }

        if (in_array($this->mode, [self::HOURLY_VIEW, self::DAILY_VIEW, self::WEEKLY_VIEW], true)) {
            /**
             * Step through the calendar in whole days, not seconds: a day on which the clocks change lasts 23 or 25 hours.
             * An hourly view always covers a single day.
             */
            $tmpDiff = ($this->mode === self::HOURLY_VIEW) ? 1 : $this->countDays($this->startDate, $this->endDate);
            if ($this->size === 0) {
                $tmpUnit = 0;
            } else {
                $tmpUnit = (int)ceil($tmpDiff / $this->size);
            }

            $tmp1 = 30;
            switch ($this->mode) {
                case self::HOURLY_VIEW:
                    $tmp1 = 1;
                    break;
                case self::DAILY_VIEW:
                    $tmp1 = 7;
                    break;
                case self::WEEKLY_VIEW:
                    $tmp1 = 30;
                    break;
            }
            // set previous to start - diff
            $tmp = (int)ceil($tmpDiff / $tmp1);
            if ($tmp > 1) {
                $tmpShift = $tmp * $tmpDiff;
            } else {
                $tmpShift = $tmp1;
            }

            $tmpStart = $this->addDays($this->startDate, -$tmpShift);
            $tmpEnd = $this->addDays($this->startDate, -$tmpUnit);
            if ($tmpStart >= $this->globalStartDate) {
                $this->previous = "report=" . $this->mode . "&startDate=" . $tmpStart . "&endDate=" . $tmpEnd;
            }
            $tmpStart = $this->endDate;
            $tmpEnd = $this->addDays($this->startDate, $tmpDiff + $tmpShift - $tmpUnit);
            if ($tmpEnd < $this->mktime(0, 0, 0, date('m'), date('d'), date('Y'))) {
                $this->next = "report=" . $this->mode . "&startDate=" . $tmpStart . "&endDate=" . $tmpEnd;
            } else {
                if ($this->addDays($tmpEnd, -$tmpDiff) < $this->mktime(0, 0, 0, date('m'), date('d'), date('Y'))) {
                    $tmpEnd = $this->mktime(0, 0, 0, date('m'), date('d'), date('Y'));
                    $this->next = "report=" . $this->mode . "&startDate=" . $tmpStart . "&endDate=" . $tmpEnd;
                }
            }
        } elseif ($this->mode === self::MONTHLY_VIEW) {
            // compute previous link if data is there
            $year = date('Y', $this->startDate) - 1;
            $tmpStart = $this->mktime(0, 0, 0, 1, 1, $year);
            $tmpEnd = $this->mktime(0, 0, 0, 12, 1, $year);
            if (date('Y', $tmpStart) >= date('Y', $this->globalStartDate)) {
                $this->previous = "report=" . $this->mode . "&startDate=" . $tmpStart . "&endDate=" . $tmpEnd;
            }

            // compute next link if data is there
            $year = (int)date('Y', $this->startDate) + 1;
            $tmpStart = $this->mktime(0, 0, 0, 1, 1, $year);
            $tmpEnd = $this->mktime(0, 0, 0, 12, 1, $year);
            if (date('Y', $tmpEnd) <= date('Y')) {
                $this->next = "report=" . $this->mode . "&startDate=" . $tmpStart . "&endDate=" . $tmpEnd;
            }
        }

        // handle filters
        // submit the filters that way:
        // 01001 means use filter for status 2 and 5 set.
        $tmp = '';
        $tmp1 = '';
        if (is_string($filter) && $filter !== '') {
            for ($i = 0; $i < $this->status_available_size; $i++) {
                if (substr($filter, $i, 1) === '1') {
                    $tmp1 .= '1';
                    if ($tmp === '') {
                        $tmp = "o.orders_status <> " . $this->status_available[$i]['id'];
                    } else {
                        $tmp .= " and o.orders_status <> " . $this->status_available[$i]['id'];
                    }
                } else {
                    $tmp1 .= '0';
                }
            }
        }
        $this->filter_sql = $tmp;
        $this->filter = $tmp1;
        $this->filter_link = "report=" . $this->mode . "&startDate=" . $startDate . "&endDate=" . $endDate;

        $this->query();
    }

    // -----
    // Called during class construction to validate the $startDate and $endDate submitted.  Each value is
    // expected to be either:
    //
    // - A UNIX-timestamp-formatted integer-string, as specified by the 'link' parameter returned by this class' 'query' method.
    // - Integer values, as submitted by the SalesReportDashboardWidget.  In this case, the value must be >= 0.
    //
    // Returns a boolean indication as to whether the value is (true) or is not (false) valid.
    //
    /**
     * @since ZC v1.5.8
     */
    protected function validDateInput($date): bool
    {
        return ((is_int($date) && $date >= 0) || (is_string($date) && ctype_digit($date)));
    }

    /**
     * @since ZC v1.5.6
     */
    protected function query(): void
    {
        global $db, $zcDate;

        $tmp_query =
            "SELECT SUM(ot.value) AS value, AVG(ot.value) AS avg, COUNT(ot.value) AS count
               FROM " . TABLE_ORDERS_TOTAL . " ot, " . TABLE_ORDERS . " o
              WHERE ot.orders_id = o.orders_id
                AND ot.class = 'ot_subtotal'";
        if ($this->filter_sql !== '') {
            $tmp_query .= " AND (" . $this->filter_sql . ")";
        }
        for ($i = 0; $i < $this->size; $i++) {
            $report = $db->Execute(
                $tmp_query .
                    " AND o.date_purchased >= '" . zen_db_input(date("Y-m-d\TH:i:s", $this->startDates[$i])) . "'" .
                    " AND o.date_purchased < '" . zen_db_input(date("Y-m-d\TH:i:s", $this->endDates[$i])) . "'",
                false,
                true,
                1800
            );
            $this->info[$i]['sum'] = $report->fields['value'] ?? 0;
            $this->info[$i]['avg'] = $report->fields['avg'] ?? 0;
            $this->info[$i]['count'] = $report->fields['count'];
            $this->info[$i]['startDates'] = $this->startDates[$i];
            $this->info[$i]['endDates'] = $this->endDates[$i];
            switch ($this->mode) {
                case self::HOURLY_VIEW:
                    $this->info[$i]['link'] = '';
                    break;
                case self::DAILY_VIEW:
                    $this->info[$i]['link'] = "report=" . self::HOURLY_VIEW . "&startDate=" . $this->startDates[$i] . "&endDate=" . $this->mktime(0, 0, 0, date('m', $this->endDates[$i]), date('d', $this->endDates[$i]) + 1, date('Y', $this->endDates[$i]));
                    break;
                case self::WEEKLY_VIEW:
                    $this->info[$i]['link'] = "report=" . self::DAILY_VIEW . "&startDate=" . $this->startDates[$i] . "&endDate=" . $this->mktime(0, 0, 0, date('m', $this->endDates[$i]), date('d', $this->endDates[$i]) - 1, date('Y', $this->endDates[$i]));
                    break;
                case self::MONTHLY_VIEW:
                    $this->info[$i]['link'] = "report=" . self::WEEKLY_VIEW . "&startDate=" . $this->startDates[$i] . "&endDate=" . $this->mktime(0, 0, 0, date('m', $this->endDates[$i]), date('d', $this->endDates[$i]) - 1, date('Y', $this->endDates[$i]));
                    break;
                case self::YEARLY_VIEW:
                    $this->info[$i]['link'] = "report=" . self::MONTHLY_VIEW . "&startDate=" . $this->startDates[$i] . "&endDate=" . $this->mktime(0, 0, 0, date('m', $this->endDates[$i]) - 1, date('d', $this->endDates[$i]), date('Y', $this->endDates[$i]));
                    break;
            }
        }
        $tmp_query =  "SELECT SUM(ot.value) AS shipping FROM " . TABLE_ORDERS_TOTAL . " ot, " . TABLE_ORDERS . " o WHERE ot.orders_id = o.orders_id AND ot.class = 'ot_shipping'";
        for ($i = 0; $i < $this->size; $i++) {
            $report = $db->Execute(
                $tmp_query .
                    " AND o.date_purchased >= '" . zen_db_input(date("Y-m-d\TH:i:s", $this->startDates[$i])) . "'" .
                    " AND o.date_purchased < '" . zen_db_input(date("Y-m-d\TH:i:s", $this->endDates[$i])) . "'",
                false,
                true,
                1800
            );
            $this->info[$i]['shipping'] = $report->fields['shipping'] ?? 0;
        }
    }

    /**
     * Counts the calendar days between two midnights. Rounded, because the clock changes make some days 23 or 25 hours long.
     *
     * @since ZC v3.0.0
     */
    protected function countDays(int $from, int $to): int
    {
        return (int)round(($to - $from) / (60 * 60 * 24));
    }

    /**
     * Returns midnight of the day that is $days calendar days after (or, if negative, before) the given timestamp.
     *
     * @since ZC v3.0.0
     */
    protected function addDays(int $timestamp, int $days): int|false
    {
        return $this->mktime(0, 0, 0, date('m', $timestamp), (int)date('d', $timestamp) + $days, date('Y', $timestamp));
    }

    /**
     * A class-override for the mktime function, enables the month/day/year to be specified
     * as either an integer or string value.
     *
     * @since ZC v2.2.0
     */
    protected function mktime(int $hour, int $minute, int $second, int|string $month, int|string $day, int|string $year): int|false
    {
        return \mktime($hour, $minute, $second, (int)$month, (int)$day, (int)$year);
    }
}
