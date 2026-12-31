<?php

declare(strict_types=1);

use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Illuminate\View\View;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Assert;
use Statamic\Auth\File\Role as StatamicRole;
use Statamic\Auth\File\User as FileStatamicUser;
use Statamic\Auth\UserGroup as StatamicUserGroup;
use Statamic\Contracts\Auth\RoleRepository as RoleRepositoryContract;
use Statamic\Contracts\Auth\UserGroupRepository as UserGroupRepositoryContract;
use Statamic\CP\Toasts\Toast;
use Statamic\Entries\Entry as EntryItem;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry;
use Statamic\Facades\Role;
use Statamic\Facades\User;
use Statamic\Facades\UserGroup;
use UAMSWeb\Aether\People\Actions\MergePeople;
use UAMSWeb\Aether\People\Dashboard\DashboardScans;
use UAMSWeb\Aether\People\Duplicates\NotDuplicateMarks;
use UAMSWeb\Aether\People\Http\Controllers\MergeController;
use UAMSWeb\Aether\People\Http\Controllers\NotDuplicatesController;
use UAMSWeb\Aether\People\Merge\PeopleMergeRegistrar;
use UAMSWeb\Aether\People\Merge\PeopleMergeService;
use UAMSWeb\Aether\People\Widgets\DuplicatePeople;

covers(MergeController::class, MergePeople::class, PeopleMergeService::class, DuplicatePeople::class, NotDuplicatesController::class, PeopleMergeRegistrar::class);

/**
 * The people editing scope (UAMS-Web/uams-statamic-archive#3182) applied to the people merge feature (UAMS-Web/uams-statamic-archive#3197).
 *
 * A scoped user who holds `merge people entries` may open, preview and commit a
 * merge only when every entry in it is in their scope, and only when the merged
 * survivor stays in it, and is offered the merge action only on entries in scope.
 * Administrators are unaffected. The duplicate-people widget lists a scoped user only the clusters
 * whose every member is in scope.
 *
 * The scoped role is the shipped `people_editor` plus a throwaway role carrying
 * the merge permission, since no shipped role holds it; the role and group files
 * are repointed at a throwaway directory so nothing tracked is written.
 *
 * @command  vendor/bin/pest tests/Integration/Merge/ScopedPeopleMergeTest.php
 */
const SCOPED_MERGE_ORG_IN = 'org-merge-cardiology';

const SCOPED_MERGE_ORG_OUT = 'org-merge-dermatology';

/**
 * A `people_editor` who may merge, in a group mapped to the in-scope organization.
 */
function scopedMergeEditor(): FileStatamicUser
{
    $role = Role::make('people_merger');
    Assert::assertInstanceOf(StatamicRole::class, $role);

    $role->title('People merger');
    $role->permissions(['merge people entries']);
    $role->save();

    $user = User::make();
    Assert::assertInstanceOf(FileStatamicUser::class, $user);

    $user->id((string) Str::uuid());
    $user->email('scoped-merge-editor@example.test');
    $user->assignRole('people_editor');
    $user->assignRole('people_merger');
    $user->addToGroup('merge_cardiology_editors');
    $user->save();

    return $user;
}

/**
 * A super user, standing for the administrators the scope leaves unchanged.
 */
function scopedMergeAdministrator(): FileStatamicUser
{
    $user = User::make();
    Assert::assertInstanceOf(FileStatamicUser::class, $user);

    $user->id((string) Str::uuid());
    $user->email('scoped-merge-admin@example.test');
    $user->makeSuper();
    $user->save();

    return $user;
}

/**
 * Persist a `people` entry, bypassing save listeners.
 *
 * @param  array<string, mixed>  $data
 */
function scopedMergePerson(string $id, array $data): EntryItem
{
    /** @var EntryItem $entry */
    $entry = Entry::make();
    $entry->collection('people');
    $entry->locale('default');
    $entry->id($id);
    $entry->slug($id);
    $entry->published(true);
    $entry->data(['title' => ucfirst($id), ...$data]);
    $entry->saveQuietly();

    return $entry;
}

/**
 * A `job_title` replicator value holding one faculty role in a department.
 *
 * @return list<array<string, mixed>>
 */
function scopedMergeRole(string $organizationId): array
{
    return [[
        'id' => 'role-'.$organizationId,
        'type' => 'faculty_role_title',
        'enabled' => true,
        'department' => [$organizationId],
    ]];
}

/**
 * A CP route as a string.
 *
 * @param  array<string, string>  $parameters
 */
function scopedMergeRoute(string $name, array $parameters = []): string
{
    $url = cp_route($name, $parameters);
    Assert::assertIsString($url);

    return $url;
}

/**
 * The cluster member ids the widget lists to the signed-in user, sorted per cluster.
 *
 * @return list<list<string>>
 */
