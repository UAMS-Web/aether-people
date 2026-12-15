<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Assert;
use Statamic\Auth\File\Role as StatamicRole;
use Statamic\Auth\File\User as FileStatamicUser;
use Statamic\Auth\UserGroup as StatamicUserGroup;
use Statamic\Contracts\Auth\RoleRepository as RoleRepositoryContract;
use Statamic\Contracts\Auth\UserGroupRepository as UserGroupRepositoryContract;
use Statamic\Entries\Entry as EntryItem;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry;
use Statamic\Facades\Role;
use Statamic\Facades\User;
use Statamic\Facades\UserGroup;
use Statamic\Policies\EntryPolicy;
use UAMSWeb\Aether\People\EditingScope\EditingScope;
use UAMSWeb\Aether\People\EditingScope\EditingScopeRegistry;
use UAMSWeb\Aether\People\Policies\ScopedEntryPolicy;
use UAMSWeb\Aether\People\ServiceProvider;

covers(EditingScope::class, EditingScopeRegistry::class, ScopedEntryPolicy::class);

/**
 * A collection another add-on registers with the editing scope (UAMS-Web/aether-people#285): `clinics`
 * names the field that links it to an organization, `handouts` is never registered.
 *
 * @command vendor/bin/pest tests/Integration/EditingScope/RegisteredCollectionScopeTest.php
 */

/**
 * A user holding every entry permission of both collections.
 *
 * @param  list<string>  $extraPermissions
 */
function registeredScopeUser(string $name, array $extraPermissions = []): FileStatamicUser
{
    $permissions = ['access cp', ...$extraPermissions];

    foreach (['clinics', 'handouts'] as $collection) {
        foreach (['view', 'edit', 'create', 'delete', 'publish'] as $verb) {
            $permissions[] = "{$verb} {$collection} entries";
        }
    }

    $role = Role::make($name.'_role');
    Assert::assertInstanceOf(StatamicRole::class, $role);
    $role->title($name);
    $role->permissions($permissions);
    $role->save();

    $user = User::make();
    Assert::assertInstanceOf(FileStatamicUser::class, $user);
    $user->id($name);
    $user->email($name.'@example.test');
    $user->assignRole($name.'_role');
    $user->addToGroup('cardiology_editors');
    $user->save();

    return $user;
}

/**
 * Persist an entry.
 *
 * @param  array<string, mixed>  $data
 */
function registeredScopeEntry(string $collection, string $id, array $data = []): EntryItem
{
    /** @var EntryItem $entry */
    $entry = Entry::make();
    $entry->collection($collection);
    $entry->locale('default');
    $entry->id($id);
    $entry->slug($id);
    $entry->data(['title' => ucfirst($id), ...$data]);
    $entry->saveQuietly();

    return $entry;
}

/**
 * The ids the CP listing of a collection returns.
 *
 * @return list<string>
 */
function registeredScopeListedIds(string $collection, string $query = ''): array
{
    $url = cp_route('collections.entries.index', [$collection]);
    Assert::assertIsString($url);

    /** @var list<array{id: string}> $rows */
    $rows = test()->getJson($url.$query)->assertOk()->json('data');

    $ids = array_map(fn (array $row): string => $row['id'], $rows);
    sort($ids);

    return $ids;
}

/**
 * Whether the entry policy allows each action, keyed by action.
 *
 * @return array<string, bool>
 */
function registeredScopeAbilities(FileStatamicUser $user, EntryItem $entry): array
{
    $policy = app(EntryPolicy::class);
    $abilities = [];

    foreach (['view', 'edit', 'delete', 'publish'] as $action) {
        $abilities[$action] = (bool) $policy->{$action}($user, $entry);
    }

    return $abilities;
}

