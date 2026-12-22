<?php

declare(strict_types=1);

/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

namespace Tests\Unit\testsInstaller;

use Tests\Support\zcUnitTestCase;

class InstallerConfigureFileWriterTest extends zcUnitTestCase
{
    private const LOG_NAME = 'zc_cfgwriter_test';

    protected string $workDir;

    public function setUp(): void
    {
        parent::setUp();

        if (!defined('DIR_FS_INSTALL')) {
            define('DIR_FS_INSTALL', DIR_FS_CATALOG . 'zc_install/');
        }
        if (!defined('DEBUG_LOG_FOLDER')) {
            define('DEBUG_LOG_FOLDER', sys_get_temp_dir());
        }
        if (!defined('TEXT_ERROR_COULD_NOT_READ_CFGFILE_TEMPLATE')) {
            define('TEXT_ERROR_COULD_NOT_READ_CFGFILE_TEMPLATE', 'Could not read %s');
        }
        if (!defined('TEXT_ERROR_COULD_NOT_WRITE_CONFIGFILE')) {
            define('TEXT_ERROR_COULD_NOT_WRITE_CONFIGFILE', 'Could not write %s');
        }
        if (!defined('TEXT_ERROR_CONFIGFILE_DATABASE_CHANGED')) {
            define('TEXT_ERROR_CONFIGFILE_DATABASE_CHANGED', 'Different database in %s');
        }

        require_once DIR_FS_INSTALL . 'includes/functions/general.php';
        require_once DIR_FS_INSTALL . 'includes/classes/class.zcConfigureFileReader.php';
        require_once DIR_FS_INSTALL . 'includes/classes/class.zcConfigureFileWriter.php';

        // keeps logDetails() from needing the installer's random value function
        $_SESSION['logfilename'] = self::LOG_NAME;

        $this->workDir = sys_get_temp_dir() . '/zc_cfgwriter_' . bin2hex(random_bytes(6));
        mkdir($this->workDir . '/includes', 0777, true);
        mkdir($this->workDir . '/admin/includes', 0777, true);
    }

    public function tearDown(): void
    {
        $this->removeDirectory($this->workDir);
        @unlink(DEBUG_LOG_FOLDER . '/zcInstallLog_' . self::LOG_NAME . '.log');
        unset($_SESSION['logfilename']);
        parent::tearDown();
    }

    public function testOrdinaryValuesAreWrittenUnchanged(): void
    {
        $inputs = $this->validInputs();

        $writer = new \zcConfigureFileWriter($inputs);

        $this->assertSame([], $writer->errors);
        $values = $this->loadConfigureFile($this->workDir . '/includes/configure.php');
        $this->assertSame('shop', $values['DB_DATABASE']);
        $this->assertSame('zcuser', $values['DB_SERVER_USERNAME']);
        $this->assertSame('secret', $values['DB_SERVER_PASSWORD']);
        $this->assertSame('http://localhost', $values['HTTP_SERVER']);
    }

    public function testQuotesAndBackslashesInValuesAreWrittenAsLiteralText(): void
    {
        $inputs = $this->validInputs();
        $inputs['db_password'] = "pa'ss\\word";
        $inputs['db_user'] = "u'ser\\";
        $inputs['db_name'] = 'a\\\'b';

        $writer = new \zcConfigureFileWriter($inputs);

        $this->assertSame([], $writer->errors);
        foreach (['/includes/configure.php', '/admin/includes/configure.php'] as $file) {
            $values = $this->loadConfigureFile($this->workDir . $file);
            $this->assertSame("pa'ss\\word", $values['DB_SERVER_PASSWORD']);
            $this->assertSame("u'ser\\", $values['DB_SERVER_USERNAME']);
            $this->assertSame('a\\\'b', $values['DB_DATABASE']);
        }
    }

    public function testValueCannotInjectCode(): void
    {
        $inputs = $this->validInputs();
        $injected = "x'); define('ZC_INJECTED', 'yes'); define('ZC_UNUSED', '";
        foreach (['db_password', 'db_user', 'db_name', 'db_host', 'db_prefix', 'http_server_catalog', 'http_server_admin', 'sql_cache_method'] as $field) {
            $inputs[$field] = $injected;
        }

        $writer = new \zcConfigureFileWriter($inputs);

        $this->assertSame([], $writer->errors);
        foreach (['/includes/configure.php', '/admin/includes/configure.php'] as $file) {
            $values = $this->loadConfigureFile($this->workDir . $file);
            $this->assertFalse($values['ZC_INJECTED_DEFINED'], $file);
            $this->assertSame($injected, $values['DB_SERVER_PASSWORD'], $file);
        }
    }

