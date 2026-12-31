<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Duplicates;

/**
 * Decides, for two people, whether their identifiers allow them to be listed as duplicates of each other.
 *
 * Two people who both hold a value for the NPI or for one of the Workday IDs, with different values, are different
 * people, however alike their names are. Each kind of identifier is compared only with itself, and an empty value on
 * either side says nothing. When the two also share another identifier, one of the two is wrong or the person has a new
 * ID, so the pair stays listed with a note that names both. The Epic SER ID can show that two people are the same, and is
 * never used to show they are different.
 *
 * The decision is about a pair, never a whole group: a person who matches two others that differ from each other
 * is listed with both, because either can be the match.
 */
final class PeopleIdentifierComparison
{
    /**
     * The identifiers whose different values show two people to be different people, with the name each has in a note.
     *
     * @var array<string, string>
     */
    private const array DIFFERING_LABELS = [
        'npi' => 'NPI',
        'workday_universal_id' => 'Workday universal ID',
        'workday_employee_id' => 'Workday employee ID',
        'workday_contingent_worker_id' => 'Workday contingent worker ID',
        'workday_student_id' => 'Workday student ID',
    ];

    /**
     * The name each identifier has in a note, when two people share it.
     *
     * @var array<string, string>
     */
    private const array SHARED_LABELS = [...self::DIFFERING_LABELS, 'epic_ser_id' => 'Epic SER ID'];

    /**
     * @param  array<string, array<string, string>>  $identities  Entry id => identifier kind => the value as it is compared.
     */
    public function __construct(private readonly array $identities) {}

    /**
     * Reduce the identifier signals of an entry to what is compared: kind => value.
     *
     * A value of digits alone is compared without its leading zeros, so a zero lost on the way in does not make one ID
     * look like two.
     *
     * @param  list<string>  $identifiers  The `kind:value` signals of the entry.
     * @return array<string, string>
     */
    public static function identityOf(array $identifiers): array
    {
        $identity = [];

        foreach ($identifiers as $identifier) {
            [$kind, $value] = explode(':', $identifier, 2);

            $identity[$kind] = ctype_digit($value) ? (ltrim($value, '0') ?: '0') : $value;
        }

        return $identity;
    }

    /**
     * Whether the identifiers of two people let them be listed together.
     *
     * @param  string  $a  An entry id
     * @param  string  $b  Another entry id
     */
    public function allows(string $a, string $b): bool
    {
        return $this->decide($a, $b)['allowed'];
    }

    /**
     * The note for a pair that is listed although one identifier is the same and another differs, or null.
     *
     * @param  string  $a  An entry id
     * @param  string  $b  Another entry id
     */
    public function noteFor(string $a, string $b): ?string
    {
        return $this->decide($a, $b)['note'];
    }

    /**
     * @return array{allowed: bool, note: string|null}
     */
    private function decide(string $a, string $b): array
    {
        $left = $this->identities[$a] ?? [];
        $right = $this->identities[$b] ?? [];

        $differing = [];
        $shared = [];

        foreach (self::SHARED_LABELS as $kind => $label) {
            if (! isset($left[$kind], $right[$kind])) {
                continue;
            }

            if ($left[$kind] === $right[$kind]) {
                $shared[] = $label;
            } elseif (isset(self::DIFFERING_LABELS[$kind])) {
                $differing[] = $label;
            }
        }

        $note = $differing !== [] && $shared !== []
            ? 'Same '.implode(' and ', $shared).', but different '.implode(' and ', $differing)
            : null;

        return ['allowed' => $differing === [] || $shared !== [], 'note' => $note];
    }
}
