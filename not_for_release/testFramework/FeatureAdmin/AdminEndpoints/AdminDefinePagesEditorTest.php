<?php

declare(strict_types=1);

/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

namespace Tests\FeatureAdmin\AdminEndpoints;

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

    private string $baseDir;
    private string $overrideDir;

    public function setUp(): void
    {
        parent::setUp();
        $this->baseDir = ROOTCWD . 'includes/languages/english/html_includes/';
        $this->overrideDir = $this->baseDir . 'responsive_classic/';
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
        $page->assertSee('base text')->assertSee('Saving will create: includes/languages/english/html_includes/responsive_classic/' . self::FILE);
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
    }

    public function testUnknownFileIsNotCreated(): void
    {
        file_put_contents($this->baseDir . self::FILE, '<p>base text</p>');
        $page = $this->openEditor();
        unlink($this->baseDir . self::FILE);

        $this->save($page, '<p>edited text</p>');

        $this->assertFileDoesNotExist($this->overrideDir . self::FILE);
    }

    private function openEditor(): FeatureResponse
    {
        $list = $this->getAdmin('/admin/index.php?cmd=define_pages_editor')->assertOk();
        $found = preg_match('~<option value="(\d+)"[^>]*>' . preg_quote(self::FILE, '~') . '</option>~', $list->content, $matches);
        $this->assertSame(1, $found, 'The file was not offered for editing.');

        return $this->getAdmin('/admin/index.php?cmd=define_pages_editor&action=edit&define_it=' . $matches[1])->assertOk();
    }

    private function save(FeatureResponse $page, string $contents): void
    {
        $this->postAdmin('/admin/index.php?cmd=define_pages_editor&action=save&lngdir=english&filename=' . self::FILE, [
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
    }
}
