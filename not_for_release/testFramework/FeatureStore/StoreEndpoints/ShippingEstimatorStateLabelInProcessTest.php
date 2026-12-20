<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

namespace Tests\FeatureStore\StoreEndpoints;

use Tests\Support\zcInProcessFeatureTestCaseStore;

/**
 * Issue #5943: the shipping estimator printed <label for="stateZone"> even when the
 * #stateZone dropdown was not drawn (ACCOUNT_STATE_DRAW_INITIAL_DROPDOWN = 'false'),
 * leaving a dangling label and an empty label for the #state text field.
 */
#[\PHPUnit\Framework\Attributes\Group('parallel-candidate')]
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
class ShippingEstimatorStateLabelInProcessTest extends zcInProcessFeatureTestCaseStore
{
    protected ?string $dropdownSettingBackup = null;

    public function setUp(): void
    {
        parent::setUp();

        $this->dropdownSettingBackup = $this->getConfigurationSetting('ACCOUNT_STATE_DRAW_INITIAL_DROPDOWN');
    }

    protected function tearDown(): void
    {
        if ($this->dropdownSettingBackup !== null) {
            $this->setConfiguration('ACCOUNT_STATE_DRAW_INITIAL_DROPDOWN', $this->dropdownSettingBackup);
            $this->dropdownSettingBackup = null;
        }

        parent::tearDown();
    }

    public function testStateTextFieldIsLabelledWhenDropdownIsDisabled(): void
    {
        $this->setConfiguration('ACCOUNT_STATE_DRAW_INITIAL_DROPDOWN', 'false');

        $this->emptyCart();
        $this->addProductToCart(3, '1_9');

        $response = $this->getMainPage('popup_shipping_estimator')
            ->assertOk()
            ->assertSee('for="state" id="stateLabel">State/Province:</label>')
            ->assertSee('id="state"');

        self::assertStringNotContainsString('for="stateZone"', $response->content);
        self::assertStringNotContainsString('id="stateZone"', $response->content);
    }

    public function testZoneLabelIsDrawnWithDropdownWhenEnabled(): void
    {
        $this->setConfiguration('ACCOUNT_STATE_DRAW_INITIAL_DROPDOWN', 'true');

        $this->emptyCart();
        $this->addProductToCart(3, '1_9');

        $this->getMainPage('popup_shipping_estimator')
            ->assertOk()
            ->assertSee('for="stateZone" id="zoneLabel"')
            ->assertSee('id="stateZone"')
            ->assertSee('for="state" id="stateLabel"></label>');
    }
}
