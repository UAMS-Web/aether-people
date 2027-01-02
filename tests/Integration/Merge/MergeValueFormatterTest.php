<?php

declare(strict_types=1);

// cspell:ignore ɪɡˈzæmpəl

use PHPUnit\Framework\Assert;
use Statamic\Entries\Entry as EntryClass;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry;
use Statamic\Facades\Taxonomy as TaxonomyFacade;
use Statamic\Facades\Term;
use Statamic\Taxonomies\Taxonomy;
use Statamic\Taxonomies\Term as TaxonomyTerm;
use UAMSWeb\Aether\People\Merge\MergeValueFormatter;
use UAMSWeb\Aether\People\Merge\PeopleMergeService;
use UAMSWeb\Aether\People\Merge\RedirectsGlobalWriter;
use UAMSWeb\Aether\People\Tests\Support\HostFakes;

covers(MergeValueFormatter::class, PeopleMergeService::class);

/**
 * What the Merge People screen shows for a value that is not plain text (UAMS-Web/aether-people#546).
 * Every person here is made up.
 *
 * @command vendor/bin/pest tests/Integration/Merge/MergeValueFormatterTest.php
 */

/**
 * Persist a people collection, a blueprint of mixed field types, a taxonomy with one term and two related entries.
 */
function mvfBoot(): void
{
    isolateStacheAndBlueprintsIn('merge-value-formatter');

    $people = CollectionFacade::make(PeopleMergeService::peopleCollection());
    $people->title('People');
    $people->routes('/people/{slug}');
    $people->save();

    $blueprint = Blueprint::makeFromFields([
        'legal_name' => ['type' => 'person_name', 'display' => 'Legal Name'],
        'is_active' => ['type' => 'toggle', 'display' => 'Active'],
        'name_pronunciation' => ['type' => 'person_name_pronunciation', 'display' => 'Name Pronunciation'],
        'credentials' => ['type' => 'select', 'display' => 'Credentials', 'multiple' => true, 'options' => ['md' => 'M.D.', 'mba' => 'M.B.A.']],
        'languages' => ['type' => 'select', 'display' => 'Languages', 'multiple' => true, 'options' => [['key' => 'es', 'value' => 'Spanish']]],
        'related' => ['type' => 'entries', 'display' => 'Related', 'collections' => [PeopleMergeService::peopleCollection()]],
        'expertise' => ['type' => 'terms', 'display' => 'Expertise', 'taxonomies' => ['expertise']],
        'joined' => ['type' => 'date', 'display' => 'Joined'],
        'notes' => ['type' => 'text', 'display' => 'Notes'],
        'awards' => [
            'type' => 'replicator',
            'display' => 'Awards',
            'sets' => ['main' => ['display' => 'Main', 'sets' => ['award' => [
                'display' => 'Award',
                'fields' => [
                    ['handle' => 'name', 'field' => ['type' => 'text', 'display' => 'Award Name']],
                    ['handle' => 'year', 'field' => ['type' => 'text', 'display' => 'Year']],
                ],
            ]]]],
        ],
        'workday_ids' => [
            'type' => 'group',
            'display' => 'Workday IDs',
            'fields' => [
                ['handle' => 'workday_universal_id', 'field' => ['type' => 'text', 'display' => 'Universal ID']],
                ['handle' => 'employee_id', 'field' => ['type' => 'text', 'display' => 'Employee ID']],
            ],
        ],
    ]);
    $blueprint->setHandle('person');
    $blueprint->setNamespace('collections.'.PeopleMergeService::peopleCollection());
    $blueprint->save();

    $taxonomy = mustBe(Taxonomy::class, TaxonomyFacade::make('expertise'), 'the taxonomy');
    $taxonomy->title('Expertise');
    $taxonomy->save();

    $term = mustBe(TaxonomyTerm::class, Term::make(), 'the term');
    $term->taxonomy('expertise');
    $term->slug('cardiology');
    $term->set('title', 'Cardiology');
    $term->save();
}

/**
 * Persist a made-up person, bypassing save listeners.
 *
 * @param  array<string, mixed>  $data
 */
function mvfPerson(string $id, string $slug, array $data = []): void
{
    $entry = mustBe(EntryClass::class, Entry::make(), 'the entry');
    $entry->collection(PeopleMergeService::peopleCollection());
    $entry->id($id);
    $entry->slug($slug);
    $entry->published(true);
    $entry->data(['title' => $slug, ...$data]);
    $entry->locale('default');
    $entry->saveQuietly();
}

/**
 * Build the reconciliation of two made-up people and read each field's rows by handle.
 *
 * @param  array<string, mixed>  $first  Data of the first person
 * @param  array<string, mixed>  $second  Data of the second person
 * @return array<string, array<string, mixed>>
 */
