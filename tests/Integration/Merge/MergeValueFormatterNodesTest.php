<?php

declare(strict_types=1);

use Illuminate\Support\Str;
use Statamic\Contracts\Assets\Asset as AssetContract;
use Statamic\Entries\Collection;
use Statamic\Entries\Entry as EntryClass;
use Statamic\Facades\Asset;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry;
use Statamic\Facades\Taxonomy as TaxonomyFacade;
use Statamic\Facades\Term;
use Statamic\Stache\Query\EntryQueryBuilder;
use Statamic\Stache\Query\TermQueryBuilder;
use Statamic\Taxonomies\LocalizedTerm;
use Statamic\Taxonomies\Taxonomy;
use Statamic\Taxonomies\Term as TaxonomyTerm;
use UAMSWeb\Aether\People\Merge\MergeValueFormatter;
use UAMSWeb\Aether\People\Support\RoleTitleSchemaOutputComputer;

covers(MergeValueFormatter::class);

/**
 * The nodes the Merge People screen draws, read straight from the formatter, one field type and one branch at a
 * time (UAMS-Web/aether-people#546). Every value here is made up.
 *
 * @command vendor/bin/pest tests/Integration/Merge/MergeValueFormatterNodesTest.php
 */

/**
 * The node for a stored value, by a fresh formatter that gathered nothing.
 *
 * @param  array<string, mixed>  $config
 * @return array<string, mixed>
 */
function mvnFormat(string $type, mixed $raw, array $config = []): array
{
    return new MergeValueFormatter()->format($type, $config, $raw);
}

/**
 * A text node.
 *
 * @return array{kind: string, text: string}
 */
function mvnText(string $text): array
{
    return ['kind' => 'text', 'text' => $text];
}

/**
 * A part of a parts node.
 *
 * @param  array<string, mixed>  $node
 * @return array{label: string, node: array<string, mixed>}
 */
function mvnPart(string $label, array $node): array
{
    return ['label' => $label, 'node' => $node];
}

/**
 * A made-up entry that was never saved.
 *
 * @param  array<string, mixed>  $data
 */
function mvnEntry(?string $id, array $data, ?string $slug = null): EntryClass
{
    isolateStacheAndBlueprintsIn('merge-value-nodes');
    $collection = mustBe(Collection::class, CollectionFacade::make('people'), 'the collection');
    $collection->title('People');
    $collection->save();

    $entry = new EntryClass;
    $entry->collection('people');

    if ($id !== null) {
        $entry->id($id);
    }

    if ($slug !== null) {
        $entry->slug($slug);
    }

    $entry->data($data);

    return $entry;
}

/**
 * A made-up term that was never saved.
 *
 * @param  array<string, mixed>  $data
 */
function mvnTerm(string $slug, array $data): LocalizedTerm
{
    isolateStacheAndBlueprintsIn('merge-value-nodes');
    $taxonomy = mustBe(Taxonomy::class, TaxonomyFacade::make('expertise'), 'the taxonomy');
    $taxonomy->title('Expertise');
    $taxonomy->save();

    $term = new TaxonomyTerm;
    $term->taxonomy('expertise');
    $term->slug($slug);

    foreach ($data as $key => $value) {
        $term->set($key, $value);
    }

    return mustBe(LocalizedTerm::class, $term->in('default'), 'the localized term');
}

/**
 * A formatter that gathered the values and then resolved them through a stubbed entry query.
 *
 * @param  list<mixed>  $stored  Stored values of an entries field
 * @param  list<string>  $expectedIds  The ids the one query must ask for
 * @param  mixed  $returned  What the query returns
 */
function mvnResolvedEntries(array $stored, array $expectedIds, mixed $returned): MergeValueFormatter
{
    $builder = Mockery::mock(EntryQueryBuilder::class);
    $builder->shouldReceive('whereIn')->once()->with('id', $expectedIds)->andReturnSelf();
    $builder->shouldReceive('get')->once()->andReturn($returned);
    Entry::shouldReceive('query')->once()->andReturn($builder);

    $formatter = new MergeValueFormatter;

    foreach ($stored as $raw) {
        $formatter->collect('entries', [], $raw);
    }

    $formatter->resolve();

    return $formatter;
}

