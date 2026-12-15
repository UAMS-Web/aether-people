<?php

declare(strict_types=1);

use UAMSWeb\Aether\People\Support\TreatmentTeam;

/**
 * The treatment-team switch (UAMS-Web/aether-people#342).
 *
 * @command  vendor/bin/pest tests/Unit/Support/TreatmentTeamTest.php
 */
it('names the field', function (): void {
    expect(TreatmentTeam::FIELD)->toBe('treatment_team_query');
});

it('reads only a stored yes as part of a treatment team', function (mixed $value, bool $expected): void {
    expect(TreatmentTeam::isMember($value))->toBe($expected);
})->with([
    'yes' => [true, true],
    'no' => [false, false],
    'no value' => [null, false],
    'the string true' => ['true', false],
    'one' => [1, false],
]);
