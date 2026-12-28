<?php

declare(strict_types=1);

use Illuminate\Support\Facades\View;
use Statamic\Entries\Entry;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Facades\Site;
use Statamic\Query\Scopes\Scope;
use UAMSWeb\Aether\People\Tests\Fixtures\HostStandIns\SanitizeUrlStandIn;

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

    // The person blueprint's visibility level (UAMS-Web/aether-people#468), so an unset value takes its
    // `full` default as it does on a site. The guards read the augmented value, which only a blueprint gives.
    $blueprint = Blueprint::make('person');
    $blueprint->setNamespace('collections.people');
    $blueprint->setContents(['tabs' => ['main' => ['sections' => [['fields' => [
        ['handle' => 'title', 'field' => ['type' => 'text']],
        ['handle' => 'visibility_level', 'field' => [
            'type' => 'select',
            'default' => 'full',
            'options' => ['full' => 'Full', 'listed' => 'Listed', 'references' => 'References only', 'withheld' => 'Withheld'],
        ]],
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
    'a password and Listed: listed' => [['password_protected' => true, 'visibility_level' => 'listed'], true],
    'a password and Full: left out' => [['password_protected' => true, 'visibility_level' => 'full'], false],
    'a password and no stored level: left out' => [['password_protected' => true], false],
    'Editors Only and Listed: left out' => [['editors_only' => true, 'visibility_level' => 'listed'], false],
    'Editors Only and Full: left out' => [['editors_only' => true, 'visibility_level' => 'full'], false],
    'Listed and nothing hidden: listed' => [['visibility_level' => 'listed'], true],
]);

it('lists a person only at the Full and Listed visibility levels (UAMS-Web/aether-people#468)', function (string $view, string $level, bool $listed): void {
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');

    groupedPerson('uhura', ['title' => 'Nyota Uhura']);
    groupedPerson('chekov', ['title' => 'Pavel Chekov', 'visibility_level' => $level]);

    $html = View::file(dirname(__DIR__, 3)."/resources/views/{$view}.antlers.html", [
        'id' => 'bridge', 'title' => 'Bridge Crew', 'order_by' => 'title',
    ])->render();

    expect($html)->toContain('Uhura')
        ->and(str_contains($html, 'Chekov'))->toBe($listed);
})->with([
    'group page' => ['people_groups/show'],
    'people block' => ['components/_uamsweb_people'],
])->with([
    'full' => ['full', true],
    'listed' => ['listed', true],
    'references only' => ['references', false],
    'withheld' => ['withheld', false],
]);

it('links a person on the group page only at the Full level (UAMS-Web/aether-people#468)', function (string $level, bool $linked): void {
    groupedPerson('chekov', ['title' => 'Pavel Chekov', 'visibility_level' => $level]);

    $html = View::file(dirname(__DIR__, 3).'/resources/views/people_groups/show.antlers.html', [
        'id' => 'bridge', 'title' => 'Bridge Crew',
    ])->render();

    expect($html)->toContain('Chekov')
        ->and(str_contains($html, '/people/chekov'))->toBe($linked);
})->with([
    'full' => ['full', true],
    'listed' => ['listed', false],
]);

it('lists people in the block on a page of another site (UAMS-Web/aether-people#503)', function (string $site): void {
    config(['statamic.system.multisite' => true, 'statamic.editions.pro' => true]);
    Site::setSites([
        'default' => ['name' => 'Default', 'locale' => 'en_US', 'url' => '/'],
        'health' => ['name' => 'Health', 'locale' => 'en_US', 'url' => '/health/'],
    ]);
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');
    groupedPerson('uhura', ['title' => 'Nyota Uhura']);
    groupedPerson('spock', ['title' => 'Mister Spock', 'editors_only' => true]);
    Site::setCurrent($site);

    $html = View::file(dirname(__DIR__, 3).'/resources/views/components/_uamsweb_people.antlers.html', [
        'id' => 'page', 'title' => 'A page', 'order_by' => 'title',
    ])->render();

    expect(substr_count($html, 'Uhura'))->toBeGreaterThan(0)
        ->and($html)->not->toContain('Spock');
})->with(['default', 'health']);

it('links a person in the block at the domain of the site that holds them (UAMS-Web/aether-people#503)', function (string $site): void {
    config(['statamic.system.multisite' => true, 'statamic.editions.pro' => true]);
    Site::setSites([
        'default' => ['name' => 'Default', 'locale' => 'en_US', 'url' => 'https://main.example.test/'],
        'health' => ['name' => 'Health', 'locale' => 'en_US', 'url' => 'https://health.example.test/'],
    ]);
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');
    app('statamic.modifiers')->put('sanitize_url', SanitizeUrlStandIn::class);
    groupedPerson('uhura', ['title' => 'Nyota Uhura']);
    Site::setCurrent($site);

    $html = View::file(dirname(__DIR__, 3).'/resources/views/components/_uamsweb_people.antlers.html', [
        'id' => 'page', 'title' => 'A page', 'order_by' => 'title',
        'block' => ['entry_link_query' => true, 'entry_link_url' => 'default', 'entry_link_target' => false],
    ])->render();

    expect($html)->toContain('href="https://main.example.test/people/uhura"');
})->with(['default', 'health']);

it('lists only the included people, without the excluded ones (UAMS-Web/aether-people#517)', function (string $view, array $choice, array $listed): void {
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');
    groupedPerson('nyota-uhura-7-aB3x', ['title' => 'Nyota Uhura']);
    groupedPerson('montgomery-scott-11-Qz9', ['title' => 'Montgomery Scott']);
    // A person created in Statamic, whose ID holds digits that are not a WordPress number
    groupedPerson('11111111-2222-4333-8123-abcdefabcdef', ['title' => 'Pavel Chekov']);
    groupedPerson('mister-spock-13-kkk', ['title' => 'Mister Spock', 'editors_only' => true]);
    // Neither a number of `0` nor an entry that is not a person may narrow the list
    groupedPerson('no-number-0-abc', ['title' => 'Christine Chapel']);
    $other = new Entry;
    $other->collection('people_groups');
    $other->id('bridge-crew-99-zzz');
    $other->slug('bridge-crew');
    $other->saveQuietly();

    $html = View::file(dirname(__DIR__, 3)."/resources/views/{$view}.antlers.html", [
        'id' => 'page', 'title' => 'A page', 'order_by' => 'title', ...mustBeStringKeyed($choice, 'the choice'),
    ])->render();

    foreach (['Uhura', 'Scott', 'Chekov'] as $surname) {
        expect(substr_count($html, $surname) > 0)->toBe(in_array($surname, $listed, true), $surname);
    }

    expect($html)->not->toContain('Spock');
})->with([
    'people block' => ['components/_uamsweb_people'],
    'rich text set' => ['sets/_people'],
])->with([
    'nothing chosen' => [[], ['Uhura', 'Scott', 'Chekov']],
    'the field defaults' => [['id_include' => '0', 'id_exclude' => 0, 'people_include' => []], ['Uhura', 'Scott', 'Chekov']],
    'a picked person' => [['people_include' => ['11111111-2222-4333-8123-abcdefabcdef']], ['Chekov']],
    'imported numbers' => [['id_include' => '7, 11,'], ['Uhura', 'Scott']],
    'a number stored as an integer' => [['id_include' => 11], ['Scott']],
    'picked and numbered together' => [['id_include' => '7', 'people_include' => ['11111111-2222-4333-8123-abcdefabcdef']], ['Uhura', 'Chekov']],
    'a picked person excluded' => [['people_exclude' => ['11111111-2222-4333-8123-abcdefabcdef']], ['Uhura', 'Scott']],
    'a number excluded' => [['id_exclude' => '7'], ['Scott', 'Chekov']],
    'a person picked by ID and excluded by number' => [['people_include' => ['montgomery-scott-11-Qz9'], 'id_exclude' => '11'], []],
    'included and excluded' => [['id_include' => '7,11', 'id_exclude' => '11'], ['Uhura']],
    'every included person excluded' => [['id_include' => '7', 'id_exclude' => '7'], []],
    'a person who no longer exists' => [['people_include' => ['gone'], 'id_include' => '99'], ['Uhura', 'Scott', 'Chekov']],
    'digits of a generated ID' => [['id_include' => '8123'], ['Uhura', 'Scott', 'Chekov']],
    'a hidden person included' => [['id_include' => '7,13'], ['Uhura']],
]);
