<?php

declare(strict_types=1);

use Statamic\Facades\Taxonomy;
use Statamic\Facades\Term;
use Statamic\Taxonomies\Taxonomy as StatamicTaxonomy;
use Statamic\Taxonomies\Term as StatamicTerm;

if (! function_exists('certificationTermSlugs')) {
    /**
     * The slug of one `certifications` term per credential kind, and that term's kind.
     *
     * @return array<string, array{0: string, 1: string}> Each of `board`, `fpd`, `certification` and `certificate` to its slug and kind.
     */
    function certificationTermSlugs(): array
    {
        return [
            'board' => ['american-board-of-orthopaedic-surgery-orthopaedic-surgery', 'certification'],
            'fpd' => ['american-board-of-surgery-metabolic-and-bariatric-surgery-focused-practice-designation', 'focused_practice_designation'],
            'certification' => ['american-academy-of-nurse-practitioners-certification-board-psychiatric-mental-health-nurse-practitioner', 'certification'],
            'certificate' => ['american-society-for-metabolic-and-bariatric-surgery-fundamentals-for-the-metabolic-and-bariatric-surgery-patient-assessment-based-certificate', 'assessment_based_certificate'],
        ];
    }
}

if (! function_exists('seedCertificationTerms')) {
    /**
     * Save one `certifications` term of each credential kind into an isolated Stache.
     *
     * The classification and validity tests read a term's `credential_kind` from the
     * `certifications` taxonomy, which a host site fills from its own content. These
     * terms stand in for that content, under the slugs the tests name.
     *
     * @return array<string, string> The term slug for each of `board`, `fpd`, `certification` and `certificate`.
     */
    function seedCertificationTerms(): array
    {
        isolateStacheAndBlueprintsIn('certification-terms');

        $taxonomy = mustBe(StatamicTaxonomy::class, Taxonomy::make('certifications'), 'the taxonomy');
        $taxonomy->title('Certifications');
        $taxonomy->save();

        // The display name of the term whose heading a test reads
        $names = ['fpd' => 'Metabolic and Bariatric Surgery Focused Practice Designation'];

        $result = [];

        foreach (certificationTermSlugs() as $key => [$slug, $kind]) {
            $term = mustBe(StatamicTerm::class, Term::make(), 'the term');
            $term->taxonomy('certifications');
            $term->slug($slug);
            $term->dataForLocale('default', ['title' => $slug, 'name' => $names[$key] ?? $slug, 'credential_kind' => $kind]);
            $term->save();
            $result[$key] = $slug;
        }

        return $result;
    }
}
