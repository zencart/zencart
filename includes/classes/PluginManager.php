<?php

declare(strict_types=1);
/**
 *
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 * @version $Id: DrByte 2026 Sep 16 Modified in v2.3.0 $
 */

namespace Zencart\PluginManager;

use Zencart\DbRepositories\PluginControlRepository;
use Zencart\DbRepositories\PluginControlVersionRepository;
use Zencart\PluginSupport\PluginManifest;
use Zencart\PluginSupport\PluginStatus;

if (!defined('IS_ADMIN_FLAG')) {
    die('Illegal Access');
}

/**
 * @since ZC v1.5.7
 */
class PluginManager
{
    private ?int $pluginKeyMaxLength = null;
    private ?int $pluginAuthorMaxLength = null;
    private ?int $pluginVersionMaxLength = null;

    public function __construct(
        private PluginControlRepository $pluginControl,
        private PluginControlVersionRepository $pluginControlVersion
    )
    {
    }

    /**
     * @since ZC v3.0.0
     */
    public function getPluginKeyMaxLength(): int
    {
        if ($this->pluginKeyMaxLength === null) {
            $this->initializeMaxLengths();
        }
        return $this->pluginKeyMaxLength;
    }

    /**
     * @since ZC v3.0.0
     */
    public function getPluginNameMaxLength(): int
    {
        return $this->pluginControl->getPluginNameMaxLength();
    }

    /**
     * @since ZC v3.0.0
     */
    public function getPluginAuthorMaxLength(): int
    {
        if ($this->pluginAuthorMaxLength === null) {
            $this->initializeMaxLengths();
        }
        return $this->pluginAuthorMaxLength;
    }

    /**
     * @since ZC v3.0.0
     */
    public function getPluginVersionMaxLength(): int
    {
        if ($this->pluginVersionMaxLength === null) {
            $this->initializeMaxLengths();
        }
        return $this->pluginVersionMaxLength;
    }

    /**
     * @since ZC v3.0.0
     */
    protected function initializeMaxLengths(): void
    {
        /**
         * This class acts as an arbiter for the like-named fields in the
         * 'plugin_control' and 'plugin_control_versions' tables. The fields "should"
         * have the same field-length in both tables; if not, create a once-per-admin-session
         * warning log and use the minimum of the two tables' values for other
         * uses.
         */
        $log_length_mismatch = IS_ADMIN_FLAG === true && empty($_SESSION['plugin_manager_warning_logged']);

        $plugin_control_max_len = $this->pluginControl->getPluginKeyMaxLength();
        $plugin_control_version_max_len = $this->pluginControlVersion->getPluginKeyMaxLength();
        $this->pluginKeyMaxLength = (int)min($plugin_control_max_len, $plugin_control_version_max_len);
        if ($log_length_mismatch === true && $plugin_control_max_len !== $plugin_control_version_max_len) {
            $_SESSION['plugin_manager_warning_logged'] = true;
            trigger_error('`unique_key` field length differs between plugin_control and plugin_control_version tables.', E_USER_WARNING);
        }

        $plugin_control_max_len = $this->pluginControl->getPluginAuthorMaxLength();
        $plugin_control_version_max_len = $this->pluginControlVersion->getPluginAuthorMaxLength();
        $this->pluginAuthorMaxLength = (int)min($plugin_control_max_len, $plugin_control_version_max_len);
        if ($log_length_mismatch === true && $plugin_control_max_len !== $plugin_control_version_max_len) {
            $_SESSION['plugin_manager_warning_logged'] = true;
            trigger_error('`author` field length differs between plugin_control and plugin_control_version tables.', E_USER_WARNING);
        }

        $plugin_control_max_len = $this->pluginControl->getPluginVersionMaxLength();
        $plugin_control_version_max_len = $this->pluginControlVersion->getPluginVersionMaxLength();
        $this->pluginVersionMaxLength = (int)min($plugin_control_max_len, $plugin_control_version_max_len);
        if ($log_length_mismatch === true && $plugin_control_max_len !== $plugin_control_version_max_len) {
            $_SESSION['plugin_manager_warning_logged'] = true;
            trigger_error('`version` field length differs between plugin_control and plugin_control_version tables.', E_USER_WARNING);
        }
    }

    /**
     * @since ZC v1.5.7
     */
    public function inspectAndUpdate(): void
    {
        $pluginsFromFilesystem = $this->getPluginsFromFileSystem();
        $this->updateDbPlugins($pluginsFromFilesystem);
    }

