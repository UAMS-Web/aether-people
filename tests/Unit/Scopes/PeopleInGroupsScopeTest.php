<?php

declare(strict_types=1);

use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Statamic\Query\Builder;
use UAMSWeb\Aether\People\Scopes\PeopleInGroups;

uses(MockeryPHPUnitIntegration::class);

covers(PeopleInGroups::class);

/**
 * @covers \UAMSWeb\Aether\People\Scopes\PeopleInGroups
 *
 * @command  vendor/bin/pest tests/Unit/Scopes/PeopleInGroupsScopeTest.php
 */
it('applies no constraint when no groups are selected', function (): void {
    $scope = new PeopleInGroups;
    $query = Mockery::mock(Builder::class);
    $query->shouldNotReceive('where');
    $query->shouldNotReceive('whereJsonContains');

    $scope->apply(
        mustBe(Builder::class, $query, 'the query mock'),
        [],
    );
});

it('ORs whereJsonContains for each selected group id', function (): void {
    $scope = new PeopleInGroups;
    $inner = Mockery::mock(Builder::class);
    $inner->shouldReceive('orWhereJsonContains')
        ->once()
        ->with(
            'people_groups',
            'g1',
        )
        ->andReturnSelf();
    $inner->shouldReceive('orWhereJsonContains')
        ->once()
        ->with(
            'people_groups',
            'g2',
        )
        ->andReturnSelf();

    $query = Mockery::mock(Builder::class);
    $query->shouldReceive('where')
        ->once()
        ->with(Mockery::on(function (callable $callback) use ($inner): bool {
            $callback($inner);

            return true;
        }))
        ->andReturnSelf();

    $scope->apply(
        mustBe(Builder::class, $query, 'the query mock'),
        ['groups' => ['g1', 'g2']],
    );
});
