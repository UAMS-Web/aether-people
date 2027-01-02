<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Merge;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Statamic\Contracts\Assets\Asset as AssetContract;
use Statamic\Entries\Entry as EntryClass;
use Statamic\Facades\Asset;
use Statamic\Facades\Entry;
use Statamic\Facades\Term;
use Statamic\Fields\Field;
use Statamic\Fields\Fields;
use Statamic\Fields\Fieldtype;
use Statamic\Fieldtypes\Grid;
use Statamic\Fieldtypes\Group;
use Statamic\Fieldtypes\Replicator;
use Statamic\Stache\Query\EntryQueryBuilder;
use Statamic\Stache\Query\TermQueryBuilder;
use Statamic\Taxonomies\LocalizedTerm;
use Throwable;
use UAMSWeb\Aether\People\Support\PersonNameDisplayFormats;
use UAMSWeb\Aether\People\Support\RoleTitleSchemaOutputComputer;

/**
 * Turns the stored value of a field into what the Merge People screen shows (UAMS-Web/aether-people#546).
 *
 * The screen compares the same field across entries, and a stored value is often not readable: a name
 * is a nested array, a related entry is an id, an option is its key. Each value becomes a small tree
 * of nodes the page draws, so an editor reads the same thing the field shows:
 *
 * - `{kind: empty}`: nothing is stored.
 * - `{kind: text, text}`: a word, number, date, option label, Yes or No, or the text of rich text.
 * - `{kind: list, items}`: several items, each a node.
 * - `{kind: parts, parts: [{label, node}]}`: a name, a group or a set, each part with its label.
 * - `{kind: image, file, url, found}`: an asset, with its address when it exists.
 * - `{kind: missing, id, note}`: a related entry or term that no longer exists.
 *
 * Related entries, terms and assets are looked up once for the whole screen: {@see self::collect()} reads every
 * value first and gathers what it refers to, {@see self::resolve()} fetches each kind in one query, and
 * {@see self::format()} then reads the titles from what was fetched. The stored values are never changed.
 */
final class MergeValueFormatter
{
    /**
     * Field types shown from their own handling in {@see self::formatValue()}.
     *
     * @var list<string>
     */
    public const array HANDLED_TYPES = [
        'assets',
        'bard',
        'button_group',
        'checkboxes',
        'date',
        'entries',
        'grid',
        'group',
        'partial_date',
        'person_name',
        'person_name_pronunciation',
        'radio',
        'role_title',
        'replicator',
        'select',
        'terms',
        'terms_search_index',
        'toggle',
    ];

    /**
     * Field types whose stored value is plain text or a plain structure that reads well as it is.
     *
     * A type is listed only after its stored value was read and found readable through the generic display, so a
     * new type is a decision, not a default.
     *
     * @var list<string>
     */
    public const array GENERIC_TYPES = [
        'address',
        'hidden',
        'identifier',
        'integer',
        'link',
        'list',
        'markdown',
        'mask_field',
        // A computed field: the merge never reads a value for it, so this only makes the type a known one
        'public_pages',
        'slug',
        'subsection',
        'text',
        'text_phonetic_pair',
        'textarea',
        'person_name_display_format',
        'unknown',
    ];

    /**
     * The keys of a set or row that say nothing to an editor.
     *
     * @var list<string>
     */
    private const array HIDDEN_KEYS = ['id', 'type', 'enabled'];

    /**
     * The node of a value that is not there.
     *
     * @var array{kind: string}
     */
    private const array EMPTY = ['kind' => 'empty'];

    /**
     * Entry ids to read, by id, before formatting.
     *
     * @var array<string, string>
     */
    private array $entryIds = [];

    /**
     * Term ids to read, by id, before formatting.
     *
     * @var array<string, string>
     */
    private array $termIds = [];

    /**
     * The titles of the entries found, by id.
     *
     * @var array<string, string>
     */
    private array $entryTitles = [];

