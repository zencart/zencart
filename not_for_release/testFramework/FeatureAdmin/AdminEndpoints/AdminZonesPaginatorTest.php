<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

declare(strict_types=1);

namespace Tests\FeatureAdmin\AdminEndpoints;

use Tests\Support\Database\TestDb;
use Tests\Support\zcFeatureTestCaseAdmin;

/**
 * admin/zones.php paginates by the full width of countries_name, so a paginator "letter group" is a whole
 * country name and zone_page carries it. Names such as "Côte d'Ivoire" contain a space and an apostrophe:
 * the paginator must put the value into its SQL escaped, and every link must carry it url-encoded.
 */
class AdminZonesPaginatorTest extends zcFeatureTestCaseAdmin
{
    private const ZONE_CODE = 'APZ';
    private const UPDATED_ZONE_CODE = 'APU';

    public function setUp(): void
    {
        parent::setUp();
        $this->removeFixtures();
    }

    public function tearDown(): void
    {
        $this->removeFixtures();
        $this->browser->followRedirects(true);
        parent::tearDown();
    }

    public function testZonesPaginatorHandlesACountryGroupContainingASpaceAndApostrophe(): void
    {
        $this->browserAdminLogin();

        $country = TestDb::selectOne(
            'SELECT countries_id, countries_name FROM ' . TABLE_COUNTRIES
            . ' WHERE countries_name LIKE :apostrophe AND countries_name LIKE :space ORDER BY countries_id LIMIT 1',
            [':apostrophe' => "%'%", ':space' => '% %']
        );
        $this->assertNotNull($country, 'Expected the shipped country data to include a name containing both a space and an apostrophe.');
        $countryId = (int)$country['countries_id'];
        $countryName = (string)$country['countries_name'];
        $zonePage = urlencode($countryName);

        $zoneId = TestDb::insert(TABLE_ZONES, [
            'zone_country_id' => $countryId,
            'zone_code' => self::ZONE_CODE,
            'zone_name' => 'Apostrophe Zone',
        ]);

        $this->browser->request('GET', $this->buildAdminLink('zones&zone_page=' . $zonePage));
        $list = $this->content();
        $this->assertSame(200, $this->browser->getResponse()->getStatusCode());
        $this->assertStringNotContainsString('WARNING: An Error occurred', $list, 'The paginator query failed on the country name.');
        $this->assertStringContainsString('Apostrophe Zone', $list);
        $this->assertStringContainsString('zone_page=' . $zonePage, $list);
        $this->assertStringNotContainsString('zone_page=' . $countryName, $list, 'A link carried the country name without url-encoding.');

        $editPage = $this->browser->request('GET', $this->buildAdminLink('zones&zone_page=' . $zonePage . '&cID=' . $zoneId . '&action=edit'));
        $this->assertStringContainsString('Apostrophe Zone', $this->content());
        $token = $editPage->filter('form[name="zones"] input[name="securityToken"]');
        $this->assertGreaterThan(0, $token->count(), 'The zone edit form was not rendered.');

        // the save redirects back to the same letter group, which must still be encoded in the Location header
        $this->browser->followRedirects(false);
        $this->browser->request('POST', $this->buildAdminLink('zones&zone_page=' . $zonePage . '&cID=' . $zoneId . '&action=save'), [
            'securityToken' => (string)$token->first()->attr('value'),
            'zone_name' => 'Apostrophe Zone Updated',
            'zone_code' => self::UPDATED_ZONE_CODE,
            'zone_country_id' => (string)$countryId,
        ]);
        $location = (string)$this->browser->getInternalResponse()->getHeader('Location');
        $this->assertStringContainsString('zone_page=' . $zonePage, $location);

        $this->browser->followRedirects(true);
        $this->browser->request('GET', $location);
        $this->assertStringNotContainsString('WARNING: An Error occurred', $this->content());
        $this->assertStringContainsString('Apostrophe Zone Updated', $this->content());

        $updatedZone = TestDb::selectOne('SELECT zone_code, zone_name FROM ' . TABLE_ZONES . ' WHERE zone_id = :zone_id', [':zone_id' => $zoneId]);
        $this->assertNotNull($updatedZone);
        $this->assertSame(self::UPDATED_ZONE_CODE, $updatedZone['zone_code']);
        $this->assertSame('Apostrophe Zone Updated', $updatedZone['zone_name']);
    }

    private function content(): string
    {
        return (string)$this->browser->getResponse()->getContent();
    }

    private function removeFixtures(): void
    {
        TestDb::pdo()->exec('DELETE FROM ' . TABLE_ZONES . " WHERE zone_code IN ('" . self::ZONE_CODE . "', '" . self::UPDATED_ZONE_CODE . "')");
    }
}
