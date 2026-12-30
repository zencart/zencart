<?php

namespace Tests\Support\Traits;

use RuntimeException;
use Symfony\Component\Filesystem\Filesystem;
use Zencart\DbRepositories\PluginControlRepository;
use Zencart\DbRepositories\PluginControlVersionRepository;
use Zencart\PluginManager\PluginManager;
use Zencart\PluginSupport\Installer;
use Zencart\PluginSupport\InstallerFactory;
use Zencart\PluginSupport\PluginErrorContainer;
use Zencart\PluginSupport\ScriptedInstallerFactory;
use Zencart\PluginSupport\SqlPatchInstaller;

trait PluginLocalTestConcerns
{
    protected function bootPluginLocalTest(string $testPath): array
    {
        $pluginRoot = $this->pluginLocalRoot($testPath);
        $metadata = $this->pluginLocalMetadata($pluginRoot);
        $bootstrap = $pluginRoot . '/tests/' . ($metadata['bootstrap'] ?? 'bootstrap.php');

        if (is_file($bootstrap)) {
            require_once $bootstrap;
        }

        return $metadata;
    }

    protected function installCurrentPluginToFilesystem(string $testPath): void
    {
        $pluginRoot = $this->pluginLocalRoot($testPath);
        $pluginName = basename(dirname($pluginRoot));
        $version = basename($pluginRoot);
        $this->installPluginFromLocalSource($pluginName, $version, $pluginRoot);
    }

    protected function installCurrentPluginThroughInstaller(string $testPath): void
    {
        global $db;

        $pluginRoot = $this->pluginLocalRoot($testPath);
        $pluginName = basename(dirname($pluginRoot));
        $version = basename($pluginRoot);

        $this->installCurrentPluginToFilesystem($testPath);

        if (session_status() !== PHP_SESSION_ACTIVE) {
            $_SESSION ??= [];
        }
        $_SESSION['language'] ??= 'english';
        $_SESSION['languages_code'] ??= 'en';

        $this->ensurePluginInstallerRuntime();

        $this->makePluginManager()->inspectAndUpdate();
        $this->registerPluginOutsideAdmin($pluginName, $version, $pluginRoot);

        $errorContainer = new PluginErrorContainer();
        $pluginInstaller = new Installer(
            new SqlPatchInstaller($db, $errorContainer),
            new ScriptedInstallerFactory($db, $errorContainer),
            $errorContainer
        );
        $installer = (new InstallerFactory($db, $pluginInstaller, $errorContainer))->make($pluginName, $version);

        if (!$installer->processInstall($pluginName, $version)) {
            throw new RuntimeException(sprintf(
                'Unable to install plugin-local test plugin: %s %s',
                $pluginName,
                $version
            ));
        }
    }

    protected function makePluginManager(): PluginManager
    {
        global $db;

        /** Zen Cart 2.1 reads the plugin tables through Eloquent models, which its test cases boot. */
        if (!class_exists(PluginControlRepository::class)) {
            return new PluginManager(new \App\Models\PluginControl(), new \App\Models\PluginControlVersion());
        }

        return new PluginManager(
            new PluginControlRepository($db),
            new PluginControlVersionRepository($db)
        );
    }

    /**
     * The 3.x repositories only write the plugin tables in the admin context, which a test process
     * is not in, so inspectAndUpdate() records nothing there and the records are written here.
     */
    protected function registerPluginOutsideAdmin(string $pluginName, string $version, string $pluginRoot): void
    {
        global $db;

        if (!class_exists(PluginControlRepository::class) || (defined('IS_ADMIN_FLAG') && IS_ADMIN_FLAG === true)) {
            return;
        }

        $manifest = require $pluginRoot . '/manifest.php';
        $key = $db->prepare_input($pluginName);
        $version = $db->prepare_input($version);
        $author = $db->prepare_input((string)($manifest['pluginAuthor'] ?? ''));

        $db->Execute(
            "INSERT INTO " . TABLE_PLUGIN_CONTROL .
            " (unique_key, name, description, type, status, author, version, zc_versions, infs, zc_contrib_id) VALUES ('" .
            $key . "', '" .
            $db->prepare_input((string)($manifest['pluginName'] ?? $pluginName)) . "', '" .
            $db->prepare_input((string)($manifest['pluginDescription'] ?? '')) . "', '', 0, '" .
            $author . "', '', '', 1, " . (int)($manifest['pluginId'] ?? 0) .
            ") ON DUPLICATE KEY UPDATE infs = 1"
        );
        $db->Execute(
            "INSERT INTO " . TABLE_PLUGIN_CONTROL_VERSIONS . " (unique_key, version, author, zc_versions, infs) VALUES ('" .
            $key . "', '" . $version . "', '" . $author . "', '" .
            $db->prepare_input((string)json_encode($manifest['zcVersions'] ?? [])) . "', 1" .
            ") ON DUPLICATE KEY UPDATE infs = 1"
        );
    }

