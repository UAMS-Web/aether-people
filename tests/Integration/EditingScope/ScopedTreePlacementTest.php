<?php

declare(strict_types=1);

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Assert;
use Statamic\Actions\DuplicateEntry;
use Statamic\Auth\File\Role as StatamicRole;
use Statamic\Auth\File\User as FileStatamicUser;
use Statamic\Auth\UserGroup as StatamicUserGroup;
use Statamic\Contracts\Auth\RoleRepository as RoleRepositoryContract;
use Statamic\Contracts\Auth\UserGroupRepository as UserGroupRepositoryContract;
use Statamic\Entries\Collection as StatamicCollection;
use Statamic\Entries\Entry as EntryItem;
use Statamic\Facades\Blink;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry;
use Statamic\Facades\Role;
use Statamic\Facades\Site;
use Statamic\Facades\User;
use Statamic\Facades\UserGroup;
use Statamic\Structures\CollectionStructure;
use Statamic\Structures\Tree;
use Symfony\Component\HttpFoundation\Response;
use UAMSWeb\Aether\People\EditingScope\EditingScope;
use UAMSWeb\Aether\People\EditingScope\EditingScopeRegistry;
use UAMSWeb\Aether\People\EditingScope\PeopleEditingScopeRegistrar;
use UAMSWeb\Aether\People\EditingScope\RefuseOutOfScopePlacement;
use UAMSWeb\Aether\People\Policies\ScopedEntryPolicy;

covers(ScopedEntryPolicy::class, RefuseOutOfScopePlacement::class, EditingScope::class, PeopleEditingScopeRegistrar::class);

/**
 * A scoped user cannot change the tree position of an out-of-scope entry by creating, duplicating
 * or deleting (UAMS-Web/aether-people#294): `clinics` is registered, `handouts` is not.
 *
 * @command vendor/bin/pest tests/Integration/EditingScope/ScopedTreePlacementTest.php
 */

/**
 * A user who may view, create, edit and delete entries of both collections.
 *
 * @param  list<string>  $extraPermissions
 */
function placementUser(array $extraPermissions = []): FileStatamicUser
{
    $permissions = ['access cp', 'access default site', 'access health site', ...$extraPermissions];

    foreach (['clinics', 'handouts'] as $collection) {
        foreach (['view', 'create', 'edit', 'delete'] as $ability) {
            $permissions[] = "{$ability} {$collection} entries";
        }
    }

    $role = Role::make('placement_editor');
    Assert::assertInstanceOf(StatamicRole::class, $role);
    $role->title('Placement editor');
    $role->permissions($permissions);
    $role->save();

    $user = User::make();
    Assert::assertInstanceOf(FileStatamicUser::class, $user);
    $user->id('placement-editor');
    $user->email('placement-editor@example.test');
    $user->assignRole('placement_editor');
    $user->addToGroup('cardiology_editors');
    $user->save();

    return $user;
}

function placementEntry(string $collection, string $id, string $organization): EntryItem
{
    /** @var EntryItem $entry */
    $entry = Entry::make();
    $entry->collection($collection);
    $entry->locale('default');
    $entry->id($id);
    $entry->slug($id);
    $entry->data(['title' => ucfirst($id), 'owner' => [$organization]]);
    $entry->saveQuietly();

    return $entry;
}

function placementFind(string $id): EntryItem
{
    $entry = Entry::find($id);
    Assert::assertInstanceOf(EntryItem::class, $entry);

    return $entry;
}

/** The number of `clinics` entries with a slug */
function placementCount(string $slug): int
{
    return Entry::whereCollection('clinics')
        ->filter(fn (mixed $entry): bool => $entry instanceof EntryItem && $entry->slug() === $slug)
        ->count();
}

/** A new, unsaved `clinics` entry */
function placementCopy(string $slug): EntryItem
{
    /** @var EntryItem $entry */
    $entry = Entry::make();
    $entry->collection('clinics');
    $entry->locale('default');
    $entry->slug($slug);

    return $entry;
}

/** @return list<array<string, mixed>> */
function placementTree(string $collection): array
{
    $structure = CollectionFacade::findByHandle($collection)?->structure();
    Assert::assertInstanceOf(CollectionStructure::class, $structure);
    $tree = $structure->in('default');
    Assert::assertInstanceOf(Tree::class, $tree);

    /** @var list<array<string, mixed>> $pages */
    $pages = $tree->tree();

    return $pages;
}

/** @return TestResponse<Response> */
function placementCreate(string $collection, ?string $parent): TestResponse
{
    $url = cp_route('collections.entries.store', [$collection, 'default']);
    Assert::assertIsString($url);

    return test()->postJson($url, [
        '_blueprint' => $collection === 'clinics' ? 'clinic' : 'handout',
        '_parent' => $parent,
        'title' => 'Added',
        'slug' => 'added',
        'owner' => ['org-cardiology'],
    ]);
}

