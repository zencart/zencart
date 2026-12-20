<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

namespace Tests\Unit\testsInstaller;

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\zcUnitTestCase;

/**
 * Covers systemChecker::checkDBConnection(), which backs the installer's
 * 'connectionDatabaseCheck' WARN on the system inspection page.
 *
 * zcConfigureFileReader::getDefine() caches each value in a define()d TMP_<file>_<define>
 * constant, so each test uses its own temp file and runs in a separate process.
 */
#[RunTestsInSeparateProcesses]
class SystemCheckerDBConnectionTest extends zcUnitTestCase
{
    private string $configFile;

    public function setUp(): void
    {
        parent::setUp();
        if (!function_exists('mysqli_connect')) {
            $this->markTestSkipped('mysqli is not available.');
        }
        require_once DIR_FS_CATALOG . 'zc_install/includes/classes/class.zcConfigureFileReader.php';
        require_once DIR_FS_CATALOG . 'zc_install/includes/classes/class.systemChecker.php';
        $this->configFile = tempnam(sys_get_temp_dir(), 'zc_configure_');
    }

    public function tearDown(): void
    {
        if (isset($this->configFile) && file_exists($this->configFile)) {
            unlink($this->configFile);
        }
        parent::tearDown();
    }

    private function makeChecker(string $configureContent): \systemChecker
    {
        file_put_contents($this->configFile, $configureContent);

        $reflection = new \ReflectionClass(\systemChecker::class);
        $checker = $reflection->newInstanceWithoutConstructor();
        $reflection->getProperty('serverConfig')->setValue($checker, new \zcConfigureFileReader($this->configFile));
        return $checker;
    }

    /**
     * A fresh install: the installer has just created an empty configure.php, so there is
     * no database to check yet and the connection warning must not be raised.
     */
    public function testEmptyConfigureFilePassesConnectionCheck(): void
    {
        $checker = $this->makeChecker('');

        $this->assertTrue($checker->checkDBConnection([]));
    }

    /**
     * A partly filled-in configure.php is incomplete and still fails the check.
     */
    public function testPartialConfigureFileFailsConnectionCheck(): void
    {
        $checker = $this->makeChecker(
            "<?php\n"
            . "define('DB_SERVER', 'localhost');\n"
            . "define('DB_SERVER_USERNAME', '');\n"
            . "define('DB_SERVER_PASSWORD', '');\n"
            . "define('DB_DATABASE', '');\n"
        );

        $this->assertFalse($checker->checkDBConnection([]));
    }
}