function mvfFields(array $first, array $second): array
{
    mvfBoot();
    mvfPerson('mvf-a', 'ana-rivera', $first);
    mvfPerson('mvf-b', 'ana-m-rivera', $second);

    $reconciliation = new PeopleMergeService(HostFakes::entryReferenceRepointer(), new RedirectsGlobalWriter)
        ->buildReconciliation(['mvf-a', 'mvf-b']);

    $fields = [];

    foreach ($reconciliation->fields as $field) {
        $fields[$field['handle']] = $field;
    }

    return $fields;
}

/**
 * One entry's value of a field, as the screen receives it.
 *
 * @param  array<string, array<string, mixed>>  $fields
 * @return array<string, mixed>
 */
function mvfValue(array $fields, string $handle, int $index): array
{
    $values = $fields[$handle]['values'];
    $views = $fields[$handle]['views'];
    Assert::assertIsArray($values);
    Assert::assertIsArray($views);
    $value = $values[$index];
    Assert::assertIsArray($value);
    $entryId = $value['entry_id'];
    Assert::assertIsString($entryId);
    $view = $views[$entryId];
    Assert::assertIsArray($view);

    $merged = [];

    foreach ([$value, $view] as $part) {
        foreach ($part as $key => $item) {
            $merged[(string) $key] = $item;
        }
    }

    return $merged;
}

/**
 * The text a value reads as on the screen.
 *
 * @param  array<string, array<string, mixed>>  $fields
 */
function mvfShown(array $fields, string $handle, int $index): string
{
    $shown = mvfValue($fields, $handle, $index)['shown'];
    Assert::assertIsString($shown);

    return $shown;
}

it('shows a name as the whole name and its parts by label', function (): void {
    $fields = mvfFields(
        ['legal_name' => ['first_name' => ['text' => 'Ana', 'phonetic_text' => ''], 'no_middle_name' => true, 'middle_name' => ['text' => '', 'phonetic_text' => ''], 'last_name' => ['text' => 'Rivera', 'phonetic_text' => 'ree-VAIR-ah']]],
        ['legal_name' => ['first_name' => ['text' => 'Ana', 'phonetic_text' => null], 'middle_name' => ['text' => 'M', 'phonetic_text' => null], 'last_name' => ['text' => 'Rivera', 'phonetic_text' => null]]],
    );

    expect(mvfShown($fields, 'legal_name', 0))->toBe('Name: Ana Rivera | First name: Ana | Last name: Rivera (pronounced ree-VAIR-ah) | No middle name: Yes')
        ->and(mvfShown($fields, 'legal_name', 1))->toBe('Name: Ana M. Rivera | First name: Ana | Middle name: M | Last name: Rivera')
        ->and($fields['legal_name']['conflict'])->toBeTrue();
});

it('shows each name part that has a pronunciation under its label and leaves the others out', function (): void {
    $fields = mvfFields(
        ['name_pronunciation' => ['first_name' => 'ˈæ.nə', 'middle_name' => ' ɪɡˈzæmpəl ', 'last_name' => 'ɪɡˈzæmpəl']],
        ['name_pronunciation' => ['first_name' => '', 'middle_name' => '', 'last_name' => '']],
    );

    expect(mvfShown($fields, 'name_pronunciation', 0))->toBe('First Name (Phonetic Text): ˈæ.nə | Middle Name (Phonetic Text): ɪɡˈzæmpəl | Last Name (Phonetic Text): ɪɡˈzæmpəl')
        ->and(mvfShown($fields, 'name_pronunciation', 1))->toBe('');
});

it('leaves out a name part whose stored pronunciation is not text', function (): void {
    $fields = mvfFields(
        ['name_pronunciation' => ['first_name' => 'ˈæ.nə', 'middle_name' => null, 'last_name' => ['text' => 'ɪɡˈzæmpəl']]],
        ['name_pronunciation' => ['first_name' => 'ˈæ.nə']],
    );

    expect(mvfShown($fields, 'name_pronunciation', 0))->toBe('First Name (Phonetic Text): ˈæ.nə')
        ->and(mvfShown($fields, 'name_pronunciation', 1))->toBe('First Name (Phonetic Text): ˈæ.nə');
});

it('shows a pronunciation stored as plain text as that text', function (): void {
    $fields = mvfFields(
        ['name_pronunciation' => 'ˈæ.nə'],
        ['name_pronunciation' => 'ˈæ.nə'],
    );

    expect(mvfShown($fields, 'name_pronunciation', 0))->toBe('ˈæ.nə');
});

