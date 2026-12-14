<?php
declare(strict_types=1);

class PluginTestSampleGreeting
{
    public static function greeting(string $context): string
    {
        return 'Plugin Test Sample is active in the ' . $context . '.';
    }
}