beforeEach(function (): void {
    test()->withoutMiddleware(PreventRequestForgery::class);
    test()->withoutVite();
    config(['statamic.editions.pro' => true]);

    $directory = storage_path('framework/testing/registered-scope/'.uniqid('', true));
    File::ensureDirectoryExists($directory.'/blueprints');
    $this->registeredScopeDirectory = $directory;

    isolateStacheIn($directory.'/stache');
    $this->fakeBlueprintDirectory = $directory.'/blueprints';
    Blueprint::setDirectory($directory.'/blueprints');

    app(RoleRepositoryContract::class)->path($directory.'/roles.yaml');
    app(UserGroupRepositoryContract::class)->path($directory.'/groups.yaml');

    /** @var StatamicUserGroup $group */
    $group = UserGroup::make();
    $group->handle('cardiology_editors');
    $group->title('Cardiology editors');
    $group->data(['organizations' => ['org-cardiology']]);
    $group->save();

    config([
        'statamic.search.indexes.registered_scope_test' => [
            'driver' => 'local',
            'searchables' => ['collection:clinics'],
            'fields' => ['title'],
        ],
        'statamic.search.drivers.local.path' => $directory.'/search',
    ]);

    foreach (['organizations', 'clinics', 'handouts'] as $handle) {
        $collection = CollectionFacade::make($handle);
        $collection->title(ucfirst($handle));
        $collection->sites(['default']);

        if ($handle === 'clinics') {
            $collection->searchIndex('registered_scope_test');
        }

        $collection->save();
    }

    $organizationsField = ['type' => 'entries', 'collections' => ['organizations']];

    foreach (['clinics' => 'clinic', 'handouts' => 'handout'] as $collection => $handle) {
        Blueprint::addNamespace("collections.{$collection}", $directory."/blueprints/collections/{$collection}");
        $blueprint = Blueprint::makeFromFields([
            'title' => ['type' => 'text'],
            'owner' => $organizationsField,
            'partner' => $organizationsField,
        ]);
        $blueprint->setHandle($handle);
        $blueprint->setNamespace("collections.{$collection}");
        $blueprint->save();
    }

    foreach (['org-cardiology', 'org-dermatology'] as $id) {
        registeredScopeEntry('organizations', $id);
    }

    app(EditingScopeRegistry::class)->register('clinics', ['owner']);

    $this->mine = registeredScopeEntry('clinics', 'mine', ['owner' => ['org-cardiology']]);
    $this->theirs = registeredScopeEntry('clinics', 'theirs', ['owner' => ['org-dermatology']]);
    // Linked only through a field the registration does not name
    $this->partnered = registeredScopeEntry('clinics', 'partnered', ['partner' => ['org-cardiology']]);
    $this->handout = registeredScopeEntry('handouts', 'leaflet', ['owner' => ['org-dermatology']]);
});

afterEach(function (): void {
    File::deleteDirectory($this->registeredScopeDirectory);
});

it('scopes view, edit, delete and publish through the fields the collection names', function (): void {
    $user = registeredScopeUser('editor');
    $all = ['view' => true, 'edit' => true, 'delete' => true, 'publish' => true];
    $none = ['view' => false, 'edit' => false, 'delete' => false, 'publish' => false];

    expect(registeredScopeAbilities($user, $this->mine))->toBe($all)
        ->and(registeredScopeAbilities($user, $this->theirs))->toBe($none)
        ->and(registeredScopeAbilities($user, $this->partnered))->toBe($none);
});

it('reads every organizations field when the registration names none', function (): void {
    app(EditingScopeRegistry::class)->register('clinics');

    expect(app(EditingScope::class)->editableEntryIds(registeredScopeUser('editor'), 'clinics'))
        ->toEqualCanonicalizing(['mine', 'partnered']);
});

it('limits the listing and its search to the entries in scope', function (): void {
    test()->actingAs(registeredScopeUser('editor'));

    expect(registeredScopeListedIds('clinics'))->toBe(['mine'])
        ->and(registeredScopeListedIds('clinics', '?search=mine'))->toBe(['mine'])
        ->and(registeredScopeListedIds('clinics', '?search=theirs'))->toBe([]);
});

it('refuses a save that leaves an entry out of scope', function (): void {
    test()->actingAs(registeredScopeUser('editor'));

    $this->mine->set('owner', ['org-dermatology']);

    expect(fn () => $this->mine->save())
        ->toThrow(AuthorizationException::class, 'This entry must stay linked to an organization you edit for.');

    $this->mine->set('owner', ['org-cardiology']);

    expect($this->mine->save())->toBeTrue();
});

it('leaves an unregistered collection as Statamic decides', function (): void {
    $user = registeredScopeUser('editor');
    test()->actingAs($user);

    $this->handout->set('owner', ['org-dermatology']);

    expect(registeredScopeAbilities($user, $this->handout))
        ->toBe(['view' => true, 'edit' => true, 'delete' => true, 'publish' => true])
        ->and(registeredScopeListedIds('handouts'))->toBe(['leaflet'])
        ->and($this->handout->save())->toBeTrue()
        ->and(app(EditingScope::class)->mayActOn($user, $this->handout))->toBeTrue()
        ->and(app(EditingScope::class)->governs($this->handout))->toBeFalse();
});

