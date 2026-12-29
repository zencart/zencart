<?php

declare(strict_types=1);
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\zcUnitTestCase;

/**
 * Storefront counterpart of AdminMessageStackTest. The two classes share the name
 * messageStack but have different APIs: the storefront one groups messages by $class
 * and dedups on rendered text + class, where the admin one dedups on message + type.
 *
 * With no $template object, getDefaultFormats() returns empty icons, so rendered text
 * is the trimmed message prefixed by two spaces.
 *
 * @see includes/classes/message_stack.php
 */
#[RunTestsInSeparateProcesses]
class CatalogMessageStackTest extends zcUnitTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        require_once DIR_FS_CATALOG . 'includes/classes/message_stack.php';
        unset($GLOBALS['template']);
        $_SESSION = [];
    }

    public function testLoadsTheStorefrontClass(): void
    {
        $this->assertInstanceOf(base::class, new messageStack());
    }

    public function testDuplicateMessageInSameClassIsAddedOnce(): void
    {
        $stack = new messageStack();
        $stack->add('header', 'Out of stock');
        $stack->add('header', 'Out of stock');

        $this->assertSame(1, $stack->size('header'));
        $this->assertCount(1, $stack->messages);
    }

    public function testSameMessageInDifferentClassIsKept(): void
    {
        $stack = new messageStack();
        $stack->add('header', 'Out of stock');
        $stack->add('shopping_cart', 'Out of stock');

        $this->assertSame(1, $stack->size('header'));
        $this->assertSame(1, $stack->size('shopping_cart'));
    }

    public function testMessageIsTrimmedSoPaddedCopyIsADuplicate(): void
    {
        $stack = new messageStack();
        $stack->add('header', 'Out of stock');
        $stack->add('header', "  Out of stock\n");

        $this->assertSame(1, $stack->size('header'));
    }

    public function testEmptyAndWhitespaceOnlyMessagesAreIgnored(): void
    {
        $stack = new messageStack();
        $stack->add('header', '');
        $stack->add('header', "  \t ");

        $this->assertSame([], $stack->messages);
    }

    /**
     * add_session() also adds to the current request, and size() replays the session
     * queue on every call, so dedup is what keeps the count stable.
     */
    public function testSessionMessagesAreNotDoubleCountedBySize(): void
    {
        $stack = new messageStack();
        $stack->add_session('header', 'Please log in', 'warning');
        $stack->add_session('header', 'Please log in', 'warning');

        $this->assertSame(1, $stack->size('header'));
        $this->assertSame(1, $stack->size('header'));
        $this->assertCount(2, $_SESSION['messageToStack']);
    }

    public function testAddFromSessionDedupsAndClearsQueue(): void
    {
        $stack = new messageStack();
        $_SESSION['messageToStack'] = [
            ['class' => 'header', 'text' => 'Saved', 'type' => 'success'],
            ['class' => 'header', 'text' => 'Saved', 'type' => 'success'],
            ['text' => 'No class given'],
        ];

        $stack->add_from_session();

        $this->assertSame(1, $stack->size('header'));
        $this->assertSame(1, $stack->size('default'));
        $this->assertSame([], $_SESSION['messageToStack']);
    }

    public function testResetAllowsAPreviouslySeenMessageAgain(): void
    {
        $stack = new messageStack();
        $stack->add('header', 'Saved', 'success');
        $stack->reset();
        $stack->add('header', 'Saved', 'success');

        $this->assertCount(1, $stack->messages);
    }
}
