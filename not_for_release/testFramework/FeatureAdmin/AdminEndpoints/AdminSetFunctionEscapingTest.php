<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

declare(strict_types=1);

namespace Tests\FeatureAdmin\AdminEndpoints;

use Tests\Support\Database\TestDb;
use Tests\Support\InProcess\FeatureResponse;
use Tests\Support\zcInProcessFeatureTestCaseAdmin;

/**
 * admin/modules.php and admin/product_types.php render each setting that has a set_function by
 * building a PHP call around the stored value and eval()'ing it. The stored value must be passed
 * as inert data: it may not execute, break the generated code, or be altered on the way to the form.
 *
 * A free-text row on each page is switched to the textarea set_function so the stored value is
 * routed through that eval(). An executed payload is detected through a canary configuration row,
 * because the admin page runs in a separate PHP process from the test.
 */
#[\PHPUnit\Framework\Attributes\Group('parallel-candidate')]
class AdminSetFunctionEscapingTest extends zcInProcessFeatureTestCaseAdmin
{
    protected $runTestInSeparateProcess = true;
    protected $preserveGlobalState = false;

    private const MODULE_KEY = 'MODULE_PAYMENT_MONEYORDER_PAYTO';
    private const MODULE_STATUS_KEY = 'MODULE_PAYMENT_MONEYORDER_STATUS';
    private const MODULE_EDIT = 'modules&set=payment&module=moneyorder&action=edit';
    private const LAYOUT_KEY = 'SHOW_PRODUCT_INFO_MODEL';
    private const PRODUCT_TYPE_ID = 1;
    private const CANARY_KEY = 'ZCTEST_SET_FUNCTION_EVAL_CANARY';

    /**
     * Values that are awkward inside a PHP string literal or an HTML textarea.
     */
    private const AWKWARD_VALUES = [
        'plain' => 'plain value',
        'single quote' => "it's",
        'double quote' => 'say "hi"',
        'ampersand' => 'Tom & Jerry',
        'markup' => '<b>bold</b>',
        'quote breakout' => "'.phpinfo().'",
        'simple interpolation' => '$db',
        'complex interpolation' => '{$db}',
        'backticks' => '`id`',
    ];

    /**
     * Both pages load the row through objectInfo, which stripslashes() every value, so these reach the
     * eval() without their backslashes. They are checked to render without executing or breaking the page.
     */
    private const BACKSLASH_VALUES = [
        'windows path' => 'C:\new\temp',
        'trailing backslash' => 'ends with \\',
    ];

    private array $originalModuleRow = [];
    private array $originalStatusRow = [];
    private array $originalLayoutRow = [];

    public function setUp(): void
    {
        parent::setUp();
        $this->originalModuleRow = $this->configurationRow(self::MODULE_KEY);
        $this->originalStatusRow = $this->configurationRow(self::MODULE_STATUS_KEY);
        $this->originalLayoutRow = $this->layoutRow();
    }