    /**
     * The titles of the terms found, by id.
     *
     * @var array<string, string>
     */
    private array $termTitles = [];

    /**
     * Whether the formatter is reading values to gather references, not building nodes.
     */
    // A property default is not a line of code, so the mutation run has no test to pick for it, and each test that
    // formats a value before it gathers any reads it.
    // owner: @joshdaugherty, review: 2027-01-30
    // @pest-mutate-ignore: FalseToTrue
    private bool $collecting = false;

    /**
     * Read a value only to note what it refers to.
     *
     * @param  string  $type  The field type
     * @param  array<string, mixed>  $config  The field's configuration
     * @param  mixed  $raw  The stored value
     */
    public function collect(string $type, array $config, mixed $raw): void
    {
        $this->collecting = true;

        try {
            $this->formatValue($type, $config, $raw);
        } finally {
            $this->collecting = false;
        }
    }

    /**
     * Fetch everything the collected values refer to, one query for each kind.
     */
    public function resolve(): void
    {
        $entryQuery = $this->entryIds === [] ? null : Entry::query();

        if ($entryQuery instanceof EntryQueryBuilder) {
            $entryQuery->whereIn('id', array_keys($this->entryIds));

            foreach (self::collection($entryQuery->get()) as $entry) {
                if ($entry instanceof EntryClass) {
                    $id = $entry->id();

                    if (\is_string($id)) {
                        $this->entryTitles[$id] = self::titleOf($entry->value('title'), $entry->slug());
                    }
                }
            }
        }

        $termQuery = $this->termIds === [] ? null : Term::query();

        if ($termQuery instanceof TermQueryBuilder) {
            $termQuery->whereIn('id', array_keys($this->termIds));

            foreach (self::collection($termQuery->get()) as $term) {
                if ($term instanceof LocalizedTerm) {
                    $id = $term->id();

                    if (\is_string($id)) {
                        $this->termTitles[$id] = self::titleOf($term->value('title'), $term->slug());
                    }
                }
            }
        }
    }

    /**
     * The title to show for an entry or a term: its title, or its slug when it has no title.
     *
     * @param  mixed  $title  The stored title
     * @param  mixed  $slug  The slug
     */
    private static function titleOf(mixed $title, mixed $slug): string
    {
        if (\is_string($title) && $title !== '') {
            return $title;
        }

        return \is_string($slug) ? $slug : '';
    }

    /**
     * The items of a query result, or none when the result is not a collection.
     *
     * @param  mixed  $result  What a query's `get()` returned
     * @return Collection<array-key, mixed>
     */
    private static function collection(mixed $result): Collection
    {
        return $result instanceof Collection ? $result : collect();
    }

    /**
     * A field's configuration with string keys.
     *
     * @param  Field  $field  The field
     * @return array<string, mixed>
     */
    public static function configOf(Field $field): array
    {
        $config = [];

        foreach ($field->config() as $key => $value) {
            // A number used as a key is turned into a whole number by PHP either way, so the cast changes nothing.
            // owner: @joshdaugherty, review: 2027-01-30
            // @pest-mutate-ignore: RemoveStringCast
            $config[(string) $key] = $value;
        }

        return $config;
    }

    /**
     * The node for a stored value.
     *
     * @param  string  $type  The field type
     * @param  array<string, mixed>  $config  The field's configuration
     * @param  mixed  $raw  The stored value
     * @return array<string, mixed>
     */
    public function format(string $type, array $config, mixed $raw): array
    {
        return $this->formatValue($type, $config, $raw);
    }

