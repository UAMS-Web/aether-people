<?php

declare(strict_types=1);

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Assert;
use Statamic\Auth\File\Role as StatamicRole;
use Statamic\Auth\File\User as FileStatamicUser;
use Statamic\Auth\UserGroup as StatamicUserGroup;
use Statamic\Contracts\Auth\RoleRepository as RoleRepositoryContract;
use Statamic\Contracts\Auth\UserGroupRepository as UserGroupRepositoryContract;
use Statamic\Entries\Entry as EntryItem;
use Statamic\Events\RevisionSaving;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry;
use Statamic\Facades\Revision as RevisionFacade;
use Statamic\Facades\Role;
use Statamic\Facades\User;
use Statamic\Facades\UserGroup;
use Statamic\Revisions\Revision;
use Symfony\Component\HttpFoundation\Response;
use UAMSWeb\Aether\People\EditingScope\EnforcePeopleScopeOnWorkingCopy;
use UAMSWeb\Aether\People\EditingScope\PeopleEditingScopeRegistrar;

covers(EnforcePeopleScopeOnWorkingCopy::class, PeopleEditingScopeRegistrar::class);

/**
 * Under revisions, a scoped user's working copy is held to the editing scope
 * (UAMS-Web/aether-people#293).
 *
 * @command vendor/bin/pest tests/Integration/EditingScope/ScopedWorkingCopyTest.php
 */
const WORKING_ORG_IN = 'org-working-cardiology';

const WORKING_ORG_OUT = 'org-working-dermatology';

function workingCopyUser(bool $administrator = false): FileStatamicUser
{
    $role = Role::make('working_editor');
    Assert::assertInstanceOf(StatamicRole::class, $role);
    $role->title('Working editor');
    $role->permissions([
        'access cp',
        'view people entries',
        'edit people entries',
        'view clinical_locations entries',
        'edit clinical_locations entries',
    ]);
    $role->save();

    $user = User::make();
    Assert::assertInstanceOf(FileStatamicUser::class, $user);
    $id = $administrator ? 'working-admin' : 'working-editor';
    $user->id($id);
    $user->email("{$id}@example.test");

    if ($administrator) {
        $user->makeSuper();
    } else {
        $user->assignRole('working_editor');
        $user->addToGroup('working_editors');
    }

    $user->save();

    return $user;
}

/** @param  array<string, mixed>  $data */
function workingCopyEntry(string $collection, string $id, array $data): void
{
    /** @var EntryItem $entry */
    $entry = Entry::make();
    $entry->collection($collection);
    $entry->locale('default');
    $entry->id($id);
    $entry->slug($id);
    $entry->published(true);
    $entry->data(['title' => ucfirst($id), ...$data]);
    $entry->saveQuietly();
}

/**
 * Save an entry through the CP's update endpoint, which writes a working copy under revisions.
 *
 * @param  array<string, mixed>  $data
 * @return TestResponse<Response>
 */
function workingCopySave(string $collection, string $id, array $data): TestResponse
{
    $url = cp_route('collections.entries.update', [$collection, $id]);
    Assert::assertIsString($url);

    return test()->patchJson($url, ['title' => ucfirst($id), 'slug' => $id, ...$data]);
}

/** The stored working copy's value of a field, or false when the entry has no working copy */
function workingCopyValue(string $id, string $field): mixed
{
    $entry = Entry::find($id);
    Assert::assertInstanceOf(EntryItem::class, $entry);

    if (! $entry->hasWorkingCopy()) {
        return false;
    }

    $working = $entry->fromWorkingCopy();
    Assert::assertInstanceOf(EntryItem::class, $working);

    return $working->get($field);
}

