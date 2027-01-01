<?php

declare(strict_types=1);

/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

namespace Tests\FeatureAdmin\AdminEndpoints;

use Tests\Support\Database\TestDb;
use Tests\Support\InProcess\FeatureResponse;
use Tests\Support\zcInProcessFeatureTestCaseAdmin;

/**
 * The define pages editor always saves to the active template's override directory.
 */
#[\PHPUnit\Framework\Attributes\Group('serial')]
class AdminDefinePagesEditorTest extends zcInProcessFeatureTestCaseAdmin
{
    protected $runTestInSeparateProcess = true;
    protected $preserveGlobalState = false;

    private const FILE = 'define_zz_editor_test.php';

    /** A template with no html_includes directory of its own. */
    private const TEMPLATE_WITHOUT_DIRECTORY = 'template_default';

    private string $baseDir;
    private string $overrideDir;
    private string $activeTemplate;

    public function setUp(): void
    {
        parent::setUp();
        $this->baseDir = ROOTCWD . 'includes/languages/english/html_includes/';
        $this->activeTemplate = (string)TestDb::selectValue('SELECT template_dir FROM ' . TABLE_TEMPLATE_SELECT . ' WHERE template_language = 0');
        $this->overrideDir = $this->baseDir . $this->activeTemplate . '/';
        $this->removeFixtures();
        $this->completeInitialAdminSetup();
    }

    public function tearDown(): void
    {
        $this->removeFixtures();
        parent::tearDown();
    }

    public function testSavingFileWithoutOverrideCreatesTheOverride(): void
    {
        file_put_contents($this->baseDir . self::FILE, '<p>base text</p>');

        $page = $this->openEditor();
        $page->assertSee('base text')->assertSee('Saving will create: includes/languages/english/html_includes/' . $this->activeTemplate . '/' . self::FILE);
        $this->assertFileDoesNotExist($this->overrideDir . self::FILE, 'Opening a page must not create the override.');

        $this->save($page, '<p>edited text</p>');

        $this->assertStringEqualsFile($this->overrideDir . self::FILE, '<p>edited text</p>');
        $this->assertStringEqualsFile($this->baseDir . self::FILE, '<p>base text</p>');
        $this->assertFileDoesNotExist($this->baseDir . 'bak' . self::FILE);
        $this->openEditor()->assertSee('edited text');
    }

    public function testFileOnlyInOverrideDirectoryIsEditedThere(): void
    {
        file_put_contents($this->overrideDir . self::FILE, '<p>override text</p>');

        $page = $this->openEditor();
        $page->assertSee('override text');
        $this->assertStringNotContainsString('Saving will create:', $page->content);

        $this->save($page, '<p>edited text</p>');

        $this->assertStringEqualsFile($this->overrideDir . self::FILE, '<p>edited text</p>');
        $this->assertStringEqualsFile($this->overrideDir . 'bak' . self::FILE, '<p>override text</p>');
        $this->assertFileDoesNotExist($this->baseDir . self::FILE);
        $this->assertSame([], $this->temporaryFiles());
    }

    public function testUnknownFileIsNotCreated(): void
    {
        file_put_contents($this->baseDir . self::FILE, '<p>base text</p>');
        $page = $this->openEditor();
        unlink($this->baseDir . self::FILE);

        $this->save($page, '<p>edited text</p>');

        $this->assertFileDoesNotExist($this->overrideDir . self::FILE);
    }

    public function testBackupFileIsNotAcceptedOnSave(): void
    {
        file_put_contents($this->baseDir . self::FILE, '<p>base text</p>');
        file_put_contents($this->baseDir . 'bak' . self::FILE, '<p>backup text</p>');

        $this->save($this->openEditor(), '<p>edited text</p>', 'bak' . self::FILE);

        $this->assertFileDoesNotExist($this->overrideDir . 'bak' . self::FILE);
    }

    public function testSavingCreatesMissingOverrideDirectory(): void
    {
        $directory = $this->baseDir . self::TEMPLATE_WITHOUT_DIRECTORY;
        $this->assertDirectoryDoesNotExist($directory, 'This test needs a template without an html_includes directory.');
        file_put_contents($this->baseDir . self::FILE, '<p>base text</p>');
        TestDb::update('template_select', ['template_dir' => self::TEMPLATE_WITHOUT_DIRECTORY], 'template_language = 0');

        try {
            $this->save($this->openEditor(), '<p>edited text</p>');

            $this->assertStringEqualsFile($directory . '/' . self::FILE, '<p>edited text</p>');
            $this->assertSame(0, fileperms($directory) & 0022, 'The directory must not be writable by group or others.');
        } finally {
            TestDb::update('template_select', ['template_dir' => $this->activeTemplate], 'template_language = 0');
            @unlink($directory . '/' . self::FILE);
            @rmdir($directory);
        }
    }

    public function testFailedSaveLeavesTheLiveFileAlone(): void
    {
        file_put_contents($this->overrideDir . self::FILE, '<p>override text</p>');
        $page = $this->openEditor();

        $this->withReadOnlyOverrideDirectory(function () use ($page): void {
            $this->save($page, '<p>edited text</p>');
        });

        $this->assertStringEqualsFile($this->overrideDir . self::FILE, '<p>override text</p>');
        $this->assertSame([], $this->temporaryFiles());
    }

    public function testEditScreenIsReadOnlyWhenOverrideDirectoryIsNotWritable(): void
    {
        file_put_contents($this->overrideDir . self::FILE, '<p>override text</p>');

        $this->withReadOnlyOverrideDirectory(function (): void {
            $page = $this->openEditor();
            $page->assertSee('Please set the right user permissions on: includes/languages/english/html_includes/' . $this->activeTemplate . '/');
            $this->assertStringNotContainsString('<button type="submit" class="btn btn-primary">', $page->content);
        });
    }

    private function withReadOnlyOverrideDirectory(callable $callback): void
    {
        $permissions = fileperms($this->overrideDir) & 0777;
        chmod($this->overrideDir, 0555);
        clearstatcache();
        try {
            if (is_writable($this->overrideDir)) {
                $this->markTestSkipped('Unable to make the override directory read-only, e.g. when running as root.');
            }
            $callback();
        } finally {
            chmod($this->overrideDir, $permissions);
            clearstatcache();
        }
    }

    private function temporaryFiles(): array
    {
        return glob($this->overrideDir . '.' . self::FILE . '.*') ?: [];
    }

    private function openEditor(): FeatureResponse
    {
        $list = $this->getAdmin('/admin/index.php?cmd=define_pages_editor')->assertOk();
        $found = preg_match('~<option value="(\d+)"[^>]*>' . preg_quote(self::FILE, '~') . '</option>~', $list->content, $matches);
        $this->assertSame(1, $found, 'The file was not offered for editing.');

        return $this->getAdmin('/admin/index.php?cmd=define_pages_editor&action=edit&define_it=' . $matches[1])->assertOk();
    }

    private function save(FeatureResponse $page, string $contents, string $filename = self::FILE): void
    {
        $this->postAdmin('/admin/index.php?cmd=define_pages_editor&action=save&lngdir=english&filename=' . $filename, [
            'securityToken' => $page->securityToken(),
            'file_contents' => $contents,
        ])->assertRedirect('define_pages_editor');
    }

    private function removeFixtures(): void
    {
        foreach ([$this->baseDir, $this->overrideDir] as $directory) {
            foreach (['', 'bak'] as $prefix) {
                @unlink($directory . $prefix . self::FILE);
            }
        }
        array_map('unlink', $this->temporaryFiles());
    }
}
