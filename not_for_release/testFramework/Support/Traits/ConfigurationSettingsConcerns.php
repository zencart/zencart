<?php

namespace Tests\Support\Traits;

use Tests\Support\Database\TestDb;

trait ConfigurationSettingsConcerns
{

    protected static bool $compoundDone = false;

    public function setConfiguration($configKey, $configValue)
    {
        TestDb::update(
            'configuration',
            ['configuration_value' => $configValue],
            'configuration_key = :config_key',
            [':config_key' => $configKey]
        );
    }

    public function getConfigurationSetting($configKey)
    {
        return (string) TestDb::selectValue(
            'SELECT configuration_value FROM configuration WHERE configuration_key = :config_key LIMIT 1',
            [':config_key' => $configKey]
        );
    }

    public function switchToTaxInclusive()
    {
        $this->setConfiguration('DISPLAY_PRICE_WITH_TAX', 'true');
    }
    public function switchToTaxNonInclusive()
    {
        $this->setConfiguration('DISPLAY_PRICE_WITH_TAX', 'false');
    }

    public function switchItemShippingTax($mode = 'on')
    {
        $taxClassId = (string) TestDb::selectValue(
            'SELECT tax_class_id FROM tax_class WHERE tax_class_title = :title LIMIT 1',
            [':title' => 'Taxable Shipping']
        );
        $this->setConfiguration('MODULE_SHIPPING_ITEM_TAX_CLASS', $mode == 'on' ? $taxClassId : '0');
    }

    public function switchFlatShippingTax($mode = 'on')
    {
        $this->setConfiguration('MODULE_SHIPPING_FLAT_TAX_CLASS', $mode == 'on' ? '2' : '0');
    }

    public function switchSplitTaxMode($mode = 'on')
    {
        $this->setConfiguration('SHOW_SPLIT_TAX_CHECKOUT', $mode == 'on' ? 'true' : 'false');
    }

    /**
     * Seed the two-rate Canadian tax zone used by the compound-tax scenarios.
     * Seeding is skipped when the zone is already present, so repeated calls
     * across process-isolated tests cannot stack duplicate rates on the zone.
     * Deliberately non-destructive: the feature-test database is shared, so an
     * inconsistent zone is reported by setCompoundTaxPriorities() rather than
     * cleaned up here.
     */
    public function setupCompoundTaxes(): void
    {
        if (self::$compoundDone) {
            return;
        }

        if ($this->getCompoundTaxZoneId() === null) {
            self::runCustomSeeder('CompoundTaxesSeeder');
        }

        self::$compoundDone = true;
    }

    /**
     * Distinct priorities: the second rate compounds on net plus the first rate.
     */
    public function setTaxPriorityDifferent(): void
    {
        $this->setCompoundTaxPriorities(1, 2);
    }

    /**
     * Equal priorities: the rates are summed and applied to net.
     */
    public function setTaxPrioritySame(): void
    {
        $this->setCompoundTaxPriorities(1, 1);
    }

    public function getCompoundTaxZoneId(): ?int
    {
        $geoZoneId = TestDb::selectValue(
            'SELECT geo_zone_id FROM geo_zones WHERE geo_zone_name = :geo_zone_name LIMIT 1',
            [':geo_zone_name' => 'Canada']
        );

        return $geoZoneId === null ? null : (int) $geoZoneId;
    }

    private function setCompoundTaxPriorities(int $firstPriority, int $secondPriority): void
    {
        $geoZoneId = $this->getCompoundTaxZoneId();
        if ($geoZoneId === null) {
            throw new \LogicException('setupCompoundTaxes() must run before compound tax priorities can be set.');
        }

        $this->setCompoundTaxRatePriority($geoZoneId, 'CAD Compound 1', $firstPriority);
        $this->setCompoundTaxRatePriority($geoZoneId, 'CAD Compound 2', $secondPriority);
    }

    private function getCompoundTaxRateId(int $geoZoneId, string $taxDescription): ?int
    {
        $taxRatesId = TestDb::selectValue(
            'SELECT tr.tax_rates_id
               FROM tax_rates tr
               JOIN tax_rates_description trd ON trd.tax_rates_id = tr.tax_rates_id
              WHERE tr.tax_zone_id = :tax_zone_id
                AND trd.tax_description = :tax_description
              LIMIT 1',
            [':tax_zone_id' => $geoZoneId, ':tax_description' => $taxDescription]
        );

        return $taxRatesId === null ? null : (int) $taxRatesId;
    }

    private function setCompoundTaxRatePriority(int $geoZoneId, string $taxDescription, int $priority): void
    {
        $taxRatesId = $this->getCompoundTaxRateId($geoZoneId, $taxDescription);

        if ($taxRatesId === null) {
            throw new \LogicException('Compound tax rate "' . $taxDescription . '" is missing from the seeded zone.');
        }

        TestDb::update(
            'tax_rates',
            ['tax_priority' => $priority],
            'tax_rates_id = :tax_rates_id',
            [':tax_rates_id' => $taxRatesId]
        );
    }

    public function displaySignificantSettings()
    {
        $settings = ['DISPLAY_PRICE_WITH_TAX', 'MODULE_SHIPPING_ITEM_TAX_CLASS', 'MODULE_ORDER_TOTAL_LOWORDERFEE_LOW_ORDER_FEE'];
        foreach ($settings as $item) {
            var_dump($item, $this->getConfigurationSetting($item));
        }

    }
}
