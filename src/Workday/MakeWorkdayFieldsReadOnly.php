<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Workday;

use Illuminate\Routing\Route;
use Statamic\Entries\Entry;
use Statamic\Events\EntryBlueprintFound;
use Statamic\Facades\User;
use Statamic\Fields\Blueprint;
use Statamic\Fields\Field;
use UAMSWeb\Aether\People\Support\PeopleEditingScope;
use UAMSWeb\Aether\People\Support\WorkdayGender;
use UAMSWeb\Aether\People\Support\WorkdayManagedFields;

/**
 * Shows the Workday-managed `people` fields as read-only in the Control Panel
 * to every user they apply to (UAMS-Web/uams-statamic-archive#3186, decided on UAMS-Web/uams-statamic-archive#3130).
 *
 * Statamic shares one blueprint object between the entries of a request, so the
 * visibility is set in both directions on every dispatch rather than only
 * switched on: a trainee field locked for one entry must not stay greyed out on
 * the next. The field's own visibility is kept under a private config key the
 * first time it is changed, and is what an unlocked field returns to. This is
 * only the editing surface; `RestoreWorkdayManagedFields` is what keeps a
 * locked value unchanged on save.
 *
 * It also marks `workday_gender` "Overridden" when the entry's `gender` differs
 * from it (UAMS-Web/uams-statamic-archive#3133), for every user, administrators included, since the marker
 * only describes the entry and locks nothing.
 *
 * A field is written only when what it shows would change (UAMS-Web/aether-people#383):
 * every write makes Statamic discard and resolve all of the blueprint's fields
 * again, which a console import, with nobody signed in, paid on every save.
 *
 * Nothing is read or written outside the three Control Panel routes that show a
 * `people` entry form (UAMS-Web/aether-people#401): a visitor page, a listing, a
 * preview, a save and a call with no route resolve the blueprint without ever
 * showing a field.
 */
class MakeWorkdayFieldsReadOnly
{
    /**
     * The config key holding a field's visibility before this listener changed it.
     */
    private const string BASE_VISIBILITY_KEY = 'workday_managed_base_visibility';

    /**
     * The Control Panel routes whose response carries an entry form.
     *
     * @var list<string>
     */
    private const array ENTRY_FORM_ROUTES = [
        'statamic.cp.collections.entries.create',
        'statamic.cp.collections.entries.edit',
        'statamic.cp.collections.entries.revisions.show',
    ];

    /**
     * The `collections.` namespace of the `people` entry blueprints.
     */
    // A constant expression is never a covered line, so the mutation runner skips it as
    // uncovered. Applied by hand, each of the three concatenation mutants fails 3 tests
    // in WorkdayGenderTest.
    // @pest-mutate-ignore: ConcatRemoveLeft, ConcatRemoveRight, ConcatSwitchSides
    private const string PEOPLE_NAMESPACE = 'collections.'.PeopleEditingScope::COLLECTION;

    /**
     * The legal name field.
     */
    private const string LEGAL_NAME_FIELD = 'person_name';

    /**
     * The fieldtype that shows each legal name part beside its phonetic input.
     */
    private const string PRONUNCIATION_ROWS_TYPE = 'person_name_pronunciation';

    /**
     * The config key holding `workday_gender`'s instructions before the
     * "Overridden" marker was added to them.
     */
    private const string BASE_INSTRUCTIONS_KEY = 'workday_gender_base_instructions';

    /**
     * The marker shown on `workday_gender` when `gender` differs from it (UAMS-Web/uams-statamic-archive#3133).
     */
    public const string OVERRIDDEN_MARKER = '**Overridden**: Gender above differs from the value in Workday.';

    public function __construct(
        protected WorkdayManagedFields $fields,
        protected WorkdayGender $gender
    ) {}

