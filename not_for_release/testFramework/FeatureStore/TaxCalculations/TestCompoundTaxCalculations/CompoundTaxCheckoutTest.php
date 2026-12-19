<?php
declare(strict_types=1);

/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

namespace Tests\FeatureStore\TaxCalculations\TestCompoundTaxCalculations;

use Symfony\Component\DomCrawler\Crawler;
use Tests\Support\Traits\CustomerAccountConcerns;
use Tests\Support\zcInProcessFeatureTestCaseStore;

/**
 * Two tax rates (3% and 8%) on one tax class in one geo zone, checked out by a
 * Canadian customer. The rates' tax_priority decides whether the 8% applies to
 * the net price plus the 3% (distinct priorities, compounding) or whether the
 * two are summed and applied to net (equal priorities). Each is checked with
 * the split-tax checkout display on and off.
 *
 * Ported from the pre-2.1 Selenium suite, which carried these four scenarios
 * and their expected figures.
 *
 * These need no \PHP_VERSION_ID ternary of the kind the SEK suites carry: every
 * product here lands about 0.004 off the nearest half cent, so 8.4's round()
 * change cannot move them. Run identical on 8.3.37, 8.4.28 and 8.5.13.
 */
#[\PHPUnit\Framework\Attributes\Group('parallel-candidate')]
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
#[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
class CompoundTaxCheckoutTest extends zcInProcessFeatureTestCaseStore
{
    use CustomerAccountConcerns;

    /**
     * Hewlett Packard LaserJet 1100Xi: 499.99 in tax class 1 (Taxable Goods).
     */
    private const PRODUCT_ID = 27;

    /**
     * Flat shipping, MODULE_SHIPPING_FLAT_COST, left untaxed throughout.
     */
    private const SHIPPING_TOTAL = '5.00';

    /**
     * Non-split checkout joins both rate descriptions onto the one tax line.
     * Equal priorities give the two rates no ordering key, so the join comes out
     * either way round depending on row order; match both orderings, but require
     * two distinct rates so a doubled description cannot satisfy it.
     */
    private const COMBINED_TAX_LABEL_PATTERN =
        '/CAD Compound 1 \+ CAD Compound 2|CAD Compound 2 \+ CAD Compound 1/';

    public function setUp(): void
    {
        parent::setUp();
        $this->setupCompoundTaxes();
        $this->switchToTaxNonInclusive();
        $this->switchFlatShippingTax('off');
        $this->switchItemShippingTax('off');
    }

    public function tearDown(): void
    {
        /**
         * Split-tax display and the rate priorities are global, so they are put
         * back to the seeded defaults rather than left for the next suite.
         */
        $this->switchSplitTaxMode('off');
        $this->setTaxPriorityDifferent();
        parent::tearDown();
    }

    /**
     * scenario CTC 1
     *
     * 499.99 * 3% = 15.00, then (499.99 + 15.00) * 8% = 41.20, shown as two lines.
     */
    #[\PHPUnit\Framework\Attributes\Test]
    public function testCompoundTaxCheckoutSplitModeOnDifferentPriority(): void
    {
        $this->setTaxPriorityDifferent();
        $this->switchSplitTaxMode('on');

        $this->runCompoundCheckoutAssertions(
            [
                '499.99' => 'Sub-Total',
                self::SHIPPING_TOTAL => 'Flat Rate',
                '15.00' => 'CAD Compound',
                '41.20' => 'CAD Compound',
                '561.19' => 'Total',
            ],
            splitMode: true
        );
    }

    /**
     * scenario CTC 2
     *
     * The same 15.00 + 41.20 compounded, collapsed to a single 56.20 tax line.
     */
    #[\PHPUnit\Framework\Attributes\Test]
    public function testCompoundTaxCheckoutSplitModeOffDifferentPriority(): void
    {
        $this->setTaxPriorityDifferent();
        $this->switchSplitTaxMode('off');

        $this->runCompoundCheckoutAssertions(
            [
                '499.99' => 'Sub-Total',
                self::SHIPPING_TOTAL => 'Flat Rate',
                '56.20' => 'CAD Compound',
                '561.19' => 'Total',
            ],
            splitMode: false
        );
    }

