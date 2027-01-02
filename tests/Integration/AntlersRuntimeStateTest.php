<?php

declare(strict_types=1);

use Statamic\View\Antlers\Language\Runtime\GlobalRuntimeState;

/**
 * Antlers' render state does not carry from one test to the next.
 *
 * A template that assigns a variable leaves it in Antlers' static state, and the next render merges it
 * over the data it is given, so a test that followed the education list read an empty `item_date` on the
 * professional background card. The tests run in the order written: the first leaves state behind, the
 * second checks the next test does not start with it.
 *
 * @command vendor/bin/pest tests/Integration/AntlersRuntimeStateTest.php
 */
it('leaves Antlers render state behind, as a template that assigns variables does', function (): void {
    GlobalRuntimeState::$traceTagAssignments = true;
    GlobalRuntimeState::$tracedRuntimeAssignments = ['item_date' => null];

    expect(GlobalRuntimeState::$tracedRuntimeAssignments)->not->toBe([]);
});

it('starts a test with no assignments left by the one before', function (): void {
    expect(GlobalRuntimeState::$tracedRuntimeAssignments)->toBe([])
        ->and(GlobalRuntimeState::$traceTagAssignments)->toBeFalse();
});