    /**
     * Set each Workday-managed field's visibility for the signed-in user.
     *
     * @param  EntryBlueprintFound  $event  The resolved blueprint, and the entry when editing
     */
    public function handle(EntryBlueprintFound $event): void
    {
        $blueprint = $event->blueprint;

        if (! $blueprint instanceof Blueprint || $blueprint->namespace() !== self::PEOPLE_NAMESPACE) {
            return;
        }

        // Show nothing, and so look at no user or field, where the response holds no entry form
        $route = request()->route();

        // The names are plain words, which a loose comparison reads the same as a strict one, so the
        // strict flag cannot change which route is let through.
        // @pest-mutate-ignore: TrueToFalse
        if (! $route instanceof Route || ! \in_array($route->getName(), self::ENTRY_FORM_ROUTES, true)) {
            return;
        }

        // Read the stored data the locks are decided from, only for a user held to them
        $entry = $event->entry;
        $applies = $this->fields->appliesTo(User::current());

        // Reading the stored data of an entry for a user the locks do not hold changes nothing, because
        // `$applies` gates every use of it below, so `||` for `&&` gives the same visibility.
        // @pest-mutate-ignore: BooleanAndToBooleanOr
        $storedData = $applies && $entry instanceof Entry ? $this->fields->storedData($entry) : [];

        $handles = [...WorkdayManagedFields::ALWAYS_LOCKED, ...WorkdayManagedFields::LOCKED_WHEN_SUPPLIED];

        foreach ($handles as $handle) {
            $field = $blueprint->field($handle);

            if (! $field instanceof Field) {
                continue;
            }

            // Remember the field's own visibility before the first change to it
            $config = $field->config();
            $base = $config[self::BASE_VISIBILITY_KEY] ?? $config['visibility'] ?? 'visible';

            // Lock the field for a user held to it, otherwise give back its own visibility
            $locked = $applies && $this->fields->isLocked($handle, $storedData);

            $visibility = $locked ? $this->lockedVisibility($blueprint, $handle, $entry) : $base;

            // Leave a field that already shows it alone: each write resolves every field again
            if ($field->visibility() === $visibility) {
                continue;
            }

            $blueprint->ensureFieldHasConfig($handle, [
                'visibility' => $visibility,
                self::BASE_VISIBILITY_KEY => $base,
            ]);
        }

        $this->markOverride($blueprint, $entry);
    }

    /**
     * How a locked field shows: read only, except the legal name on an existing person whose
     * blueprint has the pronunciation rows, which show each legal name part beside its phonetic
     * input (UAMS-Web/aether-people#590), so the legal name is hidden rather than shown twice.
     *
     * @param  Blueprint  $blueprint  The `people` blueprint
     * @param  string  $handle  The locked field's handle
     * @param  mixed  $entry  The entry being edited, or null when creating one
     */
    private function lockedVisibility(Blueprint $blueprint, string $handle, mixed $entry): string
    {
        if ($handle !== self::LEGAL_NAME_FIELD || ! $entry instanceof Entry) {
            return 'read_only';
        }

        $hasRows = $blueprint->fields()->all()->contains(
            static fn (Field $field): bool => $field->type() === self::PRONUNCIATION_ROWS_TYPE
        );

        return $hasRows ? 'hidden' : 'read_only';
    }

    /**
     * Add the "Overridden" marker to `workday_gender` when the entry's `gender`
     * differs from it, for every user, and take it away otherwise.
     *
     * @param  Blueprint  $blueprint  The `people` blueprint, shared within a request
     * @param  mixed  $entry  The entry being edited, or null when creating one
     */
    private function markOverride(Blueprint $blueprint, mixed $entry): void
    {
        $field = $blueprint->field(WorkdayGender::WORKDAY_FIELD);

        if (! $field instanceof Field) {
            return;
        }

        // Remember the field's own instructions before the first change to them
        $config = $field->config();
        $base = $config[self::BASE_INSTRUCTIONS_KEY] ?? $config['instructions'] ?? null;
        $base = \is_string($base) ? $base : '';

        // Lead with the marker on an overridden entry, otherwise give back the instructions
        $overridden = $entry instanceof Entry && $this->gender->isOverridden($entry);
        $instructions = $overridden ? trim(self::OVERRIDDEN_MARKER.' '.$base) : $base;

        // Leave a field that already reads so alone, none and empty instructions alike
        if (($config['instructions'] ?? '') === $instructions) {
            return;
        }

        $blueprint->ensureFieldHasConfig(WorkdayGender::WORKDAY_FIELD, [
            'instructions' => $instructions,
            self::BASE_INSTRUCTIONS_KEY => $base,
        ]);
    }
}