it('says the values differ only in how they are stored when they read the same', function (): void {
    $fields = mvfFields(
        ['legal_name' => ['first_name' => ['text' => 'Ana', 'phonetic_text' => ''], 'last_name' => ['text' => 'Rivera', 'phonetic_text' => '']]],
        ['legal_name' => ['first_name' => ['text' => 'Ana', 'phonetic_text' => null], 'last_name' => ['text' => 'Rivera', 'phonetic_text' => null]]],
    );

    expect($fields['legal_name']['conflict'])->toBeTrue()
        ->and($fields['legal_name']['same_when_shown'])->toBeTrue();
});

it('does not say the values differ only in storage when they read differently', function (): void {
    $fields = mvfFields(['notes' => 'one'], ['notes' => 'two']);

    expect($fields['notes']['conflict'])->toBeTrue()
        ->and($fields['notes']['same_when_shown'])->toBeFalse();
});

it('shows Yes and No for a toggle, and keeps false as a value', function (): void {
    $fields = mvfFields(['is_active' => true], ['is_active' => false]);

    expect(mvfShown($fields, 'is_active', 0))->toBe('Yes')
        ->and(mvfShown($fields, 'is_active', 1))->toBe('No')
        ->and($fields['is_active']['empty_for_all'])->toBeFalse()
        ->and(mvfValue($fields, 'is_active', 1)['has_value'])->toBeTrue();
});

it('shows the label of each chosen option, and the stored key when the option is gone', function (): void {
    $fields = mvfFields(
        ['credentials' => ['md', 'mba'], 'languages' => ['es']],
        ['credentials' => ['md', 'old_key'], 'languages' => ['fr']],
    );

    expect(mvfShown($fields, 'credentials', 0))->toBe('M.D. | M.B.A.')
        ->and(mvfShown($fields, 'credentials', 1))->toBe('M.D. | old_key')
        ->and(mvfShown($fields, 'languages', 0))->toBe('Spanish')
        ->and(mvfShown($fields, 'languages', 1))->toBe('fr');
});

it('shows related entries and terms by title, and names one that was not found', function (): void {
    $fields = mvfFields(
        ['related' => ['mvf-b'], 'expertise' => ['cardiology']],
        ['related' => ['gone-entry'], 'expertise' => ['gone-term']],
    );

    expect(mvfShown($fields, 'related', 0))->toBe('ana-m-rivera')
        ->and(mvfShown($fields, 'related', 1))->toBe('missing:gone-entry')
        ->and(mvfShown($fields, 'expertise', 0))->toBe('Cardiology')
        ->and(mvfShown($fields, 'expertise', 1))->toBe('missing:gone-term');

    $missing = mvfValue($fields, 'related', 1)['view'];
    Assert::assertIsArray($missing);
    $items = $missing['items'] ?? [$missing];
    Assert::assertIsArray($items);
    $first = $items[0];
    Assert::assertIsArray($first);

    expect($first['note'])->toBe('Entry not found');
});

it('shows a date as a written date', function (): void {
    $fields = mvfFields(['joined' => '2020-03-05'], ['joined' => 'not a date']);

    expect(mvfShown($fields, 'joined', 0))->toBe('Mar 5, 2020')
        ->and(mvfShown($fields, 'joined', 1))->toBe('not a date');
});

it('shows each item of a set with the labels of its fields', function (): void {
    $fields = mvfFields(
        ['awards' => [['id' => 'abc', 'type' => 'award', 'enabled' => true, 'name' => 'Teaching Prize', 'year' => '2019'], ['id' => 'def', 'type' => 'award', 'name' => 'Service Medal', 'year' => '2021']]],
        ['awards' => [['id' => 'abc', 'type' => 'award', 'name' => 'Teaching Prize', 'year' => '2019']]],
    );

    expect(mvfShown($fields, 'awards', 0))->toBe('Award Name: Teaching Prize | Year: 2019 | Award Name: Service Medal | Year: 2021')
        ->and(mvfShown($fields, 'awards', 1))->toBe('Award Name: Teaching Prize | Year: 2019');

    $view = mvfValue($fields, 'awards', 0)['view'];
    Assert::assertIsArray($view);
    expect($view['kind'])->toBe('list')
        ->and($view['items'])->toHaveCount(2);
});

it('shows each part of a group with its label and leaves out what is empty', function (): void {
    $fields = mvfFields(
        ['workday_ids' => ['workday_universal_id' => 'U-100', 'employee_id' => null]],
        ['workday_ids' => ['workday_universal_id' => 'U-100', 'employee_id' => 'E-7']],
    );

    expect(mvfShown($fields, 'workday_ids', 0))->toBe('Universal ID: U-100')
        ->and(mvfShown($fields, 'workday_ids', 1))->toBe('Universal ID: U-100 | Employee ID: E-7');
});