    /**
     * A node as plain text, to tell whether two values read the same.
     *
     * @param  array<mixed>  $node  A node from {@see self::format()}
     */
    public static function plain(array $node): string
    {
        $kind = $node['kind'] ?? 'empty';

        return match ($kind) {
            'text' => \is_string($node['text'] ?? null) ? $node['text'] : '',
            'missing' => 'missing:'.(\is_string($node['id'] ?? null) ? $node['id'] : ''),
            'image' => 'image:'.(\is_string($node['file'] ?? null) ? $node['file'] : ''),
            'list' => implode(' | ', array_map(
                static fn (mixed $item): string => \is_array($item) ? self::plain($item) : '',
                \is_array($node['items'] ?? null) ? $node['items'] : [],
            )),
            'parts' => implode(' | ', array_map(
                static fn (mixed $part): string => \is_array($part) && \is_array($part['node'] ?? null)
                    ? (\is_string($part['label'] ?? null) ? $part['label'] : '').': '.self::plain($part['node'])
                    : '',
                \is_array($node['parts'] ?? null) ? $node['parts'] : [],
            )),
            default => '',
        };
    }

    /**
     * Whether a field type has a readable display.
     *
     * @param  string  $type  The field type
     */
    public static function knows(string $type): bool
    {
        // A type is a word, and no two different words compare as equal in a loose search, so the strict flag changes nothing.
        // owner: @joshdaugherty, review: 2027-01-30
        // @pest-mutate-ignore: TrueToFalse
        return \in_array($type, [...self::HANDLED_TYPES, ...self::GENERIC_TYPES], true);
    }

    /**
     * The node for a value, read by the field's type.
     *
     * @param  string  $type  The field type
     * @param  array<string, mixed>  $config  The field's configuration
     * @param  mixed  $raw  The stored value
     * @return array<string, mixed>
     */
    private function formatValue(string $type, array $config, mixed $raw): array
    {
        if (self::isBlank($raw)) {
            return self::EMPTY;
        }

        return match ($type) {
            'toggle' => $this->text(\is_bool($raw) ? $raw : filter_var($raw, FILTER_VALIDATE_BOOLEAN)),
            'select', 'radio', 'button_group', 'checkboxes' => $this->options($config, $raw),
            'entries' => $this->references($raw, 'entry'),
            'terms', 'terms_search_index' => $this->references($raw, 'term', $this->taxonomyOf($config)),
            'assets' => $this->assets($config, $raw),
            'bard' => $this->text($this->bardText($raw)),
            'date', 'partial_date' => $this->date($raw),
            'person_name' => $this->personName($raw),
            'person_name_pronunciation' => $this->personNamePronunciation($raw),
            'role_title' => $this->roleTitle($raw),
            'replicator', 'grid', 'group' => $this->nested($type, $config, $raw),
            default => $this->generic($raw),
        };
    }

    /**
     * Whether nothing is stored: no value, no text or no items.
     *
     * @param  mixed  $raw  The stored value
     */
    private static function isBlank(mixed $raw): bool
    {
        return \in_array($raw, [null, '', []], true);
    }

    /**
     * A text node, with Yes or No for a boolean.
     *
     * @param  bool|float|int|string  $value  The value to show
     * @return array{kind: string, text: string}
     */
    private function text(bool|float|int|string $value): array
    {
        if (\is_bool($value)) {
            return ['kind' => 'text', 'text' => $value ? 'Yes' : 'No'];
        }

        return ['kind' => 'text', 'text' => (string) $value];
    }

    /**
     * Any stored value, shown by its shape: scalars as text, lists as lists, maps as labeled parts.
     *
     * @param  mixed  $raw  The stored value
     * @return array<string, mixed>
     */
    private function generic(mixed $raw): array
    {
        if (self::isBlank($raw)) {
            return self::EMPTY;
        }

        if (\is_scalar($raw)) {
            return $this->text($raw);
        }

        if (! \is_array($raw)) {
            return self::EMPTY;
        }

        if (array_is_list($raw)) {
            $items = array_values(array_filter(
                array_map($this->generic(...), $raw),
                static fn (array $node): bool => $node['kind'] !== 'empty',
            ));

            return $items === [] ? self::EMPTY : ['kind' => 'list', 'items' => $items];
        }

        return $this->partsFrom($raw, static fn (string $key): string => Str::headline($key), fn (mixed $value, string $key): array => $this->generic($value));
    }

