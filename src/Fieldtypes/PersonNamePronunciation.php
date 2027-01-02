<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Fieldtypes;

use Statamic\Fields\Field;
use Statamic\Fields\Fieldtype;

/**
 * How each part of a person's legal name is said, in International Phonetic Alphabet
 * symbols, kept in a field of its own beside `person_name` (UAMS-Web/aether-people#590).
 *
 * The Control Panel shows each part's legal text, read only, beside the phonetic input for it.
 * What is stored is the same as the `group` of three text fields this replaces: a map of
 * `first_name`, `middle_name` and `last_name` to the phonetic text, with a part left out when
 * it has none. The legal text is never stored here: `person_name` keeps it, and Workday
 * supplies it.
 */
class PersonNamePronunciation extends Fieldtype
{
    /**
     * The legal name parts that have a phonetic text, in the order they are shown.
     *
     * @var list<string>
     */
    public const array PARTS = ['first_name', 'middle_name', 'last_name'];

    /**
     * The name of the Vue component to use for this fieldtype.
     *
     * @var string
     */
    protected $component = 'person_name_pronunciation';

    /**
     * Not offered in the blueprint editor: it only works beside a `person_name`.
     *
     * @var bool
     */
    // PCOV attributes no coverage to a property default, so Pest selects no test for its mutant.
    // Flipped by hand, it fails "is offered in no blueprint, with its component and icon".
    // owner: @joshdaugherty, review: 2027-01-30
    // @pest-mutate-ignore: FalseToTrue
    protected $selectable = false;

    /**
     * Not offered in form blueprints.
     *
     * @var bool
     */
    // PCOV attributes no coverage to a property default, so Pest selects no test for its mutant.
    // Flipped by hand, it fails "is offered in no blueprint, with its component and icon".
    // owner: @joshdaugherty, review: 2027-01-30
    // @pest-mutate-ignore: FalseToTrue
    protected $selectableInForms = false;

    /**
     * The icon for this fieldtype.
     *
     * @return string The icon name
     */
    #[\Override]
    public function icon(): string
    {
        return 'fieldtype-users';
    }

    /**
     * The value is a map of parts to text.
     *
     * @return array<int, string>
     */
    #[\Override]
    public function rules(): array
    {
        return ['array'];
    }

    /**
     * Each part holds IPA symbols only, or nothing.
     *
     * @return array<string, array<int, string>>
     */
    #[\Override]
    public function extraRules(): array
    {
        $field = $this->field();

        if (! $field instanceof Field) {
            return [];
        }

        $rules = [];

        foreach (self::PARTS as $part) {
            $rules[$this->prefix($field).'.'.$part] = ['nullable', 'string', 'international_phonetic_alphabet'];
        }

        return $rules;
    }

    /**
     * Human-readable names for the parts, so a message names the part it belongs to.
     *
     * @return array<string, string>
     */
    #[\Override]
    public function extraValidationAttributes(): array
    {
        $field = $this->field();

        if (! $field instanceof Field) {
            return [];
        }

        $attributes = [];

        foreach (self::PARTS as $part) {
            $attributes[$this->prefix($field).'.'.$part] = __('aether-people::fieldtypes.person_name_pronunciation.attribute.'.$part);
        }

        return $attributes;
    }

    /**
     * The field's handle, which prefixes the keys of its parts.
     *
     * @param  Field  $field  The field this fieldtype is bound to
     */
    private function prefix(Field $field): string
    {
        $handle = $field->handle();

        return \is_string($handle) ? $handle : '';
    }

    /**
     * The value for the publish form: each part's text, or null for a part with none.
     *
     * @return array<string, string|null>
     */
    #[\Override]
    public function preProcess(mixed $data): array
    {
        return $this->normalize($data, null);
    }

    /**
     * The value to store: only the parts that have text, as the `group` it replaces kept them.
     *
     * @return array<string, string>
     */
    #[\Override]
    public function process(mixed $data): array
    {
        return \array_filter($this->normalize($data, null), static fn (?string $text): bool => $text !== null);
    }

    /**
     * The value templates read: each part's text, or null for a part with none, as the `group` gave it.
     *
     * @return array<string, string|null>
     */
    #[\Override]
    public function augment(mixed $value): array
    {
        return $this->normalize($value, null);
    }

    /**
     * Each known part's text, with a non-string or empty text read as none.
     *
     * @param  mixed  $data  The submitted or stored value
     * @param  string|null  $none  What a part with no text reads as
     * @return array<string, string|null>
     */
    private function normalize(mixed $data, ?string $none): array
    {
        $parts = [];

        foreach (self::PARTS as $part) {
            $text = \is_array($data) ? ($data[$part] ?? null) : null;
            $parts[$part] = \is_string($text) && $text !== '' ? $text : $none;
        }

        return $parts;
    }
}