it('knows every field type it has a display for, and no other', function (): void {
    $types = [
        'assets', 'bard', 'button_group', 'checkboxes', 'date', 'entries', 'grid', 'group', 'partial_date', 'person_name',
        'radio', 'role_title', 'replicator', 'select', 'terms', 'terms_search_index', 'toggle',
        'address', 'hidden', 'identifier', 'integer', 'link', 'list', 'markdown', 'mask_field', 'slug', 'subsection',
        'text', 'text_phonetic_pair', 'textarea', 'person_name_display_format', 'unknown',
    ];

    foreach ($types as $type) {
        expect(MergeValueFormatter::knows($type))->toBeTrue($type);
    }

    expect(MergeValueFormatter::knows('video'))->toBeFalse()
        ->and(MergeValueFormatter::knows(''))->toBeFalse();
});

it('says what each kind of node reads as, to tell whether two values read the same', function (): void {
    $text = mvnText('Hi');

    expect(MergeValueFormatter::plain($text))->toBe('Hi')
        ->and(MergeValueFormatter::plain(['kind' => 'text']))->toBe('')
        ->and(MergeValueFormatter::plain(['kind' => 'text', 'text' => 5]))->toBe('')
        ->and(MergeValueFormatter::plain(['kind' => 'missing', 'id' => 'x']))->toBe('missing:x')
        ->and(MergeValueFormatter::plain(['kind' => 'missing']))->toBe('missing:')
        ->and(MergeValueFormatter::plain(['kind' => 'missing', 'id' => 5]))->toBe('missing:')
        ->and(MergeValueFormatter::plain(['kind' => 'image', 'file' => 'a.jpg']))->toBe('image:a.jpg')
        ->and(MergeValueFormatter::plain(['kind' => 'image']))->toBe('image:')
        ->and(MergeValueFormatter::plain(['kind' => 'image', 'file' => 5]))->toBe('image:')
        ->and(MergeValueFormatter::plain(['kind' => 'list', 'items' => [$text, 'junk', mvnText('b')]]))->toBe('Hi |  | b')
        ->and(MergeValueFormatter::plain(['kind' => 'list']))->toBe('')
        ->and(MergeValueFormatter::plain(['kind' => 'list', 'items' => 'junk']))->toBe('')
        ->and(MergeValueFormatter::plain([
            'kind' => 'parts',
            'parts' => [mvnPart('A', $text), 'junk', ['label' => 'B'], ['label' => 5, 'node' => mvnText('c')]],
        ]))->toBe('A: Hi |  |  | : c')
        ->and(MergeValueFormatter::plain(['kind' => 'parts']))->toBe('')
        ->and(MergeValueFormatter::plain(['kind' => 'parts', 'parts' => 'junk']))->toBe('')
        ->and(MergeValueFormatter::plain(['kind' => 'empty']))->toBe('')
        ->and(MergeValueFormatter::plain(['kind' => 'weird', 'text' => 'x']))->toBe('')
        ->and(MergeValueFormatter::plain([]))->toBe('');
});

it('shows nothing stored as empty, whatever the field type', function (): void {
    foreach (['toggle', 'text', 'select', 'entries', 'terms', 'assets', 'bard', 'date', 'person_name', 'role_title', 'group', 'grid'] as $type) {
        foreach ([null, '', []] as $raw) {
            expect(mvnFormat($type, $raw))->toBe(['kind' => 'empty']);
        }
    }
});

it('shows a toggle as Yes or No, however it was stored', function (): void {
    expect(mvnFormat('toggle', true))->toBe(mvnText('Yes'))
        ->and(mvnFormat('toggle', false))->toBe(mvnText('No'))
        ->and(mvnFormat('toggle', '1'))->toBe(mvnText('Yes'))
        ->and(mvnFormat('toggle', 'yes'))->toBe(mvnText('Yes'))
        ->and(mvnFormat('toggle', '0'))->toBe(mvnText('No'))
        ->and(mvnFormat('toggle', 'off'))->toBe(mvnText('No'));
});

it('shows a number as text', function (): void {
    expect(mvnFormat('integer', 5))->toBe(mvnText('5'))
        ->and(mvnFormat('text', 2.5))->toBe(mvnText('2.5'))
        ->and(mvnFormat('text', 'Cardiology'))->toBe(mvnText('Cardiology'));
});

