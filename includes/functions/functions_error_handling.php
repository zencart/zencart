<?php
/**
 * @copyright Copyright 2003-2025 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 * @version $Id: DrByte 2025 Jan 23 Modified in v2.2.0 $
 */
if (!defined('IS_ADMIN_FLAG')) {
    exit('Invalid Access');
}

/**
 * @since ZC v1.5.5
 */
function zen_debug_error_handler($errno, $errstr, $errfile, $errline)
{
    if (!(error_reporting() & $errno)) {
        return;
    }

    static $last_log_suffix;
    if (!isset($last_log_suffix)) {
        $last_log_suffix = '.log';
    }

    // -----
    // E_USER_ERROR is deprecated as of PHP 8.4; substitute the 'base'
    // E_ERROR if the constant isn't defined.
    //
    $e_user_error = (defined('E_USER_ERROR')) ? E_USER_ERROR : E_ERROR;
    switch ($errno) {
        case E_NOTICE:
        case E_USER_NOTICE:
            $error_type = 'Notice';
            $this_log_suffix = '.log';
            break;
        case E_DEPRECATED:
        case E_USER_DEPRECATED:
            $error_type = 'Deprecated';
            $this_log_suffix = '-deprecated.log';
            break;
        case E_WARNING:
        case E_USER_WARNING:
            $error_type = 'Warning';
            $this_log_suffix = '-warning.log';
            // upgrade E_USER_WARNING to ERROR if message starts with 'FATAL'
            if (str_starts_with($errstr, 'FATAL ')) {
                $error_type = 'Fatal error';
                $this_log_suffix = '-error.log';
            }
            break;
        case E_ERROR:
        case $e_user_error:
            $error_type = 'Fatal error';
            $this_log_suffix = '-error.log';
            break;
        default:
            return false;      //-Unknown error type, let PHP's built-in handler do its thing.
            break;
    }

    if ($last_log_suffix != $this_log_suffix) {
        $GLOBALS['debug_logfile_path'] = str_replace($last_log_suffix, $this_log_suffix, $GLOBALS['debug_logfile_path']);
        @ini_set('error_log', $GLOBALS['debug_logfile_path']);  // the filename to log errors into
        $last_log_suffix = $this_log_suffix;
    }

    /**
     * Per location (type, file, line): log the first few occurrences in full. Past that, log each new
     * message once without a backtrace, up to a second limit; count the rest and report the count once
     * at shutdown (see zen_debug_error_handler_report_repeats). Without this, a warning inside runaway
     * recursion writes a backtrace one frame longer per call. Fatal errors are always logged.
     */
    $repeat_limit = defined('DEBUG_LOG_REPEAT_LIMIT') ? (int)DEBUG_LOG_REPEAT_LIMIT : 10;
    $distinct_limit = defined('DEBUG_LOG_DISTINCT_MESSAGE_LIMIT') ? (int)DEBUG_LOG_DISTINCT_MESSAGE_LIMIT : 50;
    $include_backtrace = true;
    if ($error_type !== 'Fatal error' && $repeat_limit > 0) {
        $repeats = &zen_debug_error_handler_repeats();
        $location_key = $errno . '|' . $errfile . '|' . $errline;
        if (!isset($repeats[$location_key])) {
            $repeats[$location_key] = ['count' => 0, 'distinct_logged' => 0, 'skipped' => 0, 'messages' => [], 'error_type' => $error_type, 'errfile' => $errfile, 'errline' => $errline];
        }
        $location = &$repeats[$location_key];
        $location['count']++;
        $message_key = md5($errstr);
        $is_new_message = !isset($location['messages'][$message_key]);
        if ($location['count'] > $repeat_limit) {
            $include_backtrace = false;
            if (!$is_new_message || $location['distinct_logged'] >= $distinct_limit) {
                $location['skipped']++;
                $location['logfile'] = $GLOBALS['debug_logfile_path'];
                if ($location['skipped'] === 1) {
                    register_shutdown_function('zen_debug_error_handler_report_repeats');
                }
                return true;
            }
            $location['distinct_logged']++;
        }
        $location['messages'][$message_key] = true;
    }

    $backtrace = '';
    if ($include_backtrace) {
        $max_frames = defined('DEBUG_LOG_BACKTRACE_MAX_FRAMES') ? (int)DEBUG_LOG_BACKTRACE_MAX_FRAMES : 50;
        ob_start();
        debug_print_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, $max_frames > 0 ? $max_frames + 1 : 0);
        $backtrace = ob_get_contents();
        ob_end_clean();
        // The following line removes the call to this zen_debug_error_handler function (as it's not relevant)
        $backtrace = preg_replace ('/^#0\s+' . __FUNCTION__ . "[^\n]*\n/", '', $backtrace, 1);
        if ($max_frames > 0 && substr_count($backtrace, "\n") > $max_frames) {
            $backtrace = implode("\n", array_slice(explode("\n", $backtrace), 0, $max_frames)) . "\n#... backtrace truncated after $max_frames frames";
        }
        if (!empty($backtrace)) {
            $backtrace = PHP_EOL . rtrim($backtrace);
        }
    }
    $language_info = ', Language id ' . ($_SESSION['languages_id'] ?? 'not set');
    $message = date('[d-M-Y H:i:s e]') . ' Request URI: ' . ($_SERVER['REQUEST_URI'] ?? 'not set') . ', IP address: ' . ($_SERVER['REMOTE_ADDR'] ?? 'not set')  . $language_info . $backtrace;

    $message .= PHP_EOL . "--> PHP $error_type: $errstr in $errfile on line $errline.";

    error_log($message . PHP_EOL . PHP_EOL, 3, $GLOBALS['debug_logfile_path']);

    return true;    //-Indicate that we've handled this error-type.
}

