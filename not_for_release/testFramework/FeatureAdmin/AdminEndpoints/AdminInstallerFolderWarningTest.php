<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

declare(strict_types=1);

namespace Tests\FeatureAdmin\AdminEndpoints;

use Symfony\Component\Filesystem\Filesystem;
use Tests\Support\zcFeatureTestCaseAdmin;

/**
 * The admin warns while an installer folder is left in the store root. Shop owners sometimes rename
 * zc_install rather than delete it, so a folder of any name that holds the installer's configure-file
 * writer counts as well (zen_find_installer_directories()). Other folders do not.
 */
class AdminInstallerFolderWarningTest extends zcFeatureTestCaseAdmin
{
    private const RENAMED_FOLDER = 'zc_install_renamed_for_test';
    private const OTHER_FOLDER = 'not_an_installer_for_test';
    private const WRITER_CLASS = '/includes/classes/class.zcConfigureFileWriter.php';

    public function setUp(): void
    {
        parent::setUp();
        $this->removeFolders();
    }

    public function tearDown(): void
    {
        $this->removeFolders();
        parent::tearDown();
    }

    public function testRenamedInstallerFolderIsWarnedAbout(): void
    {
        if ($this->warningIsSwitchedOffLocally()) {
            $this->markTestSkipped('A local file in admin/includes/extra_configures sets WARN_INSTALL_EXISTENCE to false.');
        }

        $filesystem = new Filesystem();
        $filesystem->dumpFile($this->path(self::RENAMED_FOLDER) . self::WRITER_CLASS, "<?php\n");
        $filesystem->mkdir($this->path(self::OTHER_FOLDER) . '/includes/classes');

        $this->browserAdminLogin();
        $this->browser->request('GET', $this->buildAdminLink('index'));
        $content = (string)$this->browser->getResponse()->getContent();

        $this->assertStringContainsString('Installation directory exists at: ' . $this->path(self::RENAMED_FOLDER) . '.', $content, 'The renamed installer folder was not warned about.');
        $this->assertStringNotContainsString(self::OTHER_FOLDER, $content, 'A folder without the installer was warned about.');
    }

    /**
     * Developers often switch the warning off in a gitignored localconfig_*.php file so the admin can be used
     * with zc_install present. The test cannot run there.
     */
    private function warningIsSwitchedOffLocally(): bool
    {
        foreach (glob(DIR_FS_CATALOG . 'admin/includes/extra_configures/*.php') ?: [] as $file) {
            if (preg_match("/define\(\s*['\"]WARN_INSTALL_EXISTENCE['\"]\s*,\s*['\"]false['\"]/", (string)file_get_contents($file))) {
                return true;
            }
        }

        return false;
    }

    private function path(string $folder): string
    {
        return rtrim(DIR_FS_CATALOG, '/') . '/' . $folder;
    }

    private function removeFolders(): void
    {
        (new Filesystem())->remove([$this->path(self::RENAMED_FOLDER), $this->path(self::OTHER_FOLDER)]);
    }
}