it('shows a list, a map and a value that is neither by its shape', function (): void {
    expect(mvnFormat('list', ['a', null, 'b', []]))->toBe(['kind' => 'list', 'items' => [mvnText('a'), mvnText('b')]])
        ->and(mvnFormat('list', [null, []]))->toBe(['kind' => 'empty'])
        ->and(mvnFormat('unknown', new stdClass))->toBe(['kind' => 'empty'])
        ->and(mvnFormat('unknown', ['first_key' => 'v', 'id' => 'hidden', 'type' => 'hidden', 'enabled' => true, 'nothing' => null, 'last_key' => 'w']))->toBe([
            'kind' => 'parts',
            'parts' => [mvnPart('First Key', mvnText('v')), mvnPart('Last Key', mvnText('w'))],
        ])
        ->and(mvnFormat('unknown', ['id' => '1', 'type' => 'x']))->toBe(['kind' => 'empty'])
        ->and(mvnFormat('unknown', ['gone' => null, 'kept' => 'k']))->toBe(['kind' => 'parts', 'parts' => [mvnPart('Kept', mvnText('k'))]])
        ->and(mvnFormat('unknown', ['1' => 'a', 'x' => 'b']))->toBe(['kind' => 'parts', 'parts' => [mvnPart('1', mvnText('a')), mvnPart('X', mvnText('b'))]]);
});

it('shows the label of each chosen option and the stored value where there is no such option', function (): void {
    $map = ['options' => ['md' => 'M.D.', 'mba' => 'M.B.A.']];
    $rows = ['options' => [['key' => 'es', 'value' => 'Spanish'], ['key' => 'fr', 'label' => 'French'], ['key' => 'de'], ['value' => 'Orphan']]];

    expect(mvnFormat('select', 'md', $map))->toBe(mvnText('M.D.'))
        ->and(mvnFormat('select', 'zz', $map))->toBe(mvnText('zz'))
        ->and(mvnFormat('checkboxes', ['md', 'mba', 'old'], $map))->toBe(['kind' => 'list', 'items' => [mvnText('M.D.'), mvnText('M.B.A.'), mvnText('old')]])
        ->and(mvnFormat('radio', 'es', $rows))->toBe(mvnText('Spanish'))
        ->and(mvnFormat('radio', 'fr', $rows))->toBe(mvnText('French'))
        ->and(mvnFormat('radio', 'de', $rows))->toBe(mvnText('de'))
        ->and(mvnFormat('button_group', 'md', ['options' => ['md', 'mba']]))->toBe(mvnText('md'))
        ->and(mvnFormat('select', 'md', ['options' => 'not a list']))->toBe(mvnText('md'))
        ->and(mvnFormat('select', 1, ['options' => ['md', 'mba']]))->toBe(mvnText('1'))
        ->and(mvnFormat('select', 0, ['options' => ['md', 'mba']]))->toBe(mvnText('0'))
        ->and(mvnFormat('select', 'k', ['options' => [['key' => 'k', 'value' => ['x']]]]))->toBe(mvnText('k'))
        ->and(mvnFormat('select', 'V', ['options' => [['key' => ['x'], 'value' => 'V']]]))->toBe(mvnText('V'))
        ->and(mvnFormat('select', 'md'))->toBe(mvnText('md'))
        ->and(mvnFormat('select', 1, ['options' => [1 => 'One', 2 => 'Two']]))->toBe(mvnText('One'))
        ->and(mvnFormat('select', 1.5, ['options' => [['key' => 1.5, 'value' => 'One and a half']]]))->toBe(mvnText('One and a half'))
        ->and(mvnFormat('select', 'es', ['options' => [['key' => 'es', 'value' => 2024]]]))->toBe(mvnText('2024'))
        ->and(mvnFormat('select', 'on', ['options' => ['on' => true]]))->toBe(mvnText('Yes'))
        ->and(mvnFormat('select', true))->toBe(mvnText('Yes'))
        ->and(mvnFormat('select', new stdClass))->toBe(mvnText(''));
});

it('leaves out of a list of choices what is not a choice, and shows nothing when none is left', function (): void {
    $options = ['options' => ['md' => 'M.D.', 'mba' => 'M.B.A.']];

    expect(mvnFormat('checkboxes', ['md', ['nested'], 'mba'], $options))->toBe(['kind' => 'list', 'items' => [mvnText('M.D.'), mvnText('M.B.A.')]])
        ->and(mvnFormat('checkboxes', [['nested'], [['deeper']]], $options))->toBe(['kind' => 'empty']);
});