    /**
     * scenario CTC 3
     *
     * Equal priorities do not compound: 499.99 * 11% = 55.00 on one line.
     */
    #[\PHPUnit\Framework\Attributes\Test]
    public function testCompoundTaxCheckoutSplitModeOffSamePriority(): void
    {
        $this->setTaxPrioritySame();
        $this->switchSplitTaxMode('off');

        $this->runCompoundCheckoutAssertions(
            [
                '499.99' => 'Sub-Total',
                self::SHIPPING_TOTAL => 'Flat Rate',
                '55.00' => 'CAD Compound',
                '559.99' => 'Total',
            ],
            splitMode: false
        );
    }

    /**
     * scenario CTC 4
     *
     * Equal priorities split out as 15.00 and 40.00, both struck on net.
     */
    #[\PHPUnit\Framework\Attributes\Test]
    public function testCompoundTaxCheckoutSplitModeOnSamePriority(): void
    {
        $this->setTaxPrioritySame();
        $this->switchSplitTaxMode('on');

        $this->runCompoundCheckoutAssertions(
            [
                '499.99' => 'Sub-Total',
                self::SHIPPING_TOTAL => 'Flat Rate',
                '15.00' => 'CAD Compound',
                '40.00' => 'CAD Compound',
                '559.99' => 'Total',
            ],
            splitMode: true
        );
    }

    /**
     * @param array<string, string> $expectedTotals amount => the line title it must sit on
     */
    private function runCompoundCheckoutAssertions(array $expectedTotals, bool $splitMode): void
    {
        $this->createCustomerAccountOrLogin('canada-basic');

        /**
         * A returning customer's basket is restored from customers_basket on
         * login, so clear it before adding the one product under test.
         */
        $this->emptyCart()
            ->assertOk();

        $this->visitProduct(self::PRODUCT_ID)
            ->assertOk()
            ->assertSee('Hewlett Packard');

        $cartResponse = $this->addProductToCart(self::PRODUCT_ID)
            ->assertRedirect('main_page=shopping_cart');

        $this->followRedirect($cartResponse)
            ->assertOk()
            ->assertSee('Your Shopping Cart Contents');

        $paymentPage = $this->continueCheckoutShipping(['shipping' => 'flat_flat'])
            ->assertOk()
            ->assertSee('Payment Information');

        $this->assertOrderTotals($paymentPage->content, '#checkoutOrderTotals', $expectedTotals, $splitMode);

        $confirmationPage = $this->continueCheckoutPayment()
            ->assertOk()
            ->assertSee('Order Confirmation');

        $this->assertOrderTotals($confirmationPage->content, '#orderTotals', $expectedTotals, $splitMode);

        $successResponse = $this->confirmCheckoutOrder()
            ->assertRedirect('main_page=checkout_success');

        $successPage = $this->followRedirect($successResponse)
            ->assertOk();

        $successCrawler = new Crawler($successPage->content);
        $this->assertStringContainsString(
            'Your Order Number is:',
            $successCrawler->filter('#checkoutSuccessOrderNumber')->text()
        );
    }

    private function assertOrderTotals(
        string $content,
        string $selector,
        array $expectedTotals,
        bool $splitMode
    ): void {
        $totalsText = (new Crawler($content))->filter($selector)->text();

        /**
         * Each amount is matched against the line title that follows it, since
         * the template emits the amount immediately before its title. A bare
         * substring check is too weak: an expected 5.00 shipping line is
         * satisfied by a 55.00 tax amount, so a dropped row would still pass.
         */
        foreach ($expectedTotals as $expectedAmount => $expectedLineTitle) {
            $this->assertMatchesRegularExpression(
                '/\$' . preg_quote((string) $expectedAmount, '/')
                    . '\s*' . preg_quote($expectedLineTitle, '/') . '/',
                $totalsText,
                sprintf('Expected %s on the "%s" line of %s', $expectedAmount, $expectedLineTitle, $selector)
            );
        }

        /**
         * Both directions are asserted so that the right figure on the wrong
         * number of lines cannot pass: split mode gives each rate its own line,
         * non-split joins the descriptions onto a single one.
         */
        if ($splitMode) {
            $this->assertDoesNotMatchRegularExpression(self::COMBINED_TAX_LABEL_PATTERN, $totalsText);
            $this->assertStringContainsString('CAD Compound 1', $totalsText);
            $this->assertStringContainsString('CAD Compound 2', $totalsText);

            return;
        }

        $this->assertMatchesRegularExpression(self::COMBINED_TAX_LABEL_PATTERN, $totalsText);
    }
}
