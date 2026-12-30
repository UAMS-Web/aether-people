The add-on registers computed fields on the `people` and `organizations` collections, and one on the `recognition_lists_series` taxonomy. The first sections are about `people`. A computed field is derived when the entry is read or indexed and is not stored. The field declarations the `person` blueprint imports are in the `uamsweb_computed_person` fieldset.

The clinical computed fields (`clinical_title`, `appointment_context`, `regions`, `portal` and the others the provider pages read) are registered by `uams-web/aether-clinical`, which also serves the provider lens and the Find a Doc API.

## Names

| Handle | Value |
| --- | --- |
| `display_name_full`, `display_name_full_with_prefix`, `display_name_full_with_credentials`, `display_name_full_with_clinical_credentials`, `display_name_short_with_prefix` | The person's name in the display format they chose, with the prefix or credentials the handle names. |
| `full_name`, `full_name_with_credentials`, `full_name_with_prefix` | The legal-order full name with the same variations. |
| `nickname_list`, `alternate_name_list` | The nicknames and alternate names. |
| `legal_name_pairs` | The legal name as text and phonetic pairs. |
| `prefix` | The name prefix. |

## Listing and publications

| Handle | Value |
| --- | --- |
| `searchable` | `true` unless the person is currently separated (see below), `hidden_from_provider_list_query` is set, or the person's public visibility is below Full. |
| `separated_active_query` | `true` when `clinical_separated_query` is set, today falls between `separated_start_date` and `separated_end_date`, and the entry is published. |
| `separated_unpublish_query` | `true` when the person is separated and `separated_end_date` is before today. |
| `research_publication_select` | The selected publications, enriched with citation HTML by the host's [`PublicationCitations` binding](Host-bindings.md). |

Before an entry saves, a listener removes the virtual `pubmed_information` values from `research_publication_select` sets, and the virtual certification activity values from `certifications` sets, so those never reach storage.

## Organizations

| Handle | Value |
| --- | --- |
| `resolved_public_label` | The organization's own `public_label`, or, when it inherits, the label of the nearest organization above it that does not inherit. `null` when that label is empty. |
| `title` | The Workday name, then its ID in parentheses, then the public label. The label is left out when it is empty or repeats the Workday name. Without a Workday name, the title is the public label, else the title an editor typed. |
| `service_line_members` | The people and clinical locations whose `service_line` names this organization. |
| `academic_department_residents` | The people whose `resident_academic_department` names this organization. |
| `academic_department_fellows` | The people whose `fellow_academic_department` names this organization. |
| `department_leadership` | The people who hold a leadership role in this organization, by the [`people_role_map`](Configuration.md#department_hub). |
| `department_people` | The same people first, then those with the other roles the map names. |

The lists hold published entries only. They leave out a person marked Editors Only or whose public visibility keeps them out of lists; see [Lenses](Lenses.md).

## Recognition list series

A term of `recognition_lists_series` has the computed `full_name`: the name of its publication, then its own name.

## Certifications and knowledge

| Handle | Value |
| --- | --- |
| `credited_content` | The content that credits this person in a creator role, derived on read from the content that references them. |
| `certifications` | The stored rows with their virtual activity validity fields (`activity_valid_for`, `activity_active_query`) merged in. |
| `knows_about_terms` | Taxonomy term ids derived from a person's credentials, education, certifications, leadership activities and research interests. |
| `knows_about_entries` | The published subject entries reached along the way. |
| `knows_about_strings` | Free-text research strings, and the keywords those subjects lend. |

A computed is keyed by collection and handle, so a site that still registers its own copy replaces the add-on's instead of doubling it.
