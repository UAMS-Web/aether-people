<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Log;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Statamic\Contracts\Entries\Entry as EntryContract;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as EntryFacade;
use UAMSWeb\Aether\People\Support\ContentAncestorIds;

uses(MockeryPHPUnitIntegration::class);

/**
 * `ContentAncestorIds::forEntry`: the ordered ancestor ids of a structure entry, and where the walk stops
 * (a self-parent, a cycle, the hop cap), moved from the host with the class.
 */
it('returns ordered ancestors for a linear entry chain', function (): void {
    $pageP1 = Mockery::mock();
    $pageP1->shouldReceive('id')->andReturn('p1');

    $pageP2 = Mockery::mock();
    $pageP2->shouldReceive('id')->andReturn('p2');

    $child = Mockery::mock(Entry::class);
    $child->shouldReceive('id')->andReturn('child');
    $child->shouldReceive('parent')->andReturn($pageP1);

    $entryP1 = Mockery::mock(Entry::class);
    $entryP1->shouldReceive('id')->andReturn('p1');
    $entryP1->shouldReceive('parent')->andReturn($pageP2);

    $entryP2 = Mockery::mock(Entry::class);
    $entryP2->shouldReceive('id')->andReturn('p2');
    $entryP2->shouldReceive('parent')->andReturn(null);

    EntryFacade::shouldReceive('findOrFail')->once()->with('child')->andReturn($child);
    EntryFacade::shouldReceive('find')->with('p1')->once()->andReturn($entryP1);
    EntryFacade::shouldReceive('find')->with('p2')->once()->andReturn($entryP2);

    expect(ContentAncestorIds::forEntry('child'))->toBe(['p1', 'p2']);
});

it('stops the entry walk on a self-parent and logs a warning', function (): void {
    Log::shouldReceive('warning')
        ->once()
        ->withArgs(fn (string $message, array $context): bool => ($context['reason'] ?? null) === 'self_parent'
            && ($context['entry_id'] ?? null) === 'same');

    $pageSelf = Mockery::mock();
    $pageSelf->shouldReceive('id')->andReturn('same');

    $entry = Mockery::mock(Entry::class);
    $entry->shouldReceive('id')->andReturn('same');
    $entry->shouldReceive('parent')->andReturn($pageSelf);

    EntryFacade::shouldReceive('findOrFail')->once()->with('same')->andReturn($entry);

    expect(ContentAncestorIds::forEntry('same'))->toBe([]);
});

it('stops the entry walk on a cycle and logs a warning', function (): void {
    Log::shouldReceive('warning')
        ->once()
        ->withArgs(fn (string $message, array $context): bool => ($context['reason'] ?? null) === 'cycle'
            && ($context['parent_id'] ?? null) === 'b');

    $pageB = Mockery::mock();
    $pageB->shouldReceive('id')->andReturn('b');

    $pageA = Mockery::mock();
    $pageA->shouldReceive('id')->andReturn('a');

    $entryA = Mockery::mock(Entry::class);
    $entryA->shouldReceive('id')->andReturn('a');
    $entryA->shouldReceive('parent')->andReturn($pageB);

    $entryB = Mockery::mock(Entry::class);
    $entryB->shouldReceive('id')->andReturn('b');
    $entryB->shouldReceive('parent')->andReturn($pageA);

    EntryFacade::shouldReceive('findOrFail')->once()->with('a')->andReturn($entryA);
    EntryFacade::shouldReceive('find')->with('b')->once()->andReturn($entryB);
    EntryFacade::shouldReceive('find')->with('a')->once()->andReturn($entryA);

    expect(ContentAncestorIds::forEntry('a'))->toBe(['b', 'a']);
});

it('logs the hop limit when the cap truncates the entry chain', function (): void {
    Log::shouldReceive('warning')
        ->once()
        ->withArgs(fn (string $message, array $context): bool => ($context['reason'] ?? null) === 'hop_limit'
            && ($context['max_hops'] ?? null) === 1);

    $pageP1 = Mockery::mock();
    $pageP1->shouldReceive('id')->andReturn('p1');

    $pageP2 = Mockery::mock();
    $pageP2->shouldReceive('id')->andReturn('p2');

    $child = Mockery::mock(Entry::class);
    $child->shouldReceive('id')->andReturn('child');
    $child->shouldReceive('parent')->andReturn($pageP1);

    $entryP1 = Mockery::mock(Entry::class);
    $entryP1->shouldReceive('id')->andReturn('p1');
    $entryP1->shouldReceive('parent')->andReturn($pageP2);

    EntryFacade::shouldReceive('findOrFail')->once()->with('child')->andReturn($child);
    EntryFacade::shouldReceive('find')->with('p1')->once()->andReturn($entryP1);

    expect(ContentAncestorIds::forEntry('child', 1))->toBe(['p1']);
});

/**
 * A structure entry double whose `id()` and parent page id are fixed.
 */
function ancestorEntry(mixed $id, mixed $parentPageId): Entry
{
    $entry = Mockery::mock(Entry::class);
    $entry->shouldReceive('id')->andReturn($id);

    if ($parentPageId === null) {
        $entry->shouldReceive('parent')->andReturn(null);

        return mustBe(Entry::class, $entry, 'the mocked entry');
    }

    $page = Mockery::mock();
    $page->shouldReceive('id')->andReturn($parentPageId);
    $entry->shouldReceive('parent')->andReturn($page);

    return mustBe(Entry::class, $entry, 'the mocked entry');
}