beforeEach(function (): void {
    test()->withoutMiddleware(PreventRequestForgery::class);
    test()->withoutVite();

    $directory = storage_path('framework/testing/scoped-working-copy/'.uniqid('', true));
    File::ensureDirectoryExists($directory.'/blueprints');
    $this->workingCopyDirectory = $directory;

    isolateStacheIn($directory.'/stache');
    $this->fakeBlueprintDirectory = $directory.'/blueprints';
    Blueprint::setDirectory($directory.'/blueprints');
    app(RoleRepositoryContract::class)->path($directory.'/roles.yaml');
    app(UserGroupRepositoryContract::class)->path($directory.'/groups.yaml');
    config([
        'statamic.editions.pro' => true,
        'statamic.revisions.enabled' => true,
        'statamic.revisions.path' => $directory.'/revisions',
    ]);

    /** @var StatamicUserGroup $group */
    $group = UserGroup::make();
    $group->handle('working_editors');
    $group->title('Working editors');
    $group->data(['organizations' => [WORKING_ORG_IN]]);
    $group->save();

    $organizations = CollectionFacade::make('organizations');
    $organizations->title('Organizations');
    $organizations->sites(['default']);
    $organizations->save();
    workingCopyEntry('organizations', WORKING_ORG_IN, []);
    workingCopyEntry('organizations', WORKING_ORG_OUT, []);

    $fields = [
        'people' => ['person', ['service_line' => ['type' => 'entries', 'collections' => ['organizations']]]],
        'clinical_locations' => ['location', [
            'phone' => ['type' => 'text'],
            'physician_locations' => ['type' => 'entries', 'collections' => ['people']],
        ]],
    ];

    foreach ($fields as $handle => [$blueprintHandle, $own]) {
        Blueprint::addNamespace("collections.{$handle}", $directory."/blueprints/collections/{$handle}");
        $blueprint = Blueprint::makeFromFields(['title' => ['type' => 'text'], ...$own]);
        $blueprint->setHandle($blueprintHandle);
        $blueprint->setNamespace("collections.{$handle}");
        $blueprint->save();

        $collection = CollectionFacade::make($handle);
        $collection->title(ucfirst($handle));
        $collection->sites(['default']);
        $collection->revisionsEnabled(true);
        $collection->save();
    }

    workingCopyEntry('people', 'uhura', ['service_line' => [WORKING_ORG_IN]]);
    workingCopyEntry('people', 'sulu', ['service_line' => [WORKING_ORG_IN]]);
    workingCopyEntry('people', 'chekov', ['service_line' => [WORKING_ORG_OUT]]);
    workingCopyEntry('clinical_locations', 'main', ['phone' => '501-555-0100', 'physician_locations' => ['uhura', 'chekov']]);
});

afterEach(function (): void {
    File::deleteDirectory($this->workingCopyDirectory);
});

it('refuses a scoped user a working copy that leaves the person out of scope', function (): void {
    test()->actingAs(workingCopyUser());

    workingCopySave('people', 'uhura', ['service_line' => [WORKING_ORG_OUT]])->assertServerError();

    expect(workingCopyValue('uhura', 'service_line'))->toBeFalse();
});

it('stores a scoped user working copy that stays in scope', function (): void {
    test()->actingAs(workingCopyUser());

    workingCopySave('people', 'uhura', ['service_line' => [WORKING_ORG_IN, WORKING_ORG_OUT]])->assertOk();

    expect(workingCopyValue('uhura', 'service_line'))->toBe([WORKING_ORG_IN, WORKING_ORG_OUT]);
});

it('refuses a scoped user a working copy whose publication would change an out-of-scope person', function (): void {
    test()->actingAs(workingCopyUser());

    workingCopySave('clinical_locations', 'main', ['phone' => '501-555-0100', 'physician_locations' => ['uhura']])
        ->assertServerError();

    expect(workingCopyValue('main', 'physician_locations'))->toBeFalse();
});

it('stores a scoped user working copy that keeps an out-of-scope person listed', function (): void {
    test()->actingAs(workingCopyUser());

    workingCopySave('clinical_locations', 'main', ['phone' => '501-555-0199', 'physician_locations' => ['uhura', 'chekov', 'sulu']])
        ->assertOk();

    expect(workingCopyValue('main', 'physician_locations'))->toBe(['uhura', 'chekov', 'sulu']);
});

it('stores any working copy an administrator writes', function (string $collection, string $id, string $field, array $value): void {
    test()->actingAs(workingCopyUser(true));

    workingCopySave($collection, $id, [$field => $value])->assertOk();

    expect(workingCopyValue($id, $field))->toBe($value);
})->with([
    'a person leaving the scope' => ['people', 'uhura', 'service_line', [WORKING_ORG_OUT]],
    'a location dropping a person' => ['clinical_locations', 'main', 'physician_locations', ['uhura']],
]);

it('ignores a revision of an entry that no longer exists', function (): void {
    test()->actingAs(workingCopyUser());

    $revision = RevisionFacade::make();
    Assert::assertInstanceOf(Revision::class, $revision);
    $revision->attributes(['id' => 'gone', 'published' => true, 'slug' => 'gone', 'data' => []]);

    $listener = app(EnforcePeopleScopeOnWorkingCopy::class);

    expect(fn () => $listener->handle(new RevisionSaving($revision)))->not->toThrow(Throwable::class);
});
