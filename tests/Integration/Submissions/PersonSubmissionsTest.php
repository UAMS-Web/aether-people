<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Sleep;
use Statamic\Auth\File\User as FileStatamicUser;
use Statamic\Entries\Entry as EntryItem;
use Statamic\Events\RevisionSaving;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\User;
use Statamic\Revisions\Revision;
use UAMSWeb\Aether\People\Submissions\ForgetFinishedSubmissions;
use UAMSWeb\Aether\People\Submissions\PersonSubmission;
use UAMSWeb\Aether\People\Submissions\PersonSubmissions;
use UAMSWeb\Aether\People\Submissions\PersonSubmissionStore;

covers(ForgetFinishedSubmissions::class, PersonSubmission::class, PersonSubmissions::class, PersonSubmissionStore::class);

/**
 * A person's changes to their own entry wait in a working copy, or beside the entry while that is not
 * possible (UAMS-Web/uams-statamic#283, decided on UAMS-Web/uams-statamic-archive#3127).
 *
 * @command vendor/bin/pest tests/Integration/Submissions/PersonSubmissionsTest.php
 */
beforeEach(function (): void {
    $directory = isolateStacheAndBlueprintsIn('person-submissions');
    $this->submissionDirectory = $directory;

    // A mutant that drops the directory from a path would write a relative file; run from the test's own
    // directory so that file lands there and not in the working tree
    $this->workingDirectory = mustBeString(getcwd(), 'the working directory');
    chdir($directory);

    config([
        'statamic.editions.pro' => true,
        'statamic.revisions.enabled' => true,
    ]);
    app()->instance(PersonSubmissionStore::class, new PersonSubmissionStore($directory.'/submissions'));

    foreach (['people', 'people_aboard'] as $handle) {
        Blueprint::addNamespace("collections.{$handle}", "{$directory}/blueprints/collections/{$handle}");
        $blueprint = Blueprint::makeFromFields(['title' => ['type' => 'text'], 'bio' => ['type' => 'text']]);
        $blueprint->setHandle('entry');
        $blueprint->setNamespace("collections.{$handle}");
        $blueprint->save();

        $collection = Collection::make($handle);
        $collection->sites(['default']);
        $collection->revisionsEnabled(true);
        $collection->save();
    }
});

afterEach(function (): void {
    chdir(mustBeString($this->workingDirectory, 'the saved working directory'));
    File::deleteDirectory(mustBeString($this->submissionDirectory, 'the test directory'));
});

/**
 * Save an entry and read it back.
 *
 * @param  array<string, mixed>  $data
 */
function submissionEntry(string $id, bool $published = true, array $data = [], string $collection = 'people'): EntryItem
{
    /** @var EntryItem $entry */
    $entry = Entry::make();
    $entry->collection($collection);
    $entry->locale('default');
    $entry->id($id);
    $entry->slug($id);
    $entry->published($published);
    $entry->data(['title' => ucfirst($id), 'bio' => 'Stored bio', 'uams_worker_subtype' => 'employee', ...$data]);
    $entry->saveQuietly();

    return submissionFind($id);
}

/**
 * A fresh read of an entry.
 */
function submissionFind(string $id): EntryItem
{
    return mustBe(EntryItem::class, Entry::find($id), "the entry {$id}");
}

/**
 * The data in an entry's working copy, or null when it has none.
 *
 * @return array<string, mixed>|null
 */
function submissionWorkingData(string $id): ?array
{
    $copy = submissionWorkingCopy($id);

    return $copy instanceof Revision ? mustBeStringKeyed($copy->attribute('data'), 'the working copy data') : null;
}

/**
 * An entry's working copy, or null when it has none.
 */
function submissionWorkingCopy(string $id): ?Revision
{
    $copy = submissionFind($id)->workingCopy();

    return $copy === null ? null : mustBe(Revision::class, $copy, 'the working copy');
}

/**
 * A stored user with no role and no group.
 */
function submissionUser(string $id): FileStatamicUser
{
    $user = mustBe(FileStatamicUser::class, User::make(), 'the user');
    $user->id($id);
    $user->email($id.'@example.test');
    $user->save();

    return $user;
}