/**
 * Expect exactly one warning with this message and exactly this context.
 *
 * @param  array<string, mixed>  $context
 */
function expectAncestorWarning(string $message, array $context): void
{
    Log::shouldReceive('warning')
        ->once()
        ->withArgs(static fn (string $actualMessage, array $actualContext): bool => $actualMessage === $message
            && $actualContext === $context);
}

it('stops the entry walk at 500 hops by default and logs the cap', function (): void {
    expectAncestorWarning('Ancestor walk stopped: hop cap reached for entry chain.', [
        'entry_id' => 'e500',
        'reason' => 'hop_limit',
        'max_hops' => 500,
    ]);

    $entries = [];
    for ($index = 0; $index <= 501; $index++) {
        $entries['e'.$index] = ancestorEntry('e'.$index, 'e'.($index + 1));
    }

    EntryFacade::shouldReceive('findOrFail')->once()->with('e0')->andReturn($entries['e0']);
    EntryFacade::shouldReceive('find')->andReturnUsing(static fn (string $id): ?Entry => $entries[$id] ?? null);

    $ancestors = ContentAncestorIds::forEntry('e0');

    expect($ancestors)->toHaveCount(500)
        ->and($ancestors[0])->toBe('e1')
        ->and($ancestors[499])->toBe('e500');
});

it('stops quietly at the entry hop cap when no parent lies past it', function (mixed $parentPageId): void {
    Log::shouldReceive('warning')->never();

    EntryFacade::shouldReceive('findOrFail')->once()->with('child')->andReturn(ancestorEntry('child', 'p1'));
    EntryFacade::shouldReceive('find')->once()->with('p1')->andReturn(ancestorEntry('p1', $parentPageId));

    expect(ContentAncestorIds::forEntry('child', 1))->toBe(['p1']);
})->with([
    'a root' => [null],
    'a parent page with an empty id' => [''],
]);

it('logs the entry hop cap with the current id as a string', function (): void {
    expectAncestorWarning('Ancestor walk stopped: hop cap reached for entry chain.', [
        'entry_id' => '7',
        'reason' => 'hop_limit',
        'max_hops' => 1,
    ]);

    EntryFacade::shouldReceive('findOrFail')->once()->with('child')->andReturn(ancestorEntry('child', 7));
    EntryFacade::shouldReceive('find')->once()->with(7)->andReturn(ancestorEntry(7, 8));

    expect(ContentAncestorIds::forEntry('child', 1))->toBe([7]);
});

it('treats a parent page with an empty id as the root', function (): void {
    Log::shouldReceive('warning')->never();

    EntryFacade::shouldReceive('findOrFail')->once()->with('child')->andReturn(ancestorEntry('child', ''));
    EntryFacade::shouldReceive('find')->never();

    expect(ContentAncestorIds::forEntry('child'))->toBe([]);
});

it('sees a self-parent across an int and a string id', function (mixed $entryId, mixed $parentPageId): void {
    expectAncestorWarning('Ancestor walk stopped: entry parent points to self.', [
        'entry_id' => '5',
        'reason' => 'self_parent',
    ]);

    EntryFacade::shouldReceive('findOrFail')->once()->with('start')->andReturn(ancestorEntry($entryId, $parentPageId));
    EntryFacade::shouldReceive('find')->never();

    expect(ContentAncestorIds::forEntry('start'))->toBe([]);
})->with([
    'a string entry id and an int parent id' => ['5', 5],
    'an int entry id and a string parent id' => [5, '5'],
]);

it('logs an entry cycle with both ids', function (): void {
    expectAncestorWarning('Ancestor walk stopped: cycle in entry parent chain.', [
        'entry_id' => 'a',
        'parent_id' => 'b',
        'reason' => 'cycle',
    ]);

    $entryA = ancestorEntry('a', 'b');
    EntryFacade::shouldReceive('findOrFail')->once()->with('a')->andReturn($entryA);
    EntryFacade::shouldReceive('find')->with('b')->once()->andReturn(ancestorEntry('b', 'a'));
    EntryFacade::shouldReceive('find')->with('a')->once()->andReturn($entryA);

    expect(ContentAncestorIds::forEntry('a'))->toBe(['b', 'a']);
});

it('refuses a starting entry that is not a structure entry', function (): void {
    EntryFacade::shouldReceive('findOrFail')->once()->with('odd')->andReturn(Mockery::mock(EntryContract::class));

    ContentAncestorIds::forEntry('odd');
})->throws(AssertionError::class)->skip(ini_get('zend.assertions') !== '1', 'Requires zend.assertions=1.');

it('refuses an entry id that is not a scalar', function (?int $maxHops): void {
    Log::shouldReceive('warning')->never();

    EntryFacade::shouldReceive('findOrFail')->once()->with('child')->andReturn(ancestorEntry(['not', 'scalar'], 'p1'));

    ContentAncestorIds::forEntry('child', $maxHops);
})->with([
    'on a parent step' => [null],
    'at the hop cap' => [0],
])->throws(AssertionError::class)->skip(ini_get('zend.assertions') !== '1', 'Requires zend.assertions=1.');
