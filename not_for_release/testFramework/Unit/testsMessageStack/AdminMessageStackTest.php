<?php

declare(strict_types=1);
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\zcUnitTestCase;

/**
 * Admin and storefront both declare a class named messageStack, and the test classmap
 * resolves that name to the storefront file. Each test therefore runs in its own process
 * and requires the admin file explicitly, before anything can autoload the other one.
 *
 * @see admin/includes/classes/message_stack.php
 */
#[RunTestsInSeparateProcesses]
class AdminMessageStackTest extends zcUnitTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        require_once DIR_FS_CATALOG . 'includes/functions/functions_strings.php';
        require_once DIR_FS_CATALOG . 'admin/includes/classes/table_block.php';
        require_once DIR_FS_CATALOG . 'admin/includes/classes/message_stack.php';
        $_SESSION = [];
    }

    public function testLoadsTheAdminClass(): void
    {
        $this->assertInstanceOf(boxTableBlock::class, new messageStack());
    }

    public function testDuplicateMessageOfSameTypeIsAddedOnce(): void
    {
        $stack = new messageStack();
        $stack->add('Module updated', 'success');
        $stack->add('Module updated', 'success');

        $this->assertSame(1, $stack->size);
        $this->assertCount(1, $stack->errors);
    }

    public function testSameTextWithDifferentTypeIsKept(): void
    {
        $stack = new messageStack();
        $stack->add('Module updated', 'success');
        $stack->add('Module updated', 'error');

        $this->assertSame(2, $stack->size);
    }

    public function testMessageIsTrimmedSoPaddedCopyIsADuplicate(): void
    {
        $stack = new messageStack();
        $stack->add('Module updated', 'info');
        $stack->add("  Module updated\n", 'info');

        $this->assertSame(1, $stack->size);
    }

    public function testEmptyAndWhitespaceOnlyMessagesAreIgnored(): void
    {
        $stack = new messageStack();
        $stack->add('');
        $stack->add("  \t ");

        $this->assertSame(0, $stack->size);
        $this->assertSame([], $stack->errors);
    }

    /**
     * The reported case: admin/modules.php instantiates a module twice, so the same
     * message is queued twice via add_session() and replayed on the next request.
     */
    public function testDuplicateSessionMessagesRenderOnceAndQueueIsCleared(): void
    {
        $stack = new messageStack();
        $stack->add_session('Module updated', 'success');
        $stack->add_session('Module updated', 'success');
        $this->assertCount(2, $_SESSION['messageToStack']);

        $stack->add_from_session();

        $this->assertSame(1, $stack->size);
        $this->assertSame([], $_SESSION['messageToStack']);
        $this->assertSame(1, substr_count($stack->output(), 'Module updated'));
    }

    public function testSessionMessageMatchingAnInRequestMessageIsNotRepeated(): void
    {
        $stack = new messageStack();
        $stack->add('Saved', 'success');
        $_SESSION['messageToStack'] = [['text' => 'Saved', 'type' => 'success']];

        $stack->add_from_session();

        $this->assertSame(1, $stack->size);
    }

    public function testMalformedSessionEntriesAreToleratedAndTypeDefaultsToError(): void
    {
        $stack = new messageStack();
        $_SESSION['messageToStack'] = [
            ['type' => 'success'],
            ['text' => 'No type given'],
        ];

        $stack->add_from_session();

        $this->assertSame(1, $stack->size);
        $this->assertStringContainsString('alert-danger', $stack->errors[0]['params']);
        $this->assertSame([], $_SESSION['messageToStack']);
    }

    public function testNonArraySessionQueueIsLeftAlone(): void
    {
        $stack = new messageStack();
        $_SESSION['messageToStack'] = '';

        $stack->add_from_session();

        $this->assertSame(0, $stack->size);
        $this->assertSame('', $_SESSION['messageToStack']);
    }

    public function testOutputRendersOnlyTheFormattedRow(): void
    {
        $stack = new messageStack();
        $stack->add('Careful', 'caution');

        $this->assertSame(
            '<div class="row messageStackAlert alert alert-warning"><i class="fa-solid fa-2x fa-circle-xmark"></i> Careful</div>' . "\n",
            $stack->output()
        );
    }

    /**
     * Plugins may push rows straight onto $errors, holding only 'params' and 'text'.
     * Dedup compares the rendered row, so such a row still blocks an identical add().
     */
    public function testRowPushedDirectlyOntoErrorsIsTreatedAsADuplicate(): void
    {
        $stack = new messageStack();
        $stack->errors[] = [
            'params' => 'messageStackAlert alert alert-info',
            'text' => '<i class="fa-solid fa-2x fa-circle-info"></i> Cache cleared',
        ];
        $stack->add('Cache cleared', 'info');
        $stack->add('Something else', 'info');

        $this->assertCount(2, $stack->errors);
    }

    /**
     * Unrecognized types all render as the same plain danger alert, so the same text
     * under two such types is one visible message and is stored once.
     */
    public function testUnrecognizedTypesRenderingIdenticallyAreDeduplicated(): void
    {
        $stack = new messageStack();
        $stack->add('Odd type', 'notice');
        $stack->add('Odd type', 'other');

        $this->assertSame(1, $stack->size);
    }

    public function testResetAllowsAPreviouslySeenMessageAgain(): void
    {
        $stack = new messageStack();
        $stack->add('Saved', 'success');
        $stack->reset();
        $stack->add('Saved', 'success');

        $this->assertSame(1, $stack->size);
        $this->assertCount(1, $stack->errors);
    }
}
