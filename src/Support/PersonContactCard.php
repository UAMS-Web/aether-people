<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Support;

use Illuminate\Support\Collection;
use Statamic\Auth\Protect\Protection;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as Entries;
use Statamic\Fields\Value;
use Statamic\Fields\Values;

/** A downloadable vCard 3.0 built from the public directory fields. */
final class PersonContactCard
{
    /** Check public visibility before reading contact or organization details. */
    public static function isPublic(Entry $entry): bool
    {
        $protection = app(Protection::class);
        $protection->setData($entry);

        return $entry->status() === 'published'
            && ! $entry->private()
            && in_array($entry->value('status_and_visibility'), [null, '', 'published'], true)
            && ! $entry->value('password_protected')
            && ! $protection->scheme();
    }

    /** Serialize only fields used for public contact information. */
    public function render(Entry $person): string
    {
        $lines = ['BEGIN:VCARD', 'VERSION:3.0', ...$this->nameProperties($person)];
        foreach (['email' => 'EMAIL;TYPE=INTERNET,WORK', 'telephone' => 'TEL;TYPE=WORK,VOICE', 'telephone_mobile' => 'TEL;TYPE=CELL', 'fax' => 'TEL;TYPE=WORK,FAX'] as $field => $property) {
            $value = self::text($person->value($field));
            if ($value !== '') {
                $lines[] = $property.':'.self::escape($value);
            }
        }

        $location = self::text($person->value('location'));
        if ($location !== '') {
            // The public blueprint stores one free-text office location.
            $lines[] = 'ADR;TYPE=WORK:;;'.self::escape($location).';;;;';
        }

        array_push($lines, ...$this->roleProperties($person));
        $url = $person->absoluteUrl();
        if (is_string($url) && $url !== '') {
            $lines[] = 'URL:'.$url;
        }
        $lines[] = 'END:VCARD';

        return implode("\r\n", array_map(self::fold(...), array_unique($lines)))."\r\n";
    }

    /** @return list<string> */
    private function nameProperties(Entry $person): array
    {
        $name = self::text(data_get($person->value('display_name_full'), 'text')) ?: self::text($person->value('title'));
        $formatted = self::text(data_get($person->value('display_name_full_with_credentials'), 'text')) ?: $name;
        $suffix = str_starts_with($formatted, $name.', ') ? substr($formatted, strlen($name) + 2) : '';
        $parts = [];
        foreach (['first_name', 'middle_name', 'last_name'] as $key) {
            $parts[] = self::text(data_get($person->value('person_name'), $key.'.text'));
        }

        // Some display formats hide or replace legal names. Export only the displayed form.
        [$given, $middle, $family] = $parts;
        $structured = $name === implode(' ', array_filter($parts, static fn (string $part): bool => $part !== ''))
            ? [$family, $given, $middle, '', $suffix]
            : [$name, '', '', '', $suffix];

        return ['FN:'.self::escape($formatted), 'N:'.implode(';', array_map(self::escape(...), $structured))];
    }

    /** @return list<string> */
    private function roleProperties(Entry $person): array
    {
        $lines = [];
        $rawRoles = $person->value('job_title');
        $roles = $rawRoles;
        if (is_array($rawRoles) && $rawRoles !== []) {
            $field = $person->augmentedValue('job_title');
            $roles = $field instanceof Value ? $field->value() : [];
        }
        if (is_string($roles) && trim($roles) !== '') {
            $lines[] = 'TITLE:'.self::escape(trim($roles));
        } elseif (is_iterable($roles)) {
            foreach ($roles as $role) {
                if ((! is_array($role) && ! $role instanceof Values) || ($role['enabled'] ?? true) === false) {
                    continue;
                }
                $title = $role['title'] ?? null;
                $title = self::text(is_array($title) ? ($title['value'] ?? null) : $title);
                if ($title !== '') {
                    $lines[] = 'TITLE:'.self::escape($title);
                }
                $department = $role['department'] ?? null;
                if ($department instanceof Collection) {
                    $department = $department->first();
                }
                if (is_string($department)) {
                    $department = Entries::find($department);
                }
                if ($department instanceof Entry && $department->collectionHandle() === 'organizations' && self::isPublic($department)) {
                    $organization = self::text($department->value('name')) ?: self::text($department->value('title'));
                    if ($organization !== '') {
                        $lines[] = 'ORG:'.self::escape($organization);
                    }
                }
            }
        }

        return $lines;
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? trim(strip_tags($value)) : '';
    }

    private static function escape(string $value): string
    {
        return strtr($value, ['\\' => '\\\\', "\r\n" => '\n', "\r" => '\n', "\n" => '\n', ',' => '\,', ';' => '\;']);
    }

    /** Fold at 75 octets, counting the continuation space and preserving UTF-8. */
    private static function fold(string $line): string
    {
        $folded = '';
        while (strlen($line) > 75) {
            $part = mb_strcut($line, 0, 75, 'UTF-8');
            $folded .= $part."\r\n";
            $line = ' '.substr($line, strlen($part));
        }

        return $folded.$line;
    }
}
