Every setting the add-on reads. The provider merges five config files under their own keys, so a host overrides a value in its own `config/` directory or through the environment variable named below. The sixth file, `config/aether-people.php`, is the add-on's own settings file, described under [aether-people](#aether-people) below, and `php artisan vendor:publish --tag=aether-people-config` copies it to the host.

## aether-people

| Key | Values | Default | Effect |
| --- | --- | --- | --- |
| `aether-people.clinical_name.regulatory_credentials_only` | `true` or `false` | `false` | Which credentials the clinical name (`display_name_full_with_clinical_credentials`, printed by the provider lens header, the Find a Doc card and the clinical resources filter notice) shows. `false` shows every credential the person holds, in the order selected, so the name matches the WordPress site until launch. `true` keeps only the credentials whose term answers yes to both "Is this a clinical credential?" and "Is this a regulatory designation?". Switch it on after launch. Only a value of exactly `true` turns it on. |
| `aether-people.dashboard_scans.schedule` | `true` or `false` | `true` | Whether the add-on schedules `people:scan-dashboard-lists`. See [Control Panel tools](Control-Panel-tools.md). |
| `aether-people.dashboard_scans.cron` | a cron expression | `0 * * * *` | When the scheduled command runs. |

## people

| Key | Values | Default | Effect |
| --- | --- | --- | --- |
| `people.collection` | a collection handle | `people` | The handle `PeopleCollection::handle()` returns. The file comments say it is not configurable in practice, so leave it. |
| `people.information_request_url` | a full URL, from `PEOPLE_INFORMATION_REQUEST_URL` | none | The form the "Ask for missing information" email links to. While it is empty, the action is not offered. See [Asking for missing information](Asking-for-missing-information.md). |
| `people.information_request_reply_to` | an email address, from `PEOPLE_INFORMATION_REQUEST_REPLY_TO` | none | Where a reply to that email goes. Use a mailbox someone reads. While it is empty, a reply goes to the site's default sender. A value that is not an email address makes the action refuse to send. See [Asking for missing information](Asking-for-missing-information.md#where-a-reply-goes). |

## people_lenses

| Key | Values | Default | Effect |
| --- | --- | --- | --- |
| `people_lenses.canonical_site` | a site handle | `default` | The site that holds the one canonical entry for every person. Lens URLs resolve a slug against this site. |
| `people_lenses.lenses` | handle to `template`, `gate`, `route`, `sites` | four lenses | The lens registry. See [Lenses](Lenses.md). |

## researcher_profile

| Key | Values | Default | Effect |
| --- | --- | --- | --- |
| `researcher_profile.signals` | a list of people field handles | `research_profile_url`, `research_interests`, `orcid_id`, `researcherid`, `scopus_author_id`, `google_scholar_author_id`, `pubmed_author_id` | A person counts as a researcher when any listed field is non-empty. The researcher lens uses it. |

## department_hub

`config/department_hub.php` decides who appears as the people of a department news hub: the `department_leadership` and `department_people` [computed fields](Computed-fields.md#organizations), and the roster the `academic` and `institutional` lenses check.

| Key | Values | Default | Effect |
| --- | --- | --- | --- |
| `department_hub.people_role_map` | an organization role, each with a list of `set`, `link` and `leadership` | the four roles below | `set` is a job title set on the person, `link` is the field in that set that names the organization, and `leadership` marks the roles listed first. |

| Organization role | Leadership set | Other set | Link field |
| --- | --- | --- | --- |
| `department_academic`, `division_academic` | `academic_leadership_role` | `faculty_role_title` | `department` |
| `service_line` | `clinical_leadership_role` | none | `service_line` |
| `department_institutional` | `institutional_leadership_role` | `institutional_role` | `department` |

An organization whose role is not in the map has no people on its hub.

## role_title

`config/role_title.php` defines the structured role titles the [`role_title` fieldtype](Fieldtypes.md#role_title) builds. It is data, not a list of switches: its top-level keys are `schema_version` (3), `sentinel`, `configurations`, `subfields` and `schema`.

- `configurations.handles` lists the configurations: `faculty`, `academic_leadership`, `institutional_leadership` and `clinical_leadership`. `configurations.default` is `faculty`.
- `subfields` defines the parts of a title, among them `title_options`, `scope_qualifier`, `hierarchical_modifier`, `object`, `positional_qualifier`, `role`, `honorific` and `scope`.
- `schema` is a list of scenario rows, each pairing field conditions with the schema.org output a title produces.

To change it, publish the file with `php artisan vendor:publish --tag=aether-people-role-title-config`, which copies it to `config/role_title.php` in the host.