    /**
     * @since ZC v1.5.7
     */
    public function getInstalledPlugins(): array
    {
        return $this->pluginControl->getInstalledPlugins(PluginStatus::ENABLED);
    }

    /**
     * @since ZC v3.0.0
     */
    public function getAllPlugins(): array
    {
        return $this->pluginControl->getAll();
    }

    /**
     * @since ZC v1.5.7
     */
    public function getPluginVersionDirectory(string $pluginName, array $installedPlugins): ?string
    {
        if (!array_key_exists($pluginName, $installedPlugins)) {
            return null;
        }

        return DIR_FS_CATALOG . 'zc_plugins/' . $pluginName . '/' . $installedPlugins[$pluginName]['version'] . '/';
    }

    /**
     * @since ZC v1.5.7
     */
    public function isUpgradeAvailable(string $uniqueKey, ?string $currentVersion): bool|int|null
    {
        if (empty($currentVersion) || empty($uniqueKey)) {
            return false;
        }
        $versionList = $this->getVersionsForUpgrade($uniqueKey, $currentVersion);
        return count($versionList);
    }

    /**
     * @since ZC v1.5.7
     */
    public function getVersionsForUpgrade(string $uniqueKey, ?string $currentVersion): array
    {
        if (empty($currentVersion) || empty($uniqueKey)) {
            return [];
        }
        $versions = $this->getPluginVersions($uniqueKey);
        $versionList = [];
        foreach ($versions as $version) {
            if (version_compare($version['version'], $currentVersion, '<=')) {
                continue;
            }
            $versionList[$version['version']] = $version['version'];
        }
        return $this->sortVersionsHighestFirst($versionList);
    }

    /**
     * @since ZC v2.0.0
     */
    public function isNewDownloadAvailable(int|string|null $pluginId, ?string $currentVersion): bool|array
    {
        if (empty($pluginId) || empty($currentVersion)) {
            return false;
        }
        $isAvailable = plugin_version_check_for_updates($pluginId, $currentVersion);
        return $isAvailable;
    }

    /**
     * @since ZC v1.5.7
     */
    public function getPluginsAfterCheckingForNewVersionsOnline(): bool|array
    {
        $plugins = $this->getPluginsFromDb();

        // new array for reverse-lookup after getting results back
        $pluginsById = [];

        $ids = [];
        foreach ($plugins as $plugin) {
            $id = (int)$plugin['zc_contrib_id'];
            if ($id === 0) {
                continue; // no plugin-library id, so there is nothing to look up online
            }
            $pluginsById[$id] = $plugin;
            $ids[] = $id;
        }

        $results = $this->getLatestPluginVersionsOnline(implode(',', $ids));

        // if no results or invalid format, abort
        // @TODO - is this the right return type? or should we return the unaltered $plugins array?
        if (empty($results)) {
            return false;
        }

        // make sure $results is the actual array we want to iterate over, and not a sub-array
        if (is_array($results) && !isset($results[0]['id']) && isset($results[0][0]['id'])) {
            $results = $results[0];
        }

        if (!isset($results[0]['id'])) {
            return false; // @TODO or return original $plugins array?
        }

        $present_zc_version = 'v' . preg_replace('/[^0-9.]/', '', zen_get_zcversion());

        foreach ($results as $result) {
            $unique_key = $pluginsById[$result['id']]['unique_key'];

            if (version_compare($pluginsById[$result['id']]['version'], $result['latest_plugin_version'], '<')) {
                $plugins[$unique_key]['new_online_version_exists'] = true;
                $plugins[$unique_key]['latest_plugin_version'] = $result['latest_plugin_version'];
                $plugins[$unique_key]['zcversions'] = $result['zcversions'];

                if (in_array($present_zc_version, $result['zcversions'], $strict = false)) {
                    $plugins[$unique_key]['new_plugin_exists_for_this_zc_version'] = true;
                }
            }
        }

        return $plugins;
    }

    /**
     * @since ZC v1.5.7
     */
    protected function getLatestPluginVersionsOnline(string $plugin_ids_csv = '0'): array|false
    {
        if (empty(trim($plugin_ids_csv, ','))) {
            return false;
        }

        $versionServer = new \VersionServer();
        $data = json_decode($versionServer->getPluginVersion($plugin_ids_csv), true);

        if (null === $data || isset($data['error'])) {
            if (LOG_PLUGIN_VERSIONCHECK_FAILURES) {
                error_log('CURL error checking plugin versions (in batch): ' . print_r(!empty($data) ? $data : 'null', true));
            }
            return false;
        }

        if (!is_array($data)) {
            try {
                $data = json_decode($data, true);
            } catch (\Exception $exception) {
                if (LOG_PLUGIN_VERSIONCHECK_FAILURES) {
                    error_log('CURL error checking plugin versions (in batch): ' . print_r(!empty($data) ? $data : 'null', true));
                }
                return false;
            }
        }

        return $data;
    }

