<?php

declare(strict_types=1);

use Illuminate\Support\Facades\View;
use Statamic\Entries\Entry;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Query\Scopes\Scope;
use UAMSWeb\Aether\Fieldtypes\Fieldtypes\TrueFalse;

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

    // The person blueprint's profile-page switch (UAMS-Web/aether-people#332), so an unset value takes its
    // `true` default as it does on a site. The guards read the augmented value, which only a blueprint gives.
    TrueFalse::register();
    $blueprint = Blueprint::make('person');
    $blueprint->setNamespace('collections.people');
    $blueprint->setContents(['tabs' => ['main' => ['sections' => [['fields' => [
        ['handle' => 'title', 'field' => ['type' => 'text']],
        ['handle' => 'profile_page_query', 'field' => ['type' => 'true_false', 'default' => true]],
    ]]]]]]);
    $blueprint->save();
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

it('leaves out a password-protected person only while they have a profile page (UAMS-Web/aether-people#332)', function (string $view, array $data, bool $listed): void {
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');

    groupedPerson('uhura', ['title' => 'Nyota Uhura']);
    groupedPerson('chekov', ['title' => 'Pavel Chekov', ...mustBeStringKeyed($data, 'the person data')]);

    $html = View::file(dirname(__DIR__, 3)."/resources/views/{$view}.antlers.html", [
        'id' => 'bridge', 'title' => 'Bridge Crew', 'order_by' => 'title',
    ])->render();

    expect($html)->toContain('Uhura')
        ->and(str_contains($html, 'Chekov'))->toBe($listed);
})->with([
    'group page' => ['people_groups/show'],
    'people block' => ['components/_uamsweb_people'],
])->with([
    'a password and no profile page: listed' => [['password_protected' => true, 'profile_page_query' => false], true],
    'a password and a profile page: left out' => [['password_protected' => true, 'profile_page_query' => true], false],
    'a password and no stored profile-page answer: left out' => [['password_protected' => true], false],
    'Editors Only and no profile page: left out' => [['editors_only' => true, 'profile_page_query' => false], false],
    'Editors Only and a profile page: left out' => [['editors_only' => true, 'profile_page_query' => true], false],
    'no profile page and nothing hidden: listed' => [['profile_page_query' => false], true],
]);
