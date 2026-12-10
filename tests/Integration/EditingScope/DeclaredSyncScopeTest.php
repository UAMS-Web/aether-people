<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Assert;
use Statamic\Auth\File\User as FileStatamicUser;
use Statamic\Auth\UserGroup as StatamicUserGroup;
use Statamic\Contracts\Auth\UserGroupRepository as UserGroupRepositoryContract;
use Statamic\Entries\Entry as EntryItem;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry;
use Statamic\Facades\User;
use Statamic\Facades\UserGroup;
use UAMSWeb\Aether\People\EditingScope\EditingScopeRegistry;
use UAMSWeb\Aether\People\EditingScope\EnforcePeopleScopeOnProviderSync;

covers(EnforcePeopleScopeOnProviderSync::class, EditingScopeRegistry::class);

/**
 * A sync another add-on declares (UAMS-Web/aether-people#287): saving a `clinics` or `handouts`
 * entry rewrites the entries its `related` field adds or removes. `clinics` is registered.
 *
 * @command vendor/bin/pest tests/Integration/EditingScope/DeclaredSyncScopeTest.php
 */

/**
 * Persist an entry.
 *
 * @param  array<string, mixed>  $data
 */
function declaredSyncEntry(string $collection, string $id, array $data = []): EntryItem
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
 * A user in the cardiology group.
 */
function declaredSyncUser(bool $super = false): FileStatamicUser
{
    $user = User::make();
    Assert::assertInstanceOf(FileStatamicUser::class, $user);
    $user->id('sync-editor');
    $user->email('sync-editor@example.test');
    $user->addToGroup('cardiology_editors');

    if ($super) {
        $user->makeSuper();
    }

    $user->save();

    return $user;
}

beforeEach(function (): void {
    $directory = storage_path('framework/testing/declared-sync/'.uniqid('', true));
    File::ensureDirectoryExists($directory.'/blueprints');
    $this->declaredSyncDirectory = $directory;

    isolateStacheIn($directory.'/stache');
    $this->fakeBlueprintDirectory = $directory.'/blueprints';
    Blueprint::setDirectory($directory.'/blueprints');
    app(UserGroupRepositoryContract::class)->path($directory.'/groups.yaml');

    /** @var StatamicUserGroup $group */
    $group = UserGroup::make();
    $group->handle('cardiology_editors');
    $group->title('Cardiology editors');
    $group->data(['organizations' => ['org-cardiology']]);
    $group->save();

    foreach (['organizations', 'clinics', 'handouts', 'clinical_services'] as $handle) {
        $collection = CollectionFacade::make($handle);
        $collection->title(ucfirst($handle));
        $collection->sites(['default']);
        $collection->save();
    }

    declaredSyncEntry('organizations', 'org-cardiology');
    declaredSyncEntry('organizations', 'org-dermatology');

    foreach (['clinics' => 'clinic', 'handouts' => 'handout', 'clinical_services' => 'clinical_service'] as $handle => $blueprintHandle) {
        Blueprint::addNamespace("collections.{$handle}", $directory."/blueprints/collections/{$handle}");
        $blueprint = Blueprint::makeFromFields([
            'title' => ['type' => 'text'],
            'owner' => ['type' => 'entries', 'collections' => ['organizations']],
            'related' => ['type' => 'entries', 'collections' => ['clinics']],
        ]);
        $blueprint->setHandle($blueprintHandle);
        $blueprint->setNamespace("collections.{$handle}");
        $blueprint->save();
    }

    $registry = app(EditingScopeRegistry::class);
    $registry->register('clinics', ['owner']);
    $registry->registerSync('handouts', 'related', 'clinics');
    $registry->registerSync('clinics', 'related', 'clinics');

    declaredSyncEntry('clinics', 'mine', ['owner' => ['org-cardiology']]);
    declaredSyncEntry('clinics', 'theirs', ['owner' => ['org-dermatology']]);
    $this->handout = declaredSyncEntry('handouts', 'leaflet');
});

afterEach(function (): void {
    File::deleteDirectory($this->declaredSyncDirectory);
});

it('refuses a scoped user adding an out-of-scope entry through a declared sync', function (): void {
    test()->actingAs(declaredSyncUser());
    $this->handout->set('related', ['theirs']);

    expect(fn () => $this->handout->save())->toThrow(
        Exception::class,
        'You cannot add or remove Theirs [theirs]: it is not linked to an organization you edit for. Ask an administrator to change it.',
    );
});

it('refuses a scoped user removing an out-of-scope entry through a declared sync', function (): void {
    $this->handout->set('related', ['theirs']);
    $this->handout->saveQuietly();

    test()->actingAs(declaredSyncUser());
    $this->handout->set('related', []);

    expect(fn () => $this->handout->save())->toThrow(Exception::class, 'Theirs [theirs]');
});

it('allows a change of in-scope entries and leaves unchanged ones alone', function (): void {
    $this->handout->set('related', ['theirs']);
    $this->handout->saveQuietly();

    test()->actingAs(declaredSyncUser());
    $this->handout->set('related', ['theirs', 'mine', 'no-such-entry']);

    expect($this->handout->save())->toBeTrue();
});

it('allows an entry of another collection than the one the sync rewrites', function (): void {
    app(EditingScopeRegistry::class)->register('clinical_services', ['owner']);
    declaredSyncEntry('clinical_services', 'their-service', ['owner' => ['org-dermatology']]);
    test()->actingAs(declaredSyncUser());
    $this->handout->set('related', ['their-service']);

    expect($this->handout->save())->toBeTrue();
});

it('does not limit a user the scope does not apply to', function (): void {
    test()->actingAs(declaredSyncUser(true));
    $this->handout->set('related', ['theirs']);

    expect($this->handout->save())->toBeTrue();
});

it('refuses a registered collection syncing into itself', function (): void {
    test()->actingAs(declaredSyncUser());
    $mine = Entry::find('mine');
    Assert::assertInstanceOf(EntryItem::class, $mine);
    $mine->set('related', ['theirs']);

    expect(fn () => $mine->save())->toThrow(Exception::class, 'Theirs [theirs]');
});

it('applies a declared sync to a collection that also syncs people', function (): void {
    app(EditingScopeRegistry::class)->registerSync('clinical_services', 'related', 'clinics');
    $service = declaredSyncEntry('clinical_services', 'imaging');
    test()->actingAs(declaredSyncUser());
    $service->set('related', ['theirs']);

    expect(fn () => $service->save())->toThrow(Exception::class, 'Theirs [theirs]');
});

it('does not limit a save with no signed-in user', function (): void {
    $this->handout->set('related', ['theirs']);

    expect($this->handout->save())->toBeTrue();
});

it('keeps the syncs declared for a collection in order', function (): void {
    $registry = app(EditingScopeRegistry::class);
    $registry->registerSync('handouts', 'second', 'clinics');

    expect($registry->syncs('handouts'))->toBe([
        ['field' => 'related', 'target' => 'clinics'],
        ['field' => 'second', 'target' => 'clinics'],
    ])->and($registry->syncs('organizations'))->toBe([]);
});

it('refuses a sync with an empty argument', function (string $source, string $field, string $target): void {
    expect(fn () => app(EditingScopeRegistry::class)->registerSync($source, $field, $target))
        ->toThrow(InvalidArgumentException::class, 'A sync needs a source collection, a field and a target collection.');
})->with([
    'no source' => ['', 'related', 'clinics'],
    'no field' => ['handouts', '', 'clinics'],
    'no target' => ['handouts', 'related', ''],
]);