    public function testHeaderCommentCannotBeClosed(): void
    {
        $inputs = $this->validInputs();
        $inputs['installer_method'] = "Installer */ define('ZC_INJECTED', 'yes'); /*\n";

        $writer = new \zcConfigureFileWriter($inputs);

        $this->assertSame([], $writer->errors);
        foreach (['/includes/configure.php', '/admin/includes/configure.php'] as $file) {
            $values = $this->loadConfigureFile($this->workDir . $file);
            $this->assertFalse($values['ZC_INJECTED_DEFINED'], $file);
        }
    }

    public function testValueThatLooksLikeAPlaceholderIsNotExpandedTwice(): void
    {
        $inputs = $this->validInputs();
        $inputs['db_user'] = '%%_DB_SERVER_PASSWORD_%%';

        new \zcConfigureFileWriter($inputs);

        $values = $this->loadConfigureFile($this->workDir . '/includes/configure.php');
        $this->assertSame('%%_DB_SERVER_PASSWORD_%%', $values['DB_SERVER_USERNAME']);
    }

    public function testUnsafeAdminDirectoryWritesNothing(): void
    {
        foreach (['../admin', 'a/b', 'a\\b', '..', '.', ''] as $adminDir) {
            $inputs = $this->validInputs();
            $inputs['adminDir'] = $adminDir;

            $writer = new \zcConfigureFileWriter($inputs);

            $this->assertNotSame([], $writer->errors, "adminDir '$adminDir'");
            $this->assertFileDoesNotExist($this->workDir . '/includes/configure.php');
            $this->assertFileDoesNotExist($this->workDir . '/admin/includes/configure.php');
        }
    }

    public function testCleanInstallCannotPointAConfiguredStoreAtAnotherDatabase(): void
    {
        new \zcConfigureFileWriter($this->validInputs());

        foreach (['db_host' => 'attacker.example.com', 'db_user' => 'other', 'db_password' => 'guess', 'db_name' => 'other'] as $field => $value) {
            $inputs = $this->validInputs();
            $inputs[$field] = $value;
            $inputs['http_server_catalog'] = 'http://changed.example.com';

            $writer = new \zcConfigureFileWriter($inputs, true);

            $this->assertNotSame([], $writer->errors, $field);
            foreach (['/includes/configure.php', '/admin/includes/configure.php'] as $file) {
                $values = $this->loadConfigureFile($this->workDir . $file);
                $this->assertSame('shop', $values['DB_DATABASE'], "$field, $file");
                $this->assertSame('secret', $values['DB_SERVER_PASSWORD'], "$field, $file");
                $this->assertSame('http://localhost', $values['HTTP_SERVER'], "$field, $file");
            }
        }
    }

    public function testCleanInstallChecksTheAdminConfigureFileToo(): void
    {
        $inputs = $this->validInputs();
        $inputs['db_name'] = 'admin_db';
        new \zcConfigureFileWriter($inputs);
        // leave only the admin file, which names a different database from the one posted below
        unlink($this->workDir . '/includes/configure.php');

        $writer = new \zcConfigureFileWriter($this->validInputs(), true);

        $this->assertNotSame([], $writer->errors);
        $this->assertFileDoesNotExist($this->workDir . '/includes/configure.php');
        $this->assertSame('admin_db', $this->loadConfigureFile($this->workDir . '/admin/includes/configure.php')['DB_DATABASE']);
    }

    public function testCleanInstallIntoTheSameDatabaseStillWrites(): void
    {
        $inputs = $this->validInputs();
        $inputs['db_password'] = "pa'ss\\word";
        new \zcConfigureFileWriter($inputs);
        $inputs['http_server_catalog'] = 'http://changed.example.com';

        $writer = new \zcConfigureFileWriter($inputs, true);

        $this->assertSame([], $writer->errors);
        $this->assertSame('http://changed.example.com', $this->loadConfigureFile($this->workDir . '/includes/configure.php')['HTTP_SERVER']);
    }

    public function testCleanInstallWritesWhenNoDatabaseIsConfiguredYet(): void
    {
        touch($this->workDir . '/includes/configure.php');
        file_put_contents($this->workDir . '/admin/includes/configure.php', "<?php\ndefine('DB_SERVER_USERNAME', '');\n");

        $writer = new \zcConfigureFileWriter($this->validInputs(), true);

        $this->assertSame([], $writer->errors);
        $this->assertSame('shop', $this->loadConfigureFile($this->workDir . '/includes/configure.php')['DB_DATABASE']);
        $this->assertSame('shop', $this->loadConfigureFile($this->workDir . '/admin/includes/configure.php')['DB_DATABASE']);
    }

