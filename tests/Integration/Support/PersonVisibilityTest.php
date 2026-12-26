<?php

declare(strict_types=1);

use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Statamic\Entries\Entry;
use UAMSWeb\Aether\People\Support\PersonVisibility;

uses(MockeryPHPUnitIntegration::class);

covers(PersonVisibility::class);

/**
 * The four public visibility levels and the surfaces each one allows (UAMS-Web/aether-people#468).
 *
 * @command  vendor/bin/pest tests/Integration/Support/PersonVisibilityTest.php
 */
it('names the field and the four levels by their stored values', function (): void {
    expect(PersonVisibility::FIELD)->toBe('visibility_level')
        ->and(PersonVisibility::RETIRED_PROFILE_PAGE_FIELD)->toBe('profile_page_query')
        ->and(array_map(static fn (PersonVisibility $level): string => $level->value, PersonVisibility::cases()))
        ->toBe(['full', 'listed', 'references', 'withheld']);
});

it('allows each surface at each level as the decision table says', function (string $stored, bool $profilePage, bool $listed, bool $referenced, bool $machine): void {
    $level = PersonVisibility::fromStored($stored);

    expect($level->hasProfilePage())->toBe($profilePage)
        ->and($level->isListed())->toBe($listed)
        ->and($level->isReferenced())->toBe($referenced)
        ->and($level->isMachineReadable())->toBe($machine);
})->with([
    'full' => ['full', true, true, true, true],
    'listed' => ['listed', false, true, true, false],
    'references only' => ['references', false, false, true, false],
    'withheld' => ['withheld', false, false, false, false],
]);

it('reads a missing or unknown stored value as Full', function (mixed $stored): void {
    expect(PersonVisibility::fromStored($stored))->toBe(PersonVisibility::Full);
})->with([
    'unset' => [null],
    'empty' => [''],
    'unknown' => ['hidden'],
    'false' => [false],
    'a number' => [2],
    'an array' => [['listed']],
]);

it('reads the level an entry stores', function (): void {
    $entry = Mockery::mock(Entry::class);
    $entry->shouldReceive('get')->with('visibility_level')->andReturn('withheld');

    expect(PersonVisibility::for(mustBe(Entry::class, $entry, 'the entry double')))->toBe(PersonVisibility::Withheld);
});

it('carries the retired profile-page answer into the level', function (array $stored, array $expected): void {
    expect(PersonVisibility::carryOver($stored))->toBe($expected);
})->with([
    'no profile page becomes Listed' => [['profile_page_query' => false, 'bio' => 'Kept'], ['bio' => 'Kept', 'visibility_level' => 'listed']],
    'a profile page becomes Full' => [['profile_page_query' => true], ['visibility_level' => 'full']],
    'an empty answer becomes Full' => [['profile_page_query' => null], ['visibility_level' => 'full']],
    'a stored level wins' => [['profile_page_query' => false, 'visibility_level' => 'withheld'], ['visibility_level' => 'withheld']],
]);

it('has nothing to carry without the retired answer', function (): void {
    expect(PersonVisibility::carryOver(['bio' => 'Untouched']))->toBeNull()
        ->and(PersonVisibility::carryOver(['visibility_level' => 'listed']))->toBeNull();
});