    /**
     * The parts of a map, each with its label, leaving out what is empty and what says nothing to an editor.
     *
     * @param  array<int|string, mixed>  $map  The stored map
     * @param  callable(string): string  $label  The label of a key
     * @param  callable(mixed, string): array<string, mixed>  $node  The node of a value
     * @return array<string, mixed>
     */
    private function partsFrom(array $map, callable $label, callable $node): array
    {
        $parts = [];

        foreach ($map as $key => $value) {
            $key = (string) $key;

            // A key is text, and no two different words compare as equal in a loose search, so the strict flag changes nothing.
            // owner: @joshdaugherty, review: 2027-01-30
            // @pest-mutate-ignore: TrueToFalse
            if (\in_array($key, self::HIDDEN_KEYS, true)) {
                continue;
            }

            $child = $node($value, $key);

            if ($child['kind'] === 'empty') {
                continue;
            }

            $parts[] = ['label' => $label($key), 'node' => $child];
        }

        return $parts === [] ? self::EMPTY : ['kind' => 'parts', 'parts' => $parts];
    }

    /**
     * The label of each chosen option, or the stored value where the field has no such option.
     *
     * @param  array<string, mixed>  $config  The field's configuration
     * @param  mixed  $raw  The stored value or values
     * @return array<string, mixed>
     */
    private function options(array $config, mixed $raw): array
    {
        $labels = $this->optionLabels($config['options'] ?? []);

        $one = fn (mixed $value): array => $this->text(
            \is_scalar($value) ? ($labels[(string) $value] ?? $value) : '',
        );

        if (\is_array($raw)) {
            $items = array_values(array_map($one, array_filter($raw, \is_scalar(...))));

            return $items === [] ? self::EMPTY : ['kind' => 'list', 'items' => $items];
        }

        return $one($raw);
    }

    /**
     * The label of each option, by its stored key.
     *
     * @param  mixed  $options  The field's `options` setting, a map of key to label or a list of keys or of key and value pairs
     * @return array<array-key, bool|float|int|string>
     */
    private function optionLabels(mixed $options): array
    {
        if (! \is_array($options)) {
            return [];
        }

        $labels = [];

        foreach ($options as $key => $option) {
            if (\is_array($option)) {
                $optionKey = $option['key'] ?? null;
                $optionLabel = $option['value'] ?? $option['label'] ?? null;

                if (\is_scalar($optionKey) && \is_scalar($optionLabel)) {
                    $labels[(string) $optionKey] = $optionLabel;
                }
            } elseif (\is_scalar($option) && ! array_is_list($options)) {
                // A list of keys needs no label, because the stored key reads as it is
                $labels[$key] = $option;
            }
        }

        return $labels;
    }

    /**
     * Related entries or terms, by their titles.
     *
     * @param  mixed  $raw  An id or a list of ids
     * @param  string  $kind  `entry` or `term`
     * @param  string|null  $taxonomy  The one taxonomy a term field draws from, when its ids are stored as slugs
     * @return array<string, mixed>
     */
    private function references(mixed $raw, string $kind, ?string $taxonomy = null): array
    {
        $ids = array_filter(\is_array($raw) ? $raw : [$raw], \is_string(...));
        $items = [];

        foreach ($ids as $stored) {
            $id = $kind === 'term' && $taxonomy !== null && ! str_contains($stored, '::') ? $taxonomy.'::'.$stored : $stored;

            if ($this->collecting) {
                if ($kind === 'entry') {
                    $this->entryIds[$id] = $id;
                } else {
                    $this->termIds[$id] = $id;
                }

                continue;
            }

            $title = $kind === 'entry' ? ($this->entryTitles[$id] ?? null) : ($this->termTitles[$id] ?? null);

            $items[] = $title !== null
                ? $this->text($title)
                : ['kind' => 'missing', 'id' => $stored, 'note' => $kind === 'entry' ? 'Entry not found' : 'Term not found'];
        }

        if ($items === []) {
            return self::EMPTY;
        }

        return \count($items) === 1 && ! \is_array($raw) ? $items[0] : ['kind' => 'list', 'items' => $items];
    }

