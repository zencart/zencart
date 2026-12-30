<?php

declare(strict_types=1);

/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 *
 * Ensure a session language that is no longer installed is reset to the store's default language.
 */

namespace Tests\Unit\testsSundry;

use Tests\Support\zcUnitTestCase;

/**
 * @runTestsInSeparateProcesses
 */
class InitLanguagesStaleSessionTest extends zcUnitTestCase
{
    /** @var array<int, array<string, mixed>> */
    private array $languageRows = [];

    public function setUp(): void
    {
        parent::setUp();

        defined('DEFAULT_LANGUAGE') || define('DEFAULT_LANGUAGE', 'en');
        defined('LANGUAGE_DEFAULT_SELECTOR') || define('LANGUAGE_DEFAULT_SELECTOR', 'Default');

        require_once DIR_FS_CATALOG . 'includes/classes/class.base.php';
        require_once DIR_FS_CATALOG . 'includes/classes/class.notifier.php';
        require_once DIR_FS_CATALOG . 'includes/classes/language.php';
        require_once DIR_FS_CATALOG . 'includes/classes/db/mysql/query_factory.php';

        $GLOBALS['zco_notifier'] = new \notifier();
        $_GET = [];
        $_SESSION = [];

        $db = $this->createStub(\queryFactory::class);
        $db->method('Execute')->willReturnCallback(function (): \queryFactoryResult {
            $result = new \queryFactoryResult(null);
            $result->result = $this->languageRows;
            $result->is_cached = true;
            $result->cursor = 0;
            $result->fields = $this->languageRows[0] ?? [];
            $result->EOF = ($this->languageRows === []);
            return $result;
        });
        $GLOBALS['db'] = $db;
    }

    public function testASessionLanguageThatIsNoLongerInstalledIsResetToTheDefault(): void
    {
        $this->installLanguages(['en' => 1]);
        $this->sessionLanguage(2, 'spanish', 'es');

        $this->requireInitLanguages();

        $this->assertSame(1, $_SESSION['languages_id']);
        $this->assertSame('english', $_SESSION['language']);
        $this->assertSame('en', $_SESSION['languages_code']);
    }

    public function testAnInstalledSessionLanguageIsKept(): void
    {
        $this->installLanguages(['en' => 1, 'es' => 2]);
        $this->sessionLanguage(2, 'spanish', 'es');

        $this->requireInitLanguages();

        $this->assertSame(2, $_SESSION['languages_id']);
        $this->assertSame('spanish', $_SESSION['language']);
        $this->assertSame('es', $_SESSION['languages_code']);
    }

    public function testTheLanguageParameterStillSwitchesLanguage(): void
    {
        $this->installLanguages(['en' => 1, 'es' => 2]);
        $this->sessionLanguage(1, 'english', 'en');
        $_GET['language'] = 'es';

        $this->requireInitLanguages();

        $this->assertSame(2, $_SESSION['languages_id']);
        $this->assertSame('spanish', $_SESSION['language']);
    }

    public function testAFirstVisitGetsTheDefaultLanguage(): void
    {
        $this->installLanguages(['en' => 1, 'es' => 2]);

        $this->requireInitLanguages();

        $this->assertSame(1, $_SESSION['languages_id']);
        $this->assertSame('english', $_SESSION['language']);
    }

    /**
     * @param array<string, int> $codesToIds
     */
    private function installLanguages(array $codesToIds): void
    {
        $directories = ['en' => 'english', 'es' => 'spanish'];
        $this->languageRows = [];
        foreach ($codesToIds as $code => $id) {
            $this->languageRows[] = [
                'languages_id' => $id,
                'name' => ucfirst($directories[$code]),
                'code' => $code,
                'image' => 'icon.gif',
                'directory' => $directories[$code],
            ];
        }
    }

    private function sessionLanguage(int $id, string $directory, string $code): void
    {
        $_SESSION['languages_id'] = $id;
        $_SESSION['language'] = $directory;
        $_SESSION['languages_code'] = $code;
    }

    private function requireInitLanguages(): void
    {
        global $db, $zco_notifier, $lng;

        require DIR_FS_CATALOG . 'includes/init_includes/init_languages.php';
    }
}