function scopedMergeWidgetClusters(): array
{
    app(DashboardScans::class)->scanDuplicates();

    $view = (new DuplicatePeople)->html();
    Assert::assertInstanceOf(View::class, $view);

    /** @var list<array{member_ids: list<string>}> $clusters */
    $clusters = $view->getData()['clusters'];

    $members = array_map(function (array $cluster): array {
        $ids = $cluster['member_ids'];
        sort($ids);

        return $ids;
    }, $clusters);
    sort($members);

    return $members;
}

beforeEach(function (): void {
    isolateStacheAndBlueprintsIn('merge-scoped-people-merge');

    test()->withoutMiddleware(PreventRequestForgery::class);
    test()->withoutVite();
    Cache::flush();

    $directory = storage_path('framework/testing/scoped-people-merge/'.uniqid('', true));
    File::ensureDirectoryExists($directory);
    $this->scopedMergeDirectory = $directory;

    // Ship the tracked roles, so the scoped role under test is the role as shipped
    File::copy(__DIR__.'/../../Fixtures/HostUsers/roles.yaml', $directory.'/roles.yaml');
    app(RoleRepositoryContract::class)->path($directory.'/roles.yaml');

    app(UserGroupRepositoryContract::class)->path($directory.'/groups.yaml');
    /** @var StatamicUserGroup $group */
    $group = UserGroup::make();
    $group->handle('merge_cardiology_editors');
    $group->title('Cardiology editors');
    $group->data(['organizations' => [SCOPED_MERGE_ORG_IN]]);
    $group->save();

    $organizations = CollectionFacade::make('organizations');
    $organizations->title('Organizations');
    $organizations->sites(['default']);
    $organizations->save();

    foreach ([SCOPED_MERGE_ORG_IN => 'Cardiology', SCOPED_MERGE_ORG_OUT => 'Dermatology'] as $id => $title) {
        /** @var EntryItem $organization */
        $organization = Entry::make();
        $organization->collection('organizations');
        $organization->locale('default');
        $organization->id($id);
        $organization->slug($id);
        $organization->data(['title' => $title]);
        $organization->saveQuietly();
    }

    $people = CollectionFacade::make('people');
    $people->title('People');
    $people->sites(['default']);
    $people->routes('/people/{slug}');
    $people->save();

    $organizationsField = ['type' => 'entries', 'collections' => ['organizations']];

    $blueprint = Blueprint::makeFromFields([
        'title' => ['type' => 'text'],
        'bio' => ['type' => 'text'],
        'npi' => ['type' => 'text'],
        'service_line' => $organizationsField,
        'job_title' => [
            'type' => 'replicator',
            'sets' => [
                'academic_roles' => [
                    'display' => 'Academic roles',
                    'sets' => [
                        'faculty_role_title' => [
                            'display' => 'Faculty',
                            'fields' => [
                                ['handle' => 'department', 'field' => $organizationsField],
                            ],
                        ],
                    ],
                ],
            ],
        ],
    ]);
    $blueprint->setHandle('person');
    $blueprint->setNamespace('collections.people');
    $blueprint->save();

    // Two in scope (through a role's department and a service line), two out of scope
    scopedMergePerson('uhura', ['job_title' => scopedMergeRole(SCOPED_MERGE_ORG_IN), 'npi' => '1000000001']);
    scopedMergePerson('nyota', ['service_line' => [SCOPED_MERGE_ORG_IN], 'npi' => '1000000001']);
    scopedMergePerson('chekov', ['job_title' => scopedMergeRole(SCOPED_MERGE_ORG_OUT), 'npi' => '1000000002']);
    scopedMergePerson('pavel', ['service_line' => [SCOPED_MERGE_ORG_OUT], 'npi' => '1000000002']);
});

afterEach(function (): void {
    File::deleteDirectory((string) $this->scopedMergeDirectory);
});

it('lets a scoped user open, preview and commit a merge of two people in scope', function (): void {
    test()->actingAs(scopedMergeEditor());

    test()->get(scopedMergeRoute('people-merge.show', ['ids' => 'uhura,nyota']))
        ->assertOk()
        ->assertInertia(
            fn (AssertableInertia $page): AssertableInertia => $page
                ->component('aether-people::PeopleMerge', false)
                ->where('error', null)
                ->where('reconciliation.survivor_id', 'uhura')
        );

    $payload = ['ids' => ['uhura', 'nyota'], 'survivor' => 'uhura', 'selections' => ['bio' => 'nyota']];

    test()->postJson(scopedMergeRoute('people-merge.preview'), $payload)
        ->assertOk()
        ->assertJsonPath('dry_run', true);

    test()->postJson(scopedMergeRoute('people-merge.commit'), $payload)
        ->assertOk()
        ->assertJsonPath('result.retired_ids', ['nyota']);

    expect(Entry::find('nyota'))->toBeNull()
        ->and(Entry::find('uhura'))->not->toBeNull();
});