/**
 * Per-request occurrence counts used by zen_debug_error_handler, keyed by error type, file and line.
 * @since ZC v3.0.0
 */
function &zen_debug_error_handler_repeats(): array
{
    static $repeats = [];
    return $repeats;
}

/**
 * Shutdown function: write one line per location saying how many of its occurrences were not logged.
 * Also runs after a max_execution_time fatal.
 * @since ZC v3.0.0
 */
function zen_debug_error_handler_report_repeats(): void
{
    $repeats = &zen_debug_error_handler_repeats();
    foreach ($repeats as $key => $location) {
        if ($location['skipped'] === 0 || empty($location['logfile'])) {
            continue;
        }
        $message = date('[d-M-Y H:i:s e]') . ' Request URI: ' . ($_SERVER['REQUEST_URI'] ?? 'not set') . ', IP address: ' . ($_SERVER['REMOTE_ADDR'] ?? 'not set');
        $message .= PHP_EOL . "--> PHP {$location['error_type']} in {$location['errfile']} on line {$location['errline']}: {$location['skipped']} more occurrences were not logged.";
        error_log($message . PHP_EOL . PHP_EOL, 3, $location['logfile']);
        $repeats[$key]['skipped'] = 0;
    }
}

/**
 * @since ZC v1.5.6a
 */
function zen_fatal_error_handler()
{
    $last_error = error_get_last();

    if (!empty($last_error) && (in_array($last_error['type'], [E_ERROR, E_USER_ERROR, E_PARSE]) || ($last_error['type'] === E_USER_WARNING && str_starts_with($last_error['message'], 'FATAL')))) {
        $message = date('[d-M-Y H:i:s e]') . ' Request URI: ' . ($_SERVER['REQUEST_URI'] ?? 'not set') . ', IP address: ' . ($_SERVER['REMOTE_ADDR'] ?? 'not set') . PHP_EOL;
        $message_type = ($last_error['type'] == E_PARSE) ? 'Parse' : (($last_error['type'] == E_RECOVERABLE_ERROR) ? 'Catchable Fatal' : 'Fatal');
        $message .= "--> PHP $message_type error: {$last_error['message']} in {$last_error['file']} on line {$last_error['line']}.";
        error_log(PHP_EOL . $message . PHP_EOL, 3, $GLOBALS['debug_logfile_path']);
    }
}

/**
 * The path where the debug log file will be located
 * Default value is: DIR_FS_LOGS . '/myDEBUG-yyyymmdd-hhiiss-xxxxx.log' (storefront) or DIR_FS_LOGS . '/myDEBUG-adm-yyyymmdd-hhiiss-xxxxx.log' (admin)
 * ... which puts it in the /logs/ folder:   /logs/myDEBUG-yyyymmdd-hhiiss-xxxxx.log or /logs/myDEBUG-yyyymmdd-hhiiss-xxxxx.log, respectively.
 *     where:
 *      - yyyy .... is the 4-digit year
 *      - mm ...... is the 2-digit month
 *      - dd ..... is the 2-digit day-of-month
 *      - hh ..... is the 2-digit hour
 *      - ii ..... is the 2-digit minute
 *      - ss ..... is the 2-digit second
 *      - xxxxx ... is the time in milliseconds
 *
 *    (or if you don't have a /logs/ folder, it will use the /cache/ folder instead)
 *
 * The error-handler now groups the logs by severity, based on the log-file's suffix, examples given for the storefront, by
 * the zen_debug_error_handler function (above). For the admin, the '-adm' addition described above is included in the files' name(s).
 *
 * PHP notices:      /logs/myDEBUG-yyyymmdd-hhiiss-xxxxx.log
 * PHP deprecations: /logs/myDEBUG-yyyymmdd-hhiiss-xxxxx-deprecated.log
 * PHP warnings:     /logs/myDEBUG-yyyymmdd-hhiiss-xxxxx-warning.log
 * PHP errors:       /logs/myDEBUG-yyyymmdd-hhiiss-xxxxx-error.log
 * @since ZC v2.0.0
 */
function zen_set_error_logging_filename(): string
{
    /**
     * Used as a global by registered zen_debug_error_handler and zen_fatal_error_handler functions
     */
    global $debug_logfile_path;

    $log_prefix = (IS_ADMIN_FLAG) ? '/myDEBUG-adm-' : '/myDEBUG-';
    $log_date = new DateTime();
    $debug_logfile_path = DIR_FS_LOGS . $log_prefix . $log_date->format('Ymd-His-u') . '.log';

    @ini_set('error_log', $debug_logfile_path);  // the filename to log errors into

    return $debug_logfile_path;
}

/**
 * @since ZC v2.0.0
 */
function zen_enable_error_logging(array $pages_to_debug = ['*'], $logging_level = E_ALL): void
{
    global $current_page_base, $debug_logfile_path;

    if (empty($debug_logfile_path)) {
        $debug_logfile_path = zen_set_error_logging_filename();
    }

    if (in_array('*', $pages_to_debug, true) || in_array($current_page_base, $pages_to_debug, true)) {
        @ini_set('log_errors', 1);          // store to file
        @ini_set('display_errors', 0);      // do not output errors to screen/browser/client
        @ini_set('error_log', $debug_logfile_path);  // the filename to log errors into
        @ini_set('error_reporting', $logging_level ); // log only errors according to defined rules
        set_error_handler('zen_debug_error_handler', $logging_level);
        register_shutdown_function('zen_fatal_error_handler');
    }

    if (defined('IS_CLI') && IS_CLI == 'VERBOSE') {
        error_reporting(E_ALL);
        ini_set('display_errors', 1);
    }
}