function submissionService(): PersonSubmissions
{
    return mustBe(PersonSubmissions::class, app(PersonSubmissions::class), 'the service');
}

/**
 * An entry's stored submissions.
 *
 * @return list<PersonSubmission>
 */
function submissionStored(string $id): array
{
    return mustBe(PersonSubmissionStore::class, app(PersonSubmissionStore::class), 'the store')->forEntry($id);
}

it('saves a submission as a working copy and leaves the published entry as it was', function (): void {
    $this->freezeSecond();
    $entry = submissionEntry('nyota');
    // Statamic names only a user who exists on a working copy it reads back
    submissionUser('user-nyota');

    $submission = submissionService()->submit($entry, ['bio' => 'Sent bio', 'nickname' => 'Ny'], 'user-nyota');

    expect($submission->held)->toBeFalse()
        ->and(submissionWorkingData('nyota'))->toBe([
            'title' => 'Nyota',
            'bio' => 'Sent bio',
            'uams_worker_subtype' => 'employee',
            'nickname' => 'Ny',
        ])
        ->and(submissionFind('nyota')->get('bio'))->toBe('Stored bio')
        ->and(submissionFind('nyota')->get('nickname'))->toBeNull()
        ->and(submissionFind('nyota')->published())->toBeTrue()
        ->and(submissionWorkingCopy('nyota')?->fileData())->toMatchArray(['user' => 'user-nyota'])
        // Kept until the working copy is published or discarded, since restoring an old revision writes over it
        ->and(submissionStored('nyota'))->toEqual([
            new PersonSubmission($submission->id, 'nyota', 'user-nyota', now()->toIso8601String(), false, ['bio' => 'Sent bio', 'nickname' => 'Ny']),
        ]);
});

it('holds a submission while a working copy is open, and leaves that copy as it was', function (): void {
    $entry = submissionEntry('nyota');
    submissionService()->submit($entry, ['bio' => 'First bio']);

    $second = submissionService()->submit($entry, ['bio' => 'Second bio'], 'user-nyota');
    $third = submissionService()->submit($entry, ['nickname' => 'Ny']);

    expect($second->held)->toBeTrue()
        ->and(submissionWorkingData('nyota'))->toMatchArray(['bio' => 'First bio'])->not->toHaveKey('nickname')
        ->and(submissionStored('nyota'))->toHaveCount(3)
        ->and(array_slice(submissionStored('nyota'), 1))->toEqual([$second, $third])
        ->and($second->values)->toBe(['bio' => 'Second bio'])
        // No sender was given, which is stored as the empty string
        ->and($third->by)->toBe('');
});

it('holds a submission to an entry whose working copy would be lost or never seen', function (bool $published, bool $revisions): void {
    config(['statamic.revisions.enabled' => $revisions]);
    $entry = submissionEntry('nyota', $published);

    expect(submissionService()->submit($entry, ['bio' => 'Sent bio'])->held)->toBeTrue()
        ->and(submissionWorkingData('nyota'))->toBeNull()
        ->and(submissionFind('nyota')->get('bio'))->toBe('Stored bio');
})->with([
    'an unpublished entry' => [false, true],
    'revisions switched off' => [true, false],
]);

it('holds a submission whose working copy a listener refuses', function (): void {
    $entry = submissionEntry('nyota');
    Event::listen(RevisionSaving::class, static fn (): bool => false);

    expect(submissionService()->submit($entry, ['bio' => 'Sent bio'])->held)->toBeTrue()
        ->and(submissionWorkingData('nyota'))->toBeNull();
});

it('holds a submission by a signed-in person who edits for no organization', function (): void {
    $entry = submissionEntry('nyota');
    test()->actingAs(submissionUser('user-nyota'));

    $submission = submissionService()->submit($entry, ['bio' => 'Sent bio'], 'user-nyota');

    expect($submission->held)->toBeTrue()
        ->and($submission->values)->toBe(['bio' => 'Sent bio'])
        ->and(submissionStored('nyota'))->toEqual([$submission])
        ->and(submissionWorkingData('nyota'))->toBeNull();
});