it('refuses a scoped user the reconciliation screen when an entry is out of scope, naming it', function (): void {
    test()->actingAs(scopedMergeEditor());

    test()->get(scopedMergeRoute('people-merge.show', ['ids' => 'uhura,chekov']))
        ->assertOk()
        ->assertInertia(
            fn (AssertableInertia $page): AssertableInertia => $page
                ->component('aether-people::PeopleMerge', false)
                ->where('reconciliation', null)
                ->where('error', 'You cannot merge Chekov [chekov]: they are not linked to an organization you edit for.')
        );
});

it('refuses a scoped user a preview that includes an entry out of scope, naming it', function (): void {
    test()->actingAs(scopedMergeEditor());

    test()->postJson(scopedMergeRoute('people-merge.preview'), [
        'ids' => ['uhura', 'chekov'],
        'survivor' => 'uhura',
        'selections' => [],
    ])
        ->assertStatus(422)
        ->assertJsonPath('message', 'You cannot merge Chekov [chekov]: they are not linked to an organization you edit for.');
});

it('refuses a scoped user a commit that includes an entry out of scope, naming it, and writes nothing', function (): void {
    test()->actingAs(scopedMergeEditor());

    // The out-of-scope entry is the survivor here, so neither position is exempt
    test()->postJson(scopedMergeRoute('people-merge.commit'), [
        'ids' => ['chekov', 'uhura'],
        'survivor' => 'chekov',
        'selections' => [],
    ])
        ->assertStatus(422)
        ->assertJsonPath('message', 'You cannot merge Chekov [chekov]: they are not linked to an organization you edit for.');

    expect(Entry::find('chekov'))->not->toBeNull()
        ->and(Entry::find('uhura'))->not->toBeNull();
});

it('refuses a scoped user a merge whose survivor would name none of their organizations', function (): void {
    test()->actingAs(scopedMergeEditor());

    // Take the empty role list from nyota and the empty service line from uhura,
    // so the survivor would keep no organization at all
    $payload = [
        'ids' => ['uhura', 'nyota'],
        'survivor' => 'uhura',
        'selections' => ['job_title' => 'nyota', 'service_line' => 'uhura'],
    ];
    $message = 'The merged Uhura [uhura] must stay linked to an organization you edit for. '
        .'Keep one of your organizations on a role or service line.';

    test()->postJson(scopedMergeRoute('people-merge.preview'), $payload)
        ->assertStatus(422)
        ->assertJsonPath('message', $message);

    test()->postJson(scopedMergeRoute('people-merge.commit'), $payload)
        ->assertStatus(422)
        ->assertJsonPath('message', $message);

    // Neither the refused preview nor the refused commit changed anything
    $survivor = Entry::find('uhura');
    Assert::assertInstanceOf(EntryItem::class, $survivor);

    expect($survivor->get('job_title'))->toBe(scopedMergeRole(SCOPED_MERGE_ORG_IN))
        ->and(Entry::find('nyota'))->not->toBeNull();
});

it('lets an administrator merge people outside every scope', function (): void {
    test()->actingAs(scopedMergeAdministrator());

    test()->get(scopedMergeRoute('people-merge.show', ['ids' => 'chekov,pavel']))
        ->assertOk()
        ->assertInertia(
            fn (AssertableInertia $page): AssertableInertia => $page
                ->component('aether-people::PeopleMerge', false)
                ->where('error', null)
        );

    // The survivor may end with no organization at all for an administrator
    test()->postJson(scopedMergeRoute('people-merge.commit'), [
        'ids' => ['chekov', 'pavel'],
        'survivor' => 'chekov',
        'selections' => ['job_title' => 'pavel', 'service_line' => 'chekov'],
    ])
        ->assertOk()
        ->assertJsonPath('result.retired_ids', ['pavel']);

    expect(Entry::find('pavel'))->toBeNull();
});

it('refuses a scoped user an item that is not an entry', function (): void {
    $action = new MergePeople;

    expect($action->authorize(scopedMergeEditor(), 'not-an-entry'))->toBeFalse()
        ->and($action->authorize(scopedMergeAdministrator(), 'not-an-entry'))->toBeTrue();
});

it('lets a user the scope cannot be checked for merge once they hold the permission', function (): void {
    $action = new MergePeople;

    // Authorizable but not Authenticatable: the people editing scope has nothing to apply to.
    $user = new class implements Authorizable
    {
        /**
         * @param  iterable<string>|string  $abilities
         * @param  array<mixed>  $arguments
         */
        public function can($abilities, $arguments = []): bool
        {
            return $abilities === 'merge people entries';
        }
    };

    expect($action->authorize($user, Entry::find('chekov')))->toBeTrue();
});

