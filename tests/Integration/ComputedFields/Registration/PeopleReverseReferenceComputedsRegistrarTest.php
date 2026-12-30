<?php

declare(strict_types=1);

use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Statamic\Entries\Entry;
use Statamic\Entries\EntryCollection;
use Statamic\Facades\Collection;
use UAMSWeb\Aether\People\ComputedFields\Registration\PeopleReverseReferenceComputedsRegistrar;
use UAMSWeb\Aether\People\ComputedFields\Reverse\PeopleReverseReferenceComputedValues;

uses(MockeryPHPUnitIntegration::class);

covers(PeopleReverseReferenceComputedsRegistrar::class);

/**
 * The computed handles the people registrar owns, in registration order.
 *
 * @var list<string>
 */
const PEOPLE_REVERSE_HANDLES = [
    'credited_content',
];

/**
 * @covers \UAMSWeb\Aether\People\ComputedFields\Registration\PeopleReverseReferenceComputedsRegistrar
 *
 * @command vendor/bin/pest tests/Integration/ComputedFields/Registration/PeopleReverseReferenceComputedsRegistrarTest.php
 */
it('registers the reverse computed exactly once on the people collection', function (): void {
    $captured = [];
    $callCount = 0;
    Collection::shouldReceive('computed')->andReturnUsing(
        function (mixed $collection, string $handle) use (&$captured, &$callCount): void {
            $callCount++;
            $captured[$handle] = $collection;
        }
    );

    app(PeopleReverseReferenceComputedsRegistrar::class)->register();

    expect($callCount)->toBe(count(PEOPLE_REVERSE_HANDLES))
        ->and(array_keys($captured))->toEqualCanonicalizing(PEOPLE_REVERSE_HANDLES);

    foreach (PEOPLE_REVERSE_HANDLES as $handle) {
        expect($captured[$handle])->toBe('people');
    }
});

it('wires each computed handle to its owning resolver method', function (): void {
    $credited = EntryCollection::make();

    $values = Mockery::mock(PeopleReverseReferenceComputedValues::class);
    $entry = Mockery::mock(Entry::class);
    $values->shouldReceive('resolveCreditedContent')->with($entry)->andReturn($credited);

    $captured = [];
    Collection::shouldReceive('computed')->andReturnUsing(
        function (mixed $collection, string $handle, callable $callback) use (&$captured): void {
            $captured[$handle] = $callback;
        }
    );

    new PeopleReverseReferenceComputedsRegistrar(mustBe(PeopleReverseReferenceComputedValues::class, $values, 'the values mock'))->register();

    expect(($captured['credited_content'])($entry))->toBe($credited)
        ->and($captured)->not->toHaveKey('clinical_provider_entry');
});
