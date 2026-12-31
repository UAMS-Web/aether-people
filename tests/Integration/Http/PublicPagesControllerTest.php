<?php

declare(strict_types=1);

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Collection as IlluminateCollection;
use Illuminate\Support\Str;
use PHPUnit\Framework\Assert;
use Statamic\Auth\File\Role as StatamicRole;
use Statamic\Auth\File\User as FileStatamicUser;
use Statamic\Contracts\Auth\RoleRepository as RoleRepositoryContract;
use Statamic\Entries\Entry as EntryItem;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Role;
use Statamic\Facades\Site;
use Statamic\Facades\User;
use Statamic\Fields\Field;
use UAMSWeb\Aether\People\Fieldtypes\PublicPages;
use UAMSWeb\Aether\People\Http\Controllers\PublicPagesController;
use UAMSWeb\Aether\People\Lenses\LensGate;
use UAMSWeb\Aether\People\Lenses\PeopleLensRegistry;
use UAMSWeb\Aether\People\Support\PublicPagesRegistrar;

covers(PublicPagesController::class, PublicPagesRegistrar::class, PublicPages::class);

/**
 * The Public pages field of the entry editor (UAMS-Web/aether-people#551): its rows endpoint, the address it
 * hands the form, and the blueprint's promise that it stores nothing.
 *
 * @command  vendor/bin/pest tests/Integration/Http/PublicPagesControllerTest.php
 */

/**
 * A user, a super user or one with no role.
 */
function publicPagesUser(bool $super): void
{
    $user = User::make();
    Assert::assertInstanceOf(FileStatamicUser::class, $user);

    $user->id((string) Str::uuid());
    $user->email($super ? 'public-pages-admin@example.test' : 'public-pages-nobody@example.test');

    if ($super) {
        $user->makeSuper();
    } else {
        // May open the Control Panel and nothing else, so only the entry check can refuse the request
        $role = Role::make('cp_only');
        Assert::assertInstanceOf(StatamicRole::class, $role);
        $role->title('Control Panel only');
        $role->permissions(['access cp']);
        $role->save();
        $user->assignRole('cp_only');
    }

    $user->save();

    test()->actingAs($user);
}

/**
 * Persist an entry in a collection.
 *
 * @param  array<string, mixed>  $data
 */
function publicPagesSavedEntry(string $collection, string $id, array $data = []): EntryItem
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

    return $entry;
}

/**
 * Persist a `people` entry.
 *
 * @param  array<string, mixed>  $data
 */
function publicPagesSavedPerson(string $id, array $data = []): EntryItem
{
    return publicPagesSavedEntry('people', $id, $data);
}

/**
 * The rows endpoint for an entry id.
 */
function publicPagesRowsUrl(string $id): string
{
    $url = cp_route('people-public-pages', ['person' => $id]);
    Assert::assertIsString($url);

    return $url;
}

beforeEach(function (): void {
    $directory = isolateStacheAndBlueprintsIn('public-pages');

    // Roles saved by a test go into the throwaway directory, never a tracked file
    app(RoleRepositoryContract::class)->path($directory.'/roles.yaml');

    test()->withoutMiddleware(PreventRequestForgery::class);
    $people = Collection::make('people');
    $people->routes('/people/{slug}');
    $people->save();

    config()->set('people_lenses.lenses', []);
    Site::setSites(['default' => ['name' => 'Main site', 'locale' => 'en_US', 'url' => 'http://localhost/']]);
});

it('lists the rows of a saved person for an editor who may view the entry', function (): void {
    publicPagesUser(true);
    publicPagesSavedPerson('ada');
    app(PeopleLensRegistry::class)->register('late', ['template' => 'people/x', 'route' => 'late/{slug}', 'label' => 'Late profile']);

    test()->getJson(publicPagesRowsUrl('ada'))
        ->assertOk()
        ->assertJsonPath('rows.0.handle', 'profile')
        ->assertJsonPath('rows.0.links.0.url', 'http://localhost/people/ada')
        ->assertJsonPath('rows.1.name', 'Late profile')
        ->assertJsonPath('rows.1.links.0.url', 'http://localhost/late/ada');
});

