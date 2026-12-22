<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

declare(strict_types=1);

namespace Tests\FeatureAdmin\AdminEndpoints;

use Tests\Support\Traits\LogFileConcerns;
use Tests\Support\zcFeatureTestCaseAdmin;

/**
 * Saving a module on admin/modules.php looks each posted setting up by its key before updating it.
 * The key comes from the form and must be escaped like the value: a key holding a quote is just an
 * unknown setting, and may not break the lookup's SQL.
 */
class AdminModuleSaveKeyEscapingTest extends zcFeatureTestCaseAdmin
{
    use LogFileConcerns;

    private const EDIT = 'modules&set=payment&module=moneyorder&action=edit';
    private const SAVE = '/admin/index.php?cmd=modules&set=payment&module=moneyorder&action=save';

    public function testSettingKeyWithAQuoteDoesNotBreakTheLookup(): void
    {
        $this->browserAdminLogin();
        $crawler = $this->browser->request('GET', $this->buildAdminLink(self::EDIT));
        $this->assertSame(200, $this->browser->getResponse()->getStatusCode());
        $token = $crawler->filter('form[name="modules"] input[name="securityToken"]')->attr('value');

        foreach (glob(DIR_FS_CATALOG . 'logs/myDEBUG*') ?: [] as $log) {
            unlink($log);
        }

        $this->browser->request('POST', HTTP_SERVER . self::SAVE, [
            'securityToken' => $token,
            'configuration' => ["ZCTEST_NO_SUCH_KEY' OR '1'='1" => 'x', "ZCTEST_UNBALANCED_QUOTE'" => 'x'],
        ]);

        $this->assertSame([], $this->logFilesExists(), 'The save raised a PHP or database error: ' . implode(', ', $this->logFilesExists()));
        $this->assertContains($this->browser->getInternalResponse()->getStatusCode(), [200, 302]);
    }
}
