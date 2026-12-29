<?php
/**
 * @copyright Copyright 2003-2020 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\zcUnitTestCase;

class AdminNotificationsTest extends zcUnitTestCase
{
    private const string CURRENT_DATE = '2025-06-15 12:00:00';

    public ?AdminNotifications $an = null;
    public array $dummy = [];

    public function setUp(): void
    {
        parent::setUp();
        require_once DIR_FS_ADMIN . 'includes/classes/AdminNotifications.php';
        $this->dummy = [
        'square1' => [
            'target'        => 'payment-square',
            'banner-group'  => '1',
            'banner-html'   => null,
            'start-date'    => null,
            'end-date'      => null,
            'can-forget'    => true,
            'countries'     => ['USA', 'CAN']
        ],
        'square2' => [
            'target'        => 'payment',
            'banner-group'  => '1',
            'banner-html'   => null,
            'start-date'    => null,
            'end-date'      => null,
            'can-forget'    => false,
            'countries'     => null
        ],
        'html1'   => [
            'target'        => 'payment',
            'banner-group'  => null,
            'banner-html'   => '<strong>FOO BAR</strong>',
            'start-date'    => null,
            'end-date'      => null,
            'can-forget'    => true,
            'countries'     => ['USA', 'CAN']
        ],
        'square3' => [
            'target'        => 'payment',
            'banner-group'  => '1',
            'banner-html'   => null,
            'start-date'    => null,
            'end-date'      => null,
            'can-forget'    => true,
            'countries'     => ['USA', 'CAN']
        ],
        'square4' => [
            'target'        => 'payment',
            'banner-group'  => '1',
            'banner-html'   => null,
            'start-date'    => new DateTime('2025-06-15 00:00:00'),
            'end-date'      => null,
            'can-forget'    => true,
            'countries'     => ['USA', 'CAN']
        ],
        'square5' => [
            'target'        => 'payment',
            'banner-group'  => '1',
            'banner-html'   => null,
            'start-date'    => new DateTime('2025-06-16 00:00:00'),
            'end-date'      => null,
            'can-forget'    => true,
            'countries'     => ['USA', 'CAN']
        ],
        'square6' => [
            'target'        => 'payment',
            'banner-group'  => '1',
            'banner-html'   => null,
            'start-date'    => null,
            'end-date'      => new DateTime('2025-06-15 00:00:00'),
            'can-forget'    => true,
            'countries'     => ['USA', 'CAN']
        ],
        ];

        $this->an = $this->getMockBuilder(AdminNotifications::class)
                   ->disableOriginalConstructor()
                   ->onlyMethods(['getNotificationInfo', 'getSavedState', 'getStoreCountryIso3', 'getCurrentDate', 'pruneSavedState'])
                   ->getMock();

        $this->an->method('getNotificationInfo')->willReturnCallback(fn () => $this->dummy);

    }


    public function testBasicMock(): void
    {
        $r = $this->an->getNotifications('', 1);
        // no store country will be set as we are not mocking it so result will only return
        // notifications with no countries.
        $this->assertEmpty($r);
    }

    public function testWithSimpleLocationNoCountry(): void
    {
        $r = $this->an->getNotifications('payment', 1);
        // no store country will be set as we are not mocking it so result will only return
        // notifications with no countries.
        $this->assertCount(1, $r);
    }

    public function testWithSimpleLocationWithCountry(): void
    {
        $this->an->method('getStoreCountryIso3')->willReturn('USA');
        $this->an->method('getCurrentDate')->willReturn(new DateTime(self::CURRENT_DATE));
        $r = $this->an->getNotifications('payment', 1);
        // 3 undated, plus square4 (started). square5 has not started; square6 has ended.
        $this->assertCount(4, $r);
    }

    public function testWithComplexLocationWithCountry(): void
    {
        $this->an->method('getStoreCountryIso3')->willReturn('USA');
        $this->an->method('getCurrentDate')->willReturn(new DateTime(self::CURRENT_DATE));

        $r = $this->an->getNotifications('payment-square', 1);

        $this->assertCount(1, $r);
    }

    public function testWithDateYesterday(): void
    {
        $yesterday = new DateTime('2025-06-14 12:00:00');
        $this->an->method('getStoreCountryIso3')->willReturn('USA');
        $this->an->method('getCurrentDate')->willReturn($yesterday);
        $r = $this->an->getNotifications('payment', 1);
        // 3 undated, plus square6 (not ended yet). square4 and square5 have not started.
        $this->assertCount(4, $r);
    }

    public function testWithDateTomorrow(): void
    {
        $tomorrow = new DateTime('2025-06-16 12:00:00');
        $this->an->method('getStoreCountryIso3')->willReturn('USA');
        $this->an->method('getCurrentDate')->willReturn($tomorrow);
        $r = $this->an->getNotifications('payment', 1);
        // 3 undated, plus square4 and square5 (both started). square6 has ended.
        $this->assertCount(5, $r);
    }

    /**
     * The notification server delivers JSON, so real dates arrive as strings.
     */
    #[DataProvider('stringDatesProvider')]
    public function testWithStringDates(mixed $startDate, mixed $endDate, bool $expected): void
    {
        $json = json_encode([
            'dated' => ['target' => 'payment', 'start-date' => $startDate, 'end-date' => $endDate],
            'undated' => ['target' => 'payment'],
        ]);
        $this->dummy = json_decode($json, true);
        $this->an->method('getCurrentDate')->willReturn(new DateTime(self::CURRENT_DATE));

        $r = $this->an->getNotifications('payment', 1);

        // The undated notice must always survive, whatever the other notice contains.
        $this->assertSame($expected ? ['dated', 'undated'] : ['undated'], array_keys($r));
    }

    public static function stringDatesProvider(): array
    {
        return [
            'past start' => ['2025-06-01 00:00:00', null, true],
            'future start' => ['2025-07-01 00:00:00', null, false],
            'start is now' => [self::CURRENT_DATE, null, true],
            'past end' => [null, '2025-06-01 00:00:00', false],
            'future end' => [null, '2025-07-01 00:00:00', true],
            'end is now' => [null, self::CURRENT_DATE, false],
            'both set, in range' => ['2025-06-01', '2025-07-01', true],
            'both set, not started' => ['2025-07-01', '2025-08-01', false],
            'both set, ended' => ['2025-05-01', '2025-06-01', false],
            'both null' => [null, null, true],
            'unparseable start' => ['not-a-date', null, false],
            'unparseable end' => [null, 'not-a-date', false],
            'unparseable start, future end' => ['not-a-date', '2025-07-01', false],
            'empty start' => ['', null, false],
            'empty end' => [null, '', false],
            'non-string end' => [null, ['2025-07-01'], false],
        ];
    }
}