    /**
     * The single taxonomy a term field draws from, when it names one.
     *
     * @param  array<string, mixed>  $config  The field's configuration
     */
    private function taxonomyOf(array $config): ?string
    {
        $taxonomies = $config['taxonomies'] ?? null;

        return \is_array($taxonomies) && \count($taxonomies) === 1 && \is_string(reset($taxonomies)) ? reset($taxonomies) : null;
    }

    /**
     * Assets, each with its file name and the address of the picture when it exists.
     *
     * @param  array<string, mixed>  $config  The field's configuration
     * @param  mixed  $raw  A file path or a list of them
     * @return array<string, mixed>
     */
    private function assets(array $config, mixed $raw): array
    {
        if ($this->collecting) {
            return self::EMPTY;
        }

        $container = \is_string($config['container'] ?? null) ? $config['container'] : null;
        $items = [];

        foreach (array_filter(\is_array($raw) ? $raw : [$raw], \is_string(...)) as $file) {
            $asset = $container !== null ? Asset::find($container.'::'.$file) : null;
            $url = $asset instanceof AssetContract && $asset->isImage() ? $asset->url() : null;

            $items[] = ['kind' => 'image', 'file' => basename($file), 'url' => \is_string($url) ? $url : null, 'found' => $asset instanceof AssetContract];
        }

        if ($items === []) {
            return self::EMPTY;
        }

        return \count($items) === 1 ? $items[0] : ['kind' => 'list', 'items' => $items];
    }

    /**
     * The words of a Bard value, a paragraph on each line.
     *
     * @param  mixed  $raw  The stored value: a list of ProseMirror nodes, or text
     */
    private function bardText(mixed $raw): string
    {
        if (\is_string($raw)) {
            return trim(strip_tags($raw));
        }

        if (! \is_array($raw)) {
            return '';
        }

        $lines = [];

        foreach ($raw as $node) {
            if (\is_array($node)) {
                $lines[] = $this->bardNodeText($node);
            }
        }

        return trim(implode("\n", array_filter($lines, static fn (string $line): bool => $line !== '')));
    }

    /**
     * The words inside one rich text node and its children.
     *
     * @param  array<mixed>  $node  A ProseMirror node
     */
    private function bardNodeText(array $node): string
    {
        $text = \is_string($node['text'] ?? null) ? $node['text'] : '';
        $children = $node['content'] ?? null;

        if (\is_array($children)) {
            $inner = [];

            foreach ($children as $child) {
                if (\is_array($child)) {
                    $inner[] = $this->bardNodeText($child);
                }
            }

            $text .= implode(\in_array($node['type'] ?? null, ['bulletList', 'orderedList', 'doc'], true) ? "\n" : '', $inner);
        }

        return $text;
    }

    /**
     * A date as a written date, or a date range or a partial date by its parts.
     *
     * @param  mixed  $raw  The stored value
     * @return array<string, mixed>
     */
    private function date(mixed $raw): array
    {
        if (\is_string($raw)) {
            try {
                return $this->text(Carbon::parse($raw)->format('M j, Y'));
            } catch (Throwable) {
                return $this->text($raw);
            }
        }

        return $this->generic($raw);
    }

    /**
     * A name pronunciation: the phonetic text of each name part, read under the label the old group showed.
     *
     * @param  mixed  $raw  The stored map of `first_name`, `middle_name` and `last_name` to phonetic text
     * @return array<string, mixed>
     */
    private function personNamePronunciation(mixed $raw): array
    {
        if (! \is_array($raw)) {
            return $this->generic($raw);
        }

        $parts = [];

        foreach (['first_name' => 'First Name (Phonetic Text)', 'middle_name' => 'Middle Name (Phonetic Text)', 'last_name' => 'Last Name (Phonetic Text)'] as $key => $label) {
            $text = \is_string($raw[$key] ?? null) ? trim($raw[$key]) : '';

            if ($text !== '') {
                $parts[] = ['label' => $label, 'node' => $this->text($text)];
            }
        }

        return $parts === [] ? self::EMPTY : ['kind' => 'parts', 'parts' => $parts];
    }