    /**
     * The installer's database steps (the SQL load and the completion step) rebuild or complete whatever
     * database the posted settings reach. They ask whether those settings are the configured store's own.
     */
    public function testPostedDatabaseMatchesAStoreOnlyWhenEverySettingIsItsOwn(): void
    {
        $inputs = $this->validInputs();
        $inputs['db_password'] = "pa'ss\\word";
        $inputs['db_prefix'] = 'zc_';
        new \zcConfigureFileWriter($inputs);

        $this->assertTrue(\zcConfigureFileWriter::postedDatabaseMatchesStore($inputs, $this->workDir));

        foreach (['db_host' => '127.0.0.1', 'db_user' => 'other', 'db_password' => 'guess', 'db_name' => 'other', 'db_prefix' => ''] as $field => $value) {
            $posted = $inputs;
            $posted[$field] = $value;
            $this->assertFalse(\zcConfigureFileWriter::postedDatabaseMatchesStore($posted, $this->workDir), $field);
        }
    }

    public function testPostedDatabaseIsNotRefusedBeforeAStoreIsConfigured(): void
    {
        $this->assertTrue(\zcConfigureFileWriter::postedDatabaseMatchesStore($this->validInputs(), $this->workDir), 'no configure.php');

        file_put_contents($this->workDir . '/includes/configure.php', "<?php\ndefine('DB_SERVER_USERNAME', '');\n");
        $this->assertTrue(\zcConfigureFileWriter::postedDatabaseMatchesStore($this->validInputs(), $this->workDir), 'as shipped');
    }

    public function testPostedDatabaseIsRefusedWhenTheStoreSettingsCannotBeRead(): void
    {
        file_put_contents($this->workDir . '/includes/configure.php', "<?php\ndefine('DB_SERVER_USERNAME', getenv('DBUSER'));\n");

        $this->assertFalse(\zcConfigureFileWriter::postedDatabaseMatchesStore($this->validInputs(), $this->workDir));
    }

    public function testCleanInstallRefusesAStorePathItCannotReadBack(): void
    {
        new \zcConfigureFileWriter($this->validInputs());

        foreach (['file://' . $this->workDir, 'FILE://' . $this->workDir, 'compress.zlib://' . $this->workDir, $this->workDir . '/missing'] as $path) {
            $inputs = $this->validInputs();
            $inputs['physical_path'] = $path;
            $inputs['db_name'] = 'other';

            $writer = new \zcConfigureFileWriter($inputs, true);

            $this->assertNotSame([], $writer->errors, $path);
            foreach (['/includes/configure.php', '/admin/includes/configure.php'] as $file) {
                $this->assertSame('shop', $this->loadConfigureFile($this->workDir . $file)['DB_DATABASE'], "$path, $file");
            }
        }
    }

    public function testCleanInstallRefusesToReplaceSettingsItCannotRead(): void
    {
        $cases = [
            'settings in another file' => "<?php\nrequire __DIR__ . '/secrets.php';\n",
            'username missing' => "<?php\ndefine('DB_DATABASE', 'shop');\n",
            'username from an empty expression' => "<?php\ndefine('DB_SERVER_USERNAME', (string)getenv('ZC_NOT_SET'));\n",
            'constants' => "<?php\nconst DB_SERVER_USERNAME = 'zcuser';\n",
        ];
        foreach ($cases as $case => $content) {
            // a fresh folder for each case: the reader remembers what it read from a file
            mkdir($dir = $this->workDir . '/' . md5($case) . '/includes', 0777, true);
            file_put_contents($dir . '/configure.php', $content);
            $inputs = $this->validInputs();
            $inputs['physical_path'] = dirname($dir);

            $writer = new \zcConfigureFileWriter($inputs, true);

            $this->assertNotSame([], $writer->errors, $case);
            $this->assertStringEqualsFile($dir . '/configure.php', $content, $case);
        }
    }

    public function testCleanInstallCannotChangeTheTablePrefix(): void
    {
        new \zcConfigureFileWriter($this->validInputs());
        $inputs = $this->validInputs();
        $inputs['db_prefix'] = 'other_';

        $writer = new \zcConfigureFileWriter($inputs, true);

        $this->assertNotSame([], $writer->errors);
        $this->assertStringContainsString("define('DB_PREFIX', '')", file_get_contents($this->workDir . '/includes/configure.php'));
    }

