The collections, blueprints and fieldsets the add-on serves. Field-level help text lives in the blueprint and fieldset files themselves (`resources/collection-blueprints/` and `resources/fieldsets/`), where the Control Panel reads it, so this page maps the structure and does not repeat it.

## Where they come from

- Statamic serves four collection blueprint directories from the add-on: `people`, `people_groups`, `recognition_lists` and `organizations`. A blueprint saved in the Control Panel is written to the host's `resources/blueprints/vendor/collections/<collection>/` and wins over the add-on's file. See [Host bindings](Host-bindings.md#blueprints-and-fieldsets).
- Fieldsets in `resources/fieldsets/` are served under the `aether-people` namespace, so a host references one as `aether-people::<handle>`.
- Many fields import host fieldsets such as `uamsweb_common.*`, which the add-on does not define. The sitemap field is imported as `aether-seo::uamsweb_entry_sitemap` from `uams-web/aether-seo`, which Composer installs with the add-on.

## people_groups

The blueprint `people_group` ("People, Group") has a Main tab with a required `title`, and a Sidebar tab with a required `slug` (at most 200 characters).

## recognition_lists

The blueprint `recognition_list` ("Recognition List") has a Main tab with the required `title`, `series`, `data_source` and `list_date`, the landing page `url` and the `members`, and a Sidebar tab with `active` (on by default) and the slug. The blueprint `recognition_list_category` ("Recognition List Category") holds the `title`, `members` and slug of one category, which is placed under its list in the collection tree. `members` names the people recognized, and each person's `recognition_lists` field links back.

## organizations

The blueprints `organization` ("Organization") and `external_organization` ("External Organization") have a Main tab and a Sidebar tab with the slug. Both set the organization's role in `organization_role`; `organization` also holds the Workday supervisory organization, public label and formal name fields. Only `organization` carries the [computed lists](Computed-fields.md#organizations) of service line members, residents and fellows; `external_organization` has none.

On `organization`, the spoken name takes three fields, each hidden once a schema object is chosen:

| Field | Handle | Notes |
| --- | --- | --- |
| Is the name said differently from how it is written? | `name_spoken_differs_query` | A Yes/No input with no default, so it starts unset and must be answered before the entry saves. |
| Organization Spoken Name (Text) | `name_spoken` | Shown, and required, only when the answer is Yes. |
| Organization Name Pronunciation (Phonetic Text) | `name_phonetic_text` | Always shown. A [`text_phonetic_pair`](Fieldtypes.md#text_phonetic_pair) with its text input off, so it holds the IPA symbols in `phonetic_text`, under the transcription instructions. |

`inherit_public_label_query` ("Inherit Public Label") is the same Yes/No input, answered No by default and required. `public_label` shows and is required while the answer is No.

On `organization` only, `clinical_service_line_selectable_query` ("Selectable as a Clinical Service Line", off by default) marks an organization that the clinical service line inputs may offer although its role is not Service Line, such as a college or an academic department. It shows once a role is chosen, for every role except Service Line. The inputs that read it belong to `uams-web/aether-clinical`.

## people

The blueprint `person` has these tabs:

| Tab | Holds |
| --- | --- |
| General | Person name, alternate names, personal details (gender, pronouns, language, nationality), the Workday identity fields, the primary UAMS email address (`uams_email`, never public), job titles, work location, people groups, priority and the deceased details. |
| Portraits | `portrait` and `portrait_wide`. |
| Hometown Details | Home country and the hometown fields. |
| Bio | The biography and its short, institutional, clinical, academic, research and creator variants. |
| Associated Media | Video links per role, podcast guest name and `same_as`. |
| Contact Information | Email and whether it shows publicly (`email_public_query`), telephone, extension, mobile, fax and location. The email is the person's own address, never a shared one. |
| Links | Clinical, academic and research profile URLs with link text, and `twitter`. |
| Professional Background | Education, training, certifications, development activities and memberships. |
| Resident Role | Academic department, chief and academic year. Shown when `trainee_type` is `resident`. The academic department offers, and a save accepts, only a Department, Academic, Division, Academic, Program, Academic, Residency or Campus organization. |
| Fellow Role | Academic department. |
| Institutional Role | No fields of its own in this release. |
| Academic Role | No fields of its own in this release. |
| Clinical Role | Eligibility flags, identifiers (NPI, Epic SER id), specializations, service line, locations, expertise, conditions, treatments, resources, Google Business Profile fields and continuity of care. |
| Research Role | Research interests, profile identifiers (ORCID, ResearcherID, Scopus, Google Scholar, PubMed) and publication display. |
| Recognition and Awards | Recognition lists and awards. |
| Computed Fields | The read-only [computed fields](Computed-fields.md). |
| Sidebar | Status and visibility, publish and unpublish dates, password protection, the sitemap fieldset and the slug. |

## Fieldsets

| Fieldset | Purpose |
| --- | --- |
| `uamsweb_common_people_name` | The name the website shows, with its nickname, pronunciations and preferred display format in the one `person_name` field, the read-only name from Workday (`workday_name`) and credentials. `credentials_query` ("Does this person hold any credentials?") starts unset and must be answered before the entry saves; `credentials` shows, and is required, only when the answer is Yes. |
| `uamsweb_common_people` | Alternate names, gender, pronouns, work location, language, job titles and awards. |
| `uamsweb_common_people_background` | Education, training, certifications and development activities. |
| `uamsweb_common_people_background_certification`, `..._certification_board`, `..._certification_general` | The fields of one certification. |
| `uamsweb_common_people_block_set` | The fields shared by the people page-builder block and its Bard set. |
| `uamsweb_block_people` | The people page-builder block. |
| `uamsweb_set_people` | The people Bard set. |
| `uamsweb_common_people_continuity` | Continuity of care: separation flags, new location and dates. |
| `uamsweb_common_people_google_clinical` | Google Business Profile fields for clinical locations. |
| `uamsweb_common_people_research` | Research interests, profile URL and publication selection. |
| `uamsweb_common_contact` | The Mitel extension. |
| `uamsweb_common_identifiers` | ORCID, ResearcherID, Scopus, Google Scholar, PubMed, Epic SER and Workday identifiers. |
| `uamsweb_common_images` | The 3:4 image the portrait uses. |
| `uamsweb_computed_person` | Declarations of the computed fields. |

## Choosing people in the People block

The People block, and the People set of a rich text field, list the people of the chosen groups.

- **People to Display** shows only the people picked there, and still only those in the chosen groups. Leave it empty to show everyone.
- **People to Exclude** leaves people out. It wins over **People to Display**.
- **WordPress IDs to display** and **WordPress IDs to Exclude** hold numbers an import carried over. A number stands for the imported person whose entry ID contains it, and adds to the matching picker. A person created in Statamic has no number, so pick that person instead. `0` means none.
- A choice that matches no person is ignored.

The visibility settings still apply: an included person who is hidden from lists stays hidden.

## Views and Control Panel assets

- A copy of a view in the host's `resources/views` wins over the add-on's. The add-on ships the lens templates under `people/`, the people page-builder block, the `people_groups/show` archive, the public form field views for `person_name` and `text_phonetic_pair`, a people card for the search views and three dashboard widgets.
- The Control Panel scripts and styles build from `resources/js/cp.js` and `resources/css/cp.css` into the committed `resources/dist` directory.