it('lists to a scoped user only the duplicate clusters whose every member is in scope', function (): void {
    // A third cluster mixes an in-scope and an out-of-scope member
    scopedMergePerson('spock', ['service_line' => [SCOPED_MERGE_ORG_IN], 'npi' => '1000000003']);
    scopedMergePerson('kirk', ['service_line' => [SCOPED_MERGE_ORG_OUT], 'npi' => '1000000003']);

    test()->actingAs(scopedMergeAdministrator());
    $administratorClusters = scopedMergeWidgetClusters();

    // A fresh request with the scan cached, so both viewers read the same rows
    test()->actingAs(scopedMergeEditor());
    $scopedClusters = scopedMergeWidgetClusters();

    expect($administratorClusters)->toBe([['chekov', 'pavel'], ['kirk', 'spock'], ['nyota', 'uhura']])
        ->and($scopedClusters)->toBe([['nyota', 'uhura']]);
});

it('offers the merge action to a scoped user only on entries in scope', function (): void {
    $action = new MergePeople;
    $editor = scopedMergeEditor();
    $administrator = scopedMergeAdministrator();

    $uhura = Entry::find('uhura');
    $chekov = Entry::find('chekov');

    expect($action->authorize($editor, $uhura))->toBeTrue()
        ->and($action->authorize($editor, $chekov))->toBeFalse()
        ->and($action->authorize($administrator, $chekov))->toBeTrue();
});

it('hides a cluster from a scoped user when a later member is out of scope, though earlier ones are in scope', function (): void {
    scopedMergePerson('zulu-one', ['service_line' => [SCOPED_MERGE_ORG_IN], 'npi' => '1000000009']);
    scopedMergePerson('zulu-two', ['service_line' => [SCOPED_MERGE_ORG_IN], 'npi' => '1000000009']);
    scopedMergePerson('zulu-three', ['service_line' => [SCOPED_MERGE_ORG_OUT], 'npi' => '1000000009']);

    test()->actingAs(scopedMergeAdministrator());
    $administratorClusters = scopedMergeWidgetClusters();

    test()->actingAs(scopedMergeEditor());
    $scopedClusters = scopedMergeWidgetClusters();

    expect($administratorClusters)->toContain(['zulu-one', 'zulu-three', 'zulu-two'])
        ->and($scopedClusters)->toBe([['nyota', 'uhura']]);
});

/**
 * The pairs held as marks, as `[a, b]` id lists, sorted.
 *
 * @return list<array{string, string}>
 */
function scopedMergeMarkedPairs(): array
{
    $pairs = array_map(static fn (array $pair): array => [$pair['a'], $pair['b']], (new NotDuplicateMarks)->all());
    sort($pairs);

    return $pairs;
}

it('lets a scoped user mark two people in scope as different people', function (): void {
    test()->actingAs(scopedMergeEditor());

    test()->postJson(scopedMergeRoute('people-merge.not-duplicates.store'), ['ids' => ['uhura', 'nyota']])
        ->assertOk()
        ->assertJsonPath('marked', 1);

    expect(scopedMergeMarkedPairs())->toBe([['nyota', 'uhura']])
        ->and((new NotDuplicateMarks)->all()[0]['by'])->not->toBeNull();
});

it('refuses a scoped user a mark that includes a person out of scope, naming them, and writes nothing', function (): void {
    test()->actingAs(scopedMergeEditor());

    test()->postJson(scopedMergeRoute('people-merge.not-duplicates.store'), ['ids' => ['uhura', 'nyota', 'chekov']])
        ->assertStatus(422)
        ->assertJsonPath('message', 'You cannot change Chekov: they are not linked to an organization you edit for.');

    expect(scopedMergeMarkedPairs())->toBe([]);
});

it('marks every pair among three people, or only the pairs named', function (): void {
    test()->actingAs(scopedMergeAdministrator());

    test()->postJson(scopedMergeRoute('people-merge.not-duplicates.store'), ['ids' => ['uhura', 'nyota', 'chekov']])
        ->assertOk()
        ->assertJsonPath('marked', 3);

    expect(scopedMergeMarkedPairs())->toBe([['chekov', 'nyota'], ['chekov', 'uhura'], ['nyota', 'uhura']]);

    test()->postJson(scopedMergeRoute('people-merge.not-duplicates.store'), ['pairs' => [['pavel', 'chekov']]])
        ->assertOk()
        ->assertJsonPath('marked', 1);

    test()->postJson(scopedMergeRoute('people-merge.not-duplicates.store'), ['pairs' => [['pavel', 'chekov']]])
        ->assertOk()
        ->assertJsonPath('marked', 0);
});