it('holds a submission that waits too long for another one', function (): void {
    $entry = submissionEntry('nyota');
    Sleep::fake(syncWithCarbon: true);
    $other = Cache::lock('aether-people:submissions:nyota', 3600);
    $other->get();

    $submission = submissionService()->submit($entry, ['bio' => 'Sent bio']);

    expect($submission->held)->toBeTrue()
        ->and(submissionStored('nyota'))->toEqual([$submission])
        ->and(submissionWorkingData('nyota'))->toBeNull();

    // Once the other one is done, the same submission goes in
    $other->release();
    expect(submissionService()->bringIn($entry, $submission->id))->toBeTrue();
});

it('keeps a submission when saving its working copy fails', function (): void {
    $entry = submissionEntry('nyota');
    Event::listen(RevisionSaving::class, static fn (): never => throw new RuntimeException('The disk is full.'));

    expect(fn (): PersonSubmission => submissionService()->submit($entry, ['bio' => 'Sent bio']))->toThrow(RuntimeException::class, 'The disk is full.')
        ->and(submissionStored('nyota'))->toHaveCount(1)
        ->and(submissionStored('nyota')[0]->held)->toBeTrue()
        ->and(submissionStored('nyota')[0]->values)->toBe(['bio' => 'Sent bio']);
});

it('builds the working copy on the entry as it is stored now', function (): void {
    $stale = clone submissionEntry('nyota');
    submissionEntry('nyota', data: ['bio' => 'Newer bio']);

    submissionService()->submit($stale, ['nickname' => 'Ny']);
    expect(submissionWorkingData('nyota'))->toMatchArray(['bio' => 'Newer bio', 'nickname' => 'Ny']);
});

it('holds a submission to an entry deleted meanwhile', function (): void {
    $stale = clone submissionEntry('nyota');
    submissionFind('nyota')->delete();

    expect(submissionService()->submit($stale, ['bio' => 'Sent bio'])->held)->toBeTrue();
});

it('keeps the Workday-managed fields as stored, with nobody signed in', function (): void {
    $entry = submissionEntry('nyota', data: ['trainee_type' => 'resident', 'workday_supplied' => ['trainee_type']]);

    submissionService()->submit($entry, [
        'bio' => 'Sent bio',
        'uams_worker_subtype' => 'contingent_worker',
        'uams_employee_subtype' => 'temporary',
        'trainee_type' => 'none',
        'workday_supplied' => [],
    ]);

    expect(submissionWorkingData('nyota'))
        ->toMatchArray(['bio' => 'Sent bio', 'uams_worker_subtype' => 'employee', 'trainee_type' => 'resident', 'workday_supplied' => ['trainee_type']])
        ->not->toHaveKey('uams_employee_subtype');
});

it('brings a held submission in once the open working copy is gone', function (string $end): void {
    $entry = submissionEntry('nyota');
    submissionService()->submit($entry, ['bio' => 'First bio', 'nickname' => 'Ny']);
    $held = submissionService()->submit($entry, ['bio' => 'Second bio'], 'user-nyota');

    // Not while the first one is open
    expect(submissionService()->bringIn($entry, $held->id))->toBeFalse()
        ->and(submissionWorkingData('nyota'))->toMatchArray(['bio' => 'First bio'])
        ->and(submissionStored('nyota')[1])->toEqual($held);

    $end === 'published' ? $entry->publishWorkingCopy() : $entry->deleteWorkingCopy();

    // The first is finished, and the held one still waits
    expect(submissionStored('nyota'))->toEqual([$held]);

    expect(submissionService()->bringIn(submissionFind('nyota'), $held->id))->toBeTrue()
        ->and(submissionWorkingData('nyota'))->toMatchArray(['bio' => 'Second bio'])
        ->and(submissionWorkingData('nyota')['nickname'] ?? null)->toBe($end === 'published' ? 'Ny' : null)
        ->and(submissionStored('nyota'))->toEqual([$held->placed()]);
})->with(['published', 'discarded']);

it('refuses to bring in a submission the entry does not hold', function (): void {
    $entry = submissionEntry('nyota');
    $placed = submissionService()->submit($entry, ['bio' => 'Sent bio']);

    expect(fn (): bool => submissionService()->bringIn($entry, $placed->id))->toThrow(InvalidArgumentException::class, 'No held submission')
        ->and(fn (): bool => submissionService()->bringIn($entry, 'unknown'))->toThrow(InvalidArgumentException::class, 'No held submission');
});

