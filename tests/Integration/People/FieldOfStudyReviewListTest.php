<?php

declare(strict_types=1);

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Assert;
use Statamic\Auth\File\User as FileStatamicUser;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Role;
use Statamic\Facades\User;
use Symfony\Component\HttpKernel\Exception\HttpException;
use UAMSWeb\Aether\People\Http\Controllers\FieldOfStudyReviewController;
use UAMSWeb\Aether\People\Listeners\ForgetFieldOfStudyReviewsOnEntryDeleted;
use UAMSWeb\Aether\People\Listeners\PruneFieldOfStudyReviewsOnEntrySaved;
use UAMSWeb\Aether\People\Support\FieldOfStudyFreeTextUses;
use UAMSWeb\Aether\People\Support\FieldOfStudyReviewRegistrar;
use UAMSWeb\Aether\People\Support\FieldOfStudyReviewStore;
use UAMSWeb\Aether\People\Support\PeopleCollection;
use UAMSWeb\Aether\People\Widgets\FieldOfStudyReviews;

covers(ForgetFieldOfStudyReviewsOnEntryDeleted::class, PruneFieldOfStudyReviewsOnEntrySaved::class, FieldOfStudyFreeTextUses::class, FieldOfStudyReviewStore::class, FieldOfStudyReviewController::class, FieldOfStudyReviewRegistrar::class, FieldOfStudyReviews::class);

/**
 * The super admin review of free-text fields of study: the list of uses, the widget count, and the
 * approve, dismiss and clear actions (UAMS-Web/aether-people#423). The key and the value check are in
 * `FieldOfStudyReviewTest`.
 *
 * @command  vendor/bin/pest tests/Integration/People/FieldOfStudyReviewListTest.php
 */
beforeEach(function (): void {
    $directory = isolateStacheAndBlueprintsIn('field-of-study-review-list');

    // A mutant that drops the directory from a path would write a relative file; run from the test's own
    // directory so that file lands there and not in the working tree
    $this->workingDirectory = mustBeString(getcwd(), 'the working directory');
    chdir($directory);

    Cache::flush();
    test()->withoutMiddleware(PreventRequestForgery::class);
    test()->withoutVite();

    app()->instance(FieldOfStudyReviewStore::class, new FieldOfStudyReviewStore($directory.'/reviews'));
    $people = Collection::make(PeopleCollection::handle());
    $people->routes('/people/{slug}');
    $people->save();
    Collection::make('organizations')->save();
    Collection::make('pages')->save();
});

afterEach(function (): void {
    chdir(mustBeString($this->workingDirectory, 'the saved working directory'));
});

/**
 * Save a people entry with education rows.
 *
 * @param  list<mixed>  $rows
 */
function reviewListPerson(string $id, string $title, array $rows): void
{
    $entry = roleTitleScopeUnitEntry($id, PeopleCollection::handle(), ['title' => $title, 'education' => $rows]);
    mustBe(Statamic\Entries\Entry::class, $entry, 'the entry');
}

/**
 * An education row.
 *
 * @return array<string, mixed>
 */
function reviewListRow(string $id, string $value, string $degree = 'MD'): array
{
    return ['id' => $id, 'type' => 'post_secondary', 'enabled' => true, 'degree_free_text' => $degree, 'field_of_study_free_text' => $value];
}

/**
 * The URL of a route of the review, with a query when given.
 *
 * @param  array<string, string>  $query
 */
function reviewListUrl(string $route, array $query = []): string
{
    return mustBeString(cp_route('people-field-of-study-reviews.'.$route, $query), 'the review route');
}

/**
 * A persisted user, a super admin or not.
 */
function reviewListUser(bool $super, string $email): FileStatamicUser
{
    $user = User::make();
    Assert::assertInstanceOf(FileStatamicUser::class, $user);

    $user->id((string) Str::uuid());
    $user->email($email);

    if ($super) {
        $user->makeSuper();
    } else {
        // Reaches the Control Panel, so the controller's own check is what refuses the user
        $role = Role::make('cp_user');
        $role->permissions(['access cp']);
        $role->save();
        $user->assignRole('cp_user');
    }

    $user->save();

    return $user;
}

/**
 * The rows the list page sends for a request.
 *
 * @param  array<string, string>  $query
 * @return list<array<string, mixed>>
 */
