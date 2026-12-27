<?php

declare(strict_types=1);

use Illuminate\Support\Facades\View;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Fields\Blueprint as StatamicBlueprint;
use Statamic\Fields\Field;
use Statamic\Fields\FieldsetRepository;
use Statamic\Fields\LabeledValue;

/**
 * A person's contact email shows on a profile only after a yes (UAMS-Web/uams-statamic#272).
 *
 * @command vendor/bin/pest tests/Integration/Views/ContactEmailVisibilityTest.php
 */
beforeEach(function (): void {
    // Serve the host's partials, with layout stand-ins that print the profile they wrap
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');
    app('view')->prependLocation(dirname(__DIR__, 2).'/Fixtures/HostPartialsRendering');

    // Make the collection the profile reads
    Collection::make('people')->save();
});

/**
 * One profile template rendered for a person whose only contact detail is an email.
 *
 * @param  mixed  $answer  The answer to showing the contact email
 */
function contactEmailProfile(string $template, mixed $answer): string
{
    return View::file(dirname(__DIR__, 3)."/resources/views/{$template}.antlers.html", [
        'title' => 'Nyota Uhura',
        'email' => 'uhura@example.test',
        'email_public_query' => $answer,
    ])->render();
}

dataset('profile templates', [
    'general profile' => ['people/show', 'Overview', '<span class="name">Nyota Uhura</span>'],
    'institutional profile' => ['people/institutional/_profile', '>Contact<', 'Nyota Uhura'],
]);

it('shows the contact email after a yes', function (string $template, string $heading, string $rendered): void {
    expect(contactEmailProfile($template, new LabeledValue(true, 'Yes')))
        ->toContain($rendered, $heading, 'href="mailto:uhura@example.test"', '>uhura@example.test</a>');
})->with('profile templates');

it('leaves out the contact email, and a heading over nothing, without a yes', function (string $template, string $heading, string $rendered, mixed $answer): void {
    expect(contactEmailProfile($template, $answer))
        ->toContain($rendered)
        ->not->toContain('uhura@example.test')
        ->not->toContain($heading);
})->with('profile templates')->with([
    'answered no' => [new LabeledValue(false, 'No')],
    'augmented with no answer' => [new LabeledValue(null, null)],
    'never stored' => [null],
]);

it('prints no contact email from the parts that every lens shares, the clinical one included', function (): void {
    $parts = glob(dirname(__DIR__, 3).'/resources/views/people/components/*.antlers.html') ?: [];

    foreach ($parts as $part) {
        expect((string) file_get_contents($part))->not->toMatch('/\bemail\b/i');
    }

    expect($parts)->not->toBeEmpty();
});

it('asks about the contact email only when there is one, and assumes no answer', function (): void {
    // Read host fieldsets from the stand-ins, as the host would from its own directory
    app(FieldsetRepository::class)->setDirectory(__DIR__.'/../../Fixtures/HostFieldsets');
    $blueprint = Blueprint::in('collections/people')->get('person');
    $question = $blueprint instanceof StatamicBlueprint ? $blueprint->field('email_public_query') : null;
    $email = $blueprint instanceof StatamicBlueprint ? $blueprint->field('email') : null;

    if (! $question instanceof Field || ! $email instanceof Field) {
        throw new LogicException('The person blueprint has no contact email question.');
    }

    // No default, so a person nobody has answered for keeps the email hidden
    expect($question->type())->toBe('true_false')
        ->and($question->get('default'))->toBeNull()
        ->and($question->get('if'))->toBe(['email' => 'not empty'])
        ->and($email->instructions())->toContain('own email address');
});