it('marks a field empty for every entry, and not a field one entry holds', function (): void {
    $fields = mvfFields(['notes' => 'present'], []);

    expect($fields['notes']['empty_for_all'])->toBeFalse()
        ->and($fields['joined']['empty_for_all'])->toBeTrue();
});

it('keeps text from an entry as text, never as markup', function (): void {
    $fields = mvfFields(['notes' => '<script>alert(1)</script>'], ['notes' => 'x']);

    expect(mvfShown($fields, 'notes', 0))->toBe('<script>alert(1)</script>');
});

it('leaves the stored value and the old display alone', function (): void {
    $fields = mvfFields(['credentials' => ['md']], ['credentials' => ['mba']]);

    expect(mvfValue($fields, 'credentials', 0)['value'])->toBe(['md'])
        ->and(mvfValue($fields, 'credentials', 0)['display'])->toBe('["md"]');
});

it('looks up related entries once however many fields and entries refer to them', function (): void {
    mvfBoot();
    mvfPerson('mvf-a', 'ana-rivera');
    mvfPerson('mvf-b', 'ana-m-rivera');

    Entry::partialMock()->shouldReceive('query')->once()->passthru();

    $formatter = new MergeValueFormatter;

    foreach (['mvf-a', 'mvf-b', 'mvf-a', 'mvf-b', 'mvf-a', 'mvf-b'] as $id) {
        $formatter->collect('entries', [], [$id]);
    }

    $formatter->resolve();

    expect($formatter->format('entries', [], ['mvf-a']))->toBe(['kind' => 'list', 'items' => [['kind' => 'text', 'text' => 'ana-rivera']]]);
});

it('reads the bard text of a rich text value, a paragraph on each line', function (): void {
    $formatter = new MergeValueFormatter;
    $node = $formatter->format('bard', [], [
        ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Ana teaches ']]],
        ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'cardiology.', 'marks' => [['type' => 'bold']]]]],
    ]);

    expect($node)->toBe(['kind' => 'text', 'text' => "Ana teaches \ncardiology."]);
});

it('shows an image by its file name, and says so when the file is not found', function (): void {
    $formatter = new MergeValueFormatter;
    $node = $formatter->format('assets', ['container' => 'assets'], 'portraits/ana.jpg');

    expect($node)->toBe(['kind' => 'image', 'file' => 'ana.jpg', 'url' => null, 'found' => false]);
});

it('has a readable display for every field type the people blueprint and fieldsets use', function (): void {
    $root = dirname(__DIR__, 3);
    $files = [
        ...glob($root.'/resources/fieldsets/*.yaml') ?: [],
        ...glob($root.'/resources/collection-blueprints/people/*.yaml') ?: [],
    ];

    $types = [];

    foreach ($files as $file) {
        preg_match_all('/^\s+type: ([a-z_]+)\s*$/m', (string) file_get_contents($file), $found);

        foreach ($found[1] as $type) {
            $types[$type] = true;
        }
    }

    // The control: the scan reads real types
    expect($types)->toHaveKey('person_name')->toHaveKey('text');

    $unknown = array_values(array_filter(array_keys($types), static fn (string $type): bool => ! MergeValueFormatter::knows($type) && $type !== 'replicator_set'));

    expect($unknown)->toBe([]);
});

it('does not know a field type it was never told about', function (): void {
    expect(MergeValueFormatter::knows('brand_new_type'))->toBeFalse();
});

it('shows a stored value the blueprint does not define by its shape, and calls equal values no conflict', function (): void {
    $fields = mvfFields(
        ['stray_key' => 'one', 'notes' => 'same', 'is_active' => true],
        ['stray_key' => 'two', 'notes' => 'same', 'is_active' => true],
    );

    expect($fields['stray_key']['type'])->toBe('unknown')
        ->and($fields['stray_key']['display'])->toBe('Stray Key')
        ->and($fields['stray_key']['conflict'])->toBeTrue()
        ->and($fields['stray_key']['same_when_shown'])->toBeFalse()
        ->and($fields['stray_key']['empty_for_all'])->toBeFalse()
        ->and(mvfShown($fields, 'stray_key', 0))->toBe('one')
        ->and(mvfShown($fields, 'stray_key', 1))->toBe('two')
        ->and($fields['notes']['conflict'])->toBeFalse()
        ->and($fields['notes']['same_when_shown'])->toBeFalse()
        ->and($fields['notes']['empty_for_all'])->toBeFalse()
        ->and($fields['is_active']['conflict'])->toBeFalse()
        ->and($fields['is_active']['same_when_shown'])->toBeFalse();
});
