The add-on registers computed fields on the `people` collection. A computed field is derived when the entry is read or indexed and is not stored. The field declarations a blueprint imports are in the `uamsweb_computed_person` fieldset.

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
