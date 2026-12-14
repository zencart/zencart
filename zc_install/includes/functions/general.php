<?php
/**
 * zc_install general functions
 *
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @copyright Portions Copyright 2003 osCommerce
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 * @version $Id: ZenExpert 2026-12-14 Modified in v2.3.0 $
 */

const ZC_INSTALL_SESSION_NAME = 'zenInstallerId';
const ZC_INSTALL_UPGRADE_AUTH_SESSION_KEY = 'zcInstallUpgradeAuth';
const ZC_INSTALL_UPGRADE_AUTH_TTL = 600;
const ZC_INSTALL_ADMIN_SETUP_MODE_DIRECTORY = 'directory';
const ZC_INSTALL_ADMIN_SETUP_MODE_ADMIN_USER = 'admin_user';
const ZC_INSTALL_DELETE_AUTH_SESSION_KEY = 'zcInstallDeleteAuth';
const ZC_INSTALL_DELETE_AUTH_TTL = 600;

if (!defined('TABLE_UPGRADE_EXCEPTIONS')) {
    define('TABLE_UPGRADE_EXCEPTIONS', 'upgrade_exceptions');
}

function zen_get_select_options(array $optionList, string|int $setDefault): string
{
    $optionString = "";
    foreach ($optionList as $option) {
        $optionString .= '<option value="' . zc_install_escape_html($option['id']) . '"';
        if ((string)$setDefault === (string)$option['id']) {
            $optionString .= " selected ";
        }
        $optionString .= '>' . zc_install_escape_html($option['text']);
        $optionString .= '</option>';
    }
    return $optionString;
}

function logDetails(string $details, string $location = "General"): void
{
    if (!isset($_SESSION['logfilename']) || $_SESSION['logfilename'] === '') {
        $_SESSION['logfilename'] = date('m-d-Y_h-i-s-') . zen_create_random_value(6);
    }
    if ($fp = @fopen(DEBUG_LOG_FOLDER . '/zcInstallLog_' . $_SESSION['logfilename'] . '.log', 'a')) {
        fwrite($fp, '---------------' . "\n" . date('M d Y G:i') . ' -- ' . $location . "\n" . $details . "\n\n");
        fclose($fp);
    }
}

function zen_rand(?int $min = null, ?int $max = null): int
{
    static $seeded;

    if (!isset($seeded)) {
        if (function_exists('mt_srand')) {
            mt_srand((int)(microtime(true) * 1000000));
        }
        $seeded = true;
    }

    if (isset($min, $max)) {
        if ($min >= $max) {
            return $min;
        }
        return random_int($min, $max);
    }

    return mt_rand();
}

function zen_get_document_root(): string
{
    $dir_fs_www_root = realpath(dirname(basename(__FILE__)) . "/..");
    if ($dir_fs_www_root === '') {
        $dir_fs_www_root = '/';
    }
    return str_replace(['\\', '//'], '/', $dir_fs_www_root);
}

function zen_get_http_server(): string
{
    $host = $_SERVER['HTTP_HOST'];
    $script = explode('/', trim($_SERVER['SCRIPT_NAME'], '/'));
    if (str_starts_with($script[0], '~')) {
        $host .= '/' . $script[0];
    }
    return $host;
}

function zen_parse_url(string $url, string $element = 'array', bool $detect_tilde = false): mixed
{
    // Read the various elements of the URL, to use in auto-detection of admin foldername (basically a simplified parse_url equivalent which automatically supports ports and uncommon TLDs)
    $parsed = [];
    // scheme
    $segment1 = explode('://', $url);
    $parsed['scheme'] = $segment1[0];
    // host
    $segment2 = explode('/', trim($segment1[1], '/'));
    $parsed['host'] = $segment2[0];
    array_shift($segment2);
    // adjust host to accommodate /~username shared-ssl scenarios
    if ($detect_tilde && isset($segment2[0]) && str_starts_with($segment2[0], '~')) {
        $parsed['host'] .= '/' . $segment2[0];
        // array_shift also therefore removes it from ['path'] below
        array_shift($segment2);
    }
    // path/uri
    $parsed['path'] = implode('/', $segment2);
    $path = ($parsed['path'] !== '') ? '/' . $parsed['path'] : '';

    return match ($element) {
        'scheme', 'host', 'path' => $parsed[$element],
        '/path' => $path,
        default => $parsed,
    };
}

