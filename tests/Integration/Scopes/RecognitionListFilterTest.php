<?php

declare(strict_types=1);

use Statamic\Facades\Entry;
use Statamic\Query\Builder;
use Statamic\Stache\Query\EntryQueryBuilder;
use UAMSWeb\Aether\People\Scopes\RecognitionListMembership;

/**
 * The `recognition_list_membership` scope that narrows a people listing to a chosen recognition list
 * (or category), riding on the top-level `recognition_lists` relationship.
 *
 * The scope's list to descendant expansion is asserted over Mockery doubles of the queries it makes, so no
 * recognition-list content is needed.
 */
it('looks descendants up in recognition_lists only and overlaps each id once', function (): void {
    // Every query the scope makes is a mock, so the constraints it adds are asserted directly.
    $child = Mockery::mock(Statamic\Entries\Entry::class);
    $child->shouldReceive('id')->andReturn('child-of-a');
    $repeat = Mockery::mock(Statamic\Entries\Entry::class);
    $repeat->shouldReceive('id')->andReturn('list-a');
    $unsaved = Mockery::mock(Statamic\Entries\Entry::class);
    $unsaved->shouldReceive('id')->andReturn(null);

    $descendants = Mockery::mock(EntryQueryBuilder::class);
    $descendants->shouldReceive('where')->once()->with('collection', 'recognition_lists')->andReturnSelf();
    $descendants->shouldReceive('whereIn')->once()->with('parent', ['list-a', 'list-b'])->andReturnSelf();
    $descendants->shouldReceive('get')->once()->andReturn(collect([$repeat, $child, $unsaved]));
    Entry::shouldReceive('query')->once()->andReturn($descendants);

    $double = Mockery::mock(Builder::class);
    $double->shouldReceive('whereJsonOverlaps')->once()->with('recognition_lists', ['list-a', 'list-b', 'child-of-a'])->andReturnSelf();
    $query = mustBe(Builder::class, $double, 'the mocked builder');

    // A blank between the ids, and a descendant repeating a selected id ahead of a new one,
    // each leave a gap in a filtered list; both lists must still reach the query as lists.
    expect((new RecognitionListMembership)->apply($query, ['recognition_lists' => 'list-a,,list-b']))->toBe($query);
});