it('refuses a mark that names something that is not a person', function (): void {
    test()->actingAs(scopedMergeAdministrator());

    test()->postJson(scopedMergeRoute('people-merge.not-duplicates.store'), ['ids' => ['uhura', 'org-merge-cardiology']])
        ->assertStatus(422)
        ->assertJsonPath('message', 'The entry org-merge-cardiology is not a person.');

    test()->postJson(scopedMergeRoute('people-merge.not-duplicates.store'), ['ids' => ['uhura']])->assertStatus(422);
    test()->postJson(scopedMergeRoute('people-merge.not-duplicates.store'), [])->assertStatus(422);
    test()->postJson(scopedMergeRoute('people-merge.not-duplicates.store'), ['pairs' => [['uhura']]])->assertStatus(422);

    expect(scopedMergeMarkedPairs())->toBe([]);
});

it('forbids a user without the merge permission every not-duplicates endpoint', function (): void {
    $role = Role::make('cp_only');
    Assert::assertInstanceOf(StatamicRole::class, $role);
    $role->title('Control Panel only');
    $role->permissions(['access cp']);
    $role->save();

    $user = User::make();
    Assert::assertInstanceOf(FileStatamicUser::class, $user);
    $user->id((string) Str::uuid());
    $user->email('scoped-merge-plain@example.test');
    $user->assignRole('cp_only');
    $user->save();

    test()->actingAs($user);

    test()->postJson(scopedMergeRoute('people-merge.not-duplicates.store'), ['ids' => ['uhura', 'nyota']])->assertForbidden();
    test()->postJson(scopedMergeRoute('people-merge.not-duplicates.undo'), ['a' => 'uhura', 'b' => 'nyota'])->assertForbidden();
    test()->getJson(scopedMergeRoute('people-merge.not-duplicates'))->assertForbidden();

    expect(scopedMergeMarkedPairs())->toBe([]);
});

it('puts a marked pair back, and refuses a scoped user a pair out of scope', function (): void {
    $marks = new NotDuplicateMarks;
    $marks->mark('uhura', 'nyota', null);
    $marks->mark('chekov', 'pavel', null);

    test()->actingAs(scopedMergeEditor());

    test()->postJson(scopedMergeRoute('people-merge.not-duplicates.undo'), ['a' => 'chekov', 'b' => 'pavel'])
        ->assertStatus(422)
        ->assertJsonPath('message', 'You cannot change Chekov: they are not linked to an organization you edit for.');

    test()->postJson(scopedMergeRoute('people-merge.not-duplicates.undo'), ['a' => 'nyota', 'b' => 'uhura'])
        ->assertOk()
        ->assertJsonPath('undone', true);

    test()->postJson(scopedMergeRoute('people-merge.not-duplicates.undo'), ['a' => 'nyota', 'b' => 'uhura'])
        ->assertOk()
        ->assertJsonPath('undone', false);

    expect(scopedMergeMarkedPairs())->toBe([['chekov', 'pavel']]);
});

it('goes back with a message when a page, not a script, marks or puts back a pair', function (): void {
    test()->actingAs(scopedMergeEditor());

    test()->from('/cp/dashboard')
        ->post(scopedMergeRoute('people-merge.not-duplicates.store'), ['ids' => ['uhura', 'nyota']])
        ->assertRedirect('/cp/dashboard');

    expect(scopedMergeMarkedPairs())->toBe([['nyota', 'uhura']]);

    test()->from('/cp/dashboard')
        ->post(scopedMergeRoute('people-merge.not-duplicates.store'), ['ids' => ['uhura', 'chekov']])
        ->assertRedirect('/cp/dashboard');

    test()->from('/cp/dashboard')
        ->post(scopedMergeRoute('people-merge.not-duplicates.undo'), ['a' => 'uhura', 'b' => 'chekov'])
        ->assertRedirect('/cp/dashboard');

    test()->from('/cp/dashboard')
        ->post(scopedMergeRoute('people-merge.not-duplicates.undo'), ['a' => 'uhura', 'b' => 'nyota'])
        ->assertRedirect('/cp/dashboard');

    expect(scopedMergeMarkedPairs())->toBe([]);
});

it('lists the marked pairs to a scoped user only when both people are in scope, with who and when', function (): void {
    $marks = new NotDuplicateMarks;
    $marks->mark('uhura', 'nyota', null);
    $marks->mark('uhura', 'chekov', null);
    $marks->mark('chekov', 'pavel', null);

    test()->actingAs(scopedMergeEditor());

    test()->get(scopedMergeRoute('people-merge.not-duplicates'))
        ->assertOk()
        ->assertInertia(
            fn (AssertableInertia $page): AssertableInertia => $page
                ->component('aether-people::PeopleNotDuplicates', false)
                ->has('pairs', 1)
                ->where('pairs.0.a.id', 'nyota')
                ->where('pairs.0.b.id', 'uhura')
                ->where('pairs.0.by', null)
                ->has('pairs.0.at')
                ->where('undoUrl', scopedMergeRoute('people-merge.not-duplicates.undo'))
        );
});