it('reads each related entry by its title, then its slug, from the one query', function (): void {
    $formatter = mvnResolvedEntries(
        [['a', 'b'], 'c', ['d', 'missing'], ['a']],
        ['a', 'b', 'c', 'd', 'missing'],
        collect([
            new stdClass,
            mvnEntry(null, ['title' => 'Ghost']),
            mvnEntry('a', ['title' => 'Title A']),
            mvnEntry('b', ['title' => ''], 'slug-b'),
            mvnEntry('c', ['title' => ['x']], 'slug-c'),
            mvnEntry('d', ['title' => null]),
        ]),
    );

    Mockery::close();

    expect($formatter->format('entries', [], 'a'))->toBe(mvnText('Title A'))
        ->and($formatter->format('entries', [], 'b'))->toBe(mvnText('slug-b'))
        ->and($formatter->format('entries', [], 'c'))->toBe(mvnText('slug-c'))
        ->and($formatter->format('entries', [], 'd'))->toBe(mvnText(''))
        ->and($formatter->format('entries', [], 'missing'))->toBe(['kind' => 'missing', 'id' => 'missing', 'note' => 'Entry not found'])
        ->and($formatter->format('entries', [], ['a']))->toBe(['kind' => 'list', 'items' => [mvnText('Title A')]])
        ->and($formatter->format('entries', [], ['a', 'b']))->toBe(['kind' => 'list', 'items' => [mvnText('Title A'), mvnText('slug-b')]])
        ->and($formatter->format('entries', [], ['a', 5, 'b']))->toBe(['kind' => 'list', 'items' => [mvnText('Title A'), mvnText('slug-b')]])
        ->and($formatter->format('entries', [], [5, 7]))->toBe(['kind' => 'empty'])
        ->and($formatter->format('entries', [], ['']))->toBe(['kind' => 'list', 'items' => [['kind' => 'missing', 'id' => '', 'note' => 'Entry not found']]]);
});

it('shows a related entry as not found before anything was fetched', function (): void {
    expect(mvnFormat('entries', 'a'))->toBe(['kind' => 'missing', 'id' => 'a', 'note' => 'Entry not found']);
});

it('asks for nothing when no value refers to an entry or a term', function (): void {
    Entry::shouldReceive('query')->never();
    Term::shouldReceive('query')->never();

    $formatter = new MergeValueFormatter;
    $formatter->collect('text', [], 'plain');
    $formatter->collect('entries', [], null);
    $formatter->collect('terms', [], []);
    $formatter->resolve();

    Mockery::close();

    expect($formatter->format('text', [], 'plain'))->toBe(mvnText('plain'));
});

it('ignores a query result that is not a collection', function (): void {
    $formatter = mvnResolvedEntries(['a'], ['a'], [mvnEntry('a', ['title' => 'Title A'])]);

    expect($formatter->format('entries', [], 'a'))->toBe(['kind' => 'missing', 'id' => 'a', 'note' => 'Entry not found']);
});