    protected function ensurePluginInstallerRuntime(): void
    {
        global $db;

        if (!class_exists('queryFactory')) {
            require_once ROOTCWD . 'includes/classes/db/' . DB_TYPE . '/query_factory.php';
        }

        if ($db === null) {
            $db = new \queryFactory();
            $db->connect(DB_SERVER, DB_SERVER_USERNAME, DB_SERVER_PASSWORD, DB_DATABASE, 'unused', false);
        }

        /** Older Zen Cart lines, which the plugin test kit also runs against, lack some of these. */
        $runtimeFiles = [
            'includes/functions/database.php',
            'includes/functions/zen_define_default.php',
            'includes/functions/zen_config.php',
            'admin/includes/functions/admin_access.php',
            'admin/includes/classes/class.admin.zcObserverLogEventListener.php',
        ];
        foreach ($runtimeFiles as $runtimeFile) {
            if (file_exists(ROOTCWD . $runtimeFile)) {
                require_once ROOTCWD . $runtimeFile;
            }
        }

        $GLOBALS['zco_notifier'] ??= new class {
            public function notify(): void
            {
            }
        };

        $this->definePluginInstallerConstant('PLUGIN_INSTALL_SQL_FAILURE', 'one or more database errors occurred');
        $this->definePluginInstallerConstant('ERROR_REMOVE_FILES_CONTEXT', 'Invalid context supplied (%s), it must be either "catalog" or "admin".');
        $this->definePluginInstallerConstant('ERROR_PLUGIN_MINIMUM_ZC_VERSION', 'This plugin requires Zen Cart v%1$s or later; this site is running v%2$s.');
        $this->definePluginInstallerConstant('ERROR_PLUGIN_MINIMUM_ZC_VERSION_INVALID', 'This plugin declares an invalid minimum Zen Cart version (%s), so it cannot be installed. Please contact the plugin author.');
        $this->definePluginInstallerConstant('ERROR_UNKNOWN_FAILURE_INSTALL', 'install');
        $this->definePluginInstallerConstant('ERROR_UNKNOWN_FAILURE_UNINSTALL', 'un-install');
        $this->definePluginInstallerConstant('ERROR_UNKNOWN_FAILURE_UPGRADE', 'upgrade');
        $this->definePluginInstallerConstant('ERROR_UNKNOWN_FAILURE_DISABLE', 'disable');
        $this->definePluginInstallerConstant('ERROR_UNKNOWN_FAILURE_ENABLE', 'enable');
    }

    protected function definePluginInstallerConstant(string $name, string $value): void
    {
        if (!defined($name)) {
            define($name, $value);
        }
    }

    protected function installPluginFromLocalSource(string $pluginName, string $version, string $sourceVersionDirectory): void
    {
        /** The helper only exists where the framework supports parallel workers. */
        $destinationPluginDirectory = function_exists('zc_test_config_plugin_directory')
            ? zc_test_config_plugin_directory(DIR_FS_CATALOG, $pluginName)
            : DIR_FS_CATALOG . 'zc_plugins/' . $pluginName;
        $destinationVersionDirectory = rtrim($destinationPluginDirectory, '/') . '/' . $version;
        $sourceRealPath = realpath($sourceVersionDirectory);
        $destinationRealPath = realpath($destinationVersionDirectory);

        if ($sourceRealPath !== false && $destinationRealPath !== false && $sourceRealPath === $destinationRealPath) {
            return;
        }

        (new Filesystem())->mirror($sourceVersionDirectory, $destinationVersionDirectory);
    }

    protected function pluginLocalRoot(string $testPath): string
    {
        $path = is_dir($testPath) ? $testPath : dirname($testPath);
        $realPath = realpath($path) ?: $path;

        while ($realPath !== dirname($realPath)) {
            if (basename($realPath) === 'tests') {
                return dirname($realPath);
            }

            $realPath = dirname($realPath);
        }

        throw new RuntimeException(sprintf('Unable to locate plugin-local tests directory from path: %s', $testPath));
    }

    protected function pluginLocalMetadata(string $pluginRoot): array
    {
        $metadataPath = rtrim($pluginRoot, '/') . '/tests/plugin-test.php';
        $metadata = is_file($metadataPath) ? require $metadataPath : [];

        if (!is_array($metadata)) {
            throw new RuntimeException(sprintf('Plugin test metadata must return an array: %s', $metadataPath));
        }

        return array_merge([
            'plugin' => basename(dirname($pluginRoot)),
            'version' => basename($pluginRoot),
            'bootstrap' => 'bootstrap.php',
        ], $metadata);
    }
}
