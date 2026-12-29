<?php

declare(strict_types=1);

/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

namespace Tests\FeatureAdmin\AdminEndpoints;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\zcInProcessFeatureTestCaseAdmin;

/**
 * The insert and update handlers of both Featured admin pages reject an
 * unparseable "Active" date and redisplay the form. They used to report that
 * with an ERROR_INVALID_AVAILABLE_DATE constant that no language file defines,
 * which on PHP 8 fatals instead of showing the validation message.
 */
#[Group('parallel-candidate')]
class AdminFeaturedActiveDateValidationTest extends zcInProcessFeatureTestCaseAdmin
{
    public static function featuredFormProvider(): array
    {
        return [
            'featured products insert' => ['featured', 'insert', ['products_id' => '1']],
            'featured products update' => ['featured', 'update', ['featured_id' => '1']],
            'featured categories insert' => ['featured_categories', 'insert', ['categories_id' => '1']],
            'featured categories update' => ['featured_categories', 'update', ['featured_categories_id' => '1']],
        ];
    }

    #[DataProvider('featuredFormProvider')]
    public function testUnparseableActiveDateRedisplaysTheForm(string $command, string $action, array $keyFields): void
    {
        $this->completeInitialAdminSetup();

        $securityToken = $this->getAdmin('/admin/index.php?cmd=' . $command)->assertOk()->securityToken();
        $this->assertNotNull($securityToken);

        $this->postAdmin(
            '/admin/index.php?cmd=' . $command . '&action=' . $action,
            array_merge([
                'securityToken' => $securityToken,
                'featured_date_available' => 'not-a-date',
                'expires_date' => '',
            ], $keyFields)
        )->assertOk()->assertSee('name="featured_date_available"');
    }
}