    /**
     * A person's name: the whole name first, then each part by its label.
     *
     * @param  mixed  $raw  The stored name
     * @return array<string, mixed>
     */
    private function personName(mixed $raw): array
    {
        if (! \is_array($raw)) {
            return $this->generic($raw);
        }

        $part = static function (string $key) use ($raw): string {
            $value = $raw[$key] ?? null;
            $text = \is_array($value) ? ($value['text'] ?? '') : $value;

            return \is_string($text) ? trim($text) : '';
        };

        $parts = [];
        $legal = [];

        foreach (['first_name' => 'First name', 'middle_name' => 'Middle name', 'nickname' => 'Nickname', 'last_name' => 'Last name', 'generational_suffix' => 'Suffix'] as $key => $label) {
            $text = $part($key);

            if ($text === '') {
                continue;
            }

            if ($key !== 'nickname') {
                $legal[$key] = $text;
            }

            $pronounced = \is_array($raw[$key] ?? null) && \is_string($raw[$key]['phonetic_text'] ?? null) ? trim($raw[$key]['phonetic_text']) : '';

            $parts[] = ['label' => $label, 'node' => $this->text($pronounced === '' ? $text : $text.' (pronounced '.$pronounced.')')];
        }

        foreach (['no_middle_name' => 'No middle name', 'no_nickname' => 'No nickname', 'no_generational_suffix' => 'No suffix'] as $key => $label) {
            if (($raw[$key] ?? false) === true) {
                $parts[] = ['label' => $label, 'node' => $this->text(true)];
            }
        }

        if (\is_string($raw['display_format'] ?? null) && $raw['display_format'] !== '') {
            $parts[] = ['label' => 'Display format', 'node' => $this->text(Str::headline($raw['display_format']))];
        }

        if ($parts === []) {
            return self::EMPTY;
        }

        // Print the whole name the way the site does, with a lone initial's period
        $whole = \array_filter([
            PersonNameDisplayFormats::firstAndMiddle($legal['first_name'] ?? '', $legal['middle_name'] ?? ''),
            PersonNameDisplayFormats::displayPart($legal['last_name'] ?? ''),
            $legal['generational_suffix'] ?? '',
        ], static fn (string $segment): bool => $segment !== '');

        return ['kind' => 'parts', 'parts' => $whole === [] ? $parts : [['label' => 'Name', 'node' => $this->text(implode(' ', $whole))], ...$parts]];
    }

    /**
     * A role or title, by the choices that were made, without the structured data stored for search engines.
     *
     * @param  mixed  $raw  The stored value
     * @return array<string, mixed>
     */
    private function roleTitle(mixed $raw): array
    {
        if (! \is_array($raw)) {
            return $this->generic($raw);
        }

        $schemaKeys = RoleTitleSchemaOutputComputer::storedOutputSubfieldKeys();
        // A key and a schema key are compared by their text, and no two different words compare as equal in a loose
        // search, so neither the cast nor the strict flag changes the result.
        // owner: @joshdaugherty, review: 2027-01-30
        // @pest-mutate-ignore: RemoveStringCast, TrueToFalse
        $kept = array_filter($raw, static fn (string|int $key): bool => ! \in_array((string) $key, $schemaKeys, true), ARRAY_FILTER_USE_KEY);

        return $this->partsFrom(
            $kept,
            static fn (string $key): string => Str::headline($key),
            fn (mixed $value, string $key): array => \is_string($value) && preg_match('/^[a-z0-9]+(?:_[a-z0-9]+)+$/', $value) === 1
                ? $this->text(Str::headline($value))
                : $this->generic($value),
        );
    }

