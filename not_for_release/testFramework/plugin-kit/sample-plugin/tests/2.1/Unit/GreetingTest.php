<?php
declare(strict_types=1);

namespace Tests\PluginLocal\PluginTestSample\V21\Unit;

use PHPUnit\Framework\TestCase;

class GreetingTest extends TestCase
{
    public function testGreetingNamesTheContext(): void
    {
        require_once dirname(__DIR__, 3) . '/catalog/includes/classes/PluginTestSampleGreeting.php';

        $this->assertSame(
            'Plugin Test Sample is active in the storefront.',
            \PluginTestSampleGreeting::greeting('storefront')
        );
    }
}