beforeEach(function (): void {
    test()->withoutMiddleware(PreventRequestForgery::class);
    // Two sites, so a delete can be checked against a localization's tree as well
    config(['statamic.editions.pro' => true, 'statamic.system.multisite' => true]);
    Site::setSites([
        'default' => ['name' => 'Default', 'locale' => 'en_US', 'url' => '/'],
        'health' => ['name' => 'Health', 'locale' => 'en_US', 'url' => '/health/'],
    ]);

    $directory = storage_path('framework/testing/tree-placement/'.uniqid('', true));
    File::ensureDirectoryExists($directory.'/blueprints');
    $this->placementDirectory = $directory;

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

    $organizations = CollectionFacade::make('organizations');
    $organizations->title('Organizations');
    $organizations->sites(['default']);
    $organizations->save();
    placementEntry('organizations', 'org-cardiology', 'org-cardiology');
    placementEntry('organizations', 'org-dermatology', 'org-dermatology');

    foreach (['clinics' => 'clinic', 'handouts' => 'handout'] as $handle => $blueprintHandle) {
        Blueprint::addNamespace("collections.{$handle}", $directory."/blueprints/collections/{$handle}");
        $blueprint = Blueprint::makeFromFields([
            'title' => ['type' => 'text'],
            'owner' => ['type' => 'entries', 'collections' => ['organizations']],
        ]);
        $blueprint->setHandle($blueprintHandle);
        $blueprint->setNamespace("collections.{$handle}");
        $blueprint->save();

        $collection = CollectionFacade::make($handle);
        $collection->title(ucfirst($handle));
        $collection->sites(['default', 'health']);
        $collection->structureContents(['root' => false]);
        $collection->save();
    }

    app(EditingScopeRegistry::class)->register('clinics');

    foreach (['mine', 'under-mine', 'nested', 'middle', 'parent-of-mine'] as $id) {
        placementEntry('clinics', $id, 'org-cardiology');
    }

    foreach (['theirs', 'deep-theirs'] as $id) {
        placementEntry('clinics', $id, 'org-dermatology');
    }

    placementEntry('handouts', 'leaflet', 'org-dermatology');
    placementEntry('handouts', 'insert', 'org-dermatology');

    $trees = [
        'clinics' => [
            ['entry' => 'mine', 'children' => [['entry' => 'middle', 'children' => [['entry' => 'deep-theirs']]]]],
            ['entry' => 'theirs', 'children' => [['entry' => 'nested']]],
            ['entry' => 'parent-of-mine', 'children' => [['entry' => 'under-mine']]],
        ],
        'handouts' => [['entry' => 'leaflet', 'children' => [['entry' => 'insert']]]],
    ];

    foreach ($trees as $handle => $pages) {
        $structure = CollectionFacade::findByHandle($handle)?->structure();
        Assert::assertInstanceOf(CollectionStructure::class, $structure);
        $tree = $structure->in('default');
        Assert::assertInstanceOf(Tree::class, $tree);
        $tree->tree($pages);
        $tree->save();
    }
});

afterEach(function (): void {
    File::deleteDirectory($this->placementDirectory);
});

it('refuses a scoped user a create under an out-of-scope parent and leaves the tree unchanged', function (): void {
    test()->actingAs(placementUser());
    $before = placementTree('clinics');

    placementCreate('clinics', 'theirs')->assertForbidden();

    expect(placementTree('clinics'))->toBe($before)
        ->and(placementCount('added'))->toBe(0);
});

it('refuses a create naming a parent that does not exist', function (): void {
    test()->actingAs(placementUser());

    placementCreate('clinics', 'nobody')->assertForbidden();
});

it('lets a scoped user create at the top level or under an in-scope parent', function (?string $parent): void {
    test()->actingAs(placementUser());

    placementCreate('clinics', $parent)->assertOk();

    expect(placementCount('added'))->toBe(1);
})->with([null, 'mine', 'nested']);

it('lets an unscoped user, and an unregistered collection, create under any parent', function (array $permissions, string $collection, string $parent): void {
    /** @var list<string> $permissions */
    test()->actingAs(placementUser($permissions));

    placementCreate($collection, $parent)->assertOk();
})->with([
    'configure collections' => [['configure collections'], 'clinics', 'theirs'],
    'unregistered' => [[], 'handouts', 'leaflet'],
]);

it('refuses a scoped user a delete that would move an out-of-scope entry', function (): void {
    $user = placementUser();

    expect($user->can('delete', placementFind('mine')))->toBeFalse()
        ->and($user->can('delete', placementFind('middle')))->toBeFalse();
});