function reviewListRows(array $query = []): array
{
    $rows = [];

    test()->get(reviewListUrl('index', $query))
        ->assertOk()
        ->assertInertia(function (AssertableInertia $page) use (&$rows): void {
            $rows = mustBeStringKeyed($page->toArray()['props'] ?? null, 'the page props')['rows'] ?? null;
        });

    /** @var list<array<string, mixed>> $rows */
    return $rows;
}

it('lists every use with its person, degree, value and the count of its value', function (): void {
    reviewListPerson('p1', 'Ada Lovelace', [reviewListRow('r1', 'Biostatistics', 'PhD'), ['id' => 'r2', 'field_of_study_free_text' => '   ']]);
    reviewListPerson('p2', 'Grace Hopper', [reviewListRow('r3', ' biostatistics '), reviewListRow('r4', 'Nursing informatics')]);
    reviewListPerson('p0', 'Row After Junk', ['junk', reviewListRow('r8', 'Zoology after a row that is not one')]);
    reviewListPerson('p3', 'No Free Text', ['not a row', ['id' => 'r6', 'field_of_study_free_text' => ['a list']], ['id' => 'r5', 'activity' => 'x']]);
    roleTitleScopeUnitEntry('elsewhere', 'pages', ['title' => 'Not a person', 'education' => [reviewListRow('r7', 'Biostatistics')]]);

    test()->actingAs(reviewListUser(true, 'review-list-all@example.test'));

    $rows = reviewListRows(['filter' => 'all']);

    expect($rows)->toHaveCount(4)
        ->and(array_column($rows, 'title'))->toBe(['Ada Lovelace', 'Grace Hopper', 'Grace Hopper', 'Row After Junk'])
        ->and(array_column($rows, 'value'))->toBe(['Biostatistics', 'biostatistics', 'Nursing informatics', 'Zoology after a row that is not one'])
        ->and(array_column($rows, 'value_count'))->toBe([2, 2, 1, 1])
        ->and($rows[0]['degree'])->toBe('PhD')
        ->and($rows[0]['field'])->toBe('field_of_study_free_text')
        ->and($rows[0]['status'])->toBeNull()
        ->and($rows[0]['state'])->toBe('unreviewed')
        ->and($rows[0]['by'])->toBe('')
        ->and($rows[0]['at'])->toBe('')
        ->and($rows[0]['edit_url'])->toContain('p1');

    test()->get(reviewListUrl('index'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('aether-people::FieldOfStudyReviews', false)
            ->where('useCount', 4)
            ->where('valueCount', 3)
            ->where('filter', 'unreviewed')
            ->where('sort', 'value')
            ->where('reviewUrl', reviewListUrl('review'))
            ->where('indexUrl', reviewListUrl('index')));
});

it('shows the reviewer by name, the stored id for a deleted user, and nothing for a review without one', function (): void {
    reviewListPerson('p1', 'Ada', [
        reviewListRow('r1', 'Biostatistics'),
        reviewListRow('r3', 'Toxicology'),
        reviewListRow('r4', 'Virology'),
    ]);
    $named = reviewListUser(true, 'review-list-named@example.test');
    $named->set('name', 'Grace Hopper');
    $named->save();

    test()->actingAs($named);

    $store = app(FieldOfStudyReviewStore::class);
    $store->record('p1', 'r1', 'Biostatistics', 'approved', mustBeString($named->id(), 'the named user id'), '2026-12-24T08:00:00-06:00');
    // A user deleted since the review, and a review stored before who was kept
    $store->record('p1', 'r3', 'Toxicology', 'dismissed', 'deleted-user-id', '2026-12-24T08:00:00-06:00');
    $store->record('p1', 'r4', 'Virology', 'approved', '', '2026-12-24T08:00:00-06:00');

    $reviewers = [];

    foreach (reviewListRows(['filter' => 'all']) as $row) {
        $reviewers[mustBeString($row['value'], 'the row value')] = $row['reviewer'];
    }

    expect($reviewers)->toBe([
        'Biostatistics' => 'Grace Hopper',
        'Toxicology' => 'deleted-user-id',
        'Virology' => '',
    ]);
});

it('shows the reviewer by email address when the user has no usable name', function (string $name): void {
    reviewListPerson('p1', 'Ada', [reviewListRow('r1', 'Genomics')]);
    $unnamed = reviewListUser(true, 'review-list-unnamed@example.test');
    $unnamed->set('name', $name);
    $unnamed->save();

    test()->actingAs($unnamed);

    app(FieldOfStudyReviewStore::class)->record('p1', 'r1', 'Genomics', 'approved', mustBeString($unnamed->id(), 'the unnamed user id'), '2026-12-24T08:00:00-06:00');

    expect(array_column(reviewListRows(['filter' => 'all']), 'reviewer'))->toBe(['review-list-unnamed@example.test']);
})->with(['empty' => [''], 'blank' => ['   ']]);

it('sorts by person and by how many uses hold the value', function (): void {
    reviewListPerson('p1', 'Zed', [reviewListRow('r1', 'Alpha')]);
    reviewListPerson('p2', 'Amy', [reviewListRow('r2', 'Beta'), reviewListRow('r3', 'Gamma')]);
    reviewListPerson('p3', 'Bob', [reviewListRow('r4', 'Gamma')]);

    test()->actingAs(reviewListUser(true, 'review-list-sort@example.test'));

    expect(array_column(reviewListRows(['sort' => 'person']), 'title'))->toBe(['Amy', 'Amy', 'Bob', 'Zed'])
        ->and(array_column(reviewListRows(['sort' => 'count']), 'value'))->toBe(['Gamma', 'Gamma', 'Alpha', 'Beta'])
        ->and(array_column(reviewListRows(['sort' => 'nonsense']), 'value'))->toBe(['Alpha', 'Beta', 'Gamma', 'Gamma']);
});

it('refuses anyone but a super admin the page and the review endpoint', function (): void {
    reviewListPerson('p1', 'Ada', [reviewListRow('r1', 'Biostatistics')]);
    $body = ['entry' => 'p1', 'row' => 'r1', 'field' => 'field_of_study_free_text', 'status' => 'approved', 'value' => 'Biostatistics'];

    test()->actingAs(reviewListUser(false, 'review-list-plain@example.test'));
    test()->get(reviewListUrl('index'))->assertForbidden();
    test()->post(reviewListUrl('review'), $body)->assertForbidden();

    expect(app(FieldOfStudyReviewStore::class)->status('p1', 'r1', 'Biostatistics'))->toBeNull();
});

it('approves, dismisses and clears a use, recording who and when', function (): void {
    reviewListPerson('p1', 'Ada', [reviewListRow('r1', 'Biostatistics')]);
    $user = reviewListUser(true, 'review-list-act@example.test');
    test()->actingAs($user);
    $url = reviewListUrl('review');
    $body = ['entry' => 'p1', 'row' => 'r1', 'field' => 'field_of_study_free_text', 'value' => 'Biostatistics'];
    $store = app(FieldOfStudyReviewStore::class);

    test()->post($url, $body + ['status' => 'approved'])->assertRedirect();
    $review = $store->review('p1', 'r1', 'Biostatistics');

    $approved = reviewListRows(['filter' => 'approved']);

    expect($approved)->toHaveCount(1)
        ->and($approved[0]['status'])->toBe('approved')
        ->and($approved[0]['state'])->toBe('approved')
        ->and($approved[0]['by'])->toBe($user->id())
        ->and($approved[0]['at'])->toBe($review['at'] ?? null);

    expect($review['status'] ?? null)->toBe('approved')
        ->and($review['by'] ?? null)->toBe($user->id())
        ->and(strtotime($review['at'] ?? ''))->toBeGreaterThan(time() - 60);

    test()->post($url, $body + ['status' => 'dismissed'])->assertRedirect();
    expect($store->status('p1', 'r1', 'Biostatistics'))->toBe('dismissed')
        ->and(array_column(reviewListRows(), 'value'))->toBe([])
        ->and(array_column(reviewListRows(['filter' => 'dismissed']), 'value'))->toBe(['Biostatistics']);

    test()->post($url, $body + ['status' => 'clear'])->assertRedirect();
    expect($store->status('p1', 'r1', 'Biostatistics'))->toBeNull()
        ->and(array_column(reviewListRows(), 'value'))->toBe(['Biostatistics']);
});

it('makes an approved use unreviewed again when its value changes, and drops it when the text is cleared', function (): void {
    reviewListPerson('p1', 'Ada', [reviewListRow('r1', 'Biostatistics')]);
    test()->actingAs(reviewListUser(true, 'review-list-change@example.test'));
    test()->post(reviewListUrl('review'), ['entry' => 'p1', 'row' => 'r1', 'field' => 'field_of_study_free_text', 'status' => 'approved', 'value' => 'Biostatistics'])->assertRedirect();
    expect(reviewListRows())->toBe([]);

    // The value changes on a save, which also rebuilds the cached list
    reviewListPerson('p1', 'Ada', [reviewListRow('r1', 'Biostatistics II')]);
    expect(array_column(reviewListRows(), 'value'))->toBe(['Biostatistics II']);

    // The text is cleared, so the row is no use at all
    reviewListPerson('p1', 'Ada', [reviewListRow('r1', '')]);
    expect(reviewListRows(['filter' => 'all']))->toBe([]);

    // And an entry deleted drops its uses
    reviewListPerson('p2', 'Grace', [reviewListRow('r2', 'Nursing')]);
    expect(reviewListRows(['filter' => 'all']))->toHaveCount(1);
    mustBe(Statamic\Entries\Entry::class, Entry::find('p2'), 'the entry')->delete();
    expect(reviewListRows(['filter' => 'all']))->toBe([]);
});

it('stores no review when the entry holds another text than the page showed (UAMS-Web/aether-people#507)', function (string $status): void {
    reviewListPerson('p1', 'Ada', [reviewListRow('r1', 'Biostatistics II')]);
    test()->actingAs(reviewListUser(true, 'review-list-value@example.test'));

    test()->post(reviewListUrl('review'), ['entry' => 'p1', 'row' => 'r1', 'field' => 'field_of_study_free_text', 'status' => $status, 'value' => 'Biostatistics'])
        ->assertRedirect()
        ->assertSessionHas('error', 'This text changed after the page was opened, so nothing was saved. Review the new text.')
        ->assertSessionMissing('success');

    $store = app(FieldOfStudyReviewStore::class);

    expect($store->status('p1', 'r1', 'Biostatistics II'))->toBeNull()
        ->and($store->status('p1', 'r1', 'Biostatistics'))->toBeNull();
})->with(['approved', 'dismissed']);

it('reviews a text with outer spaces, which the request may have lost, and clears one without its text', function (string $held): void {
    reviewListPerson('p1', 'Ada', [reviewListRow('r1', $held)]);
    test()->actingAs(reviewListUser(true, 'review-list-spaces@example.test'));
    $body = ['entry' => 'p1', 'row' => 'r1', 'field' => 'field_of_study_free_text'];
    $store = app(FieldOfStudyReviewStore::class);

    test()->post(reviewListUrl('review'), $body + ['status' => 'approved', 'value' => 'Biostatistics'])->assertRedirect();
    expect($store->status('p1', 'r1', $held))->toBe('approved');

    test()->post(reviewListUrl('review'), $body + ['status' => 'clear'])->assertRedirect();
    expect($store->status('p1', 'r1', $held))->toBeNull();
})->with([
    'spaces' => [' Biostatistics '],
    'no-break space' => ["Biostatistics\u{00A0}"],
    'zero-width space' => ["\u{200B}Biostatistics"],
]);

it('refuses a review of a row or entry that does not exist, or whose text is blank', function (array $body): void {
    reviewListPerson('p1', 'Ada', [reviewListRow('r1', 'Biostatistics'), reviewListRow('r2', '   '), ['id' => 'r3', 'degree_free_text' => 'MD']]);
    roleTitleScopeUnitEntry('other', 'pages', ['education' => [reviewListRow('r9', 'Elsewhere')]]);
    test()->actingAs(reviewListUser(true, 'review-list-refuse@example.test'));

    test()->post(reviewListUrl('review'), $body + ['status' => 'approved', 'field' => 'field_of_study_free_text', 'value' => 'Biostatistics'])->assertNotFound();

    expect(app(FieldOfStudyReviewStore::class)->status('p1', 'r2', ''))->toBeNull();
})->with([
    'unknown row' => [['entry' => 'p1', 'row' => 'nope']],
    'unknown entry' => [['entry' => 'nope', 'row' => 'r1']],
    'entry of another collection' => [['entry' => 'other', 'row' => 'r9']],
    'row whose text is blank' => [['entry' => 'p1', 'row' => 'r2']],
    'row without the field' => [['entry' => 'p1', 'row' => 'r3']],
]);

it('refuses a review request that is not well formed, naming the field', function (array $body, string $invalid): void {
    reviewListPerson('p1', 'Ada', [reviewListRow('r1', 'Biostatistics')]);
    test()->actingAs(reviewListUser(true, 'review-list-invalid@example.test'));
    $valid = ['entry' => 'p1', 'row' => 'r1', 'field' => 'field_of_study_free_text', 'status' => 'approved', 'value' => 'Biostatistics'];

    test()->post(reviewListUrl('review'), array_filter($body + $valid, static fn (mixed $value): bool => $value !== null))->assertSessionHasErrors($invalid);

    expect(app(FieldOfStudyReviewStore::class)->status('p1', 'r1', 'Biostatistics'))->toBeNull();
})->with([
    'no entry' => [['entry' => null], 'entry'],
    'entry that is a list' => [['entry' => ['p1']], 'entry'],
    'no row' => [['row' => null], 'row'],
    'row that is a list' => [['row' => ['r1']], 'row'],
    'no field' => [['field' => null], 'field'],
    'field that is a list' => [['field' => ['field_of_study_free_text']], 'field'],
    'field that is not reviewed' => [['field' => 'degree_free_text'], 'field'],
    'no status' => [['status' => null], 'status'],
    'no value' => [['value' => null], 'value'],
    'value that is a list' => [['value' => ['Biostatistics']], 'value'],
    'status that is a list' => [['status' => ['approved']], 'status'],
    'status that does not exist' => [['status' => 'maybe'], 'status'],
]);

it('refuses a review when no user is signed in', function (): void {
    reviewListPerson('p1', 'Ada', [reviewListRow('r1', 'Biostatistics')]);
    $controller = app(FieldOfStudyReviewController::class);

    expect(fn (): mixed => $controller->review(Request::create('/', 'POST'), app(FieldOfStudyReviewStore::class)))
        ->toThrow(HttpException::class);
});

it('tells the user the review was saved', function (): void {
    reviewListPerson('p1', 'Ada', [reviewListRow('r1', 'Biostatistics')]);
    test()->actingAs(reviewListUser(true, 'review-list-toast@example.test'));

    test()->post(reviewListUrl('review'), ['entry' => 'p1', 'row' => 'r1', 'field' => 'field_of_study_free_text', 'status' => 'approved', 'value' => 'Biostatistics'])
        ->assertSessionHas('success', 'Review saved.');
});

it('lists a use whose row has no id without a way to review it', function (): void {
    reviewListPerson('p1', 'Ada', [['field_of_study_free_text' => 'Biostatistics']]);
    test()->actingAs(reviewListUser(true, 'review-list-noid@example.test'));

    $rows = reviewListRows();

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['row_id'])->toBe('');
});