it('lists every marked pair to an administrator, naming who marked it', function (): void {
    $admin = scopedMergeAdministrator();
    $adminId = $admin->id();
    Assert::assertIsString($adminId);

    $marks = new NotDuplicateMarks;
    $marks->mark('uhura', 'nyota', $adminId);
    $marks->mark('uhura', 'chekov', null);
    $marks->mark('chekov', 'pavel', null);

    test()->actingAs($admin);

    test()->get(scopedMergeRoute('people-merge.not-duplicates'))
        ->assertOk()
        ->assertInertia(
            fn (AssertableInertia $page): AssertableInertia => $page
                ->has('pairs', 3)
                ->where('pairs.0.by', 'scoped-merge-admin@example.test')
        );
});

/**
 * The clusters the widget lists, as sorted id lists, whose first member starts with the prefix.
 *
 * @return list<list<string>>
 */
function scopedMergeWidgetClustersNamed(string $prefix): array
{
    $view = (new DuplicatePeople)->html();
    Assert::assertInstanceOf(View::class, $view);

    /** @var list<array{member_ids: list<string>}> $clusters */
    $clusters = $view->getData()['clusters'];

    $named = [];

    foreach ($clusters as $cluster) {
        if (str_starts_with($cluster['member_ids'][0], $prefix)) {
            $ids = $cluster['member_ids'];
            sort($ids);
            $named[] = $ids;
        }
    }

    return $named;
}

it('leaves a marked pair out of the dashboard list without waiting for a scan', function (): void {
    scopedMergePerson('pair-a', ['npi' => '1000000009']);
    scopedMergePerson('pair-b', ['npi' => '1000000009']);

    test()->actingAs(scopedMergeAdministrator());
    app(DashboardScans::class)->scanDuplicates();

    expect(scopedMergeWidgetClustersNamed('pair-'))->toBe([['pair-a', 'pair-b']]);

    (new NotDuplicateMarks)->mark('pair-a', 'pair-b', null);

    // The saved scan still holds the cluster; the widget reads the marks as it renders
    expect(scopedMergeWidgetClustersNamed('pair-'))->toBe([]);
});

it('keeps a cluster of three listed while one of its pairs is still allowed', function (): void {
    foreach (['trio-a', 'trio-b', 'trio-c'] as $id) {
        scopedMergePerson($id, ['npi' => '1000000009']);
    }

    test()->actingAs(scopedMergeAdministrator());
    app(DashboardScans::class)->scanDuplicates();

    $marks = new NotDuplicateMarks;
    $marks->mark('trio-a', 'trio-b', null);
    $marks->mark('trio-a', 'trio-c', null);

    expect(scopedMergeWidgetClustersNamed('trio-'))->toBe([['trio-a', 'trio-b', 'trio-c']]);

    $marks->mark('trio-b', 'trio-c', null);

    expect(scopedMergeWidgetClustersNamed('trio-'))->toBe([]);
});

/**
 * The props of the Inertia page a request rendered.
 *
 * @param  TestResponse<Response>  $response
 * @return array<string, mixed>
 */
function scopedMergePageProps(TestResponse $response): array
{
    $props = [];

    $response->assertOk()->assertInertia(function (AssertableInertia $page) use (&$props): void {
        /** @var array{props: array<string, mixed>} $payload */
        $payload = $page->toArray();
        $props = $payload['props'];
    });

    return $props;
}

/**
 * The messages of the toasts waiting for the next page.
 *
 * @return list<array{message: string, type: string}>
 */
function scopedMergeToasts(): array
{
    /** @var list<Toast> $toasts */
    $toasts = session('_toasts', []);

    return array_map(static function (Toast $toast): array {
        /** @var array{message: string, type: string} $array */
        $array = $toast->toArray();

        return ['message' => $array['message'], 'type' => $array['type']];
    }, $toasts);
}

it('gives the Merge People page the links it needs', function (): void {
    test()->actingAs(scopedMergeAdministrator());

    $props = scopedMergePageProps(test()->get(scopedMergeRoute('people-merge.show', ['ids' => 'uhura,nyota'])));

    expect($props['notDuplicatesUrl'])->toBe(scopedMergeRoute('people-merge.not-duplicates.store'))
        ->and($props['dashboardUrl'])->toBe(scopedMergeRoute('index'));
});

