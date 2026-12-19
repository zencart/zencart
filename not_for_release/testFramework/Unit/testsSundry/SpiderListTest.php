<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

declare(strict_types=1);

namespace Tests\Unit\testsSundry;

use Tests\Support\zcUnitTestCase;

/**
 * Visitors whose user agent contains an entry from includes/spiders.txt are not given a session. The user agent
 * is lower-cased before the comparison and each entry is matched as a substring, so one bad entry can change who
 * gets a session: an entry that is empty or too short matches every visitor, and an entry with capital letters
 * never matches anyone.
 */
class SpiderListTest extends zcUnitTestCase
{
    private const BROWSER_AGENTS = [
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
        'Mozilla/5.0 (X11; Linux x86_64; rv:120.0) Gecko/20100101 Firefox/120.0',
        'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.1 Safari/605.1.15',
        'Mozilla/5.0 (iPhone; CPU iPhone OS 17_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.1 Mobile/15E148 Safari/604.1',
        'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Mobile Safari/537.36',
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36 Edg/120.0.0.0',
    ];

    /**
     * @return string[] the entries that take part in matching
     */
    private function entries(): array
    {
        $lines = file(DIR_FS_CATALOG . 'includes/spiders.txt', FILE_IGNORE_NEW_LINES);
        $this->assertNotFalse($lines, 'includes/spiders.txt could not be read.');

        $entries = [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || str_starts_with($line, '$Id:')) {
                continue;
            }
            $entries[] = $line;
        }
        return $entries;
    }

    public function testEveryEntryIsLongEnoughAndLowerCase(): void
    {
        $entries = $this->entries();
        $this->assertNotEmpty($entries);

        foreach ($entries as $entry) {
            $this->assertGreaterThanOrEqual(3, strlen($entry), 'The entry "' . $entry . '" is too short and would match many visitors.');
            $this->assertSame(strtolower($entry), $entry, 'The entry "' . $entry . '" has capital letters, so it can never match.');
        }
    }

    public function testNoEntryMatchesAnOrdinaryBrowser(): void
    {
        foreach ($this->entries() as $entry) {
            foreach (self::BROWSER_AGENTS as $agent) {
                $this->assertStringNotContainsString($entry, strtolower($agent), 'The entry "' . $entry . '" matches an ordinary browser.');
            }
        }
    }

    /**
     * @dataProvider listedCrawlers
     */
    public function testCrawlerIsListed(string $entry): void
    {
        $this->assertContains($entry, $this->entries());
    }

    public static function listedCrawlers(): array
    {
        return [
            'googlebot is caught by bot' => ['bot'],
            'anthropic' => ['anthropic'],
            'claude' => ['claude'],
            'chatgpt' => ['chatgpt'],
            'cohere' => ['cohere-ai'],
            'img2dataset' => ['img2dataset'],
        ];
    }

    /**
     * The entry "link" matched ordinary visitors, such as people arriving through link-preview and sharing tools.
     */
    public function testLinkIsNotAnEntry(): void
    {
        $this->assertNotContains('link', $this->entries());
    }
}
