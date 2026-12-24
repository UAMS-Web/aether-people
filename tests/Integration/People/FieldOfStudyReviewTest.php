<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Statamic\Facades\Collection;
use UAMSWeb\Aether\People\Listeners\ForgetFieldOfStudyReviewsOnEntryDeleted;
use UAMSWeb\Aether\People\Listeners\PruneFieldOfStudyReviewsOnEntrySaved;
use UAMSWeb\Aether\People\Support\FieldOfStudyReviewStore;
use UAMSWeb\Aether\People\Support\PeopleCollection;

covers(FieldOfStudyReviewStore::class, ForgetFieldOfStudyReviewsOnEntryDeleted::class, PruneFieldOfStudyReviewsOnEntrySaved::class);

/**
 * A free-text field of study review is keyed by entry id and education row id, and holds the value it
 * reviewed (UAMS-Web/aether-people#443). Education rows carry an `id` from the replicator and from the
 * importer, so a row keeps its review through a reorder, and a changed value reads as unreviewed.
 *
 * @command  vendor/bin/pest tests/Integration/People/FieldOfStudyReviewTest.php
 */
beforeEach(function (): void {
    $directory = isolateStacheAndBlueprintsIn('field-of-study-review');
    $this->reviewDirectory = $directory.'/reviews';

    // A mutant that drops the directory from a path would write a relative file; run from the test's own
    // directory so that file lands there and not in the working tree
    $this->workingDirectory = mustBeString(getcwd(), 'the working directory');
    chdir($directory);
    app()->instance(FieldOfStudyReviewStore::class, new FieldOfStudyReviewStore($this->reviewDirectory));
    Collection::make(PeopleCollection::handle())->save();
});

afterEach(function (): void {
    chdir(mustBeString($this->workingDirectory, 'the saved working directory'));
});

/**
 * The store the listeners and the test share.
 */
function fieldOfStudyReviewStore(): FieldOfStudyReviewStore
{
    return mustBe(FieldOfStudyReviewStore::class, app(FieldOfStudyReviewStore::class), 'the review store');
}

/**
 * Education rows, each with an id and a free-text field of study.
 *
 * @param  array<string, string>  $rows  Value by row id, in order
 * @return list<array{id: string, type: string, enabled: bool, field_of_study_free_text: string}>
 */
function fieldOfStudyRows(array $rows): array
{
    $education = [];

    foreach ($rows as $id => $value) {
        $education[] = ['id' => (string) $id, 'type' => 'post_secondary', 'enabled' => true, 'field_of_study_free_text' => $value];
    }

    return $education;
}

it('keeps a review when the rows are reordered', function (): void {
    $store = fieldOfStudyReviewStore();
    $store->record('entry-1', 'rowAAAAA', 'Biostatistics', 'approved');

    // The rows swap places; the review is found by the row id, not the position
    $rows = fieldOfStudyRows(['rowBBBBB' => 'Nursing', 'rowAAAAA' => 'Biostatistics']);
    [$first, $second] = $rows;

    expect($store->status('entry-1', $second['id'], $second['field_of_study_free_text']))->toBe('approved')
        ->and($store->status('entry-1', $first['id'], $first['field_of_study_free_text']))->toBeNull();
});

it('reads a review as unreviewed once the row value changed', function (): void {
    $store = fieldOfStudyReviewStore();
    $store->record('entry-1', 'rowAAAAA', 'Biostatistics', 'dismissed');

    expect($store->status('entry-1', 'rowAAAAA', 'Biostatistics'))->toBe('dismissed')
        ->and($store->status('entry-1', 'rowAAAAA', 'Biostatistics II'))->toBeNull();
});

it('does not count surrounding whitespace as a change of value', function (): void {
    $store = fieldOfStudyReviewStore();
    $store->record('entry-1', 'rowAAAAA', 'Biostatistics', 'approved');

    expect($store->status('entry-1', 'rowAAAAA', "  Biostatistics\n"))->toBe('approved');
});

it('keeps the reviews of one entry apart from another', function (): void {
    $store = fieldOfStudyReviewStore();
    $store->record('entry-1', 'rowAAAAA', 'Biostatistics', 'approved');

    expect($store->status('entry-2', 'rowAAAAA', 'Biostatistics'))->toBeNull();
});

it('leaves no review of a deleted entry', function (): void {
    $entry = roleTitleScopeUnitEntry('person-1', PeopleCollection::handle(), ['education' => fieldOfStudyRows(['rowAAAAA' => 'Biostatistics'])]);
    roleTitleScopeUnitEntry('person-2', PeopleCollection::handle(), ['education' => fieldOfStudyRows(['rowBBBBB' => 'Nursing'])]);
    $store = fieldOfStudyReviewStore();
    $store->record('person-1', 'rowAAAAA', 'Biostatistics', 'approved');
    $store->record('person-2', 'rowBBBBB', 'Nursing', 'approved');

    $entry->delete();

    expect(File::exists($this->reviewDirectory.'/person-1.json'))->toBeFalse()
        ->and($store->status('person-1', 'rowAAAAA', 'Biostatistics'))->toBeNull()
        ->and($store->status('person-2', 'rowBBBBB', 'Nursing'))->toBe('approved');
});