function zen_sanitize_request(): void
{
    foreach ($_POST as $key => $value) {
        $_POST[htmlspecialchars($key, ENT_COMPAT, 'UTF-8', false)] = addslashes($value);
    }
}

/**
 * Returns a string with conversions for security.
 *
 * Runs htmlspecialchars over the string
 */
function zen_output_string_protected(string $string): string
{
    return zc_install_escape_html($string);
}

function zc_install_escape_html(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function zc_install_normalize_admin_directory(mixed $adminDir): ?string
{
    if (!is_string($adminDir)) {
        return null;
    }

    $adminDir = trim(stripslashes($adminDir));
    if (!zc_install_is_safe_admin_directory($adminDir)) {
        return null;
    }

    return $adminDir;
}

/**
 * @return string[]
 */
function zc_install_allowed_hidden_post_fields(): array
{
    return [
        'lng',
        'adminDir',
        'changedDir',
        'adminNewDir',
        'upgrade_mode',
        'updateConfigure',
        'dir_ws_http_catalog',
        'dir_ws_https_catalog',
        'detected_http_server_catalog',
        'detected_https_server_catalog',
        'detected_detected_http_server_catalog',
        'detected_detected_https_server_catalog',
        'db_type',
        'http_server_admin',
        'http_server_catalog',
        'http_url_catalog',
        'https_server_catalog',
        'https_url_catalog',
        'physical_path',
        'db_host',
        'db_user',
        'db_password',
        'db_name',
        'demoData',
        'db_charset',
        'db_prefix',
        'sql_cache_method',
    ];
}

function zc_install_render_hidden_post_fields(array $post, array $exclude = []): string
{
    $fields = '';
    $excludedFields = array_flip($exclude);
    foreach (zc_install_allowed_hidden_post_fields() as $fieldName) {
        if (isset($excludedFields[$fieldName]) || !isset($post[$fieldName]) || !is_scalar($post[$fieldName])) {
            continue;
        }
        $fields .= '<input type="hidden" name="' . zc_install_escape_html($fieldName) . '" value="'
            . zc_install_escape_html($post[$fieldName]) . '">' . PHP_EOL;
    }

    return $fields;
}

function zen_get_install_languages_list(string $lng): string
{
    global $languagesInstalled;
    $optionString = "";
    foreach ($languagesInstalled as $code => $language) {
        $optionString .= '<option value="' . zc_install_escape_html($code) . '"';
        if ((string)$code === $lng) {
            $optionString .= " selected ";
        }
        $optionString .= '>' . zc_install_escape_html($language['displayName']);
        $optionString .= "</option>";
    }
    return $optionString;
}

/**
 * helper function to detect current site URI info
 * @return array($adminDir, $documentRoot, $adminServer, $catalogHttpServer, $catalogHttpUrl, $catalogHttpsServer, $catalogHttpsUrl, $dir_ws_http_catalog, $dir_ws_https_catalog)
 */
function getDetectedURIs($adminDir = 'admin'): array
{
    global $request_type;
    if (isset($_POST['adminDir'])) {
        $adminDir = zc_install_normalize_admin_directory($_POST['adminDir']) ?? $adminDir;
    }
    $documentRoot = zen_get_document_root();
    $url = ($request_type === 'SSL' ? 'https://' : 'http://') . $_SERVER['HTTP_HOST'] . str_replace('/zc_install/index.php', '', $_SERVER['SCRIPT_NAME']);
    $httpServer = zen_parse_url($url, 'host', true);
    $adminServer = ($request_type === 'SSL') ? 'https://' : 'http://';
    $adminServer .= $httpServer;
    $catalogHttpServer = ($request_type === 'SSL' ? 'https://' : 'http://') . $httpServer;
    $catalogHttpUrl = ($request_type === 'SSL' ? 'https://' : 'http://') . $httpServer . '/' . zen_parse_url($url, 'path', true);
    $catalogHttpsServer = 'https://' . $httpServer;
    $catalogHttpsUrl = 'https://' . $httpServer . '/' . zen_parse_url($url, 'path', true);
    $dir_ws_http_catalog = str_replace($catalogHttpServer, '', $catalogHttpUrl) . '/';
    $dir_ws_https_catalog = str_replace($catalogHttpsServer, '', $catalogHttpsUrl) . '/';

    return [$adminDir, $documentRoot, $adminServer, $catalogHttpServer, $catalogHttpUrl, $catalogHttpsServer, $catalogHttpsUrl, $dir_ws_http_catalog, $dir_ws_https_catalog];
}

function zc_install_start_installer_session(): bool
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return true;
    }

    if (session_status() === PHP_SESSION_DISABLED) {
        return false;
    }

    session_name(ZC_INSTALL_SESSION_NAME);
    return @session_start();
}