it('shows the widget a count of unreviewed uses with a link, to a super admin only', function (): void {
    reviewListPerson('p1', 'Ada', [reviewListRow('r1', 'Biostatistics'), reviewListRow('r2', 'Nursing'), reviewListRow('r3', 'Informatics')]);
    app(FieldOfStudyReviewStore::class)->record('p1', 'r1', 'Biostatistics', 'approved');

    expect((new FieldOfStudyReviews)->html())->toBe('');

    test()->actingAs(reviewListUser(false, 'review-list-widget-plain@example.test'));
    expect((new FieldOfStudyReviews)->html())->toBe('');

    test()->actingAs(reviewListUser(true, 'review-list-widget-super@example.test'));
    $view = (new FieldOfStudyReviews)->html();
    Assert::assertInstanceOf(View::class, $view);

    expect($view->getData()['unreviewed'])->toBe(2)
        ->and($view->getData()['total'])->toBe(3)
        ->and($view->getData()['url'])->toBe(reviewListUrl('index'));

    $html = $view->render();

    expect($html)->toContain('data-field-of-study-review-count="2"')
        ->and($html)->toContain(reviewListUrl('index'));
});

it('reads the entries once while the scan is cached', function (): void {
    reviewListPerson('p1', 'Ada', [reviewListRow('r1', 'Biostatistics')]);
    $uses = app(FieldOfStudyFreeTextUses::class);
    $uses->uses();

    // An entry written behind the listeners' back is not seen until the cache is dropped
    $late = mustBe(Statamic\Entries\Entry::class, Entry::make(), 'the entry');
    $late->collection(PeopleCollection::handle());
    $late->id('p2');
    $late->slug('p2');
    $late->data(['title' => 'Grace', 'education' => [reviewListRow('r2', 'Nursing')]]);
    $late->saveQuietly();

    expect($uses->uses())->toHaveCount(1);

    FieldOfStudyFreeTextUses::forget();

    expect($uses->uses())->toHaveCount(2);
});