it('shows each marked pair with both people, their edit links, who marked it, and the links the page needs', function (): void {
    $admin = scopedMergeAdministrator();
    $admin->set('name', 'Test Marker');
    $admin->save();

    $marks = new NotDuplicateMarks;
    test()->travelTo(now()->setDate(2026, 12, 30)->setTime(9, 0));
    $adminId = $admin->id();
    Assert::assertIsString($adminId);
    $marks->mark('uhura', 'nyota', $adminId);
    test()->travelTo(now()->setDate(2026, 12, 30)->setTime(10, 0));
    $marks->mark('chekov', 'pavel', 'a-user-that-was-deleted');

    test()->actingAs($admin);

    $props = scopedMergePageProps(test()->get(scopedMergeRoute('people-merge.not-duplicates')));

    /** @var list<array{a: array{id: string, title: string, edit_url: string}, b: array{id: string, title: string, edit_url: string}, by: string|null, at: string}> $pairs */
    $pairs = $props['pairs'];

    expect($props['undoUrl'])->toBe(scopedMergeRoute('people-merge.not-duplicates.undo'))
        ->and($props['mergeUrl'])->toBe(scopedMergeRoute('people-merge.show'))
        ->and($pairs)->toHaveCount(2)
        ->and($pairs[0]['a'])->toBe(['id' => 'nyota', 'title' => 'Nyota', 'edit_url' => scopedMergeEditUrl('nyota')])
        ->and($pairs[0]['b'])->toBe(['id' => 'uhura', 'title' => 'Uhura', 'edit_url' => scopedMergeEditUrl('uhura')])
        ->and($pairs[0]['by'])->toBe('Test Marker')
        ->and($pairs[0]['at'])->toBe('2026-12-30T09:00:00+00:00')
        ->and($pairs[1]['a']['title'])->toBe('Chekov')
        ->and($pairs[1]['by'])->toBeNull();

    // A user with no name is shown by email
    $admin->remove('name');
    $admin->save();

    $props = scopedMergePageProps(test()->get(scopedMergeRoute('people-merge.not-duplicates')));

    /** @var list<array{by: string|null}> $pairs */
    $pairs = $props['pairs'];

    expect($pairs[0]['by'])->toBe('scoped-merge-admin@example.test');
});

/**
 * The edit link of a person.
 */
function scopedMergeEditUrl(string $id): string
{
    $entry = Entry::find($id);
    Assert::assertInstanceOf(EntryItem::class, $entry);

    $url = $entry->editUrl();
    Assert::assertIsString($url);
    Assert::assertNotSame('', $url);

    return $url;
}

it('leaves a marked pair out of the page when one of its people is gone, and lists the rest', function (): void {
    test()->travelTo(now()->setDate(2026, 12, 30)->setTime(9, 0));

    // The earliest mark names an entry that does not exist, written into the data directly
    $holder = Entry::find('chekov');
    Assert::assertInstanceOf(EntryItem::class, $holder);
    $holder->set(NotDuplicateMarks::KEY, [['with' => 'ghost', 'by' => null, 'at' => '2026-12-30T08:00:00+00:00', 'shared' => []]]);
    $holder->saveQuietly();

    (new NotDuplicateMarks)->mark('uhura', 'nyota', null);

    test()->actingAs(scopedMergeAdministrator());

    $props = scopedMergePageProps(test()->get(scopedMergeRoute('people-merge.not-duplicates')));

    /** @var list<array{a: array{id: string}, b: array{id: string}}> $pairs */
    $pairs = $props['pairs'];

    expect(array_map(static fn (array $pair): string => $pair['a']['id'].'+'.$pair['b']['id'], $pairs))->toBe(['nyota+uhura']);
});

it('lists a scoped user the pairs in scope even when an earlier pair is out of it', function (): void {
    test()->travelTo(now()->setDate(2026, 12, 30)->setTime(9, 0));
    (new NotDuplicateMarks)->mark('chekov', 'pavel', null);
    test()->travelTo(now()->setDate(2026, 12, 30)->setTime(10, 0));
    (new NotDuplicateMarks)->mark('uhura', 'nyota', null);

    test()->actingAs(scopedMergeEditor());

    $props = scopedMergePageProps(test()->get(scopedMergeRoute('people-merge.not-duplicates')));

    /** @var list<array{a: array{id: string}, b: array{id: string}}> $pairs */
    $pairs = $props['pairs'];

    expect(array_map(static fn (array $pair): string => $pair['a']['id'].'+'.$pair['b']['id'], $pairs))->toBe(['nyota+uhura']);
});

it('says so with a message when a page marks a pair, and when it puts one back', function (): void {
    test()->actingAs(scopedMergeAdministrator());

    test()->from('/cp/dashboard')->post(scopedMergeRoute('people-merge.not-duplicates.store'), ['ids' => ['uhura', 'nyota']]);

    expect(session('success'))->toBe('Marked as different people.');

    session()->forget('success');

    test()->from('/cp/dashboard')->post(scopedMergeRoute('people-merge.not-duplicates.undo'), ['a' => 'uhura', 'b' => 'nyota']);

    expect(session('success'))->toBe('Put back. The pair may be listed as duplicates again.');
});

