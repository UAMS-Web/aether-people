<?php

declare(strict_types=1);

use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Statamic\Entries\Entry;
use Statamic\Entries\EntryCollection;
use UAMSWeb\Aether\People\ComputedFields\DepartmentHub\DepartmentHubPeopleComputedValues;
use UAMSWeb\Aether\People\Contracts\DepartmentHubRoster;
use UAMSWeb\Aether\People\Organizations\DepartmentHubPeopleRoster;
use UAMSWeb\Aether\People\Organizations\DepartmentHubResolver;
use UAMSWeb\Aether\Shared\Contracts\DepartmentHubPeopleLookup;

uses(MockeryPHPUnitIntegration::class);

covers(DepartmentHubPeopleRoster::class);

/**
 * Coverage for the site's binding of `uams-web/aether-people`'s `DepartmentHubRoster`
 * contract (#281): each method hands its argument to the site class that answers it
 * and returns that answer unchanged.
 *
 * The collaborators are Mockery doubles, so this runs without the `content/` submodule.
 */
it('is what the container binds the add-on contract to', function (): void {
    expect(app()->make(DepartmentHubRoster::class)::class)->toBe(DepartmentHubPeopleRoster::class);
});

it("answers organization() with the hub resolver's entry", function (): void {
    $organization = Mockery::mock(Entry::class);

    $hubs = Mockery::mock(DepartmentHubResolver::class);
    $hubs->shouldReceive('organization')->once()->with('medicine_anesthesiology')->andReturn($organization);
    $hubs->shouldReceive('organization')->once()->with('plain_site')->andReturnNull();

    $roster = new DepartmentHubPeopleRoster(
        mustBe(DepartmentHubResolver::class, $hubs, 'the mocked hub resolver'),
        mustBe(DepartmentHubPeopleComputedValues::class, Mockery::mock(DepartmentHubPeopleComputedValues::class), 'the mocked roster computeds'),
    );

    expect($roster->organization('medicine_anesthesiology'))->toBe($organization)
        ->and($roster->organization('plain_site'))->toBeNull();
});

it("answers resolvePeople() with the roster computeds' collection", function (): void {
    $organization = Mockery::mock(Entry::class);
    $people = new EntryCollection([Mockery::mock(Entry::class)]);

    $computed = Mockery::mock(DepartmentHubPeopleComputedValues::class);
    $computed->shouldReceive('resolvePeople')->once()->with($organization)->andReturn($people);

    $roster = new DepartmentHubPeopleRoster(
        mustBe(DepartmentHubResolver::class, Mockery::mock(DepartmentHubResolver::class), 'the mocked hub resolver'),
        mustBe(DepartmentHubPeopleComputedValues::class, $computed, 'the mocked roster computeds'),
    );

    expect($roster->resolvePeople(mustBe(Entry::class, $organization, 'the mocked organization')))->toBe($people);
});

it("answers resolveLeadership() with the roster computeds' leadership collection", function (): void {
    $organization = Mockery::mock(Entry::class);
    $leadership = new EntryCollection([Mockery::mock(Entry::class)]);

    $computed = Mockery::mock(DepartmentHubPeopleComputedValues::class);
    $computed->shouldReceive('resolveLeadership')->once()->with($organization)->andReturn($leadership);
    $computed->shouldNotReceive('resolvePeople');

    $roster = new DepartmentHubPeopleRoster(
        mustBe(DepartmentHubResolver::class, Mockery::mock(DepartmentHubResolver::class), 'the mocked hub resolver'),
        mustBe(DepartmentHubPeopleComputedValues::class, $computed, 'the mocked roster computeds'),
    );

    expect($roster->resolveLeadership(mustBe(Entry::class, $organization, 'the mocked organization')))->toBe($leadership);
});

it('returns leadership only from the bound lookup, and the fuller roster from resolvePeople()', function (): void {
    $organization = mustBe(Entry::class, Mockery::mock(Entry::class), 'the mocked organization');
    $leader = Mockery::mock(Entry::class);
    $member = Mockery::mock(Entry::class);
    $leadership = new EntryCollection([$leader]);
    $people = new EntryCollection([$leader, $member]);

    $computed = Mockery::mock(DepartmentHubPeopleComputedValues::class);
    $computed->shouldReceive('resolveLeadership')->once()->with($organization)->andReturn($leadership);
    $computed->shouldReceive('resolvePeople')->once()->with($organization)->andReturn($people);

    app()->instance(DepartmentHubResolver::class, Mockery::mock(DepartmentHubResolver::class));
    app()->instance(DepartmentHubPeopleComputedValues::class, $computed);

    $lookup = app()->make(DepartmentHubPeopleLookup::class);

    $leadershipResult = $lookup->resolveLeadership($organization);
    $peopleResult = $lookup->resolvePeople($organization);

    expect($lookup)->toBeInstanceOf(DepartmentHubPeopleRoster::class)
        ->and($leadershipResult)->toBe($leadership)
        ->and($leadershipResult)->toHaveCount(1)
        ->and($peopleResult)->toBe($people)
        ->and($peopleResult)->toHaveCount(2);
});

it("answers hasPerson() with the roster computeds' answer, without the roster", function (bool $member): void {
    $organization = mustBe(Entry::class, Mockery::mock(Entry::class), 'the mocked organization');

    $computed = Mockery::mock(DepartmentHubPeopleComputedValues::class);
    $computed->shouldReceive('hasPerson')->once()->with($organization, 'p1')->andReturn($member);
    $computed->shouldNotReceive('resolvePeople');

    $roster = new DepartmentHubPeopleRoster(
        mustBe(DepartmentHubResolver::class, Mockery::mock(DepartmentHubResolver::class), 'the mocked hub resolver'),
        mustBe(DepartmentHubPeopleComputedValues::class, $computed, 'the mocked roster computeds'),
    );

    expect($roster->hasPerson($organization, 'p1'))->toBe($member);
})->with([true, false]);