it('does not scope a super user or a user who may configure collections', function (string $name, bool $super): void {
    $user = registeredScopeUser($name, $super ? [] : ['configure collections']);

    if ($super) {
        $user->makeSuper();
        $user->save();
    }

    test()->actingAs($user);

    expect(registeredScopeAbilities($user, $this->theirs))
        ->toBe(['view' => true, 'edit' => true, 'delete' => true, 'publish' => true])
        ->and(registeredScopeListedIds('clinics'))->toBe(['mine', 'partnered', 'theirs'])
        ->and($this->theirs->save())->toBeTrue()
        ->and(app(EditingScope::class)->mayActOn($user, $this->theirs))->toBeTrue()
        ->and(app(EditingScope::class)->editableEntryIds($user, 'clinics'))
        ->toEqualCanonicalizing(['mine', 'partnered', 'theirs']);
})->with([
    'super user' => ['admin', true],
    'configure collections' => ['curator', false],
]);

it('answers which entries a scoped user may act on', function (): void {
    $user = registeredScopeUser('editor');
    $scope = app(EditingScope::class);

    expect($scope->editableEntryIds($user, 'clinics'))->toBe(['mine'])
        ->and($scope->outOfScopeEntryIds($user, 'clinics'))->toEqualCanonicalizing(['theirs', 'partnered'])
        ->and($scope->mayActOn($user, $this->mine))->toBeTrue()
        ->and($scope->mayActOn($user, $this->theirs))->toBeFalse();
});

it('refuses to answer for a collection that is not registered', function (string $method): void {
    $user = registeredScopeUser('editor');

    expect(fn () => app(EditingScope::class)->{$method}($user, 'handouts'))
        ->toThrow(InvalidArgumentException::class, 'The collection [handouts] is not registered with the editing scope.');
})->with(['editableEntryIds', 'linkedEntryIds', 'outOfScopeEntryIds']);

it('refuses an unregistered collection for a user the scope does not apply to', function (): void {
    $user = registeredScopeUser('admin');
    $user->makeSuper();
    $user->save();

    expect(fn () => app(EditingScope::class)->editableEntryIds($user, 'handouts'))
        ->toThrow(InvalidArgumentException::class, 'The collection [handouts] is not registered with the editing scope.');
});

it('reads a named field that follows a field the registration leaves out', function (): void {
    app(EditingScopeRegistry::class)->register('clinics', ['partner']);

    expect(app(EditingScope::class)->editableEntryIds(registeredScopeUser('editor'), 'clinics'))->toBe(['partnered']);
});

it('governs no value that is not an entry', function (): void {
    expect(app(EditingScope::class)->governs(null))->toBeFalse()
        ->and(app(EditingScope::class)->governs(CollectionFacade::findByHandle('clinics')))->toBeFalse();
});

it('leaves publishing offered for a registered collection to Statamic', function (): void {
    expect((bool) app(EntryPolicy::class)->publish(registeredScopeUser('editor'), CollectionFacade::findByHandle('clinics')))
        ->toBeTrue();
});

it('answers with no entries for a registered collection that does not exist', function (): void {
    app(EditingScopeRegistry::class)->register('missing');

    expect(app(EditingScope::class)->editableEntryIds(registeredScopeUser('editor'), 'missing'))->toBe([]);
});

it('keeps a collection registered before this add-on registers', function (): void {
    app()->forgetInstance(EditingScopeRegistry::class);
    app(EditingScopeRegistry::class)->register('clinics');

    new ServiceProvider(app())->register();

    expect(app(EditingScopeRegistry::class)->has('clinics'))->toBeTrue()
        ->and(app(EditingScopeRegistry::class)->has('people'))->toBeTrue();
});

it('refuses to create an entry linked to none of the editor organizations', function (): void {
    test()->actingAs(registeredScopeUser('editor'));

    expect(fn () => registeredScopeEntry('clinics', 'unlinked')->save())
        ->toThrow(AuthorizationException::class, 'This entry must stay linked to an organization you edit for.');
});

it('registers people first, reading every organizations field', function (): void {
    $registry = app(EditingScopeRegistry::class);

    expect($registry->has('people'))->toBeTrue()
        ->and($registry->fields('people'))->toBeNull()
        ->and($registry->has('handouts'))->toBeFalse();
});

it('refuses a registration with no handle or no fields', function (string $collection, mixed $fields, string $message): void {
    /** @var list<string>|null $fields */
    expect(fn () => app(EditingScopeRegistry::class)->register($collection, $fields))
        ->toThrow(InvalidArgumentException::class, $message);
})->with([
    'empty handle' => ['', null, 'A collection needs a non-empty handle to register.'],
    'empty field list' => ['clinics', [], 'Name at least one organization field, or pass null to read them all.'],
]);
