<?php

declare(strict_types=1);

use Illuminate\Support\Facades\View;
use Statamic\Entries\Entry;
use Statamic\Facades\Collection;
use Statamic\Query\Scopes\Scope;

/**
 * Who the people group archive and the People page-builder block list. Both are public, so a person
 * a visitor may not open is left out. The `people_in_groups` scope is the host's, so a stand-in that keeps every person
 * takes its place here.
 *
 * @command vendor/bin/pest tests/Integration/Views/PeopleGroupPageTest.php
 */
beforeEach(function (): void {
    isolateStacheAndBlueprintsIn('people-group-page');

    foreach (['people', 'people_groups'] as $handle) {
        $collection = mustBe(Statamic\Entries\Collection::class, Collection::make($handle), 'the collection');
        $collection->routes('/'.$handle.'/{slug}');
        $collection->save();
    }

    $scope = new class extends Scope
    {
        /** @var string */
        protected static $handle = 'people_in_groups';

        /** @param  array<array-key, mixed>  $values */
        public function apply($query, $values): void {}
    };
    app('statamic.scopes')->put('people_in_groups', $scope::class);
});

/** @param array<string, mixed> $data */
function groupedPerson(string $slug, array $data): void
{
    $entry = new Entry;
    $entry->collection('people');
    $entry->id($slug);
    $entry->slug($slug);
    $entry->published(true);
    $entry->data($data);
    $entry->saveQuietly();
}

it('lists neither an Editors Only nor a password-protected person', function (string $view): void {
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');
    groupedPerson('uhura', ['title' => 'Nyota Uhura']);
    groupedPerson('scott', ['title' => 'Montgomery Scott', 'editors_only' => false]);
    groupedPerson('spock', ['title' => 'Mister Spock', 'editors_only' => true]);
    groupedPerson('mccoy', ['title' => 'Leonard McCoy', 'password_protected' => true]);

    $html = View::file(dirname(__DIR__, 3)."/resources/views/{$view}.antlers.html", [
        'id' => 'bridge', 'title' => 'Bridge Crew', 'order_by' => 'title',
    ])->render();

    // Surnames, because the block joins a name's last two words with a non-breaking space
    expect($html)->toContain('Uhura', 'Scott')
        ->not->toContain('Spock')
        ->not->toContain('McCoy');
})->with([
    'group page' => ['people_groups/show'],
    'people block' => ['components/_uamsweb_people'],
]);
