<?php

declare(strict_types=1);

/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

namespace Tests\Unit\testsInstaller;

use Tests\Support\zcUnitTestCase;

/**
 * The database upgrade page checks the admin credentials in one function and sends the returned authorization
 * nonce from another. The variable holding the nonce must therefore live in the script's top-level scope: if it
 * is declared inside validateForm(), the later request throws a ReferenceError and the upgrade hangs.
 */
class InstallerUpgradeScriptScopeTest extends zcUnitTestCase
{
    private const VARIABLE = 'upgradeAuthNonce';

    private function scriptWithoutPhpOrStrings(): string
    {
        $template = file_get_contents(DIR_FS_CATALOG . 'zc_install/includes/template/templates/database_upgrade_default.php');
        $this->assertNotFalse($template);
        $this->assertSame(1, preg_match('#<script>(.*)</script>#s', $template, $matches));

        $script = preg_replace('#<\?.*?\?>#s', '', $matches[1]);
        $script = preg_replace('#/\*.*?\*/#s', '', $script);
        $script = preg_replace('#//[^\n]*#', '', $script);
        $script = preg_replace('#"(?:[^"\\\\\n]|\\\\.)*"|\'(?:[^\'\\\\\n]|\\\\.)*\'#', '""', $script);

        return $script;
    }

    /**
     * @return int[] the brace depth at each declaration of the variable
     */
    private function declarationDepths(string $script): array
    {
        $depths = [];
        $depth = 0;
        $length = strlen($script);
        for ($i = 0; $i < $length; $i++) {
            $char = $script[$i];
            if ($char === '{') {
                $depth++;
            } elseif ($char === '}') {
                $depth--;
            } elseif (preg_match('/\G(?:let|var|const)\s+' . self::VARIABLE . '\b/', $script, $m, 0, $i) && ($i === 0 || !ctype_alnum($script[$i - 1]))) {
                $depths[] = $depth;
            }
        }

        return $depths;
    }

    public function testNonceIsDeclaredOnceAtScriptScope(): void
    {
        $depths = $this->declarationDepths($this->scriptWithoutPhpOrStrings());

        $this->assertSame([0], $depths, 'upgradeAuthNonce must be declared exactly once, outside every function');
    }

    public function testNonceIsUsedByMoreThanOneFunction(): void
    {
        $script = $this->scriptWithoutPhpOrStrings();

        $this->assertGreaterThan(2, substr_count($script, self::VARIABLE), 'the page no longer shares the nonce between functions; revisit this test');
    }
}
