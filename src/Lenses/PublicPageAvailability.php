<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Lenses;

use Statamic\Entries\Entry;
use Statamic\Sites\Site;
use UAMSWeb\Aether\People\Support\PersonVisibility;

/**
 * Decides whether a person's public pages exist, for the lens route and for the editor that links to them
 * (UAMS-Web/aether-people#551).
 *
 * The lens route asks this class, and so does the Public pages field, so the field cannot show a link the route
 * would answer with a 404, nor a reason for a page that does render.
 */
final class PublicPageAvailability
{
    /**
     * Why the person has no public page at all, or null when a page may render.
     *
     * Mirrors the front-end publish and visibility gate that the custom lens route would otherwise bypass
     * (UAMS-Web/uams-statamic-archive#223): published, neither Editors Only nor password-protected, and a
     * visibility level that gives a profile page.
     *
     * @param  Entry  $person  A `people` entry
     * @return string|null A short reason in the editor's words, or null when the person may be rendered
     */
    public function unavailableReason(Entry $person): ?string
    {
        if ($person->status() !== 'published') {
            // `__()` gives a string for a string key, so this cast only narrows the type for static analysis.
            // owner: @joshdaugherty, review: 2027-01-30
            // @pest-mutate-ignore: RemoveStringCast
            return (string) __('Unpublished');
        }

        if ($person->value('editors_only')) {
            // `__()` gives a string for a string key, so this cast only narrows the type for static analysis.
            // owner: @joshdaugherty, review: 2027-01-30
            // @pest-mutate-ignore: RemoveStringCast
            return (string) __('Editors Only');
        }

        if ($person->value('password_protected') === true) {
            // `__()` gives a string for a string key, so this cast only narrows the type for static analysis.
            // owner: @joshdaugherty, review: 2027-01-30
            // @pest-mutate-ignore: RemoveStringCast
            return (string) __('Password protected');
        }

        $level = PersonVisibility::for($person);

        if (! $level->hasProfilePage()) {
            // `__()` gives a string for a string key, so this cast only narrows the type for static analysis.
            // owner: @joshdaugherty, review: 2027-01-30
            // @pest-mutate-ignore: RemoveStringCast
            return (string) __('Public visibility is :level', ['level' => $level->label()]);
        }

        return null;
    }

    /**
     * Whether the person may be rendered publicly.
     *
     * @param  Entry  $person  A `people` entry
     */
    public function isPubliclyRenderable(Entry $person): bool
    {
        return $this->unavailableReason($person) === null;
    }

    /**
     * Whether the lens gate (if any) admits the person on the given site. An ungated lens always passes.
     *
     * @param  LensDescriptor  $descriptor  The lens
     * @param  Entry  $person  A `people` entry
     * @param  Site  $site  The site the lens would render on
     */
    public function passesGate(LensDescriptor $descriptor, Entry $person, Site $site): bool
    {
        if ($descriptor->gate === null) {
            return true;
        }

        $gate = app($descriptor->gate);

        if (! $gate instanceof LensGate) {
            return false;
        }

        return $gate->passes($person, $site);
    }
}
