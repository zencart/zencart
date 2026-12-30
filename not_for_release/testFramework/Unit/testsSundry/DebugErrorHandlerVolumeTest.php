<?php
declare(strict_types=1);

/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

namespace Tests\Unit\testsSundry;

use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\Support\zcUnitTestCase;

/**
 * zen_debug_error_handler() logged a full backtrace for every warning, so a warning raised inside
 * deep or runaway recursion produced log output growing with the square of the depth.
 */
class DebugErrorHandlerVolumeTest extends zcUnitTestCase
{
    private string $logBase;
    private int $errorReporting;

    public function setUp(): void
    {
        parent::setUp();
        require_once DIR_FS_CATALOG . 'includes/functions/functions_error_handling.php';
        $this->logBase = sys_get_temp_dir() . '/myDEBUG-volumetest-' . getmypid() . '-' . bin2hex(random_bytes(4));
        $GLOBALS['debug_logfile_path'] = $this->logBase . '.log';
        $this->errorReporting = error_reporting(E_ALL);
        set_error_handler('zen_debug_error_handler', E_ALL);
    }

    public function tearDown(): void
    {
        restore_error_handler();
        error_reporting($this->errorReporting);
        foreach (glob($this->logBase . '*') ?: [] as $file) {
            unlink($file);
        }
        parent::tearDown();
    }

    private function recurseAndWarn(int $depth): void
    {
        if ($depth > 1) {
            $this->recurseAndWarn($depth - 1);
        }
        // Warn on the way back up, so the first (logged) warnings carry the deepest backtraces.
        trigger_error('volume test warning', E_USER_WARNING);
    }

    #[RunInSeparateProcess]
    public function testDeepRecursionLogVolumeIsBounded(): void
    {
        $this->recurseAndWarn(400);
        zen_debug_error_handler_report_repeats();

        $logFile = $this->logBase . '-warning.log';
        $this->assertFileExists($logFile);
        $contents = (string)file_get_contents($logFile);

        // Unbounded, 400 levels write about 80,000 backtrace lines (several MB). Capped: 10 entries of at most
        // 50 frames plus a header, truncation line, message line and blank line each, then the summary.
        $this->assertLessThanOrEqual(10 * 54 + 3, substr_count($contents, "\n"), 'warning log lines');
        $this->assertSame(10, preg_match_all('/^--> PHP Warning: volume test warning in \S+ on line \d+\.$/m', $contents));
        $this->assertSame(10, substr_count($contents, '#... backtrace truncated after 50 frames'));
        $this->assertMatchesRegularExpression(
            '/^--> PHP Warning in \S+DebugErrorHandlerVolumeTest\.php on line \d+: 390 more occurrences were not logged\.$/m',
            $contents
        );
    }

    #[RunInSeparateProcess]
    public function testDistinctLocationsAreCountedSeparately(): void
    {
        for ($i = 0; $i < 3; $i++) {
            trigger_error('first location', E_USER_WARNING);
            trigger_error('second location', E_USER_WARNING);
        }
        zen_debug_error_handler_report_repeats();

        $contents = (string)file_get_contents($this->logBase . '-warning.log');
        $this->assertSame(3, substr_count($contents, '--> PHP Warning: first location in '));
        $this->assertSame(3, substr_count($contents, '--> PHP Warning: second location in '));
        $this->assertStringNotContainsString('not logged', $contents);
    }

    private function warnWith(string $message): void
    {
        trigger_error($message, E_USER_WARNING);
    }

    #[RunInSeparateProcess]
    public function testDistinctMessagesFromOneLocationAreAllLogged(): void
    {
        for ($i = 1; $i <= 12; $i++) {
            $this->warnWith("Class \\Example\\Missing$i not found");
        }
        zen_debug_error_handler_report_repeats();

        $contents = (string)file_get_contents($this->logBase . '-warning.log');
        for ($i = 1; $i <= 12; $i++) {
            $this->assertSame(1, substr_count($contents, "--> PHP Warning: Class \\Example\\Missing$i not found in "), "message $i");
        }
        // Only the first 10 occurrences at a location carry a backtrace.
        $this->assertSame(10, substr_count($contents, '->warnWith()'));
        $this->assertStringNotContainsString('not logged', $contents);
    }

    #[RunInSeparateProcess]
    public function testMessageVaryingOnEveryPassIsStillBounded(): void
    {
        for ($i = 1; $i <= 5000; $i++) {
            $this->warnWith("Undefined array key \"$i\"");
        }
        zen_debug_error_handler_report_repeats();

        $contents = (string)file_get_contents($this->logBase . '-warning.log');
        $this->assertLessThan(500, substr_count($contents, "\n"), 'warning log lines');
        // 10 full entries plus 50 more distinct messages without a backtrace.
        $this->assertSame(60, preg_match_all('/^--> PHP Warning: Undefined array key "\d+" in /m', $contents));
        $this->assertSame(10, substr_count($contents, '->warnWith()'));
        $this->assertStringContainsString('Undefined array key "60" in ', $contents);
        $this->assertStringNotContainsString('Undefined array key "61" in ', $contents);
        $this->assertMatchesRegularExpression(
            '/^--> PHP Warning in \S+DebugErrorHandlerVolumeTest\.php on line \d+: 4940 more occurrences were not logged\.$/m',
            $contents
        );
    }

    #[RunInSeparateProcess]
    public function testDistinctMessageLimitCountsOnlyEntriesPastTheRepeatLimit(): void
    {
        for ($i = 1; $i <= 10; $i++) {
            $this->warnWith('same message');
        }
        for ($i = 1; $i <= 60; $i++) {
            $this->warnWith("distinct message $i");
        }
        zen_debug_error_handler_report_repeats();

        $contents = (string)file_get_contents($this->logBase . '-warning.log');
        $this->assertSame(10, substr_count($contents, '--> PHP Warning: same message in '));
        $this->assertSame(50, preg_match_all('/^--> PHP Warning: distinct message \d+ in /m', $contents));
        $this->assertMatchesRegularExpression('/^--> PHP Warning in \S+ on line \d+: 10 more occurrences were not logged\.$/m', $contents);
    }

    #[RunInSeparateProcess]
    public function testDistinctMessageLimitOfZeroLogsNoExtraMessages(): void
    {
        define('DEBUG_LOG_DISTINCT_MESSAGE_LIMIT', 0);
        for ($i = 1; $i <= 10; $i++) {
            $this->warnWith('same message');
        }
        for ($i = 1; $i <= 5; $i++) {
            $this->warnWith("distinct message $i");
        }
        zen_debug_error_handler_report_repeats();

        $contents = (string)file_get_contents($this->logBase . '-warning.log');
        $this->assertSame(0, preg_match_all('/^--> PHP Warning: distinct message \d+ in /m', $contents));
        $this->assertMatchesRegularExpression('/^--> PHP Warning in \S+ on line \d+: 5 more occurrences were not logged\.$/m', $contents);
    }
}