it('reads each related term by its title, with the taxonomy its field draws from', function (): void {
    $builder = Mockery::mock(TermQueryBuilder::class);
    $builder->shouldReceive('whereIn')->once()->with('id', ['expertise::cardiology', 'expertise::gone', 'x', 'tag::y', 'plain', 'str', 'num'])->andReturnSelf();
    $builder->shouldReceive('get')->once()->andReturn(collect([
        new stdClass,
        mvnTerm('cardiology', ['title' => 'Cardiology']),
        mvnTerm('untitled', ['title' => null]),
    ]));
    Term::shouldReceive('query')->once()->andReturn($builder);

    $one = ['taxonomies' => ['expertise']];
    $two = ['taxonomies' => ['a', 'b']];

    $formatter = new MergeValueFormatter;
    $formatter->collect('terms', $one, 'cardiology');
    $formatter->collect('terms', $one, ['expertise::gone', 'cardiology']);
    $formatter->collect('terms', $two, 'x');
    $formatter->collect('terms_search_index', [], 'tag::y');
    $formatter->collect('terms', [], 'plain');
    $formatter->collect('terms', ['taxonomies' => 'expertise'], 'str');
    $formatter->collect('terms', ['taxonomies' => [5]], 'num');
    $formatter->resolve();

    Mockery::close();

    expect($formatter->format('terms', $one, 'cardiology'))->toBe(mvnText('Cardiology'))
        ->and($formatter->format('terms', $one, 'expertise::cardiology'))->toBe(mvnText('Cardiology'))
        ->and($formatter->format('terms', $one, 'gone'))->toBe(['kind' => 'missing', 'id' => 'gone', 'note' => 'Term not found'])
        ->and($formatter->format('terms', $one, 'expertise::gone'))->toBe(['kind' => 'missing', 'id' => 'expertise::gone', 'note' => 'Term not found'])
        ->and($formatter->format('terms', $two, 'x'))->toBe(['kind' => 'missing', 'id' => 'x', 'note' => 'Term not found'])
        ->and($formatter->format('terms', $one, ['cardiology', 'gone']))->toBe(['kind' => 'list', 'items' => [mvnText('Cardiology'), ['kind' => 'missing', 'id' => 'gone', 'note' => 'Term not found']]]);
});

it('reads a term with no title by its slug', function (): void {
    $builder = Mockery::mock(TermQueryBuilder::class);
    $builder->shouldReceive('whereIn')->once()->with('id', ['expertise::untitled'])->andReturnSelf();
    $builder->shouldReceive('get')->once()->andReturn(collect([mvnTerm('untitled', ['title' => null])]));
    Term::shouldReceive('query')->once()->andReturn($builder);

    $formatter = new MergeValueFormatter;
    $formatter->collect('terms', ['taxonomies' => ['expertise']], 'untitled');
    $formatter->resolve();

    expect($formatter->format('terms', ['taxonomies' => ['expertise']], 'untitled'))->toBe(mvnText('untitled'));
});

it('shows an asset by its file name, with the address of the picture when the file is one', function (): void {
    $image = Mockery::mock(AssetContract::class);
    $image->shouldReceive('isImage')->andReturn(true);
    $image->shouldReceive('url')->andReturn('/assets/a.jpg');

    $document = Mockery::mock(AssetContract::class);
    $document->shouldReceive('isImage')->andReturn(false);
    $document->shouldReceive('url')->never();

    $noAddress = Mockery::mock(AssetContract::class);
    $noAddress->shouldReceive('isImage')->andReturn(true);
    $noAddress->shouldReceive('url')->andReturn(null);

    Asset::shouldReceive('find')->with('portraits::dir/a.jpg')->andReturn($image);
    Asset::shouldReceive('find')->with('portraits::b.pdf')->andReturn($document);
    Asset::shouldReceive('find')->with('portraits::c.jpg')->andReturn($noAddress);
    Asset::shouldReceive('find')->with('portraits::gone.jpg')->andReturn(null);

    $config = ['container' => 'portraits'];
    $picture = ['kind' => 'image', 'file' => 'a.jpg', 'url' => '/assets/a.jpg', 'found' => true];
    $pdf = ['kind' => 'image', 'file' => 'b.pdf', 'url' => null, 'found' => true];

    expect(mvnFormat('assets', 'dir/a.jpg', $config))->toBe($picture)
        ->and(mvnFormat('assets', 'b.pdf', $config))->toBe($pdf)
        ->and(mvnFormat('assets', 'c.jpg', $config))->toBe(['kind' => 'image', 'file' => 'c.jpg', 'url' => null, 'found' => true])
        ->and(mvnFormat('assets', 'gone.jpg', $config))->toBe(['kind' => 'image', 'file' => 'gone.jpg', 'url' => null, 'found' => false])
        ->and(mvnFormat('assets', ['dir/a.jpg', 5, 'b.pdf'], $config))->toBe(['kind' => 'list', 'items' => [$picture, $pdf]])
        ->and(mvnFormat('assets', ['dir/a.jpg'], $config))->toBe($picture)
        ->and(mvnFormat('assets', [5, 7], $config))->toBe(['kind' => 'empty']);
});

