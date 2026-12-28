<?php

declare(strict_types=1);

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\View;
use Statamic\Fields\LabeledValue;
use Statamic\Modifiers\Modifier;

/**
 * The education list's subtitle: the field-of-study term, else the free-text field of study
 * (UAMS-Web/aether-people#428).
 *
 * The host's card partials are replaced by stand-ins that print what they are given, so the
 * rendered subtitle shows. A row's other free-text fields, which are deprecated, stay out of the output.
 *
 * @command vendor/bin/pest tests/Integration/Views/ProfessionalBackgroundEducationSubtitleTest.php
 */
beforeEach(function (): void {
    // Searched before the marker-only stubs the lens tests use
    app('view')->prependLocation(dirname(__DIR__, 2).'/Fixtures/HostPartialsRendering');

    // The host's `normalize_list` modifier, which the template reads, as a stand-in that wraps a value in a list
    $modifier = new class extends Modifier
    {
        /** @var string */
        protected static $handle = 'normalize_list';

        /**
         * @param  mixed  $value
         * @param  array<array-key, mixed>  $params
         * @param  array<array-key, mixed>  $context
         * @return list<mixed>
         */
        public function index($value, $params, $context): array
        {
            return array_values(Arr::wrap($value));
        }
    };
    app('statamic.modifiers')->put('normalize_list', $modifier::class);
});

/**
 * The subtitles the education list prints for some rows.
 *
 * @param  list<array<array-key, mixed>>  $rows
 * @return list<string>
 */
function educationSubtitles(array $rows): array
{
    $html = View::file(
        dirname(__DIR__, 3).'/resources/views/people/components/_professional_background_list.antlers.html',
        ['heading' => 'Education', 'variant' => 'education', 'activities_list' => $rows, 'professional_background' => 0],
    )->render();

    preg_match_all('/<dd class="subtitle">(.*?)<\/dd>/s', $html, $matches);

    return array_map(trim(...), $matches[1]);
}

it('shows the field-of-study term alone when a row has one', function (): void {
    $rows = [['activity' => ['full_name' => 'Bachelor of Science'], 'specialty' => ['title' => 'biology'], 'field_of_study_free_text' => 'Should not show']];

    expect(educationSubtitles($rows))->toBe(['Biology']);
});

it('falls back to the free-text field of study when a row has no term', function (array $row): void {
    $row = [...$row, 'activity' => ['full_name' => 'Bachelor of Science'], 'field_of_study_free_text' => 'Health Informatics at UAMS'];

    expect(educationSubtitles([$row]))
        ->toBe(['Health Informatics at UAMS']);
})->with([
    'no term key' => [[]],
    'an empty term list' => [['specialty' => []]],
    'a null term' => [['specialty' => null]],
]);

it('shows no subtitle for a row with neither, and never the deprecated free-text fields', function (): void {
    $rows = [['activity' => ['full_name' => 'Bachelor of Science'], 'degree_free_text' => 'Old degree text', 'specialty_free_text' => 'Old specialty text']];

    expect(educationSubtitles($rows))->toBe([''])
        ->and(implode('', educationSubtitles($rows)))->not->toContain('Old');
});

it('heads a degree row with its full name and a secondary row with the option it stores (UAMS-Web/aether-people#504)', function (): void {
    $html = View::file(
        dirname(__DIR__, 3).'/resources/views/people/components/_professional_background_list.antlers.html',
        ['heading' => 'Education', 'variant' => 'education', 'professional_background' => 0, 'activities_list' => [
            ['type' => 'post_secondary', 'activity' => ['full_name' => 'Bachelor of Science']],
            ['type' => 'secondary', 'activity' => new LabeledValue('SecondarySchoolDiploma', 'Secondary School Diploma')],
        ]],
    )->render();

    preg_match_all('/<dt>(.*?)<\/dt>/s', $html, $matches);

    expect(array_map(trim(...), $matches[1]))->toBe(['Bachelor of Science', 'Secondary School Diploma']);
});
