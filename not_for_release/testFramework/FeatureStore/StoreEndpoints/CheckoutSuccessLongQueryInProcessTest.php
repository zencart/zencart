<?php

declare(strict_types=1);

/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

namespace Tests\FeatureStore\StoreEndpoints;

use Tests\Support\zcInProcessFeatureTestCaseStore;

/**
 * Some off-site gateways confirm payment server-to-server and then send the
 * shopper straight back to checkout_success with long gateway-appended GET
 * parameters. That return must not be rejected by the 256-byte query-string
 * cap that application_top.php applies to most pages (issue #8032).
 */
#[\PHPUnit\Framework\Attributes\Group('parallel-candidate')]
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
class CheckoutSuccessLongQueryInProcessTest extends zcInProcessFeatureTestCaseStore
{
    public function testCheckoutSuccessAcceptsLongGatewayReturnQuery(): void
    {
        // Well over the 256-byte default cap, under the 2048-byte checkout allowance.
        $gatewayQuery = 'gw_ref=' . str_repeat('a', 1000);

        // An anonymous visitor is redirected to the time_out page by checkout_success's
        // header_php; reaching that redirect proves the request was not rejected with a 406.
        $this->get('/index.php?main_page=checkout_success&' . $gatewayQuery)
            ->assertRedirect('main_page=time_out');
    }
}
