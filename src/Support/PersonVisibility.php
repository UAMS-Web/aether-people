<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Support;

use Statamic\Entries\Entry;

/**
 * How publicly a person appears: one of four ordered levels that drives every public surface
 * (UAMS-Web/uams-statamic-archive#3145, UAMS-Web/aether-people#468).
 *
 * | Surface | Full | Listed | References only | Withheld |
 * | --- | --- | --- | --- | --- |
 * | Profile page and every lens | yes | no | no | no |
 * | Listings, blocks, hubs, directory | linked | name and title, unlinked | no | no |
 * | Bylines, mentions, speakers, recognition lists | linked | plain name | plain name | omitted |
 * | Site search, sitemap, JSON-LD, Find-a-Doc API | yes | no | no | no |
 *
 * The level is stored in the `visibility_level` field. A missing or unknown value reads as
 * {@see self::Full}, the field's default, so an entry that never stored one behaves as it did before
 * the level existed. {@see self::carryOver()} moves the retired `profile_page_query` answer into it.
 * Limiting visibility is not unpublishing: the level never changes an entry's published status.
 */
enum PersonVisibility: string
{
    /** The field holding the level. */
    public const string FIELD = 'visibility_level';

    /** The retired yes/no field the level replaced. */
    public const string RETIRED_PROFILE_PAGE_FIELD = 'profile_page_query';

    case Full = 'full';

    case Listed = 'listed';

    case ReferencesOnly = 'references';

    case Withheld = 'withheld';

    /**
     * The level of an entry, read from its stored value.
     *
     * @param  Entry  $entry  A `people` entry
     */
    public static function for(Entry $entry): self
    {
        return self::fromStored($entry->get(self::FIELD));
    }

    /**
     * The level a stored value names, or {@see self::Full} when it is missing or not a level.
     *
     * @param  mixed  $stored  The raw stored value
     */
    public static function fromStored(mixed $stored): self
    {
        return \is_string($stored) ? (self::tryFrom($stored) ?? self::Full) : self::Full;
    }

    /**
     * The entry data after the retired `profile_page_query` answer moves into the level, or null when
     * the data does not carry it.
     *
     * A person who answered "no profile page" becomes {@see self::Listed}; any other answer becomes
     * {@see self::Full}. A level the entry already stores wins, so a person who has chosen one keeps it.
     *
     * @param  array<array-key, mixed>  $stored  The entry's stored data
     * @return array<array-key, mixed>|null The data with the level set and the retired field removed
     */
    public static function carryOver(array $stored): ?array
    {
        if (! \array_key_exists(self::RETIRED_PROFILE_PAGE_FIELD, $stored)) {
            return null;
        }

        $retired = $stored[self::RETIRED_PROFILE_PAGE_FIELD];
        unset($stored[self::RETIRED_PROFILE_PAGE_FIELD]);

        $stored[self::FIELD] ??= $retired === false ? self::Listed->value : self::Full->value;

        return $stored;
    }

    /**
     * The level's name in the editor's words, as the Public visibility field words it before the colon.
     */
    public function label(): string
    {
        return match ($this) {
            // `__()` gives a string for a string key, so this cast only narrows the type for static analysis.
            // owner: @joshdaugherty, review: 2027-01-30
            // @pest-mutate-ignore: RemoveStringCast
            self::Full => (string) __('Full'),
            // `__()` gives a string for a string key, so this cast only narrows the type for static analysis.
            // owner: @joshdaugherty, review: 2027-01-30
            // @pest-mutate-ignore: RemoveStringCast
            self::Listed => (string) __('Listed'),
            // `__()` gives a string for a string key, so this cast only narrows the type for static analysis.
            // owner: @joshdaugherty, review: 2027-01-30
            // @pest-mutate-ignore: RemoveStringCast
            self::ReferencesOnly => (string) __('References only'),
            // `__()` gives a string for a string key, so this cast only narrows the type for static analysis.
            // owner: @joshdaugherty, review: 2027-01-30
            // @pest-mutate-ignore: RemoveStringCast
            self::Withheld => (string) __('Withheld'),
        };
    }

    /**
     * Whether the person has a profile page and lens pages, and every machine-readable output that
     * points at one (site search, the sitemap, JSON-LD, the Find-a-Doc API).
     */
    public function hasProfilePage(): bool
    {
        return $this === self::Full;
    }

    /**
     * Whether listings and blocks show the person: linked at {@see self::Full}, as plain name and
     * title at {@see self::Listed}.
     */
    public function isListed(): bool
    {
        return $this === self::Full || $this === self::Listed;
    }

    /**
     * Whether other content may name the person: as a link at {@see self::Full}, as plain text at
     * {@see self::Listed} and {@see self::ReferencesOnly}.
     */
    public function isReferenced(): bool
    {
        return $this !== self::Withheld;
    }

    /**
     * Whether site search, the sitemap, JSON-LD and the Find-a-Doc API include the person.
     */
    public function isMachineReadable(): bool
    {
        return $this === self::Full;
    }
}
