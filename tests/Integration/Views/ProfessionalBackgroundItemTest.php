<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use Statamic\Modifiers\Modifier;

/**
 * Stands in for the host's `ap_style_date` modifier, which prints the date as given.
 */
final class ApStyleDateStub extends Modifier
{
    /**
     * @var string The handle the host registers it under.
     */
    protected static $handle = 'ap_style_date';

    /**
     * @param  mixed  $value  The date.
     * @param  array<int, mixed>  $params  Unused.
     * @param  array<string, mixed>  $context  Unused.
     */
    public function index($value, $params, $context): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}

/**
 * The date on a professional background card has a term (UAMS-Web/aether-people#513).
 *
 * Each card is a description list, and a group in one needs a `<dt>` before its `<dd>`. The card
 * wraps the host's card partials, which these tests replace with plain stand-ins.
 *
 * @command  vendor/bin/pest tests/Integration/Views/ProfessionalBackgroundItemTest.php
 */
beforeEach(function (): void {
    ApStyleDateStub::register();

    $directory = storage_path('framework/testing/professional-background/'.uniqid('', true));
    File::ensureDirectoryExists($directory.'/partials/page_builder/components');

    // Stand in for the host's card partials, each printing what it wraps
    foreach (['card_item', 'card_body', 'card_footer'] as $name) {
        File::put($directory.'/partials/page_builder/components/'.$name.'.antlers.html', '{{ slot }}');
    }
    File::put($directory.'/partials/page_builder/components/card_title.antlers.html', '<dt>{{ heading }}</dt>');

    View::addLocation($directory);
});

/**
 * Render the card for the given context.
 *
 * @param  array<string, mixed>  $data  The card's variables.
 */
function professionalBackgroundCard(array $data): string
{
    return View::make('people.components._professional_background_item', ['item_heading' => 'Residency'] + $data)->render();
}

it('names a single date "Date"', function (): void {
    $html = professionalBackgroundCard(['item_date' => '2020-06-01']);

    expect($html)->toContain('<dt class="sr-only">Date</dt>');
});

it('names a date range "Dates"', function (): void {
    $html = professionalBackgroundCard(['item_start_date' => '2018-06-01', 'item_end_date' => '2020-06-01']);

    expect($html)->toContain('<dt class="sr-only">Dates</dt>');
});

it('gives a card without a date no date term', function (): void {
    $html = professionalBackgroundCard([]);

    expect($html)->not->toContain('sr-only');
});

it('prints neither the term nor a date when the date is empty or only half a range is given', function (array $data): void {
    $html = professionalBackgroundCard(array_combine(array_map(strval(...), array_keys($data)), $data));

    expect($html)->not->toContain('sr-only')
        ->and($html)->not->toContain('<time')
        ->and($html)->not->toContain('<dd class="small">');
})->with([
    'a null date' => [['item_date' => null]],
    'an empty date' => [['item_date' => '']],
    'a null date with a prepend' => [['item_date' => null, 'item_date_prepend' => 'Completed']],
    'a start date only' => [['item_start_date' => '2018-06-01']],
    'an end date only' => [['item_end_date' => '2020-06-01']],
    'a start date and an empty end date' => [['item_start_date' => '2018-06-01', 'item_end_date' => '']],
    'an empty date beside a start date only' => [['item_date' => '', 'item_start_date' => '2018-06-01']],
]);

it('names a card that has both a date and a range "Date" and prints the date once', function (): void {
    $html = professionalBackgroundCard(['item_date' => '2020-06-01', 'item_start_date' => '2018-06-01', 'item_end_date' => '2019-06-01']);

    expect(substr_count($html, 'sr-only'))->toBe(1)
        ->and($html)->toContain('<dt class="sr-only">Date</dt>');
});

it('prints the term once for each card that has a date and none for the card between', function (): void {
    $html = professionalBackgroundCard(['item_date' => '2020-06-01'])
        .professionalBackgroundCard([])
        .professionalBackgroundCard(['item_date' => '2021-06-01']);

    expect(substr_count($html, 'sr-only'))->toBe(2)
        ->and(substr_count($html, '<time'))->toBe(2);
});