it('names the degree term and the organization when a row has no degree text', function (): void {
    roleTitleScopeUnitEntry('org1', 'organizations', ['title' => 'College of Public Health']);
    reviewListPerson('p1', 'Ada', [['id' => 'r1', 'activity' => ['credentials::ms'], 'organization' => ['org1'], 'field_of_study_free_text' => 'Biostatistics']]);
    test()->actingAs(reviewListUser(true, 'review-list-labels@example.test'));

    $rows = reviewListRows();

    expect($rows[0]['degree'])->toBe('ms')
        ->and($rows[0]['organization'])->toBe('College of Public Health');
});

it('orders the uses by value and then person, ignoring case', function (): void {
    reviewListPerson('p1', 'Zed', [reviewListRow('r1', 'beta')]);
    reviewListPerson('p2', 'amy', [reviewListRow('r2', 'beta')]);
    reviewListPerson('p3', 'Cy', [reviewListRow('r3', 'Alpha')]);
    reviewListPerson('p4', 'Di', [reviewListRow('r4', 'Alpha')]);
    reviewListPerson('p5', 'Bo', [reviewListRow('r5', 'Alpha')]);

    $uses = app(FieldOfStudyFreeTextUses::class)->uses();

    expect(array_map(static fn (array $use): string => $use['value'].'/'.$use['title'], $uses))
        ->toBe(['Alpha/Bo', 'Alpha/Cy', 'Alpha/Di', 'beta/amy', 'beta/Zed']);
});

