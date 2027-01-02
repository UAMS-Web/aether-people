<?php

declare(strict_types=1);

// cspell:ignore vcard

namespace UAMSWeb\Aether\People\Support;

use Illuminate\Support\Collection;
use Statamic\Auth\Protect\Protection;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as Entries;
use Statamic\Fields\Values;

/** A downloadable vCard 3.0 built from the public directory fields. */
final class PersonContactCard
{
    /** Resolve the same downloadable profile for both the link and the request. */
    public static function findDownloadable(string $id): ?Entry
    {
        $entry = Entries::find($id);

        return $entry instanceof Entry
            && $entry->collectionHandle() === PeopleCollection::handle()
            && self::isPublic($entry)
            && $entry->uri()
            ? $entry
            : null;
    }

    /** Check public visibility before reading contact or organization details. */
    public static function isPublic(Entry $entry): bool
    {
        $protection = app(Protection::class);
        $protection->setData($entry);

        return $entry->status() === 'published'
            && ! $entry->private()
            && ! $entry->value('editors_only')
            && PersonVisibility::for($entry)->hasProfilePage()
            && ! $entry->value('password_protected')
            && ! $protection->scheme();
    }

    /** Serialize only fields used for public contact information. */
    public function render(Entry $person): string
    {
        $lines = ['BEGIN:VCARD', 'VERSION:3.0', ...$this->nameProperties($person)];
        foreach (['email' => 'EMAIL;TYPE=INTERNET,WORK', 'telephone' => 'TEL;TYPE=WORK,VOICE', 'telephone_mobile' => 'TEL;TYPE=CELL', 'fax' => 'TEL;TYPE=WORK,FAX'] as $field => $property) {
            // Leave the email out until someone has answered yes to showing it
            if ($field === 'email' && $person->value('email_public_query') !== true) {
                continue;
            }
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

        return implode("\r\n", array_map(self::fold(...), $lines))."\r\n";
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
        $legalOrder = PersonNameDisplayFormats::joinParts(
            PersonNameDisplayFormats::firstAndMiddle($given, $middle),
            PersonNameDisplayFormats::displayPart($family)
        );
        $structured = $name === $legalOrder
            ? [$family, $given, $middle, '', $suffix]
            : [$name, '', '', '', $suffix];

        return ['FN:'.self::escape($formatted), 'N:'.implode(';', array_map(self::escape(...), $structured))];
    }

    /** @return list<string> */
    private function roleProperties(Entry $person): array
    {
        $lines = [];
        $rawRoles = $person->value('job_title');
        $roles = is_array($rawRoles) ? $person->augmented()->get('job_title')->value() : $rawRoles;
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

                // Contacts apps can combine a title and organization from different roles.
                if ($lines !== []) {
                    break;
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
        $width = 0;
        foreach (mb_str_split($line, 1, 'UTF-8') as $character) {
            $size = strlen($character);
            if ($width + $size > 75) {
                $folded .= "\r\n ";
                $width = 1;
            }
            $folded .= $character;
            $width += $size;
        }

        return $folded;
    }
}