    /**
     * A replicator, grid or group, read through the fields it holds so related values show their titles.
     *
     * @param  string  $type  `replicator`, `grid` or `group`
     * @param  array<string, mixed>  $config  The field's configuration
     * @param  mixed  $raw  The stored value
     * @return array<string, mixed>
     */
    private function nested(string $type, array $config, mixed $raw): array
    {
        if (! \is_array($raw)) {
            return $this->generic($raw);
        }

        $fieldtype = $this->fieldtypeFor($type, $config);

        // A group holds one map; a replicator or grid holds a list of them
        if ($type === 'group' || ! array_is_list($raw)) {
            return $this->row($this->fieldsOf($fieldtype, null), $raw);
        }

        $items = [];

        foreach ($raw as $item) {
            if (! \is_array($item)) {
                $items[] = $this->generic($item);

                continue;
            }

            $fields = $type === 'replicator' && \is_string($item['type'] ?? null)
                ? $this->fieldsOf($fieldtype, $item['type'])
                : $this->fieldsOf($fieldtype, null);

            $items[] = $this->row($fields, $item);
        }

        $items = array_values(array_filter($items, static fn (array $node): bool => $node['kind'] !== 'empty'));

        return $items === [] ? self::EMPTY : ['kind' => 'list', 'items' => $items];
    }

    /**
     * One row of a group, grid or replicator, with each value read by the field that holds it.
     *
     * @param  Fields|null  $fields  The row's fields, or null when they cannot be read
     * @param  array<int|string, mixed>  $row  The stored row
     * @return array<string, mixed>
     */
    private function row(?Fields $fields, array $row): array
    {
        $byHandle = $fields instanceof Fields ? $fields->all() : collect();

        return $this->partsFrom(
            $row,
            static function (string $key) use ($byHandle): string {
                $field = $byHandle->get($key);

                return $field instanceof Field && \is_string($field->display()) && $field->display() !== '' ? $field->display() : Str::headline($key);
            },
            function (mixed $value, string $key) use ($byHandle): array {
                $field = $byHandle->get($key);

                return $field instanceof Field && \is_string($field->type())
                    ? $this->formatValue($field->type(), self::configOf($field), $value)
                    : $this->generic($value);
            },
        );
    }

    /**
     * The fieldtype of a nested field type, or null when it cannot be built.
     *
     * @param  string  $type  `replicator`, `grid` or `group`
     * @param  array<string, mixed>  $config  The field's configuration
     */
    private function fieldtypeFor(string $type, array $config): ?Fieldtype
    {
        try {
            /** @var Fieldtype $fieldtype */
            $fieldtype = new Field('merge_value', ['type' => $type, ...$config])->fieldtype();

            return $fieldtype;
        } catch (Throwable) {
            // A type whose nested fields cannot be read is shown by its shape
            return null;
        }
    }

    /**
     * The fields a replicator set, a grid row or a group holds, or null when they cannot be read.
     *
     * @param  Fieldtype|null  $fieldtype  The nested field's type
     * @param  string|null  $set  The set's handle, for a replicator
     */
    private function fieldsOf(?Fieldtype $fieldtype, ?string $set): ?Fields
    {
        try {
            /** @var Fields|null $fields */
            $fields = match (true) {
                $fieldtype instanceof Replicator => $set !== null ? $fieldtype->fields($set) : null,
                // A nested type with no fields() throws, and the catch below reads that as no fields, so a wider match changes nothing.
                // owner: @joshdaugherty, review: 2027-01-30
                // @pest-mutate-ignore: InstanceOfToTrue
                $fieldtype instanceof Grid => $fieldtype->fields(),
                // A nested type with no fields() throws, and the catch below reads that as no fields, so a wider match changes nothing.
                // owner: @joshdaugherty, review: 2027-01-30
                // @pest-mutate-ignore: InstanceOfToTrue
                $fieldtype instanceof Group => $fieldtype->fields(),
                default => null,
            };

            return $fields;
        } catch (Throwable) {
            // A set the field no longer defines is shown by its shape
            return null;
        }
    }
}