it('lets a scoped user delete an entry that moves nothing outside their scope', function (): void {
    $user = placementUser();

    expect($user->can('delete', placementFind('nested')))->toBeTrue()
        ->and($user->can('delete', placementFind('parent-of-mine')))->toBeTrue();
});

it('leaves deletes to Statamic for an unscoped user and an unregistered collection', function (): void {
    expect(placementUser()->can('delete', placementFind('leaflet')))->toBeTrue()
        ->and(placementUser(['configure collections'])->can('delete', placementFind('mine')))->toBeTrue();
});

it('refuses a duplicate that would be placed under an out-of-scope entry', function (): void {
    test()->actingAs(placementUser());
    $before = placementTree('clinics');

    expect(fn () => app(DuplicateEntry::class)->run(collect([placementFind('nested')]), []))
        ->toThrow(Exception::class, 'placed under an entry you do not edit');

    expect(placementTree('clinics'))->toBe($before);
});

it('duplicates an entry whose parent is in scope, and a top-level one', function (string $id): void {
    test()->actingAs(placementUser());

    app(DuplicateEntry::class)->run(collect([placementFind($id)]), []);

    expect(placementCount("{$id}-1"))->toBe(1);
})->with(['under-mine', 'mine']);

it('refuses a localization whose origin sits under an out-of-scope entry', function (): void {
    test()->actingAs(placementUser());

    $copy = placementCopy('copy');
    $copy->origin(placementFind('nested'));

    expect(fn () => $copy->save())->toThrow(Exception::class, 'placed under an entry you do not edit');
});

it('refuses a delete whose localization would move an out-of-scope entry', function (): void {
    foreach (['nested-health' => ['nested', 'org-cardiology'], 'child-health' => [null, 'org-dermatology']] as $id => [$origin, $organization]) {
        /** @var EntryItem $entry */
        $entry = Entry::make();
        $entry->collection('clinics');
        $entry->locale('health');
        $entry->id($id);
        $entry->slug($id);
        $entry->data(['title' => $id, 'owner' => [$organization]]);

        if ($origin !== null) {
            $entry->origin(placementFind($origin));
        }

        $entry->saveQuietly();
    }

    $structure = CollectionFacade::findByHandle('clinics')?->structure();
    Assert::assertInstanceOf(CollectionStructure::class, $structure);
    $tree = $structure->in('health');
    Assert::assertInstanceOf(Tree::class, $tree);
    $tree->tree([['entry' => 'nested-health', 'children' => [['entry' => 'child-health']]]]);
    $tree->save();
    Blink::flush();

    expect(app(EditingScope::class)->movesOutOfScopeEntry(placementUser(), placementFind('nested')))->toBeTrue()
        ->and(app(EditingScope::class)->movesOutOfScopeEntry(placementUser(), placementFind('under-mine')))->toBeFalse();
});

it('lets a scoped user create under the root page, which places the entry at the top level', function (): void {
    $collection = CollectionFacade::findByHandle('clinics');
    Assert::assertInstanceOf(StatamicCollection::class, $collection);
    $structure = $collection->structure();
    Assert::assertInstanceOf(CollectionStructure::class, $structure);
    $structure->expectsRoot(true);
    $tree = $structure->in('default');
    Assert::assertInstanceOf(Tree::class, $tree);
    $tree->tree([['entry' => 'theirs'], ['entry' => 'mine']]);
    $tree->save();

    $collection->save();
    Blink::flush();
    test()->actingAs(placementUser());

    placementCreate('clinics', 'theirs')->assertOk();
});

it('allows a parent in a collection with no tree, if the user may act on it', function (): void {
    expect(app(EditingScope::class)->mayPlaceUnder(placementUser(), placementFind('org-cardiology')))->toBeTrue();
});

it('ignores a tree reference to an entry that no longer exists', function (): void {
    $structure = CollectionFacade::findByHandle('clinics')?->structure();
    Assert::assertInstanceOf(CollectionStructure::class, $structure);
    $tree = $structure->in('default');
    Assert::assertInstanceOf(Tree::class, $tree);
    $tree->tree([['entry' => 'parent-of-mine', 'children' => [['entry' => 'gone']]]]);
    $tree->save();
    Blink::flush();

    expect(app(EditingScope::class)->movesOutOfScopeEntry(placementUser(), placementFind('parent-of-mine')))->toBeFalse();
});

it('does not limit a creation with no signed-in user', function (): void {
    $copy = placementCopy('imported');
    $copy->data(['duplicated_from' => 'nested', 'owner' => ['org-dermatology']]);

    expect($copy->save())->toBeTrue();
});
