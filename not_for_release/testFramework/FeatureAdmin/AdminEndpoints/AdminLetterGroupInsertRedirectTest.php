<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

namespace Tests\FeatureAdmin\AdminEndpoints;

use Tests\Support\Database\TestDb;
use Tests\Support\zcInProcessFeatureTestCaseAdmin;

/**
 * admin/countries.php and admin/zones.php paginate their listing by a "letter group" rather than
 * by page number, so a redirect that carries no group lands on whichever group sorts first. Their
 * 'save' and 'deleteconfirm' branches carry the group; 'insert' used to drop it, which left the
 * record just created off the page the administrator was returned to.
 *
 * The assertions here are on the Location header of the insert redirect, because that is where the
 * fix lives and it is independent of which splitPageResults class the harness has loaded. The
 * follow-up listing assertions are end-to-end only once PR 8084's execute_admin_request.php change
 * lands: until then Composer's classmap hands admin the catalog paginator, which has no letter-group
 * support and does not even narrow the listing query, so every record is listed regardless.
 *
 * Both tests create their fixture row through the page under test, so the row exists before its id
 * can be read back. Each cleans up in a 'finally' keyed on the distinctive code it inserted rather
 * than on the id, so a failure anywhere after the POST still removes the row. The table snapshot is
 * restored once per test class, so a leak would be visible to the other test in this class.
 */
#[\PHPUnit\Framework\Attributes\Group('parallel-candidate')]
class AdminLetterGroupInsertRedirectTest extends zcInProcessFeatureTestCaseAdmin
{
    private const ZONE_CODE = 'IRZ';
    private const COUNTRY_ISO3 = 'ZQQ';

    public function testInsertingAZoneRedirectsToTheCountryGroupHoldingIt(): void
    {
        $this->completeInitialAdminSetup();

        /** Country 223 is the United States, one of the few shipped countries that has zones. */
        $countryId = 223;

        /**
         * zones.php groups on the full width of countries_name, so a group is a whole country
         * name, and splitPageResults builds its groups with UCASE().
         */
        $targetGroup = (string) TestDb::selectValue(
            'SELECT UCASE(countries_name) FROM ' . TABLE_COUNTRIES . ' WHERE countries_id = :id LIMIT 1',
            [':id' => $countryId]
        );

        $firstGroup = (string) TestDb::selectValue(
            'SELECT UCASE(c.countries_name) FROM ' . TABLE_ZONES . ' z'
            . ' JOIN ' . TABLE_COUNTRIES . ' c ON c.countries_id = z.zone_country_id'
            . ' ORDER BY c.countries_name LIMIT 1'
        );

        /**
         * The test only says anything if the new zone belongs to a group other than the one the
         * dropped-group redirect would have landed on.
         */
        $this->assertNotSame('', $targetGroup);
        $this->assertNotSame('', $firstGroup);
        $this->assertNotSame($targetGroup, $firstGroup);

        try {
            $newPage = $this->getAdmin(
                '/admin/index.php?cmd=zones&zone_page=' . urlencode($firstGroup) . '&action=new'
            )
                ->assertOk()
                ->assertHeader('X-ZC-InProcess-Runner', 'admin')
                ->assertSee('New Zone');

            /**
             * Posted directly rather than through submitAdminForm(), which follows the redirect
             * itself and would leave the Location assertions below nothing to look at.
             */
            $createResponse = $this->postAdmin(
                '/admin/index.php?cmd=zones&zone_page=' . urlencode($firstGroup) . '&action=insert',
                array_merge($newPage->formDefaults('zones'), [
                    'zone_name' => 'Insert Redirect Zone',
                    'zone_code' => self::ZONE_CODE,
                    'zone_country_id' => (string) $countryId,
                ])
            );

            $zoneId = (int) TestDb::selectValue(
                'SELECT zone_id FROM ' . TABLE_ZONES . ' WHERE zone_code = :code ORDER BY zone_id DESC LIMIT 1',
                [':code' => self::ZONE_CODE]
            );

            $this->assertGreaterThan(0, $zoneId);

            $createResponse->assertRedirect('zone_page=' . urlencode($targetGroup));
            $createResponse->assertRedirect('cID=' . $zoneId);

            $this->followAdminRedirect($createResponse)
                ->assertOk()
                ->assertHeader('X-ZC-InProcess-Runner', 'admin')
                ->assertSee('Insert Redirect Zone')
                ->assertSee(self::ZONE_CODE);
        } finally {
            TestDb::pdo()
                ->prepare('DELETE FROM ' . TABLE_ZONES . ' WHERE zone_code = :code')
                ->execute([':code' => self::ZONE_CODE]);
        }
    }

    public function testInsertingACountryRedirectsToTheLetterGroupHoldingIt(): void
    {
        $this->completeInitialAdminSetup();

        $countryName = 'Zedlandia';
        $targetLetter = 'Z';
        $startLetter = 'A';

        try {
            $newPage = $this->getAdmin('/admin/index.php?cmd=countries&page=' . $startLetter . '&action=new')
                ->assertOk()
                ->assertHeader('X-ZC-InProcess-Runner', 'admin')
                ->assertSee('New Country');

            $createResponse = $this->postAdmin(
                '/admin/index.php?cmd=countries&page=' . $startLetter . '&action=insert',
                array_merge($newPage->formDefaults('countries'), [
                    'countries_name' => $countryName,
                    'countries_iso_code_2' => 'ZQ',
                    'countries_iso_code_3' => self::COUNTRY_ISO3,
                    'address_format_id' => '1',
                    'status' => 'on',
                ])
            );

            $countryId = (int) TestDb::selectValue(
                'SELECT countries_id FROM ' . TABLE_COUNTRIES . ' WHERE countries_iso_code_3 = :code'
                . ' ORDER BY countries_id DESC LIMIT 1',
                [':code' => self::COUNTRY_ISO3]
            );

            $this->assertGreaterThan(0, $countryId);

            $createResponse->assertRedirect('cID=' . $countryId);

            /**
             * Only 'cID='. countries.php derives the group from the stored name on arrival, so
             * the redirect does not carry it; see the non-ASCII test below for why it cannot.
             */
            $location = $createResponse->redirectLocation();
            $this->assertNotNull($location);
            $this->assertStringNotContainsString('page=', $location);

            $landing = $this->followAdminRedirect($createResponse)
                ->assertOk()
                ->assertHeader('X-ZC-InProcess-Runner', 'admin')
                ->assertSee($countryName)
                ->assertSee(self::COUNTRY_ISO3);

            /** The landing page's own links carry the derived group, not the group it came from. */
            $this->assertStringContainsString('page=' . $targetLetter, $landing->content);
            $this->assertStringNotContainsString('page=' . $startLetter . '&', $landing->content);
        } finally {
            TestDb::pdo()
                ->prepare('DELETE FROM ' . TABLE_COUNTRIES . ' WHERE countries_iso_code_3 = :code')
                ->execute([':code' => self::COUNTRY_ISO3]);
        }
    }

}
