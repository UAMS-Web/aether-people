<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Fieldtypes;

use Statamic\Entries\Entry;
use Statamic\Fields\Fieldtype;
use UAMSWeb\Aether\People\Lenses\PersonPublicPages;
use UAMSWeb\Aether\People\Support\PublicPagesRegistrar;

/**
 * A read-only list of a person's public pages in the sidebar of the entry editor
 * (UAMS-Web/aether-people#551).
 *
 * The field stores nothing: it is declared with `visibility: computed`, so Statamic leaves it out of what an
 * entry saves. It opens with only the address of its rows endpoint, so the editor loads no faster or slower than
 * without it; the component asks for the rows once the form is open, and again after a save. Which lenses
 * appear is {@see PersonPublicPages}'s, from the lens registry.
 */
class PublicPages extends Fieldtype
{
    /**
     * The name of the Vue component to use for this fieldtype.
     *
     * @var string
     */
    protected $component = 'public_pages';

    /**
     * Not offered in the blueprint editor: it only works on a `people` entry.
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
        return 'fieldtype-link';
    }

    /**
     * The address of the rows for the entry being edited, or null for an entry that is not saved yet.
     *
     * @return array{rows_url: string|null}
     */
    #[\Override]
    public function preload(): array
    {
        $parent = $this->field()?->parent();
        $id = $parent instanceof Entry ? $parent->id() : null;

        return ['rows_url' => \is_string($id) && $id !== '' ? PublicPagesRegistrar::url($id) : null];
    }
}
