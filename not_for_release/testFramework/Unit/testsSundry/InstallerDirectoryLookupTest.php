<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

declare(strict_types=1);

namespace Tests\Unit\testsSundry;

use Symfony\Component\Filesystem\Filesystem;
use Tests\Support\zcUnitTestCase;

/**
 * The admin warns while an installer folder is left in the store root. Shop owners sometimes rename zc_install
 * rather than delete it, so a folder of any name that holds the installer's configure-file writer counts as
 * well (zen_find_installer_directories()). Other folders do not.
 */
class InstallerDirectoryLookupTest extends zcUnitTestCase
{
    private const RENAMED_FOLDER = 'zc_install_renamed_for_test';
    private const OTHER_FOLDER = 'not_an_installer_for_test';
    private const WRITER_CLASS = '/includes/classes/class.zcConfigureFileWriter.php';

    public function setUp(): void
    {
        parent::setUp();
        require_once DIR_FS_ADMIN . DIR_WS_FUNCTIONS . 'general.php';
        $this->removeFolders();
    }

    public function tearDown(): void
    {
        $this->removeFolders();
        parent::tearDown();
    }

    public function testRenamedInstallerFolderIsFound(): void
    {
        $filesystem = new Filesystem();
        $filesystem->dumpFile($this->path(self::RENAMED_FOLDER) . self::WRITER_CLASS, "<?php\n");
        $filesystem->mkdir($this->path(self::OTHER_FOLDER) . '/includes/classes');

        $found = zen_find_installer_directories();

        $this->assertContains($this->path(self::RENAMED_FOLDER), $found, 'The renamed installer folder was not found.');
        $this->assertNotContains($this->path(self::OTHER_FOLDER), $found, 'A folder without the installer was found.');
    }

    public function testNothingIsFoundWhenOnlyOtherFoldersExist(): void
    {
        (new Filesystem())->mkdir($this->path(self::OTHER_FOLDER) . '/includes/classes');

        $found = zen_find_installer_directories();

        $this->assertNotContains($this->path(self::OTHER_FOLDER), $found);
        $this->assertNotContains($this->path(self::RENAMED_FOLDER), $found);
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