    /**
     * @since ZC v1.5.7
     */
    protected function getPluginVersions(string $uniqueKey): array
    {
        return $this->pluginControlVersion->getByUniqueKey($uniqueKey);
    }

    /**
     * @since ZC v1.5.7
     */
    protected function getPluginsFromFileSystem(): array
    {
        $pluginDir = DIR_FS_CATALOG . 'zc_plugins';
        $pluginList = [];
        if (!is_dir($pluginDir)) {
            return $pluginList;
        }
        $dir = new \DirectoryIterator($pluginDir);
        foreach ($dir as $fileinfo) {
            if ($fileinfo->isDot() || !$fileinfo->isDir()) {
                continue;
            }
            $versionInfo = $this->getPluginVersionDirectories($fileinfo);
            if (count($versionInfo) === 0) {
                continue;
            }
            $pluginList = $this->mergeInVersionInfo($pluginList, $fileinfo->getFilename(), $versionInfo);
        }
        return $pluginList;
    }

    /**
     * @since ZC v1.5.7
     */
    protected function getPluginVersionDirectories(\DirectoryIterator $parent): array
    {
        $pluginManifest = new PluginManifest();
        $versionList = [];
        $dir = new \DirectoryIterator($parent->getPathName());
        foreach ($dir as $fileinfo) {
            if ($fileinfo->isDot() || !$fileinfo->isDir()) {
                continue;
            }

            /**
             * The plugin's key and version are the names of the two directories
             * being iterated: $parent is the zc_plugins/<key> entry and $fileinfo
             * is its <version> sub-directory.
             */
            $manifest = $pluginManifest->get($parent->getFilename(), $fileinfo->getFilename());
            if ($manifest === null) {
                continue;
            }
            $versionList[$fileinfo->getFilename()] = $manifest;
            if ($_SESSION['languages_code'] !== 'en') {
                $this->loadPluginLanguageConstants($fileinfo->getPathname());
            }
        }
        return $versionList;
    }

    /**
     * @since ZC v1.5.7
     */
    public function getPluginsFromDb(): array
    {
        return $this->pluginControl->getAll();
    }

    /**
     * @since ZC v1.5.7
     */
    protected function updateDbPlugins(array $pluginsFromFilesystem): void
    {
        $this->updatePluginControl($pluginsFromFilesystem);
    }

    /**
     * @since ZC v1.5.7
     */
    protected function updatePluginControl(array $pluginsFromFilesystem): void
    {
        // Mark all existing plugins as not found on filesystem
        $this->pluginControl->setAllInfs(0);
        $this->pluginControlVersion->setAllInfs(0);

        $insertValues = [];
        $versionInsertValues = [];
        foreach ($pluginsFromFilesystem as $uniqueKey => $plugin) {
            $pluginVersion = $plugin['versions'][0];
            $versionInsertValues = $this->processUpdatePluginControlVersions($uniqueKey, $pluginsFromFilesystem, $versionInsertValues);
            $insertValues[] =
                [
                    'unique_key' => $uniqueKey,
                    'name' => $plugin[$pluginVersion]['pluginName'],
                    'description' => $plugin[$pluginVersion]['pluginDescription'],
                    'type' => isset($plugin[$pluginVersion]['template']) ? 'template' : '',
                    'status' => PluginStatus::NOT_INSTALLED,
                    'author' => $plugin[$pluginVersion]['pluginAuthor'],
                    'version' => '',
                    'zc_versions' => '',
                    'infs' => 1,
                    'zc_contrib_id' => (int)$plugin[$pluginVersion]['pluginId'],
                ];
        }

        // Insert new, and update existing, plugins
        $this->pluginControl->upsertMany($insertValues);
        $this->pluginControlVersion->upsertMany($versionInsertValues);
        // Remove any plugins no longer found on filesystem
        $this->pluginControl->deleteByInfs(0);
        $this->pluginControlVersion->deleteByInfs(0);
    }

