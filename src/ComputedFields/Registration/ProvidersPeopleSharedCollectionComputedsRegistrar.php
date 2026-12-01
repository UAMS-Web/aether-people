<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\ComputedFields\Registration;

use Statamic\Entries\Entry;
use Statamic\Facades\Collection;
use UAMSWeb\Aether\People\ComputedFields\ProviderPeople\ProviderPeopleListingComputedValues;
use UAMSWeb\Aether\People\ComputedFields\ProviderPeople\ProviderPeoplePersonNameComputedValues;
use UAMSWeb\Aether\People\ComputedFields\ProviderPeople\ResearchPublicationSelectComputed;
use UAMSWeb\Aether\People\Support\PeopleCollection;

/**
 * Registers shared computed fields for the `people` collection
 * (person-name variants, PubMed publications, separation,
 * searchability).
 */
final readonly class ProvidersPeopleSharedCollectionComputedsRegistrar
{
    /**
     * Collection handles that receive the providers-style computed field set.
     *
     * @return list<string>
     */
    private static function collectionHandles(): array
    {
        return [
            PeopleCollection::handle(),
        ];
    }

    /**
     * @param  ProviderPeoplePersonNameComputedValues  $personNameComputed  Person-name display and phonetic computeds.
     * @param  ProviderPeopleListingComputedValues  $listingComputed  Separation and search computeds.
     * @param  ResearchPublicationSelectComputed  $researchPublicationSelectComputed  PubMed enrichment for publication select.
     */
    public function __construct(
        private ProviderPeoplePersonNameComputedValues $personNameComputed,
        private ProviderPeopleListingComputedValues $listingComputed,
        private ResearchPublicationSelectComputed $researchPublicationSelectComputed
    ) {}

    /**
     * Register all shared providers and people collection computeds with Statamic.
     */
    public function register(): void
    {
        // Cache injected services in locals for readable first-class-callable bindings
        $names = $this->personNameComputed;
        $list = $this->listingComputed;

        // Register display_name_full computed for both collections
        Collection::computed(
            self::collectionHandles(),
            'display_name_full',
            $names->getDisplayNameFull(...)
        );

        // Register display_name_full_with_prefix computed for both collections
        Collection::computed(
            self::collectionHandles(),
            'display_name_full_with_prefix',
            $names->getDisplayNameFullWithPrefix(...)
        );

        // Register display_name_full_with_credentials computed for both collections
        Collection::computed(
            self::collectionHandles(),
            'display_name_full_with_credentials',
            $names->getDisplayNameFullWithCredentials(...)
        );

        // Register display_name_full_with_clinical_credentials computed for both collections
        Collection::computed(
            self::collectionHandles(),
            'display_name_full_with_clinical_credentials',
            $names->getDisplayNameFullWithClinicalCredentials(...)
        );

        // Register display_name_short_with_prefix computed for both collections
        Collection::computed(
            self::collectionHandles(),
            'display_name_short_with_prefix',
            $names->getDisplayNameShortWithPrefix(...)
        );

        // Register full_name computed for both collections
        Collection::computed(
            self::collectionHandles(),
            'full_name',
            $names->getFullName(...)
        );

        // Register full_name_with_credentials computed for both collections
        Collection::computed(
            self::collectionHandles(),
            'full_name_with_credentials',
            $names->getFullNameWithCredentials(...)
        );

        // Register full_name_with_prefix computed for both collections
        Collection::computed(
            self::collectionHandles(),
            'full_name_with_prefix',
            $names->getFullNameWithPrefix(...)
        );

        // Register nickname_list computed for both collections
        Collection::computed(
            self::collectionHandles(),
            'nickname_list',
            $names->getNicknameList(...)
        );

        // Register alternate_name_list computed for both collections
        Collection::computed(
            self::collectionHandles(),
            'alternate_name_list',
            $names->getAlternateNameList(...)
        );

        // Register legal_name_pairs pronounced legal name parts for both collections
        Collection::computed(
            self::collectionHandles(),
            'legal_name_pairs',
            $names->getLegalNamePairs(...)
        );

        // Register prefix honorific computed for both collections
        Collection::computed(
            self::collectionHandles(),
            'prefix',
            $names->getPrefixValue(...)
        );

        // Register research_publication_select PubMed enrichment computed for both collections
        Collection::computed(
            self::collectionHandles(),
            'research_publication_select',
            fn (Entry $entry): array => ($this->researchPublicationSelectComputed)($entry)
        );

        // Register separated_active_query computed for both collections
        Collection::computed(
            self::collectionHandles(),
            'separated_active_query',
            $list->isSeparatedActive(...)
        );

        // Register separated_unpublish_query computed for both collections
        Collection::computed(
            self::collectionHandles(),
            'separated_unpublish_query',
            $list->computeSeparatedUnpublishQuery(...)
        );

        // Register searchable computed for both collections
        Collection::computed(
            self::collectionHandles(),
            'searchable',
            $list->computeSearchable(...)
        );
    }
}
