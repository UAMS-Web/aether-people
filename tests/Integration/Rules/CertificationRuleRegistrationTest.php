<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Validator;
use UAMSWeb\Aether\People\ServiceProvider;

covers(ServiceProvider::class);

/**
 * The add-on registers the certification term rules under the handles a blueprint's
 * `validate` list names (UAMS-Web/aether-people#535), and each reports its failure on the field.
 */
beforeEach(function (): void {
    isolateStacheAndBlueprintsIn('certification-rule-registration');
});

it('reports a missing term on the field under each registered handle', function (string $rule, string $message): void {
    $validator = Validator::make(['activity' => 'certifications::no-such-term'], ['activity' => $rule]);

    expect($validator->fails())->toBeTrue()
        ->and($validator->errors()->get('activity'))->toBe([$message]);
})->with([
    'board' => ['board_certification_term', 'The selected certification term (certifications::no-such-term) could not be found.'],
    'other' => ['other_certification_term', 'The selected certification term (certifications::no-such-term) could not be found.'],
    'credential type' => ['credential_type_certification:credential_kind', 'The selected credential term (certifications::no-such-term) could not be found.'],
]);

it('passes an empty value under each registered handle', function (string $rule): void {
    expect(Validator::make(['activity' => null], ['activity' => ['nullable', $rule]])->fails())->toBeFalse();
})->with(['board_certification_term', 'other_certification_term', 'credential_type_certification']);
