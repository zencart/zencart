<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

declare(strict_types=1);

namespace Tests\FeatureAdmin\AdminEndpoints;

use Tests\Support\Database\TestDb;
use Tests\Support\zcInProcessFeatureTestCaseAdmin;

/**
 * admin/zones.php shows country names, zone names and zone codes in its list, info box and delete box.
 * They come from the database, where imported data or another admin page may have put markup, so the
 * page must escape them.
 */
#[\PHPUnit\Framework\Attributes\Group('parallel-candidate')]
class AdminZonesNameEscapingTest extends zcInProcessFeatureTestCaseAdmin
{
    protected $runTestInSeparateProcess = true;
    protected $preserveGlobalState = false;

    private const COUNTRY_NAME = '<img src=x onerror=alert(1)>';
    private const COUNTRY_ISO_3 = 'ZXE';
    private const ZONE_NAME = '<img src=x onerror=alert(2)>';
    private const ZONE_CODE = '<s>ZXE</s>';

    public function setUp(): void
    {
        parent::setUp();
        $this->removeFixtures();
    }

    public function tearDown(): void
    {
        $this->removeFixtures();
        parent::tearDown();
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function testZoneAndCountryNamesAreEscaped(): void
    {
        $this->completeInitialAdminSetup();

        $countryId = TestDb::insert(TABLE_COUNTRIES, [
            'countries_name' => self::COUNTRY_NAME,
            'countries_iso_code_2' => 'ZX',
            'countries_iso_code_3' => self::COUNTRY_ISO_3,
            'address_format_id' => 1,
            'status' => 1,
        ]);
        $zoneId = TestDb::insert(TABLE_ZONES, [
            'zone_country_id' => $countryId,
            'zone_code' => self::ZONE_CODE,
            'zone_name' => self::ZONE_NAME,
        ]);

        // The admin strips tags from GET values, so zone_page cannot name this country. With no zone_page the
        // page shows the first country in sort order, and a name starting with '<' sorts before any letter.
        foreach (['' => 'info box', '&action=delete' => 'delete box'] as $action => $box) {
            $response = $this->getAdmin('/admin/index.php?cmd=zones&cID=' . $zoneId . $action)->assertOk();
            $content = $response->content;

            foreach ([self::COUNTRY_NAME, self::ZONE_NAME, self::ZONE_CODE] as $value) {
                $this->assertStringContainsString(htmlspecialchars($value), $content, "The $box page did not show '$value' escaped.");
                $this->assertStringNotContainsString($value, $content, "The $box page printed '$value' unescaped.");
            }
        }
    }

    private function removeFixtures(): void
    {
        TestDb::pdo()->prepare('DELETE FROM ' . TABLE_ZONES . ' WHERE zone_code = :code')->execute([':code' => self::ZONE_CODE]);
        TestDb::pdo()->prepare('DELETE FROM ' . TABLE_COUNTRIES . ' WHERE countries_iso_code_3 = :iso')->execute([':iso' => self::COUNTRY_ISO_3]);
    }
}