it('shows an asset of a field with no container as a file that was not found', function (): void {
    Asset::shouldReceive('find')->never();

    expect(mvnFormat('assets', 'x.jpg'))->toBe(['kind' => 'image', 'file' => 'x.jpg', 'url' => null, 'found' => false])
        ->and(mvnFormat('assets', 'x.jpg', ['container' => 5]))->toBe(['kind' => 'image', 'file' => 'x.jpg', 'url' => null, 'found' => false]);
});

it('does not look an asset up while it only gathers what the values refer to', function (): void {
    Asset::shouldReceive('find')->never();

    $formatter = new MergeValueFormatter;
    $formatter->collect('assets', ['container' => 'portraits'], ['a.jpg', 'b.jpg']);

    Mockery::close();

    expect($formatter->format('text', [], 'still works'))->toBe(mvnText('still works'));
});

it('reads rich text as its words, a paragraph on each line', function (): void {
    $paragraph = static fn (string ...$words): array => ['type' => 'paragraph', 'content' => array_map(static fn (string $word): array => ['type' => 'text', 'text' => $word], $words)];

    expect(mvnFormat('bard', "  <p>Hello <b>there</b></p>\n"))->toBe(mvnText('Hello there'))
        ->and(mvnFormat('bard', 5))->toBe(mvnText(''))
        ->and(mvnFormat('bard', [$paragraph('One'), $paragraph(''), 'junk', $paragraph('Two', ' more')]))->toBe(mvnText("One\nTwo more"))
        ->and(mvnFormat('bard', [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => ' padded ']]]]))->toBe(mvnText('padded'))
        ->and(mvnFormat('bard', [['type' => 'text', 'text' => 'Own', 'content' => [['type' => 'text', 'text' => 'Child']]]]))->toBe(mvnText('OwnChild'))
        ->and(mvnFormat('bard', [['type' => 'text', 'text' => 5]]))->toBe(mvnText(''))
        ->and(mvnFormat('bard', [['content' => 'junk']]))->toBe(mvnText(''));
});

it('puts each item of a list or a document on its own line, and the parts of a paragraph together', function (): void {
    $item = static fn (string $text): array => ['type' => 'listItem', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]]]];

    foreach (['bulletList', 'orderedList', 'doc'] as $type) {
        expect(mvnFormat('bard', [['type' => $type, 'content' => [$item('A'), $item('B')]]]))->toBe(mvnText("A\nB"), $type);
    }

    expect(mvnFormat('bard', [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'A'], ['type' => 'text', 'text' => 'B']]]]))->toBe(mvnText('AB'))
        ->and(mvnFormat('bard', [['type' => true, 'content' => [['type' => 'text', 'text' => 'A'], ['type' => 'text', 'text' => 'B']]]]))->toBe(mvnText('AB'))
        ->and(mvnFormat('bard', [['content' => [['type' => 'text', 'text' => 'A'], ['type' => 'text', 'text' => 'B']]]]))->toBe(mvnText('AB'));
});

it('shows a date as a written date, and a date it cannot read as it was stored', function (): void {
    expect(mvnFormat('date', '2020-03-05'))->toBe(mvnText('Mar 5, 2020'))
        ->and(mvnFormat('partial_date', '2021-12-25'))->toBe(mvnText('Dec 25, 2021'))
        ->and(mvnFormat('date', 'not a date at all'))->toBe(mvnText('not a date at all'))
        ->and(mvnFormat('date', ['year' => 2020, 'month' => 3]))->toBe(['kind' => 'parts', 'parts' => [mvnPart('Year', mvnText('2020')), mvnPart('Month', mvnText('3'))]])
        ->and(mvnFormat('date', 7))->toBe(mvnText('7'));
});

it('shows a name as the whole name first, then each part with its label', function (): void {
    $name = [
        'first_name' => ['text' => ' Ana ', 'phonetic_text' => ' AH-nuh '],
        'middle_name' => 'Marie',
        'nickname' => ['text' => 'Annie', 'phonetic_text' => '   '],
        'last_name' => ['text' => 'Rivera', 'phonetic_text' => 5],
        'generational_suffix' => 'Jr.',
    ];

    expect(mvnFormat('person_name', $name))->toBe([
        'kind' => 'parts',
        'parts' => [
            mvnPart('Name', mvnText('Ana Marie Rivera Jr.')),
            mvnPart('First name', mvnText('Ana (pronounced AH-nuh)')),
            mvnPart('Middle name', mvnText('Marie')),
            mvnPart('Nickname', mvnText('Annie')),
            mvnPart('Last name', mvnText('Rivera')),
            mvnPart('Suffix', mvnText('Jr.')),
        ],
    ]);
});