it("drops an entry's submissions with the entry, and no other entry's", function (): void {
    $nyota = submissionEntry('nyota');
    $hikaru = submissionEntry('hikaru', published: false);
    submissionService()->submit($nyota, ['bio' => 'First bio']);
    submissionService()->submit($nyota, ['bio' => 'Second bio']);
    submissionService()->submit($hikaru, ['bio' => 'Sent bio']);

    $nyota->delete();

    expect(submissionStored('nyota'))->toBe([])
        ->and(File::exists(mustBeString($this->submissionDirectory, 'the test directory').'/submissions/nyota'))->toBeFalse()
        ->and(submissionStored('hikaru'))->toHaveCount(1);
});

it("leaves submissions alone when a kept revision, or another collection's item, is deleted", function (): void {
    // The same id in another collection stands for any working copy or entry that is not a person's.
    // Its handle starts with `people`, so matching only the start of the handle is not enough.
    $store = mustBe(PersonSubmissionStore::class, app(PersonSubmissionStore::class), 'the store');
    $ship = submissionEntry('enterprise', collection: 'people_aboard');
    $placed = new PersonSubmission('01', 'enterprise', '', '2266-01-01T00:00:00+00:00', false, []);
    $store->put($placed);

    mustBe(Revision::class, $ship->makeWorkingCopy(), 'a working copy')->save();
    $ship->deleteWorkingCopy();
    $ship->delete();

    expect(submissionStored('enterprise'))->toEqual([$placed]);

    $entry = submissionEntry('nyota');
    submissionService()->submit($entry, ['bio' => 'Sent bio']);
    $revision = mustBe(Revision::class, $entry->makeRevision(), 'a revision');
    $revision->action('publish');
    $revision->save();
    $revision->delete();

    expect(submissionStored('nyota'))->toHaveCount(1);
});

it('stores under the default directory when none is given', function (): void {
    $store = new PersonSubmissionStore;
    $directory = storage_path('statamic/aether-people/submissions/submission-default-path');

    try {
        $store->put(new PersonSubmission('01', 'submission-default-path', '', '2266-01-01T00:00:00+00:00', true, ['bio' => 'Sent bio']));

        expect(File::exists($directory.'/01.json'))->toBeTrue();
    } finally {
        File::deleteDirectory($directory);
    }
});

it('refuses an id that could name a file elsewhere', function (string $id): void {
    $store = mustBe(PersonSubmissionStore::class, app(PersonSubmissionStore::class), 'the store');

    expect(fn (): array => $store->forEntry($id))->toThrow(InvalidArgumentException::class, 'plain token')
        ->and(function () use ($store, $id): void {
            $store->put(new PersonSubmission($id, 'nyota', '', '', true, []));
        })->toThrow(InvalidArgumentException::class, 'plain token');
})->with(['', '..', '../nyota', 'nyota/01', "nyota\n", 'nyota.json']);

it('leaves out and logs a damaged file, which stops neither the others nor publishing', function (): void {
    Exceptions::fake();
    $directory = mustBeString($this->submissionDirectory, 'the test directory').'/submissions/nyota';
    File::ensureDirectoryExists($directory);
    File::put($directory.'/01.json', '{');

    $entry = submissionEntry('nyota');
    submissionService()->submit($entry, ['bio' => 'Sent bio']);
    $held = submissionService()->submit($entry, ['bio' => 'Second bio']);

    $entry->publishWorkingCopy();

    expect(submissionStored('nyota'))->toEqual([$held])
        ->and(File::exists($directory.'/01.json'))->toBeTrue()
        ->and(submissionService()->bringIn(submissionFind('nyota'), $held->id))->toBeTrue()
        // Asked for by its id, it is an error and not an unknown submission
        ->and(fn (): bool => submissionService()->bringIn(submissionFind('nyota'), '01'))->toThrow(JsonException::class);

    Exceptions::assertReported(fn (RuntimeException $exception): bool => str_contains($exception->getMessage(), '01.json cannot be read')
        && $exception->getPrevious() instanceof JsonException);
});
