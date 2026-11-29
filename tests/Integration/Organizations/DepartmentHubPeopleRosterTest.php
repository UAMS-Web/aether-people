<?php

declare(strict_types=1);

use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Statamic\Entries\Entry;
use Statamic\Entries\EntryCollection;
use UAMSWeb\Aether\People\ComputedFields\DepartmentHub\DepartmentHubPeopleComputedValues;
use UAMSWeb\Aether\People\Contracts\DepartmentHubRoster;
use UAMSWeb\Aether\People\Organizations\DepartmentHubPeopleRoster;
use UAMSWeb\Aether\People\Organizations\DepartmentHubResolver;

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
