// Control Panel entry point. Components, fieldtypes and Inertia pages register inside the
// booting callback so they run once Statamic has initialized.

import Isco08Fieldtype from './components/fieldtypes/Isco08Fieldtype.vue'
import PublicPagesFieldtype from './components/fieldtypes/PublicPagesFieldtype.vue'
import RoleTitleFieldtype from './components/fieldtypes/RoleTitleFieldtype.vue'
import { evaluateRoleTitleDefaultConfigurationVisible } from './conditions/evaluateRoleTitleDefaultConfigurationVisible.js'
import PersonNameDisplayFormatFieldtype from './components/fieldtypes/PersonNameDisplayFormatFieldtype.vue'
import PersonNameFieldtype from './components/fieldtypes/PersonNameFieldtype.vue'
import PersonNamePronunciationFieldtype from './components/fieldtypes/PersonNamePronunciationFieldtype.vue'
import TextPhoneticPairFieldtype from './components/fieldtypes/TextPhoneticPairFieldtype.vue'
import FieldOfStudyReviews from './pages/People/FieldOfStudyReviews.vue'
import PeopleMerge from './pages/People/Merge.vue'
import PeopleNotDuplicates from './pages/People/NotDuplicates.vue'

Statamic.booting(() => {
    // A fieldtype's component registers as `<handle>-fieldtype`
    Statamic.$components.register('person_name-fieldtype', PersonNameFieldtype)
    Statamic.$components.register('person_name_display_format-fieldtype', PersonNameDisplayFormatFieldtype)
    Statamic.$components.register('person_name_pronunciation-fieldtype', PersonNamePronunciationFieldtype)
    Statamic.$components.register('text_phonetic_pair-fieldtype', TextPhoneticPairFieldtype)
    Statamic.$components.register('role_title-fieldtype', RoleTitleFieldtype)
    Statamic.$components.register('public_pages-fieldtype', PublicPagesFieldtype)
    Statamic.$components.register('isco_08-fieldtype', Isco08Fieldtype)

    // The `role_title` settings hide the default configuration until it has a choice to make
    Statamic.$conditions.add('roleTitleDefaultConfigurationVisible', evaluateRoleTitleDefaultConfigurationVisible)

    // The people merge reconciliation screen, rendered by `MergeController::show()`
    Statamic.$inertia.register('aether-people::PeopleMerge', PeopleMerge)

    // The pairs marked as different people, rendered by `NotDuplicatesController::index()`
    Statamic.$inertia.register('aether-people::PeopleNotDuplicates', PeopleNotDuplicates)

    // The free-text field of study review list, rendered by `FieldOfStudyReviewController::index()`
    Statamic.$inertia.register('aether-people::FieldOfStudyReviews', FieldOfStudyReviews)
})
