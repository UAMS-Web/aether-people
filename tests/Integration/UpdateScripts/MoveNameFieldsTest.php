<?php

declare(strict_types=1);

// cspell:ignore ɪɡˈzæmpəl ˈeɪvi ˈeɪvə

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\PendingCommand;
use PHPUnit\Framework\Assert;
use Statamic\Events\EntrySaved;
use Statamic\Events\EntrySaving;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry;
use Statamic\Facades\Site;
use Statamic\Facades\Stache;
use UAMSWeb\Aether\People\Commands\MoveNameFields;
use UAMSWeb\Aether\People\Support\NameFieldMover;
use UAMSWeb\Aether\People\Support\PeopleCollection;
use UAMSWeb\Aether\People\Support\PersonNameComposite;
use UAMSWeb\Aether\People\UpdateScripts\MoveNameFieldsIntoPersonName;

covers(MoveNameFields::class, MoveNameFieldsIntoPersonName::class, NameFieldMover::class);

/**
 * The move that puts each person's nickname, pronunciation and display format back into their name
 * (UAMS-Web/aether-people#601).
 *
 * @command  vendor/bin/pest tests/Integration/UpdateScripts/MoveNameFieldsTest.php
 */

/**
 * A stored name in the shape the name field writes.
 *
 * @return array<string, mixed>
 */
function moveNamesName(): array
{
    return [
        'first_name' => ['text' => 'Ava', 'phonetic_text' => null],
        'no_middle_name' => true,
        'middle_name' => ['text' => null, 'phonetic_text' => null],
        'no_nickname' => true,
        'nickname' => ['text' => null, 'phonetic_text' => null],
        'last_name' => ['text' => 'Example', 'phonetic_text' => null],
        'no_generational_suffix' => true,
        'generational_suffix' => null,
        'display_format' => null,
    ];
}

/**
 * Persist an entry without events.
 *
 * @param  array<string, mixed>  $data
 */
function moveNamesPerson(string $collection, string $id, array $data): void
{
    /** @var Statamic\Entries\Entry $entry */
    $entry = Entry::make();
    $entry->collection($collection);
    $entry->id($id);
    $entry->slug($id);
    $entry->published(true);
    $entry->data($data);
    $entry->saveQuietly();
}

/**
 * The stored data of an entry, read back from the repository.
 *
 * @return array<array-key, mixed>
 */
function moveNamesData(string $id): array
{
    // Read the file, not the instance the Stache kept in memory
    Stache::clear();

    $entry = Entry::find($id);
    Assert::assertInstanceOf(Statamic\Entries\Entry::class, $entry);

    /** @var Collection<array-key, mixed> $data */
    $data = $entry->data();

    return $data->except('blueprint')->all();
}

/**
 * Run the update script as `updates:run` does.
 */
function moveNamesRun(): void
{
    new MoveNameFieldsIntoPersonName('uams-web/aether-people')->update();
}

/**
 * Start the command with its options.
 *
 * @param  array<string, mixed>  $options
 */
function moveNamesCommand(array $options = []): PendingCommand
{
    $command = test()->artisan('people:move-name-fields', $options);
    Assert::assertInstanceOf(PendingCommand::class, $command);

    return $command;
}

beforeEach(function (): void {
    isolateStacheAndBlueprintsIn('move-name-fields');

    /** @var Collection<string, Statamic\Sites\Site> $allSites */
    $allSites = Site::all();
    $siteHandles = $allSites->map(fn ($site) => $site->handle())->values()->all();

    foreach ([PeopleCollection::handle(), 'organizations'] as $handle) {
        $collection = CollectionFacade::make($handle);
        $collection->title(ucfirst($handle));
        $collection->sites($siteHandles);
        $collection->save();
    }

    $this->moveNamesFull = [
        'person_name' => moveNamesName(),
        'nickname' => ['text' => 'Vee', 'phonetic_text' => 'ˈeɪvi'],
        'name_pronunciation' => ['first_name' => 'ˈeɪvə', 'last_name' => 'ɪɡˈzæmpəl'],
        'name_display_format' => 'full_first_only_nickname@ns',
    ];
});

it('folds the three fields into the name, and prints the same name as before', function (): void {
    $people = PeopleCollection::handle();
    moveNamesPerson($people, 'all', ['bio' => 'Kept', ...$this->moveNamesFull]);
    moveNamesPerson($people, 'format-only', ['person_name' => moveNamesName(), 'name_display_format' => 'full_first_only@ns']);
    moveNamesPerson($people, 'none', ['person_name' => moveNamesName()]);

    $before = [
        'all' => PersonNameComposite::fromData(moveNamesData('all')),
        'format-only' => PersonNameComposite::fromData(moveNamesData('format-only')),
        'none' => PersonNameComposite::fromData(moveNamesData('none')),
    ];

    moveNamesRun();

    $all = moveNamesData('all');
    $name = $all['person_name'] ?? null;
    Assert::assertIsArray($name);

    expect($all)->not->toHaveKeys(['nickname', 'name_pronunciation', 'name_display_format'])
        ->and($all['bio'])->toBe('Kept')
        ->and($name['nickname'])->toBe(['text' => 'Vee', 'phonetic_text' => 'ˈeɪvi'])
        ->and($name['first_name'])->toBe(['text' => 'Ava', 'phonetic_text' => 'ˈeɪvə'])
        ->and($name['display_format'])->toBe('full_first_only_nickname@ns')
        ->and(PersonNameComposite::fromData(moveNamesData('all')))->toBe($before['all'])
        ->and(PersonNameComposite::fromData(moveNamesData('format-only')))->toBe($before['format-only'])
        ->and(moveNamesData('format-only'))->not->toHaveKey('name_display_format')
        ->and(PersonNameComposite::fromData(moveNamesData('none')))->toBe($before['none']);
});