/**
 * @return list<string>
 */
function zc_install_upgrade_versions_for_db_version(?string $dbVersion, array $versionArray): array
{
    if ($dbVersion === null || $dbVersion === '') {
        return [];
    }

    $upgradeableVersions = array_keys($versionArray);
    $key = array_search($dbVersion, $upgradeableVersions, true);
    if ($key === false) {
        return [];
    }

    return array_values(array_slice($upgradeableVersions, $key + 1));
}

function zc_install_create_upgrade_authorization(int $adminId, ?string $dbVersion, array $versionArray): string
{
    $allowedVersions = zc_install_upgrade_versions_for_db_version($dbVersion, $versionArray);
    if (empty($allowedVersions)) {
        return '';
    }

    // Issue a fresh session id (discarding the old one) before binding the nonce to it.
    if (session_status() === PHP_SESSION_ACTIVE && !session_regenerate_id(true)) {
        return '';
    }

    $nonce = bin2hex(random_bytes(32));
    $_SESSION[ZC_INSTALL_UPGRADE_AUTH_SESSION_KEY] = [
        'admin_id' => $adminId,
        'nonce' => $nonce,
        'db_version' => $dbVersion,
        'allowed_versions' => $allowedVersions,
        'expires_at' => time() + ZC_INSTALL_UPGRADE_AUTH_TTL,
    ];

    return $nonce;
}

function zc_install_is_upgrade_request_authorized(string $nonce, string $updateVersion): bool
{
    $auth = $_SESSION[ZC_INSTALL_UPGRADE_AUTH_SESSION_KEY] ?? null;
    if (!is_array($auth)) {
        return false;
    }

    if (!is_string($auth['nonce'] ?? null) || !hash_equals($auth['nonce'], $nonce)) {
        return false;
    }

    if (!is_int($auth['expires_at'] ?? null) || $auth['expires_at'] < time()) {
        unset($_SESSION[ZC_INSTALL_UPGRADE_AUTH_SESSION_KEY]);
        return false;
    }

    if (!is_array($auth['allowed_versions'] ?? null)) {
        return false;
    }

    return in_array($updateVersion, $auth['allowed_versions'], true);
}

function zc_install_is_safe_admin_directory(string $adminDir): bool
{
    return preg_match('/\A[A-Za-z0-9_][A-Za-z0-9_-]{0,127}\z/', $adminDir) === 1;
}

function zc_install_admin_setup_request_mode(array $post): string
{
    if (isset($post['admin_user']) || isset($post['admin_email']) || isset($post['admin_email2'])) {
        return ZC_INSTALL_ADMIN_SETUP_MODE_ADMIN_USER;
    }

    return ZC_INSTALL_ADMIN_SETUP_MODE_DIRECTORY;
}

function zc_install_error_text_admin_email(): string
{
    return defined('TEXT_ADMIN_SETUP_MATCHING_EMAIL')
        ? TEXT_ADMIN_SETUP_MATCHING_EMAIL
        : 'A matching valid email address is required.';
}

/**
 * @return array<string, string>
 */
function zc_install_validate_admin_setup_request(array $post): array
{
    $errorList = [];
    $adminDir = zc_install_normalize_admin_directory($post['adminDir'] ?? null);
    if ($adminDir === null) {
        $errorList['adminDir'] = 'Admin directory is required';
    }

    if (zc_install_admin_setup_request_mode($post) === ZC_INSTALL_ADMIN_SETUP_MODE_ADMIN_USER) {
        if (empty($post['admin_user']) || !is_string($post['admin_user'])) {
            $errorList['admin_user'] = 'Username is required';
        }
        if (
            empty($post['admin_email'])
            || empty($post['admin_email2'])
            || !is_string($post['admin_email'])
            || !is_string($post['admin_email2'])
            || $post['admin_email'] !== $post['admin_email2']
            || filter_var($post['admin_email'], FILTER_VALIDATE_EMAIL) === false
        ) {
            $errorList['admin_email2'] = zc_install_error_text_admin_email();
        }

        return $errorList;
    }

    $requiredInstallFields = [
        'action',
        'physical_path',
        'http_server_admin',
        'http_server_catalog',
        'db_type',
        'db_host',
        'db_user',
        'db_name',
        'sql_cache_method',
    ];
    foreach ($requiredInstallFields as $field) {
        if (!isset($post[$field]) || !is_scalar($post[$field]) || trim((string)$post[$field]) === '') {
            $errorList[$field] = 'Required installer field is missing';
        }
    }

    if (($post['action'] ?? '') !== 'process') {
        $errorList['action'] = 'Invalid installer action';
    }

    return $errorList;
}