it('shows the flags and the display format of a name, with no whole name when no part is filled in', function (): void {
    expect(mvnFormat('person_name', ['no_middle_name' => true, 'no_nickname' => true, 'no_generational_suffix' => true, 'display_format' => 'last_first']))->toBe([
        'kind' => 'parts',
        'parts' => [
            mvnPart('No middle name', mvnText('Yes')),
            mvnPart('No nickname', mvnText('Yes')),
            mvnPart('No suffix', mvnText('Yes')),
            mvnPart('Display format', mvnText('Last First')),
        ],
    ])
        ->and(mvnFormat('person_name', ['first_name' => 'Ana', 'no_middle_name' => false, 'no_nickname' => 'true', 'display_format' => '']))->toBe([
            'kind' => 'parts',
            'parts' => [mvnPart('Name', mvnText('Ana')), mvnPart('First name', mvnText('Ana'))],
        ])
        ->and(mvnFormat('person_name', ['first_name' => 'Ana', 'display_format' => 5]))->toBe([
            'kind' => 'parts',
            'parts' => [mvnPart('Name', mvnText('Ana')), mvnPart('First name', mvnText('Ana'))],
        ])
        ->and(mvnFormat('person_name', ['first_name' => '  ', 'middle_name' => 5, 'last_name' => ['text' => ['x']]]))->toBe(['kind' => 'empty'])
        ->and(mvnFormat('person_name', ['first_name' => ['phonetic_text' => 'AH-nuh']]))->toBe(['kind' => 'empty'])
        ->and(mvnFormat('person_name', 'Ana Rivera'))->toBe(mvnText('Ana Rivera'));
});

it('shows a role and title by the choices made, without the data stored for search engines', function (): void {
    $schemaKeys = RoleTitleSchemaOutputComputer::storedOutputSubfieldKeys();

    expect($schemaKeys)->not->toBeEmpty();

    $raw = [
        'id' => 'set-1',
        'modifier' => 'assistant',
        'role' => 'professor_of_x',
        'count' => 5,
        'digits' => 'a1_b2',
        'Upper' => 'Mixed_Case',
        'blank' => '',
        $schemaKeys[0] => 'stored for search engines',
    ];

    expect(mvnFormat('role_title', $raw))->toBe([
        'kind' => 'parts',
        'parts' => [
            mvnPart('Modifier', mvnText('assistant')),
            mvnPart('Role', mvnText('Professor Of X')),
            mvnPart('Count', mvnText('5')),
            mvnPart('Digits', mvnText('A1 B2')),
            mvnPart('Upper', mvnText('Mixed_Case')),
        ],
    ])
        ->and(mvnFormat('role_title', 'Professor'))->toBe(mvnText('Professor'))
        ->and(mvnFormat('role_title', ['x', 'y']))->toBe(['kind' => 'parts', 'parts' => [mvnPart(Str::headline('0'), mvnText('x')), mvnPart('1', mvnText('y'))]])
        ->and(mvnFormat('role_title', [$schemaKeys[0] => 'only this']))->toBe(['kind' => 'empty']);
});

/**
 * The configuration of a group of three fields, one of them with no label.
 *
 * @return array<string, mixed>
 */
function mvnGroupConfig(): array
{
    return ['fields' => [
        ['handle' => 'employee_id', 'field' => ['type' => 'text', 'display' => 'Employee ID']],
        ['handle' => 'active', 'field' => ['type' => 'toggle', 'display' => 'Active']],
        ['handle' => 'blank_label', 'field' => ['type' => 'text', 'display' => '']],
        ['handle' => 'credential', 'field' => ['type' => 'select', 'display' => 'Credential', 'options' => ['md' => 'M.D.']]],
    ]];
}

