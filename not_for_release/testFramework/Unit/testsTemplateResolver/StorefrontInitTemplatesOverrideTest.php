<?php

declare(strict_types=1);
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

namespace Tests\Unit\testsTemplateResolver;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\zcUnitTestCase;

/**
 * Covers the storefront's ?t= template override, available to whitelisted admin IPs.
 *
 * The store's default template is responsive_classic. classic isn't assigned to any
 * language, unless a test calls assignTemplateToSecondLanguage().
 */
#[AllowMockObjectsWithoutExpectations]
#[RunTestsInSeparateProcesses]
class StorefrontInitTemplatesOverrideTest extends zcUnitTestCase
{
    private const string WHITELISTED_IP = '203.0.113.9';
    private const string OTHER_IP = '198.51.100.7';
    private const int SECOND_LANGUAGE = 2;

    private array $templateSelectRows = [];

    public function setUp(): void
    {
        parent::setUp();

        require_once DIR_FS_CATALOG . 'includes/functions/zen_define_default.php';
        require_once DIR_FS_CATALOG . 'includes/functions/zen_config.php';
        require_once DIR_FS_CATALOG . 'includes/functions/functions_general_shared.php';
        require_once DIR_FS_CATALOG . 'includes/functions/functions_templates.php';
        require_once DIR_FS_CATALOG . 'includes/classes/class.base.php';
        require_once DIR_FS_CATALOG . 'includes/classes/db/mysql/query_factory.php';
        require_once DIR_FS_CATALOG . 'includes/classes/TemplateDto.php';
        require_once DIR_FS_CATALOG . 'includes/classes/TemplateSelect.php';
        require_once DIR_FS_CATALOG . 'includes/classes/TemplateSettings.php';
        require_once DIR_FS_CATALOG . 'includes/classes/template_func.php';
        require_once DIR_FS_CATALOG . 'includes/classes/ResourceLoaders/TemplateResolver.php';

        // Language loading is out of scope here, and needs far more of the storefront's environment.
        eval('namespace Zencart\LanguageLoader; class LanguageLoaderFactory {
            public function make(...$args): object {
                return new class {
                    public function loadInitialLanguageDefines(): void {}
                    public function finalizeLanguageDefines(): void {}
                };
            }
        }');

        defined('CHARSET') || define('CHARSET', 'utf-8');
        define('EXCLUDE_ADMIN_IP_FOR_MAINTENANCE', self::WHITELISTED_IP);

        $_SESSION = ['languages_id' => 1];
        $_GET = [];
        $_SERVER['REMOTE_ADDR'] = self::WHITELISTED_IP;
        $GLOBALS['installedPlugins'] = [];
        $this->templateSelectRows = [$this->templateSelectRow(1, 'responsive_classic', 0)];
        $GLOBALS['db'] = $this->makeMockDb();
    }

    public function testRequestedOverrideIsAppliedAndRemembered(): void
    {
        $_GET['t'] = 'classic';

        $this->assertTemplateInUse('classic');
        $this->assertSame('classic', $_SESSION['tpl_override']);
    }

    public function testRememberedOverrideIsApplied(): void
    {
        $_SESSION['tpl_override'] = 'classic';

        $this->assertTemplateInUse('classic');
    }

    public function testOffRemovesTheOverride(): void
    {
        $_SESSION['tpl_override'] = 'classic';
        $_GET['t'] = 'off';

        $this->assertTemplateInUse('responsive_classic');
        $this->assertArrayNotHasKey('tpl_override', $_SESSION);
    }

    public function testUnknownTemplateIsIgnored(): void
    {
        $_GET['t'] = 'not_a_template';

        $this->assertTemplateInUse('responsive_classic');
        $this->assertArrayNotHasKey('tpl_override', $_SESSION);
    }

    public function testOverrideIsDroppedWhenItsTemplateIsNoLongerAvailable(): void
    {
        $_SESSION['tpl_override'] = 'since_removed_template';

        $this->assertTemplateInUse('responsive_classic');
        $this->assertArrayNotHasKey('tpl_override', $_SESSION);
    }

    public function testRememberedOverrideIsIgnoredWhenIpIsNoLongerWhitelisted(): void
    {
        $_SESSION['tpl_override'] = 'classic';
        $_SERVER['REMOTE_ADDR'] = self::OTHER_IP;

        $this->assertTemplateInUse('responsive_classic');
    }

    public function testOverrideRequestIsIgnoredWhenIpIsNotWhitelisted(): void
    {
        $_GET['t'] = 'classic';
        $_SERVER['REMOTE_ADDR'] = self::OTHER_IP;

        $this->assertTemplateInUse('responsive_classic');
        $this->assertArrayNotHasKey('tpl_override', $_SESSION);
    }

    public function testTemplateAssignedToAnotherLanguageCanBeRequested(): void
    {
        $this->assignTemplateToSecondLanguage('classic');
        $_GET['t'] = 'classic';

        $this->assertTemplateInUse('classic');
    }

    public function testOverrideTakesPrecedenceOverTheLanguagesOwnTemplate(): void
    {
        $this->assignTemplateToSecondLanguage('classic');
        $_SESSION['languages_id'] = self::SECOND_LANGUAGE;
        $_SESSION['tpl_override'] = 'responsive_classic';

        $this->assertTemplateInUse('responsive_classic');
        $this->assertSame('responsive_classic', $_SESSION['tpl_override']);
    }

    public function testOffReturnsToTheLanguagesOwnTemplate(): void
    {
        $this->assignTemplateToSecondLanguage('classic');
        $_SESSION['languages_id'] = self::SECOND_LANGUAGE;
        $_SESSION['tpl_override'] = 'responsive_classic';
        $_GET['t'] = 'off';

        $this->assertTemplateInUse('classic');
    }

    private function assignTemplateToSecondLanguage(string $templateDir): void
    {
        $this->templateSelectRows[] = $this->templateSelectRow(2, $templateDir, self::SECOND_LANGUAGE);
    }

    private function templateSelectRow(int $id, string $templateDir, int $languageId): array
    {
        return [
            'template_id' => (string)$id,
            'template_dir' => $templateDir,
            'template_language' => (string)$languageId,
            'template_settings' => null,
        ];
    }

    /**
     * Runs the init script, then checks the template directory and the template_settings.php
     * that was loaded, since those need to agree.
     */
    private function assertTemplateInUse(string $expected): void
    {
        global $db, $installedPlugins;
        $current_page = 'index';

        include DIR_FS_CATALOG . 'includes/init_includes/init_templates.php';

        $this->assertSame($expected, $template_dir);
        $this->assertSame('includes/templates/' . $expected . '/', DIR_WS_TEMPLATE);

        $settingsLoadedFrom = [];
        foreach (get_included_files() as $file) {
            if (basename($file) === 'template_settings.php') {
                $settingsLoadedFrom[] = basename(dirname($file));
            }
        }
        $this->assertSame([$expected], $settingsLoadedFrom);
    }

    private function makeMockDb(): \queryFactory
    {
        $db = $this->getMockBuilder(\queryFactory::class)
            ->disableOriginalConstructor()
            ->getMock();

        $db->method('Execute')->willReturnCallback(
            function (string $sql): \queryFactoryResult {
                $rows = str_contains($sql, 'FROM ' . TABLE_TEMPLATE_SELECT) ? $this->templateSelectRows : [];

                $result = new \queryFactoryResult(null);
                $result->result = $rows;
                $result->is_cached = true;
                $result->cursor = 0;
                $result->fields = $rows[0] ?? [];
                $result->EOF = ($rows === []);

                return $result;
            }
        );

        return $db;
    }
}