/**
 * Whether a directory named zc_install still exists directly under the store root.
 */
function zc_install_directory_present(): bool
{
    $path = rtrim(str_replace('\\', '/', DIR_FS_ROOT), '/') . '/zc_install';
    clearstatcache(true, $path);
    return is_dir($path);
}

function zc_install_create_delete_authorization(): string
{
    if (!zc_install_start_installer_session()) {
        return '';
    }

    $nonce = bin2hex(random_bytes(32));
    $_SESSION[ZC_INSTALL_DELETE_AUTH_SESSION_KEY] = [
        'nonce' => $nonce,
        'expires_at' => time() + ZC_INSTALL_DELETE_AUTH_TTL,
    ];

    return $nonce;
}

function zc_install_is_delete_request_authorized(string $nonce): bool
{
    if ($nonce === '' || !zc_install_start_installer_session()) {
        return false;
    }

    $auth = $_SESSION[ZC_INSTALL_DELETE_AUTH_SESSION_KEY] ?? null;
    if (!is_array($auth)) {
        return false;
    }

    if (!is_int($auth['expires_at'] ?? null) || $auth['expires_at'] < time()) {
        unset($_SESSION[ZC_INSTALL_DELETE_AUTH_SESSION_KEY]);
        return false;
    }

    return is_string($auth['nonce'] ?? null) && hash_equals($auth['nonce'], $nonce);
}

function zc_install_delete_directory_recursive(string $directory): bool
{
    if (!is_dir($directory)) {
        return !file_exists($directory);
    }

    $items = @scandir($directory);
    if ($items === false) {
        return false;
    }

    $success = true;
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }

        $path = $directory . DIRECTORY_SEPARATOR . $item;
        if (is_dir($path) && !is_link($path)) {
            if (!zc_install_delete_directory_recursive($path)) {
                $success = false;
            }
            continue;
        }

        if (!@unlink($path) && file_exists($path)) {
            @chmod($path, 0666);
            if (!@unlink($path) && file_exists($path)) {
                $success = false;
            }
        }
    }

    if (!@rmdir($directory) && is_dir($directory)) {
        @chmod($directory, 0777);
        if (!@rmdir($directory) && is_dir($directory)) {
            $success = false;
        }
    }

    return $success && !is_dir($directory);
}

/**
 * Deletes zc_install directly on non-Windows hosts, or creates a one-shot cleanup
 * script in the store root on Windows where Apache/PHP holds a lock on zc_install.
 *
 * @return array{error: bool, deleted?: bool, errorMessage?: string, cleanupUrl?: string, token?: string}
 */