it('gives an editor who may not view the entry no rows', function (): void {
    publicPagesUser(false);
    publicPagesSavedPerson('ada');

    test()->getJson(publicPagesRowsUrl('ada'))
        ->assertForbidden()
        ->assertJsonMissingPath('rows');
});

it('answers 404 for an id that is no person', function (): void {
    publicPagesUser(true);
    Collection::make('pages')->save();
    publicPagesSavedEntry('pages', 'a-page');

    test()->getJson(publicPagesRowsUrl('nobody'))->assertNotFound();
    test()->getJson(publicPagesRowsUrl('a-page'))->assertNotFound();
});

it('reads the entry and writes nothing to it', function (): void {
    publicPagesUser(true);
    $person = publicPagesSavedPerson('ada', ['visibility_level' => 'listed']);
    $path = $person->path();
    $before = [is_string($path) ? file_get_contents($path) : null, mustBe(IlluminateCollection::class, $person->data(), 'the entry data')->all()];

    test()->getJson(publicPagesRowsUrl('ada'))->assertOk()->assertJsonPath('rows.0.reason', 'Public visibility is Listed');

    $after = Entry::find('ada');
    Assert::assertInstanceOf(EntryItem::class, $after);

    expect([is_string($path) ? file_get_contents($path) : null, mustBe(IlluminateCollection::class, $after->data(), 'the entry data')->all()])->toBe($before);
});

it('hands the form the rows address of a saved entry, and none for an entry not saved yet', function (): void {
    $saved = publicPagesSavedPerson('ada');
    $field = new Field('public_pages', ['type' => 'public_pages']);
    $field->setParent($saved);

    $fieldtype = new PublicPages;
    $fieldtype->setField($field);

    $unsaved = new Field('public_pages', ['type' => 'public_pages']);
    $none = new PublicPages;
    $none->setField($unsaved);

    expect($fieldtype->preload())->toBe(['rows_url' => publicPagesRowsUrl('ada')])
        ->and($none->preload())->toBe(['rows_url' => null])
        ->and(PublicPagesRegistrar::url('ada'))->toBe(publicPagesRowsUrl('ada'));
});

it('makes no gate check while the entry opens', function (): void {
    $gate = Mockery::mock(LensGate::class);
    $gate->shouldNotReceive('passes');

    app()->instance(LensGate::class, $gate);
    config()->set('people_lenses.lenses', ['probe' => ['template' => 'people/x', 'route' => 'probe/{slug}', 'gate' => LensGate::class]]);
    $saved = publicPagesSavedPerson('ada');
    $field = new Field('public_pages', ['type' => 'public_pages']);
    $field->setParent($saved);

    $fieldtype = new PublicPages;
    $fieldtype->setField($field);

    $fieldtype->preload();
    $fieldtype->preProcess(null);
    $fieldtype->process(null);
});

it('is offered in no blueprint, with its component and icon', function (): void {
    $fieldtype = new PublicPages;

    expect($fieldtype->selectable())->toBeFalse()
        ->and($fieldtype->selectableInForms())->toBeFalse()
        ->and($fieldtype->component())->toBe('public_pages')
        ->and($fieldtype->icon())->toBe('fieldtype-link');
});

it('gives no rows address when the field is not attached or its entry has an empty id', function (): void {
    $detached = new PublicPages;

    $empty = new EntryItem;
    $empty->id('');

    $field = new Field('public_pages', ['type' => 'public_pages']);
    $field->setParent($empty);

    $blank = new PublicPages;
    $blank->setField($field);

    expect($detached->preload())->toBe(['rows_url' => null])
        ->and($blank->preload())->toBe(['rows_url' => null]);
});