it('trims the degree text, and takes the degree term when the text is blank', function (): void {
    reviewListPerson('p1', 'Ada', [
        ['id' => 'r1', 'degree_free_text' => '  PhD  ', 'field_of_study_free_text' => 'A'],
        ['id' => 'r2', 'degree_free_text' => '   ', 'activity' => 'credentials::ms', 'field_of_study_free_text' => 'B'],
        ['id' => 'r3', 'field_of_study_free_text' => 'C'],
        ['id' => 'r4', 'activity' => 'md', 'field_of_study_free_text' => 'D'],
    ]);

    $uses = app(FieldOfStudyFreeTextUses::class)->uses();

    expect(array_column($uses, 'degree'))->toBe(['PhD', 'ms', '', 'md'])
        ->and(array_column($uses, 'organization'))->toBe(['', '', '', '']);
});

it('falls back to the slug when an entry has no title', function (): void {
    foreach ([['id' => 'p1', 'slug' => 'ada-l', 'title' => ''], ['id' => 'p2', 'slug' => 'grace-h']] as $data) {
        $entry = mustBe(Statamic\Entries\Entry::class, Entry::make(), 'the entry');
        $entry->collection(PeopleCollection::handle());
        $entry->id($data['id']);
        $entry->slug($data['slug']);
        $entry->data(['title' => $data['title'] ?? null, 'education' => [reviewListRow('r-'.$data['id'], 'Biostatistics')]]);
        $entry->saveQuietly();
    }

    expect(array_column(app(FieldOfStudyFreeTextUses::class)->uses(), 'title'))->toBe(['ada-l', 'grace-h']);
});

it('filters the uses by review state, whatever order they come in', function (): void {
    reviewListPerson('p1', 'Ada', [reviewListRow('r1', 'Alpha'), reviewListRow('r2', 'Beta'), reviewListRow('r3', 'Gamma')]);
    $store = app(FieldOfStudyReviewStore::class);
    $store->record('p1', 'r1', 'Alpha', 'approved');
    $store->record('p1', 'r3', 'Gamma', 'dismissed');

    test()->actingAs(reviewListUser(true, 'review-list-filter@example.test'));

    expect(array_column(reviewListRows(), 'value'))->toBe(['Beta'])
        ->and(array_column(reviewListRows(['filter' => 'unreviewed']), 'value'))->toBe(['Beta'])
        ->and(array_column(reviewListRows(['filter' => 'approved']), 'value'))->toBe(['Alpha'])
        ->and(array_column(reviewListRows(['filter' => 'dismissed']), 'value'))->toBe(['Gamma'])
        ->and(array_column(reviewListRows(['filter' => 'all']), 'value'))->toBe(['Alpha', 'Beta', 'Gamma'])
        ->and(array_column(reviewListRows(['filter' => 'nonsense']), 'value'))->toBe(['Beta']);
});
