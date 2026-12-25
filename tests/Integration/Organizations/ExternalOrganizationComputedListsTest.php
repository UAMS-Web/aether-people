<?php

declare(strict_types=1);

use PHPUnit\Framework\Assert;
use Statamic\Facades\Collection;
use Statamic\Fields\Blueprint;
use Statamic\Fields\FieldsetRepository;

/**
 * The member, resident and fellow lists are computed for an organization, not for an
 * outside one (UAMS-Web/aether-people#392).
 *
 * @command  vendor/bin/pest tests/Integration/Organizations/ExternalOrganizationComputedListsTest.php
 */
beforeEach(function (): void {
    // Read host fieldsets from the stand-ins, as the host would from its own directory
    app(FieldsetRepository::class)->setDirectory(__DIR__.'/../../Fixtures/HostFieldsets');

    Collection::make('organizations')->save();
});

/**
 * One of the organization blueprints, as the collection serves it.
 */
function computedListsBlueprint(string $handle): Blueprint
{
    $found = Collection::findByHandle('organizations')?->entryBlueprint($handle);
    Assert::assertInstanceOf(Blueprint::class, $found);

    return $found;
}

it('keeps the three computed lists on the organization blueprint', function (string $handle): void {
    expect(computedListsBlueprint('organization')->hasField($handle))->toBeTrue();
})->with(['service_line_members', 'academic_department_residents', 'academic_department_fellows']);

it('leaves the three computed lists off the external organization blueprint', function (string $handle): void {
    expect(computedListsBlueprint('external_organization')->hasField($handle))->toBeFalse();
})->with(['service_line_members', 'academic_department_residents', 'academic_department_fellows']);