it('drops the review of a row the saved entry no longer holds', function (): void {
    $entry = roleTitleScopeUnitEntry('person-1', PeopleCollection::handle(), ['education' => fieldOfStudyRows(['rowAAAAA' => 'Biostatistics', 'rowBBBBB' => 'Nursing'])]);
    $store = fieldOfStudyReviewStore();
    $store->record('person-1', 'rowAAAAA', 'Biostatistics', 'approved');
    $store->record('person-1', 'rowBBBBB', 'Nursing', 'dismissed');

    // Remove the first row and save
    $entry->set('education', fieldOfStudyRows(['rowBBBBB' => 'Nursing']));
    $entry->save();

    expect($store->status('person-1', 'rowAAAAA', 'Biostatistics'))->toBeNull()
        ->and($store->status('person-1', 'rowBBBBB', 'Nursing'))->toBe('dismissed');
});

it('removes the file once no row of the entry is left', function (): void {
    $entry = roleTitleScopeUnitEntry('person-1', PeopleCollection::handle(), ['education' => fieldOfStudyRows(['rowAAAAA' => 'Biostatistics'])]);
    fieldOfStudyReviewStore()->record('person-1', 'rowAAAAA', 'Biostatistics', 'approved');

    $entry->set('education', []);
    $entry->save();

    expect(File::exists($this->reviewDirectory.'/person-1.json'))->toBeFalse();
});

it('leaves the reviews of an entry in another collection alone', function (): void {
    Collection::make('organizations')->save();
    $entry = roleTitleScopeUnitEntry('org-1', 'organizations');
    fieldOfStudyReviewStore()->record('org-1', 'rowAAAAA', 'Biostatistics', 'approved');

    $entry->save();
    $entry->delete();

    expect(fieldOfStudyReviewStore()->status('org-1', 'rowAAAAA', 'Biostatistics'))->toBe('approved');
});

it('refuses an entry id that is not a plain token', function (string $id): void {
    expect(fn () => fieldOfStudyReviewStore()->record($id, 'rowAAAAA', 'Biostatistics', 'approved'))->toThrow(InvalidArgumentException::class);
})->with(['../escape', 'a/b', '.hidden', '']);

it('refuses to record a review for a row with no id', function (): void {
    expect(fn () => fieldOfStudyReviewStore()->record('entry-1', '', 'Biostatistics', 'approved'))->toThrow(InvalidArgumentException::class);
});

it('keeps reviews under the add-on directory in storage when no directory is given', function (): void {
    $entryId = 'default-path-'.uniqid('', true);
    $path = storage_path('statamic/aether-people/field-of-study-reviews/'.$entryId.'.json');
    $store = new FieldOfStudyReviewStore;

    try {
        $store->record($entryId, 'rowAAAAA', 'Biostatistics', 'approved');

        expect(File::exists($path))->toBeTrue()
            ->and($store->status($entryId, 'rowAAAAA', 'Biostatistics'))->toBe('approved');
    } finally {
        $store->forgetEntry($entryId);
    }

    expect(File::exists($path))->toBeFalse();
});

it('writes a review into the directory it is given', function (): void {
    fieldOfStudyReviewStore()->record('entry-1', 'rowAAAAA', 'Biostatistics', 'approved');

    expect(File::exists($this->reviewDirectory.'/entry-1.json'))->toBeTrue();
});

it('records who made a review and when, and reads both back', function (): void {
    $store = fieldOfStudyReviewStore();
    $store->record('entry-1', 'rowAAAAA', 'Biostatistics', 'approved', 'user-1', '2026-12-24T01:02:03+00:00');
    $store->record('entry-1', 'rowBBBBB', 'Nursing', 'dismissed');

    expect($store->review('entry-1', 'rowAAAAA', 'Biostatistics'))->toBe(['status' => 'approved', 'by' => 'user-1', 'at' => '2026-12-24T01:02:03+00:00'])
        ->and($store->review('entry-1', 'rowBBBBB', 'Nursing'))->toBe(['status' => 'dismissed', 'by' => '', 'at' => ''])
        ->and($store->review('entry-1', 'rowAAAAA', 'Biostatistics II'))->toBeNull();
});

it('reads a review stored without who and when as made by nobody', function (): void {
    File::ensureDirectoryExists($this->reviewDirectory);
    File::put($this->reviewDirectory.'/entry-1.json', json_encode(['rowAAAAA' => ['hash' => hash('sha256', 'Biostatistics'), 'status' => 'approved']], JSON_THROW_ON_ERROR));

    expect(fieldOfStudyReviewStore()->review('entry-1', 'rowAAAAA', 'Biostatistics'))->toBe(['status' => 'approved', 'by' => '', 'at' => '']);
});

it('clears one review and leaves the others, removing the file with the last', function (): void {
    $store = fieldOfStudyReviewStore();
    $store->record('entry-1', 'rowAAAAA', 'Biostatistics', 'approved');
    $store->record('entry-1', 'rowBBBBB', 'Nursing', 'dismissed');

    $store->clear('entry-1', 'rowAAAAA');

    expect($store->status('entry-1', 'rowAAAAA', 'Biostatistics'))->toBeNull()
        ->and($store->status('entry-1', 'rowBBBBB', 'Nursing'))->toBe('dismissed');

    $store->clear('entry-1', 'rowBBBBB');
    $store->clear('entry-1', 'rowNotThere');

    expect(File::exists($this->reviewDirectory.'/entry-1.json'))->toBeFalse();
});
