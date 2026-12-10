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
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry;
use Statamic\Facades\Role;
use Statamic\Facades\User;
use Statamic\Facades\UserGroup;
use Statamic\Structures\CollectionStructure;
use Statamic\Structures\Tree;
use Symfony\Component\HttpFoundation\Response;
use UAMSWeb\Aether\People\EditingScope\EditingScopeRegistry;
use UAMSWeb\Aether\People\Http\Controllers\ScopedCollectionTreeController;
use UAMSWeb\Aether\People\Policies\ScopedCollectionPolicy;
use UAMSWeb\Aether\People\ServiceProvider;

covers(ScopedCollectionTreeController::class, ScopedCollectionPolicy::class, ServiceProvider::class);

/**
 * The tree view and reorder of a structured collection registered with the editing scope
 * (UAMS-Web/aether-people#286): `clinics` is registered, `handouts` is not.
 *
 * @command vendor/bin/pest tests/Integration/EditingScope/ScopedCollectionTreeTest.php
 */

/**
 * A user holding the view and reorder permissions of both collections.
 *
 * @param  list<string>  $extraPermissions
 */
function treeScopeUser(array $extraPermissions = []): FileStatamicUser
{
    $role = Role::make('tree_editor');
    Assert::assertInstanceOf(StatamicRole::class, $role);
    $role->title('Tree editor');
    $role->permissions([
        'access cp',
        'view clinics entries',
        'reorder clinics entries',
        'view handouts entries',
        'reorder handouts entries',
        ...$extraPermissions,
    ]);
    $role->save();

    $user = User::make();
    Assert::assertInstanceOf(FileStatamicUser::class, $user);
    $user->id('tree-editor');
    $user->email('tree-editor@example.test');
    $user->assignRole('tree_editor');
    $user->addToGroup('cardiology_editors');
    $user->save();

    return $user;
}

/**
 * Persist an entry.
 *
 * @param  array<string, mixed>  $data
 */
function treeScopeEntry(string $collection, string $id, array $data = []): EntryItem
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
 * The tree the CP serves for a collection, as `id` keyed arrays of the same shape.
 *
 * @return array<string, mixed>
 */
function treeScopeShape(string $collection): array
{
    $url = cp_route('collections.tree.index', [$collection]);
    Assert::assertIsString($url);

    /** @var list<array<string, mixed>> $pages */
    $pages = test()->getJson($url)->assertOk()->json('pages');

    return treeScopeNodes($pages);
}

/**
 * @param  list<array<string, mixed>>  $pages
 * @return array<string, mixed>
 */
function treeScopeNodes(array $pages): array
{
    $shape = [];

    foreach ($pages as $page) {
        /** @var list<array<string, mixed>> $children */
        $children = $page['children'];
        Assert::assertIsString($page['entry']);
        $shape[$page['entry']] = treeScopeNodes($children);
    }

    return $shape;
}

/**
 * Save an empty-delete reorder of a collection's tree.
 *
 * @return TestResponse<Response>
 */
function treeScopeReorder(string $collection): TestResponse
{
    $url = cp_route('collections.tree.update', [$collection]);
    Assert::assertIsString($url);

    return test()->patchJson($url, ['site' => 'default', 'pages' => [], 'deletedEntries' => []]);
}

beforeEach(function (): void {
    test()->withoutMiddleware(PreventRequestForgery::class);
    test()->withoutVite();
    config(['statamic.editions.pro' => true]);

    $directory = storage_path('framework/testing/tree-scope/'.uniqid('', true));
    File::ensureDirectoryExists($directory.'/blueprints');
    $this->treeScopeDirectory = $directory;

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
    treeScopeEntry('organizations', 'org-cardiology');
    treeScopeEntry('organizations', 'org-dermatology');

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
        $collection->sites(['default']);
        $collection->structureContents(['root' => false]);
        $collection->save();
    }

    app(EditingScopeRegistry::class)->register('clinics');

    $mine = ['owner' => ['org-cardiology']];
    $theirs = ['owner' => ['org-dermatology']];

    treeScopeEntry('clinics', 'mine', $mine);
    treeScopeEntry('clinics', 'theirs', $theirs);
    treeScopeEntry('clinics', 'nested', $mine);
    treeScopeEntry('clinics', 'under-mine', $mine);
    treeScopeEntry('clinics', 'hidden-child', $theirs);
    treeScopeEntry('handouts', 'leaflet', $theirs);

    $structure = CollectionFacade::findByHandle('clinics')?->structure();
    Assert::assertInstanceOf(CollectionStructure::class, $structure);
    $tree = $structure->in('default');
    Assert::assertInstanceOf(Tree::class, $tree);
    $tree->tree([
        ['entry' => 'mine', 'children' => [['entry' => 'under-mine'], ['entry' => 'hidden-child']]],
        ['entry' => 'theirs', 'children' => [['entry' => 'nested']]],
    ]);
    $tree->save();
});

afterEach(function (): void {
    File::deleteDirectory($this->treeScopeDirectory);
});

it('shows a scoped user only the entries in scope, lifting those under a hidden one', function (): void {
    test()->actingAs(treeScopeUser());

    expect(treeScopeShape('clinics'))->toBe(['mine' => ['under-mine' => []], 'nested' => []]);
});

it('refuses a scoped user a reorder of a registered collection', function (): void {
    test()->actingAs(treeScopeUser());

    treeScopeReorder('clinics')->assertForbidden();

    expect(treeScopeUser()->can('reorder', CollectionFacade::findByHandle('clinics')))->toBeFalse();
});

it('leaves an unregistered collection tree and reorder as Statamic decides', function (): void {
    test()->actingAs(treeScopeUser());

    expect(treeScopeShape('handouts'))->toBe(['leaflet' => []])
        ->and(treeScopeUser()->can('reorder', CollectionFacade::findByHandle('handouts')))->toBeTrue();
});

it('leaves a user who may configure collections unscoped', function (): void {
    $user = treeScopeUser(['configure collections']);
    test()->actingAs($user);

    expect(treeScopeShape('clinics'))->toBe(['mine' => ['under-mine' => [], 'hidden-child' => []], 'theirs' => ['nested' => []]])
        ->and($user->can('reorder', CollectionFacade::findByHandle('clinics')))->toBeTrue();
});

it('does not grant a reorder the role lacks', function (): void {
    $user = treeScopeUser();
    $role = Role::find('tree_editor');
    Assert::assertInstanceOf(StatamicRole::class, $role);
    $role->permissions(['access cp', 'view handouts entries']);
    $role->save();

    expect($user->can('reorder', CollectionFacade::findByHandle('handouts')))->toBeFalse();
});