it('shows a group by the labels and the types of the fields it holds', function (): void {
    $raw = ['id' => 'x', 'employee_id' => 'E1', 'active' => true, 'credential' => 'md', 'blank_label' => 'v', 'stray_key' => 's', 'nothing' => null, 'also_nothing' => ''];

    expect(mvnFormat('group', $raw, mvnGroupConfig()))->toBe([
        'kind' => 'parts',
        'parts' => [
            mvnPart('Employee ID', mvnText('E1')),
            mvnPart('Active', mvnText('Yes')),
            mvnPart('Credential', mvnText('M.D.')),
            mvnPart('Blank Label', mvnText('v')),
            mvnPart('Stray Key', mvnText('s')),
        ],
    ])
        ->and(mvnFormat('group', ['id' => 'x', 'enabled' => true], mvnGroupConfig()))->toBe(['kind' => 'empty'])
        ->and(mvnFormat('group', 'junk', mvnGroupConfig()))->toBe(mvnText('junk'))
        ->and(mvnFormat('group', ['a', 'b'], mvnGroupConfig()))->toBe(['kind' => 'parts', 'parts' => [mvnPart(Str::headline('0'), mvnText('a')), mvnPart('1', mvnText('b'))]]);
});

it('shows a group whose fields cannot be read by its shape', function (): void {
    expect(mvnFormat('group', ['employee_id' => 'E1', 'active' => true], ['fields' => 'not a list']))->toBe([
        'kind' => 'parts',
        'parts' => [mvnPart('Employee Id', mvnText('E1')), mvnPart('Active', mvnText('Yes'))],
    ]);
});

it('shows each row of a grid with the labels of its fields, and leaves out a row with nothing in it', function (): void {
    $raw = [
        ['id' => 'r1', 'employee_id' => 'E1', 'active' => false],
        'stray',
        ['id' => 'r2', 'enabled' => true],
        ['employee_id' => 'E2'],
    ];

    expect(mvnFormat('grid', $raw, mvnGroupConfig()))->toBe(['kind' => 'list', 'items' => [
        ['kind' => 'parts', 'parts' => [mvnPart('Employee ID', mvnText('E1')), mvnPart('Active', mvnText('No'))]],
        mvnText('stray'),
        ['kind' => 'parts', 'parts' => [mvnPart('Employee ID', mvnText('E2'))]],
    ]])
        ->and(mvnFormat('grid', [['id' => 'r1']], mvnGroupConfig()))->toBe(['kind' => 'empty'])
        ->and(mvnFormat('grid', ['employee_id' => 'E1'], mvnGroupConfig()))->toBe(['kind' => 'parts', 'parts' => [mvnPart('Employee ID', mvnText('E1'))]])
        ->and(mvnFormat('grid', 'junk', mvnGroupConfig()))->toBe(mvnText('junk'));
});

/**
 * The configuration of a replicator with one set of two fields.
 *
 * @return array<string, mixed>
 */
function mvnReplicatorConfig(): array
{
    return ['sets' => ['main' => ['display' => 'Main', 'sets' => ['award' => [
        'display' => 'Award',
        'fields' => [
            ['handle' => 'name', 'field' => ['type' => 'text', 'display' => 'Award Name']],
            ['handle' => 'year', 'field' => ['type' => 'text', 'display' => 'Year of Award']],
        ],
    ]]]]];
}

it('shows each set of a replicator with the labels of the fields of its kind', function (): void {
    $raw = [
        ['id' => 's1', 'type' => 'award', 'enabled' => true, 'name' => 'Teaching', 'year' => '2020'],
        ['id' => 's2', 'type' => 'retired_kind', 'name' => 'Old', 'extra' => 'x'],
        ['id' => 's3', 'name' => 'No kind'],
    ];

    expect(mvnFormat('replicator', $raw, mvnReplicatorConfig()))->toBe(['kind' => 'list', 'items' => [
        ['kind' => 'parts', 'parts' => [mvnPart('Award Name', mvnText('Teaching')), mvnPart('Year of Award', mvnText('2020'))]],
        ['kind' => 'parts', 'parts' => [mvnPart('Name', mvnText('Old')), mvnPart('Extra', mvnText('x'))]],
        ['kind' => 'parts', 'parts' => [mvnPart('Name', mvnText('No kind'))]],
    ]])
        ->and(mvnFormat('replicator', ['type' => 'award', 'name' => 'Teaching'], mvnReplicatorConfig()))->toBe([
            'kind' => 'parts',
            'parts' => [mvnPart('Name', mvnText('Teaching'))],
        ]);
});