it('leaves a person with none of the three fields exactly as stored', function (): void {
    moveNamesPerson(PeopleCollection::handle(), 'none', ['person_name' => moveNamesName(), 'bio' => 'Untouched']);
    $before = moveNamesData('none');

    moveNamesRun();

    expect(moveNamesData('none'))->toBe($before);
});

it('leaves a person with no name alone, and reports it', function (): void {
    moveNamesPerson(PeopleCollection::handle(), 'nameless', ['nickname' => ['text' => 'Vee']]);

    $result = (new NameFieldMover)->move(false);

    expect($result)->toBe(['moved' => [], 'unmoved' => ['nameless']])
        ->and(moveNamesData('nameless'))->toBe(['nickname' => ['text' => 'Vee']]);
});

it('goes on to the people after one it cannot move', function (): void {
    $people = PeopleCollection::handle();
    moveNamesPerson($people, 'a-none', ['person_name' => moveNamesName()]);
    moveNamesPerson($people, 'b-nameless', ['nickname' => ['text' => 'Vee']]);
    moveNamesPerson($people, 'c-all', $this->moveNamesFull);

    $result = (new NameFieldMover)->move(false);

    expect($result)->toBe(['moved' => ['c-all'], 'unmoved' => ['b-nameless']])
        ->and(moveNamesData('c-all'))->not->toHaveKey('nickname');
});

it('leaves an entry in another collection as it is', function (): void {
    moveNamesPerson('organizations', 'unit', ['person_name' => moveNamesName(), 'nickname' => ['text' => 'Unit']]);

    $result = (new NameFieldMover)->move(false);

    expect($result)->toBe(['moved' => [], 'unmoved' => []])
        ->and(moveNamesData('unit'))->toHaveKey('nickname');
});

it('changes nothing on a second run', function (): void {
    moveNamesPerson(PeopleCollection::handle(), 'all', $this->moveNamesFull);

    moveNamesRun();
    $first = moveNamesData('all');
    $second = (new NameFieldMover)->move(false);

    expect($second)->toBe(['moved' => [], 'unmoved' => []])
        ->and(moveNamesData('all'))->toBe($first);
});

it('saves without events, so no listener refreshes anything', function (): void {
    moveNamesPerson(PeopleCollection::handle(), 'all', $this->moveNamesFull);

    Event::fake([EntrySaving::class, EntrySaved::class]);

    moveNamesRun();

    Event::assertNotDispatched(EntrySaving::class);
    Event::assertNotDispatched(EntrySaved::class);
});

it('lists what it would move under --dry-run and writes nothing', function (): void {
    moveNamesPerson(PeopleCollection::handle(), 'all', $this->moveNamesFull);
    moveNamesPerson(PeopleCollection::handle(), 'also', $this->moveNamesFull);
    moveNamesPerson(PeopleCollection::handle(), 'none', ['person_name' => moveNamesName()]);
    moveNamesPerson(PeopleCollection::handle(), 'nameless', ['nickname' => ['text' => 'Vee']]);
    $before = moveNamesData('all');

    moveNamesCommand(['--dry-run' => true])
        ->expectsOutputToContain('Would move: all')
        ->expectsOutputToContain('Would move: also')
        ->expectsOutputToContain('Has no name to move its fields into, left as it is: nameless')
        ->expectsOutputToContain('Would move 2 people; 1 left as they are.')
        ->assertSuccessful();

    expect(moveNamesData('all'))->toBe($before);
});

it('moves the fields and says how many people changed', function (): void {
    moveNamesPerson(PeopleCollection::handle(), 'a', $this->moveNamesFull);
    moveNamesPerson(PeopleCollection::handle(), 'b', $this->moveNamesFull);

    moveNamesCommand()
        ->expectsOutputToContain('Moved 2 people; 0 left as they are.')
        ->assertSuccessful();

    expect(moveNamesData('a'))->not->toHaveKey('nickname')
        ->and(moveNamesData('b'))->not->toHaveKey('name_display_format');

    moveNamesCommand()->expectsOutputToContain('Moved 0 people; 0 left as they are.')->assertSuccessful();
});

it('always runs on an update, since it finds its own work', function (): void {
    expect(new MoveNameFieldsIntoPersonName('uams-web/aether-people')->shouldUpdate('1.0.0', '0.9.0'))->toBeTrue();
});