it('says why with a message when a page marks a pair it may not', function (): void {
    test()->actingAs(scopedMergeEditor());

    test()->from('/cp/dashboard')->post(scopedMergeRoute('people-merge.not-duplicates.store'), ['ids' => ['uhura', 'chekov']]);

    expect(scopedMergeToasts())->toBe([['message' => 'You cannot change Chekov: they are not linked to an organization you edit for.', 'type' => 'error']]);
});

it('marks all six pairs among four people, each once, even when an id is repeated', function (): void {
    test()->actingAs(scopedMergeAdministrator());

    test()->postJson(scopedMergeRoute('people-merge.not-duplicates.store'), ['ids' => ['uhura', 'nyota', 'chekov', 'pavel']])
        ->assertOk()
        ->assertJsonPath('marked', 6);

    expect(scopedMergeMarkedPairs())->toHaveCount(6);

    foreach (scopedMergeMarkedPairs() as [$a, $b]) {
        test()->postJson(scopedMergeRoute('people-merge.not-duplicates.undo'), ['a' => $a, 'b' => $b])->assertOk();
    }

    test()->postJson(scopedMergeRoute('people-merge.not-duplicates.store'), ['ids' => ['uhura', 'uhura', 'nyota', 'chekov']])
        ->assertOk()
        ->assertJsonPath('marked', 3);
});

it('refuses a mark or an undo whose fields are not what they should be', function (): void {
    test()->actingAs(scopedMergeAdministrator());

    $store = scopedMergeRoute('people-merge.not-duplicates.store');
    $undo = scopedMergeRoute('people-merge.not-duplicates.undo');

    test()->postJson($store, ['ids' => 'uhura,nyota'])->assertStatus(422);
    test()->postJson($store, ['ids' => [1, 2]])->assertStatus(422);
    test()->postJson($store, ['pairs' => 'uhura'])->assertStatus(422);
    test()->postJson($store, ['pairs' => ['ab']])->assertStatus(422);
    test()->postJson($store, ['pairs' => [[1, 2]]])->assertStatus(422);
    test()->postJson($store, ['pairs' => [['uhura', 'nyota', 'chekov']]])->assertStatus(422);
    test()->postJson($store, ['ids' => ['uhura', 'nyota'], 'pairs' => []])->assertStatus(422);
    test()->postJson($store, ['ids' => ['uhura', 'nobody']])->assertStatus(422)
        ->assertJsonPath('message', 'The entry nobody is not a person.');

    test()->postJson($undo, ['a' => 'uhura'])->assertStatus(422);
    test()->postJson($undo, ['b' => 'nyota'])->assertStatus(422);
    test()->postJson($undo, ['a' => 1, 'b' => 'nyota'])->assertStatus(422);
    test()->postJson($undo, ['a' => 'uhura', 'b' => 2])->assertStatus(422);

    expect(scopedMergeMarkedPairs())->toBe([]);
});

it('refuses a scoped user an undo when only the second person is out of scope', function (): void {
    (new NotDuplicateMarks)->mark('uhura', 'chekov', null);

    test()->actingAs(scopedMergeEditor());

    test()->postJson(scopedMergeRoute('people-merge.not-duplicates.undo'), ['a' => 'uhura', 'b' => 'chekov'])
        ->assertStatus(422)
        ->assertJsonPath('message', 'You cannot change Chekov: they are not linked to an organization you edit for.');

    expect(scopedMergeMarkedPairs())->toBe([['chekov', 'uhura']]);
});

it('keeps listing a cluster after an earlier one has been marked as different people', function (): void {
    foreach (['ca-a', 'ca-b'] as $id) {
        scopedMergePerson($id, ['npi' => '1000000011']);
    }

    foreach (['cb-a', 'cb-b'] as $id) {
        scopedMergePerson($id, ['npi' => '1000000012']);
    }

    test()->actingAs(scopedMergeAdministrator());
    app(DashboardScans::class)->scanDuplicates();

    $marks = new NotDuplicateMarks;

    // Whichever of the two clusters the widget lists first, the other one stays listed
    $marks->mark('ca-a', 'ca-b', null);

    expect(scopedMergeWidgetClustersNamed('ca-'))->toBe([])
        ->and(scopedMergeWidgetClustersNamed('cb-'))->toBe([['cb-a', 'cb-b']]);

    $marks->unmark('ca-a', 'ca-b');
    $marks->mark('cb-a', 'cb-b', null);

    expect(scopedMergeWidgetClustersNamed('cb-'))->toBe([])
        ->and(scopedMergeWidgetClustersNamed('ca-'))->toBe([['ca-a', 'ca-b']]);
});
