<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Duplicates;

use Illuminate\Support\Arr;

/**
 * Decides, for two people whose first and last names match, whether their suffix or middle name shows them to be
 * different people (UAMS-Web/aether-people#569).
 *
 * A pair differs in the suffix when both have one and the two differ, and in the middle name when both have one and the
 * two do not fit each other. An empty suffix or middle name on either side says nothing. An initial fits a middle name
 * that starts with it, so `D`, `D.` and `Danielle` fit one another, while `D` and `E`, or `D` and `Edward`, do not. Case,
 * periods and extra spaces make no difference, so `Jr` and `Jr.` are one suffix, and a nickname in quotes inside the
 * middle name is left out of the comparison. The suffix is the generational one
 * (Jr., III, IV), never a degree or credential, which the person's name keeps in another field.
 */
final class PeopleNameComparison
{
    /**
     * The compared parts of a `person_name` value, or null when the first or the last name is empty.
     *
     * @return array{first: string, last: string, middle: string, suffix: string}|null
     */
    public static function partsOf(mixed $personName): ?array
    {
        $first = self::normalize(Arr::get(self::asArray($personName), 'first_name.text'));
        $last = self::normalize(Arr::get(self::asArray($personName), 'last_name.text'));

        if ($first === '' || $last === '') {
            return null;
        }

        return [
            'first' => $first,
            'last' => $last,
            'middle' => self::normalize(self::withoutNickname(Arr::get(self::asArray($personName), 'middle_name.text'))),
            'suffix' => self::normalize(Arr::get(self::asArray($personName), 'generational_suffix')),
        ];
    }

    /**
     * What differs between two people with the same first and last name, as the words a note uses.
     *
     * @param  array{first: string, last: string, middle: string, suffix: string}|null  $left
     * @param  array{first: string, last: string, middle: string, suffix: string}|null  $right
     * @return list<string>
     */
    public static function differences(?array $left, ?array $right): array
    {
        if ($left === null || $right === null || $left['first'] !== $right['first'] || $left['last'] !== $right['last']) {
            return [];
        }

        $differences = [];

        if ($left['suffix'] !== '' && $right['suffix'] !== '' && $left['suffix'] !== $right['suffix']) {
            $differences[] = 'suffix';
        }

        if (! self::middleNamesFit($left['middle'], $right['middle'])) {
            $differences[] = 'middle name';
        }

        return $differences;
    }

    /**
     * Whether two middle names can belong to one person: either is empty, or one is an initial that starts the other.
     */
    private static function middleNamesFit(string $left, string $right): bool
    {
        if ($left === '' || $right === '') {
            return true;
        }

        if (mb_strlen($left) === 1) {
            return str_starts_with($right, $left);
        }

        if (mb_strlen($right) === 1) {
            return str_starts_with($left, $right);
        }

        return $left === $right;
    }

    /**
     * A middle name without a nickname in quotes, so `E. "Chuck"` is read as `E.`.
     */
    private static function withoutNickname(mixed $value): mixed
    {
        return \is_string($value) ? preg_replace('/["\x{201C}\x{201D}][^"\x{201C}\x{201D}]*["\x{201C}\x{201D}]/u', ' ', $value) : $value;
    }

    /**
     * Lowercase words without punctuation, so `Jr.` and `jr` are the same and `D.` is the initial `d`.
     */
    private static function normalize(mixed $value): string
    {
        if (! \is_string($value)) {
            return '';
        }

        // preg_replace() returns a string for this pattern and any text the lowercase call leaves valid, so the cast only
        // narrows the type.
        // owner: @joshdaugherty, review: 2027-01-30
        // @pest-mutate-ignore: RemoveStringCast
        return trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($value)));
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function asArray(mixed $value): array
    {
        return \is_array($value) ? $value : [];
    }
}