function zc_install_prepare_install_directory_cleanup(): array
{
    $failureMessage = defined('TEXT_COMPLETION_INSTALLATION_DIRECTORY_DELETE_FAILED')
        ? TEXT_COMPLETION_INSTALLATION_DIRECTORY_DELETE_FAILED
        : 'Unable to delete the zc_install directory automatically.';

    if (!zc_install_directory_present()) {
        return [
            'error' => false,
            'deleted' => true,
        ];
    }

    $rootDir = realpath(DIR_FS_ROOT);
    if ($rootDir === false || !is_dir($rootDir)) {
        return [
            'error' => true,
            'errorMessage' => $failureMessage,
        ];
    }

    // On Linux/macOS, delete directly without writing a PHP file to the store root.
    if (PHP_OS_FAMILY !== 'Windows') {
        $target = $rootDir . DIRECTORY_SEPARATOR . 'zc_install';
        @chdir($rootDir);
        zc_install_delete_directory_recursive($target);

        if (!zc_install_directory_present()) {
            return [
                'error' => false,
                'deleted' => true,
            ];
        }

        return [
            'error' => true,
            'errorMessage' => $failureMessage,
        ];
    }

    if (!is_writable($rootDir)) {
        return [
            'error' => true,
            'errorMessage' => $failureMessage,
        ];
    }

    $token = bin2hex(random_bytes(16));
    $fileName = 'zc_install_cleanup_' . bin2hex(random_bytes(8)) . '.php';
    $filePath = $rootDir . DIRECTORY_SEPARATOR . $fileName;
    $expiresAt = time() + 600;

    $script = '<?php' . "\n"
        . 'header(\'Content-Type: application/json; charset=utf-8\');' . "\n"
        . '$expectedToken = ' . var_export($token, true) . ';' . "\n"
        . '$expiresAt = ' . $expiresAt . ';' . "\n"
        . '$failureMessage = ' . var_export($failureMessage, true) . ';' . "\n"
        . 'if (time() > $expiresAt) {' . "\n"
        . '    @unlink(__FILE__);' . "\n"
        . '    echo json_encode([\'error\' => true, \'errorMessage\' => $failureMessage]);' . "\n"
        . '    exit;' . "\n"
        . '}' . "\n"
        . 'if (strtoupper($_SERVER[\'REQUEST_METHOD\'] ?? \'\') !== \'POST\'' . "\n"
        . '    || !hash_equals($expectedToken, (string)($_POST[\'token\'] ?? \'\'))' . "\n"
        . ') {' . "\n"
        . '    http_response_code(403);' . "\n"
        . '    echo json_encode([\'error\' => true, \'errorMessage\' => $failureMessage]);' . "\n"
        . '    exit;' . "\n"
        . '}' . "\n"
        . '$root = str_replace(\'\\\\\', \'/\', dirname(__FILE__));' . "\n"
        . '$target = $root . \'/zc_install\';' . "\n"
        . '$deleteDirectory = static function (string $directory) use (&$deleteDirectory): bool {' . "\n"
        . '    if (!is_dir($directory)) {' . "\n"
        . '        return !file_exists($directory);' . "\n"
        . '    }' . "\n"
        . '    $items = @scandir($directory);' . "\n"
        . '    if ($items === false) {' . "\n"
        . '        return false;' . "\n"
        . '    }' . "\n"
        . '    $success = true;' . "\n"
        . '    foreach ($items as $item) {' . "\n"
        . '        if ($item === \'.\' || $item === \'..\') {' . "\n"
        . '            continue;' . "\n"
        . '        }' . "\n"
        . '        $path = $directory . \'/\' . $item;' . "\n"
        . '        if (is_dir($path) && !is_link($path)) {' . "\n"
        . '            if (!$deleteDirectory($path)) {' . "\n"
        . '                $success = false;' . "\n"
        . '            }' . "\n"
        . '            continue;' . "\n"
        . '        }' . "\n"
        . '        if (!@unlink($path) && file_exists($path)) {' . "\n"
        . '            @chmod($path, 0666);' . "\n"
        . '            if (!@unlink($path) && file_exists($path)) {' . "\n"
        . '                $success = false;' . "\n"
        . '            }' . "\n"
        . '        }' . "\n"
        . '    }' . "\n"
        . '    if (!@rmdir($directory) && is_dir($directory)) {' . "\n"
        . '        @chmod($directory, 0777);' . "\n"
        . '        if (!@rmdir($directory) && is_dir($directory)) {' . "\n"
        . '            $success = false;' . "\n"
        . '        }' . "\n"
        . '    }' . "\n"
        . '    return $success && !is_dir($directory);' . "\n"
        . '};' . "\n"
        . '@chdir($root);' . "\n"
        . 'if (is_dir($target)) {' . "\n"
        . '    $deleteDirectory($target);' . "\n"
        . '}' . "\n"
        . 'clearstatcache(true, $target);' . "\n"
        . '$stillPresent = is_dir($target);' . "\n"
        . '@unlink(__FILE__);' . "\n"
        . 'echo json_encode([' . "\n"
        . '    \'error\' => $stillPresent,' . "\n"
        . '    \'errorMessage\' => $stillPresent ? $failureMessage : \'\',' . "\n"
        . ']);' . "\n";

    if (@file_put_contents($filePath, $script) === false) {
        return [
            'error' => true,
            'errorMessage' => $failureMessage,
        ];
    }

    // Build an absolute path to the store root so subdirectory installs don't break on "../"
    $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/zc_install/ajaxDeleteInstallDirectory.php'));
    $storeRootUrl = rtrim(str_replace('\\', '/', dirname($scriptDir)), '/');
    if ($storeRootUrl === '.') {
        $storeRootUrl = '';
    }

    return [
        'error' => false,
        'cleanupUrl' => $storeRootUrl . '/' . $fileName,
        'token' => $token,
    ];
}