    /**
     * @since ZC v1.5.8
     */
    protected function processUpdatePluginControlVersions(string $uniqueKey, array $pluginsFromFilesystem, array $versionInsertValues): array
    {
        $currentPlugin = $pluginsFromFilesystem[$uniqueKey];
        foreach ($currentPlugin as $version => $versionInfo) {
            if ($version === 'versions') {
                continue;
            }
            $versionInsertValues[] = [
                'unique_key' => $uniqueKey,
                'author' => $versionInfo['pluginAuthor'],
                'version' => $version,
                'zc_versions' => json_encode($versionInfo['zcVersions']),
                'infs' => 1,
            ];
        }
        return $versionInsertValues;
    }

    /**
     * @since ZC v1.5.7
     */
    protected function mergeInVersionInfo(array $pluginList, string $uniqueKey, array $versionInfo): array
    {
        $versionList = [];
        foreach ($versionInfo as $version => $detail) {
            $pluginList[$uniqueKey][$version] = $detail;
            $versionList[] = $version;
        }
        usort($versionList, 'version_compare');
        $versionList = array_reverse($versionList);
        $pluginList[$uniqueKey]['versions'] = $versionList;
        return $pluginList;
    }

    /**
     * @since ZC v1.5.7
     */
    public function getPluginVersionsForPlugin(string $uniqueKey): array
    {
        if (empty($uniqueKey)) {
            return [];
        }
        $results = $this->pluginControlVersion->getByUniqueKey($uniqueKey);
        $versions = [];
        foreach ($results as $result) {
            $versions[$result['version']] = $result;
        }
        return $this->sortVersionsHighestFirst($versions);
    }

    /**
     * Sorts an array keyed by version number, highest version first, keeping the keys.
     *
     * @since ZC v3.0.0
     */
    protected function sortVersionsHighestFirst(array $versions): array
    {
        // PHP turns a key such as '2' into an integer, so cast back to string for version_compare()
        uksort($versions, static fn($a, $b): int => version_compare((string)$b, (string)$a));
        return $versions;
    }

    /**
     * @since ZC v1.5.7
     */
    public function getPluginVersionsToClean(string $uniqueKey, string $version): array
    {
        $versions = $this->getPluginVersionsForPlugin($uniqueKey);
        unset($versions[$version]);
        return $versions;
    }

    /**
     * @since ZC v1.5.7
     */
    public function hasPluginVersionsToClean(?string $uniqueKey, ?string $version): int
    {
        if (empty($version) || empty($uniqueKey)) {
            return 0;
        }
        return count($this->getPluginVersionsToClean($uniqueKey, $version));
    }

    /**
     * @since ZC v1.5.8
     */
    public function getPluginControl(): PluginControlRepository
    {
        return $this->pluginControl;
    }

    /**
     * @since ZC v2.2.0
     */
    protected function loadPluginLanguageConstants(string $pluginpath): void // Load plugins names and description when they are not installed or de-activated
    {
        $pluginpath = str_replace('\\', '/', $pluginpath);
        $filePath = [];
        foreach ($this->getInstalledPlugins() as $plugin) { // make an array of all installed plugins paths
            $filePath[$plugin['unique_key']] = DIR_FS_CATALOG . 'zc_plugins/' . $plugin['unique_key'] . '/' . $plugin['version'];
        }
        if (!in_array($pluginpath, $filePath)) {
            $explodedpath = explode('/', $pluginpath);
            $pluginuniquekey = strtoupper($explodedpath[count($explodedpath) - 2]); // retrieve plugin's unique key
            $pluginconstantspath = $pluginpath . '/admin/includes/languages/' . $_SESSION['language'] . '/extra_definitions/lang.menu.php'; // The language constant file 'lang.menu.php' must be in this folder
            if (is_file($pluginconstantspath)) {
                $pluginsconstants = require_once $pluginconstantspath; // Load language override constants definitions
                if (!is_array($pluginsconstants) || empty($pluginsconstants)) {
                    return;
                }
                $pluginnameconstant = 'ADMIN_PLUGIN_MANAGER_NAME_FOR_' . $pluginuniquekey;
                $plugindescriptionconstant = 'ADMIN_PLUGIN_MANAGER_DESCRIPTION_FOR_' . $pluginuniquekey;
                if (!defined($pluginnameconstant) && array_key_exists($pluginnameconstant, $pluginsconstants)) {
                    define($pluginnameconstant, $pluginsconstants[$pluginnameconstant]);
                }
                if (!defined($plugindescriptionconstant) && array_key_exists($plugindescriptionconstant, $pluginsconstants)) {
                    define($plugindescriptionconstant, $pluginsconstants[$plugindescriptionconstant]);
                }
            }
        }
    }
}
