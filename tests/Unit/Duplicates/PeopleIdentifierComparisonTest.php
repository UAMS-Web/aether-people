<?php

declare(strict_types=1);

use UAMSWeb\Aether\People\Duplicates\PeopleIdentifierComparison;

covers(PeopleIdentifierComparison::class);

/**
 * Unit coverage for {@see PeopleIdentifierComparison}: which pairs of people their identifiers allow to be listed
 * together, and the note for a pair that shares one identifier and differs in another.
 *
 * @command  vendor/bin/pest tests/Unit/Duplicates/PeopleIdentifierComparisonTest.php
 */
it('reduces the identifier signals to the value compared for each kind', function (): void {
    expect(PeopleIdentifierComparison::identityOf(['npi:1000000001', 'workday_employee_id:000123', 'epic_ser_id:ab12', 'workday_student_id:s:1']))
        ->toBe(['npi' => '1000000001', 'workday_employee_id' => '123', 'epic_ser_id' => 'ab12', 'workday_student_id' => 's:1'])
        ->and(PeopleIdentifierComparison::identityOf(['npi:000']))->toBe(['npi' => '0'])
        ->and(PeopleIdentifierComparison::identityOf(['npi:0ab']))->toBe(['npi' => '0ab'])
        ->and(PeopleIdentifierComparison::identityOf([]))->toBe([]);
});

it('allows a pair when no identifier is held by both, or when the held ones match', function (): void {
    $comparison = new PeopleIdentifierComparison([
        'a' => ['npi' => '1'],
        'b' => ['workday_employee_id' => '2'],
        'c' => ['npi' => '1', 'workday_employee_id' => '2'],
        'd' => [],
    ]);

    expect($comparison->allows('a', 'b'))->toBeTrue()
        ->and($comparison->allows('a', 'c'))->toBeTrue()
        ->and($comparison->allows('a', 'd'))->toBeTrue()
        ->and($comparison->allows('d', 'unknown'))->toBeTrue()
        ->and($comparison->noteFor('a', 'c'))->toBeNull();
});

it('refuses a pair that differs in a compared identifier and shares none', function (string $kind): void {
    $comparison = new PeopleIdentifierComparison(['a' => [$kind => '1'], 'b' => [$kind => '2']]);

    expect($comparison->allows('a', 'b'))->toBeFalse()
        ->and($comparison->allows('b', 'a'))->toBeFalse()
        ->and($comparison->noteFor('a', 'b'))->toBeNull();
})->with(['npi', 'workday_universal_id', 'workday_employee_id', 'workday_contingent_worker_id', 'workday_student_id']);

it('never refuses a pair on the Epic SER ID alone', function (): void {
    $comparison = new PeopleIdentifierComparison(['a' => ['epic_ser_id' => '1'], 'b' => ['epic_ser_id' => '2']]);

    expect($comparison->allows('a', 'b'))->toBeTrue()
        ->and($comparison->noteFor('a', 'b'))->toBeNull();
});

it('allows a pair that shares one identifier and differs in another, with a note naming both', function (): void {
    $comparison = new PeopleIdentifierComparison([
        'a' => ['npi' => '1', 'epic_ser_id' => '5', 'workday_employee_id' => '10', 'workday_student_id' => '7'],
        'b' => ['npi' => '1', 'epic_ser_id' => '5', 'workday_employee_id' => '20', 'workday_student_id' => '8'],
    ]);

    expect($comparison->allows('a', 'b'))->toBeTrue()
        ->and($comparison->noteFor('a', 'b'))->toBe('Same NPI and Epic SER ID, but different Workday employee ID and Workday student ID');
});

it('gives no note to a pair that only shares an identifier', function (): void {
    $comparison = new PeopleIdentifierComparison(['a' => ['npi' => '1'], 'b' => ['npi' => '1']]);

    expect($comparison->allows('a', 'b'))->toBeTrue()
        ->and($comparison->noteFor('a', 'b'))->toBeNull();
});