    public function testCleanInstallWritesOverAFileWithOnlyCommentsOrTheShippedDefaults(): void
    {
        file_put_contents($this->workDir . '/includes/configure.php', "<?php\n// to be written by the installer\n?>\n\n");
        file_put_contents($this->workDir . '/admin/includes/configure.php', file_get_contents(DIR_FS_CATALOG . 'includes/dist-configure.php'));

        $writer = new \zcConfigureFileWriter($this->validInputs(), true);

        $this->assertSame([], $writer->errors);
        $this->assertSame('shop', $this->loadConfigureFile($this->workDir . '/includes/configure.php')['DB_DATABASE']);
        $this->assertSame('shop', $this->loadConfigureFile($this->workDir . '/admin/includes/configure.php')['DB_DATABASE']);
    }

    /**
     * "Update configure" reads the settings out of the existing files and writes them back.
     */
    public function testReadingAndRewritingKeepsAwkwardValues(): void
    {
        $inputs = $this->validInputs();
        $inputs['db_password'] = "pa'ss\\word\\";
        $inputs['db_user'] = 'u"s$er';
        new \zcConfigureFileWriter($inputs);

        foreach ([1, 2] as $run) {
            $read = (new \zcConfigureFileReader($this->workDir . '/includes/configure.php'))->getStoreInputsFromLegacy();
            $this->assertSame("pa'ss\\word\\", $read['db_password'], "run $run");
            $this->assertSame('u"s$er', $read['db_user'], "run $run");

            new \zcConfigureFileWriter(array_merge($inputs, ['db_password' => $read['db_password'], 'db_user' => $read['db_user']]));

            $this->assertSame("pa'ss\\word\\", $this->loadConfigureFile($this->workDir . '/includes/configure.php')['DB_SERVER_PASSWORD'], "run $run");
        }
    }

    public function testDoubleQuotedSettingsAreReadWithoutTheirQuotes(): void
    {
        file_put_contents($this->workDir . '/includes/configure.php', "<?php\ndefine('DB_SERVER_PASSWORD', \"pa'ss\");\n");

        $read = (new \zcConfigureFileReader($this->workDir . '/includes/configure.php'))->getStoreInputsFromLegacy();

        $this->assertSame("pa'ss", $read['db_password']);
    }

    public function testRewriteWithoutTheCheckIsUnchanged(): void
    {
        // the upgrade path ("update configure") rebuilds the files from their own values and does not ask for the check
        new \zcConfigureFileWriter($this->validInputs());
        $inputs = $this->validInputs();
        $inputs['db_name'] = 'other';

        $writer = new \zcConfigureFileWriter($inputs);

        $this->assertSame([], $writer->errors);
        $this->assertSame('other', $this->loadConfigureFile($this->workDir . '/includes/configure.php')['DB_DATABASE']);
    }

    protected function validInputs(): array
    {
        return [
            'adminDir' => 'admin',
            'physical_path' => $this->workDir,
            'http_server_catalog' => 'http://localhost',
            'https_server_catalog' => 'https://localhost',
            'enable_ssl_catalog' => 'false',
            'dir_ws_http_catalog' => '/',
            'dir_ws_https_catalog' => '/',
            'http_server_admin' => 'http://localhost',
            'db_type' => 'mysql',
            'db_prefix' => '',
            'db_charset' => 'utf8mb4',
            'db_host' => 'localhost',
            'db_user' => 'zcuser',
            'db_password' => 'secret',
            'db_name' => 'shop',
            'sql_cache_method' => 'none',
        ];
    }

    /**
     * Load a generated file in a separate PHP process, as a store would, and report the values it defines.
     */
    protected function loadConfigureFile(string $file): array
    {
        $this->assertFileExists($file);
        $script = 'include $argv[1];'
            . ' echo json_encode(['
            . '"DB_DATABASE" => defined("DB_DATABASE") ? DB_DATABASE : null,'
            . '"DB_SERVER_USERNAME" => defined("DB_SERVER_USERNAME") ? DB_SERVER_USERNAME : null,'
            . '"DB_SERVER_PASSWORD" => defined("DB_SERVER_PASSWORD") ? DB_SERVER_PASSWORD : null,'
            . '"HTTP_SERVER" => defined("HTTP_SERVER") ? HTTP_SERVER : null,'
            . '"ZC_INJECTED_DEFINED" => defined("ZC_INJECTED"),'
            . ']);';
        $output = shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($script) . ' ' . escapeshellarg($file) . ' 2>&1');
        $values = json_decode((string)$output, true);
        $this->assertIsArray($values, 'Generated file did not load cleanly: ' . $output);

        return $values;
    }

    protected function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (array_diff(scandir($dir), ['.', '..']) as $item) {
            $path = $dir . '/' . $item;
            is_dir($path) ? $this->removeDirectory($path) : unlink($path);
        }
        rmdir($dir);
    }
}
