<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Testing\PendingCommand;
use PHPUnit\Framework\Assert;
use Statamic\Auth\File\User as FileStatamicUser;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry;
use Statamic\Facades\User;
use UAMSWeb\Aether\People\Commands\MarkNotDuplicates;
use UAMSWeb\Aether\People\Duplicates\NotDuplicateMarks;

covers(MarkNotDuplicates::class, NotDuplicateMarks::class);

/**
 * The command that marks groups of people as different people from a file (UAMS-Web/aether-people#548).
 *
 * @command  vendor/bin/pest tests/Integration/Duplicates/MarkNotDuplicatesCommandTest.php
 */

/**
 * Persist a made-up person, bypassing save listeners.
 */
function markCommandPerson(string $id): void
{
    /** @var Statamic\Entries\Entry $entry */
    $entry = Entry::make();
    $entry->collection('people');
    $entry->id($id);
    $entry->slug($id);
    $entry->published(true);
    $entry->data(['title' => ucfirst($id)]);
    $entry->saveQuietly();
}

/**
 * A file holding the lines, in a directory of its own.
 *
 * @param  list<string>  $lines
 */
function markCommandFile(array $lines): string
{
    $directory = storage_path('framework/testing/mark-not-duplicates/'.uniqid('', true));
    File::ensureDirectoryExists($directory);

    $path = $directory.'/groups.txt';
    File::put($path, implode("\n", $lines)."\n");

    return $path;
}

/**
 * The marked pairs as sorted id pairs.
 *
 * @return list<array{string, string}>
 */
function markCommandPairs(): array
{
    $pairs = array_map(static fn (array $pair): array => [$pair['a'], $pair['b']], (new NotDuplicateMarks)->all());
    sort($pairs);

    return $pairs;
}

beforeEach(function (): void {
    isolateStacheAndBlueprintsIn('mark-not-duplicates');

    $collection = CollectionFacade::make('people');
    $collection->title('People');
    $collection->routes('/people/{slug}');
    $collection->save();

    foreach (['a', 'b', 'c', 'd'] as $id) {
        markCommandPerson($id);
    }
});

it('marks every pair among each group, skipping blank lines and comments', function (): void {
    $file = markCommandFile(['# groups from the review', '', 'a, b, c', 'c d']);

    mustBe(PendingCommand::class, $this->artisan('people:mark-not-duplicates', ['file' => $file]), 'the command')
        ->expectsOutput('Marked 4 pair(s); 0 already marked; 0 id(s) not a person.')
        ->assertSuccessful();

    expect(markCommandPairs())->toBe([['a', 'b'], ['a', 'c'], ['b', 'c'], ['c', 'd']]);
});

it('marks nothing twice, and says how many were marked already', function (): void {
    $file = markCommandFile(['a b c']);

    mustBe(PendingCommand::class, $this->artisan('people:mark-not-duplicates', ['file' => $file]), 'the command')->assertSuccessful();

    $at = (new NotDuplicateMarks)->all()[0]['at'];
    $this->travel(1)->hours();

    mustBe(PendingCommand::class, $this->artisan('people:mark-not-duplicates', ['file' => markCommandFile(['a b', 'b c d'])]), 'the command')
        ->expectsOutput('Marked 2 pair(s); 2 already marked; 0 id(s) not a person.')
        ->assertSuccessful();

    expect(markCommandPairs())->toBe([['a', 'b'], ['a', 'c'], ['b', 'c'], ['b', 'd'], ['c', 'd']])
        ->and((new NotDuplicateMarks)->all()[0]['at'])->toBe($at);
});

it('reports an id that is not a person, marks the rest of its group and fails', function (): void {
    $file = markCommandFile(['a, nobody, b']);

    mustBe(PendingCommand::class, $this->artisan('people:mark-not-duplicates', ['file' => $file]), 'the command')
        ->expectsOutput('Line 1: "nobody" is not a person, so it is skipped.')
        ->expectsOutput('Marked 1 pair(s); 0 already marked; 1 id(s) not a person.')
        ->assertFailed();

    expect(markCommandPairs())->toBe([['a', 'b']]);
});

it('writes nothing under a dry run', function (): void {
    $file = markCommandFile(['a b c']);

    mustBe(PendingCommand::class, $this->artisan('people:mark-not-duplicates', ['file' => $file, '--dry-run' => true]), 'the command')
        ->expectsOutput('Would mark 3 pair(s); 0 already marked; 0 id(s) not a person.')
        ->assertSuccessful();

    expect(markCommandPairs())->toBe([]);
});

it('counts a repeated id in a group once', function (): void {
    mustBe(PendingCommand::class, $this->artisan('people:mark-not-duplicates', ['file' => markCommandFile(['a a b'])]), 'the command')
        ->expectsOutput('Marked 1 pair(s); 0 already marked; 0 id(s) not a person.')
        ->assertSuccessful();

    expect(markCommandPairs())->toBe([['a', 'b']]);
});

it('records the user named with --by, by id or by email', function (): void {
    $user = User::make();
    Assert::assertInstanceOf(FileStatamicUser::class, $user);
    $user->id('user-1');
    $user->email('marker@example.test');
    $user->save();

    mustBe(PendingCommand::class, $this->artisan('people:mark-not-duplicates', ['file' => markCommandFile(['a b']), '--by' => 'marker@example.test']), 'the command')->assertSuccessful();
    mustBe(PendingCommand::class, $this->artisan('people:mark-not-duplicates', ['file' => markCommandFile(['c d']), '--by' => 'user-1']), 'the command')->assertSuccessful();

    expect(array_column((new NotDuplicateMarks)->all(), 'by'))->toBe(['user-1', 'user-1']);
});

it('refuses a user that does not exist, and a file that cannot be read, writing nothing', function (): void {
    mustBe(PendingCommand::class, $this->artisan('people:mark-not-duplicates', ['file' => markCommandFile(['a b']), '--by' => 'nobody@example.test']), 'the command')
        ->expectsOutput('No user has the id or email "nobody@example.test".')
        ->assertFailed();

    $missing = storage_path('framework/testing/mark-not-duplicates/'.uniqid('', true).'/missing.txt');

    mustBe(PendingCommand::class, $this->artisan('people:mark-not-duplicates', ['file' => $missing]), 'the command')
        ->expectsOutput('The file "'.$missing.'" cannot be read.')
        ->assertFailed();

    expect(markCommandPairs())->toBe([]);
});

it('reads a line with spaces around it, an indented comment, and separators at its ends', function (): void {
    $file = markCommandFile(['   # an indented note', '  a b  ', ',c,d,']);

    mustBe(PendingCommand::class, $this->artisan('people:mark-not-duplicates', ['file' => $file]), 'the command')
        ->expectsOutput('Marked 2 pair(s); 0 already marked; 0 id(s) not a person.')
        ->assertSuccessful();

    expect(markCommandPairs())->toBe([['a', 'b'], ['c', 'd']]);
});

it('marks without a user when --by is empty', function (): void {
    mustBe(PendingCommand::class, $this->artisan('people:mark-not-duplicates', ['file' => markCommandFile(['a b']), '--by' => '']), 'the command')
        ->expectsOutput('Marked 1 pair(s); 0 already marked; 0 id(s) not a person.')
        ->assertSuccessful();

    expect(array_column((new NotDuplicateMarks)->all(), 'by'))->toBe([null]);
});