    public function tearDown(): void
    {
        foreach ([$this->originalModuleRow, $this->originalStatusRow] as $row) {
            TestDb::update(
                'configuration',
                ['configuration_value' => $row['configuration_value'], 'set_function' => $row['set_function']],
                'configuration_key = :key',
                [':key' => $row['configuration_key']]
            );
        }
        TestDb::update(
            'product_type_layout',
            ['configuration_value' => $this->originalLayoutRow['configuration_value'], 'set_function' => $this->originalLayoutRow['set_function']],
            'configuration_id = :id',
            [':id' => $this->originalLayoutRow['configuration_id']]
        );
        TestDb::pdo()->exec("DELETE FROM configuration WHERE configuration_key = '" . self::CANARY_KEY . "'");
        parent::tearDown();
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function testModulesEditDoesNotExecuteStoredValue(): void
    {
        $this->completeInitialAdminSetup();
        $payload = $this->interpolationPayload($this->seedCanary());
        $this->seedModuleValue($payload);

        $page = $this->visit(self::MODULE_EDIT);

        $this->assertCanaryUntouched('The stored module value was executed by eval().');
        $this->assertSame($payload, $this->moduleFieldValue($page), 'The stored module value was not rendered literally.');
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function testProductTypeLayoutEditDoesNotExecuteStoredValue(): void
    {
        $this->completeInitialAdminSetup();
        $payload = $this->interpolationPayload($this->seedCanary());
        $this->seedLayoutValue($payload, 'zen_cfg_textarea(');

        $page = $this->visit($this->layoutEdit());

        $this->assertCanaryUntouched('The stored layout value was executed by eval().');
        $this->assertSame($payload, $this->layoutFieldValue($page), 'The stored layout value was not rendered literally.');
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function testAwkwardValuesRenderLiterally(): void
    {
        $this->completeInitialAdminSetup();
        $failures = [];
        foreach (self::AWKWARD_VALUES as $label => $value) {
            $this->seedModuleValue($value);
            $rendered = $this->moduleFieldValue($this->visit(self::MODULE_EDIT));
            if ($rendered !== $value) {
                $failures['modules: ' . $label] = $rendered;
            }

            $this->seedLayoutValue($value, 'zen_cfg_textarea(');
            $rendered = $this->layoutFieldValue($this->visit($this->layoutEdit()));
            if ($rendered !== $value) {
                $failures['product_types: ' . $label] = $rendered;
            }
        }

        $this->assertSame([], $failures, 'These values were altered on the way to the edit form.');
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function testBackslashValuesRenderWithoutExecuting(): void
    {
        $this->completeInitialAdminSetup();
        $canaryId = $this->seedCanary();
        $values = self::BACKSLASH_VALUES + [
            'escaped quote breakout' => "\\'." . $this->canaryExpression($canaryId) . ".'",
            'escaped interpolation' => '\\' . $this->interpolationPayload($canaryId),
        ];

        foreach ($values as $label => $value) {
            $expected = trim(stripslashes($value));

            $this->seedModuleValue($value);
            $page = $this->visit(self::MODULE_EDIT);
            $this->assertCanaryUntouched("modules: the '$label' value was executed by eval().");
            $this->assertSame($expected, $this->moduleFieldValue($page), "modules: the '$label' value was not rendered as objectInfo passed it.");

            $this->seedLayoutValue($value, 'zen_cfg_textarea(');
            $page = $this->visit($this->layoutEdit());
            $this->assertCanaryUntouched("product_types: the '$label' value was executed by eval().");
            $this->assertSame($expected, $this->layoutFieldValue($page), "product_types: the '$label' value was not rendered as objectInfo passed it.");
        }
    }

    /**
     * The stock set_functions take extra arguments before the value. The second option is used, so a
     * lost selection would show up as the first option.
     */
    #[\PHPUnit\Framework\Attributes\Test]
    public function testStockSetFunctionsStillSelectTheStoredValue(): void
    {
        $this->completeInitialAdminSetup();

        TestDb::update('configuration', ['configuration_value' => 'False'], 'configuration_key = :key', [':key' => self::MODULE_STATUS_KEY]);
        $values = $this->formValues($this->visit(self::MODULE_EDIT), 'modules');
        $this->assertSame('False', $values['configuration[' . self::MODULE_STATUS_KEY . ']'] ?? null, 'The stored module option was not selected.');

        $this->seedLayoutValue('0', $this->originalLayoutRow['set_function']);
        $this->assertSame('0', $this->layoutFieldValue($this->visit($this->layoutEdit())), 'The stored layout option was not selected.');
    }

    private function visit(string $page): FeatureResponse
    {
        return $this->getAdmin('/admin/index.php?cmd=' . $page)->assertOk();
    }

    private function formValues(FeatureResponse $page, string $formName): array
    {
        $values = $page->formDefaults($formName);
        $this->assertNotSame([], $values, "The '$formName' form was not rendered.");

        return $values;
    }

    private function moduleFieldValue(FeatureResponse $page): ?string
    {
        return $this->formValues($page, 'modules')['configuration[' . self::MODULE_KEY . ']'] ?? null;
    }

    private function layoutFieldValue(FeatureResponse $page): ?string
    {
        return $this->formValues($page, 'configuration')['configuration_value'] ?? null;
    }

    private function layoutEdit(): string
    {
        return 'product_types&ptID=' . self::PRODUCT_TYPE_ID . '&cID=' . $this->originalLayoutRow['configuration_id'] . '&action=layout_edit';
    }

    /**
     * A PHP expression that flips the canary row. product_types.php htmlspecialchars() the value before
     * the eval(), so it avoids <, >, " and &.
     */
    private function canaryExpression(int $canaryId): string
    {
        return "zen_db_perform(TABLE_CONFIGURATION, array_combine(['configuration_value'], ['1']), 'update', 'configuration_id = " . $canaryId . "')";
    }

    /**
     * ${...} runs the expression when the value is interpolated into a double-quoted eval()'d string.
     */
    private function interpolationPayload(int $canaryId): string
    {
        return '${' . $this->canaryExpression($canaryId) . '}';
    }

    private function seedCanary(): int
    {
        TestDb::pdo()->exec("DELETE FROM configuration WHERE configuration_key = '" . self::CANARY_KEY . "'");

        return TestDb::insert('configuration', [
            'configuration_title' => 'Eval canary',
            'configuration_key' => self::CANARY_KEY,
            'configuration_value' => '0',
            'configuration_description' => 'Set to 1 if a stored value is executed',
            'configuration_group_id' => 6,
            'sort_order' => 999,
            'date_added' => date('Y-m-d H:i:s'),
        ]);
    }

    private function assertCanaryUntouched(string $message): void
    {
        $value = TestDb::selectValue('SELECT configuration_value FROM configuration WHERE configuration_key = :key', [':key' => self::CANARY_KEY]);
        $this->assertNotNull($value, 'The canary row is missing.');
        $this->assertSame('0', (string)$value, $message);
    }

    private function seedModuleValue(string $value): void
    {
        TestDb::update(
            'configuration',
            ['configuration_value' => $value, 'set_function' => 'zen_cfg_textarea('],
            'configuration_key = :key',
            [':key' => self::MODULE_KEY]
        );
        $this->assertSame($value, $this->configurationRow(self::MODULE_KEY)['configuration_value'], 'Fixture value was not stored.');
    }

    private function seedLayoutValue(string $value, ?string $setFunction): void
    {
        TestDb::update(
            'product_type_layout',
            ['configuration_value' => $value, 'set_function' => $setFunction],
            'configuration_id = :id',
            [':id' => $this->originalLayoutRow['configuration_id']]
        );
        $this->assertSame($value, $this->layoutRow()['configuration_value'], 'Fixture value was not stored.');
    }

    private function configurationRow(string $key): array
    {
        $row = TestDb::selectOne(
            'SELECT configuration_key, configuration_value, set_function FROM configuration WHERE configuration_key = :key',
            [':key' => $key]
        );
        $this->assertNotNull($row, "$key is not in the test database.");

        return $row;
    }

    private function layoutRow(): array
    {
        $row = TestDb::selectOne(
            'SELECT configuration_id, configuration_value, set_function FROM product_type_layout WHERE configuration_key = :key AND product_type_id = :type',
            [':key' => self::LAYOUT_KEY, ':type' => self::PRODUCT_TYPE_ID]
        );
        $this->assertNotNull($row, self::LAYOUT_KEY . ' is not in the test database.');

        return $row;
    }
}
