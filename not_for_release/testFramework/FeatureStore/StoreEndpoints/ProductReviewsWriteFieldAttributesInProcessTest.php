<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

namespace Tests\FeatureStore\StoreEndpoints;

use Tests\Support\Database\TestDb;
use Tests\Support\Traits\CustomerAccountConcerns;
use Tests\Support\zcInProcessFeatureTestCaseStore;

/**
 * zen_set_field_length() used to return 'size="N" maxlength="M"' with no trailing space, so
 * the review-title input, which appends id="review-title" straight after it, emitted
 * maxlength="128"id="review-title" with the two attributes run together. The function now
 * ends its output with a space. The rest of the store feature suite runs on responsive_classic,
 * which has its own copy of this template, so the store is switched to template_default for
 * this one request.
 */
#[\PHPUnit\Framework\Attributes\Group('parallel-candidate')]
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
class ProductReviewsWriteFieldAttributesInProcessTest extends zcInProcessFeatureTestCaseStore
{
    use CustomerAccountConcerns;

    private string $previousTemplateDir = '';

    public function setUp(): void
    {
        parent::setUp();

        $this->previousTemplateDir = (string)TestDb::selectValue(
            'SELECT template_dir FROM template_select WHERE template_id = 1'
        );
        TestDb::update('template_select', ['template_dir' => 'template_default'], 'template_id = 1');
    }

    protected function tearDown(): void
    {
        TestDb::update('template_select', ['template_dir' => $this->previousTemplateDir], 'template_id = 1');

        parent::tearDown();
    }

    public function testReviewTitleInputDoesNotRunItsAttributesTogether(): void
    {
        $this->createCustomerAccountOrLogin('florida-basic1');

        $page = $this->getSsl('/index.php?main_page=product_reviews_write&products_id=2')
            ->assertOk();

        $this->assertSame(
            1,
            preg_match('~<input[^>]*\sname="review_title"[^>]*>~', $page->content, $match),
            'The review-title input was not rendered.'
        );

        $this->assertDoesNotMatchRegularExpression(
            '~="[^"]*"[a-zA-Z]~',
            $match[0],
            'Attributes must be separated by whitespace: ' . $match[0]
        );
    }
}
