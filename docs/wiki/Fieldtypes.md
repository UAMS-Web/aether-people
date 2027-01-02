The add-on ships six fieldtypes. Statamic discovers them from `src/Fieldtypes/`, and each one's handle is its component name.

| Handle | Offered in the blueprint editor | Stores |
| --- | --- | --- |
| `person_name` | collections and forms | first, middle, nickname, last and suffix parts, each with phonetic text |
| `person_name_display_format` | no | a display format key |
| `person_name_pronunciation` | no | the phonetic text of the first, middle and last name |
| `text_phonetic_pair` | collections and forms | `text` and `phonetic_text` |
| `role_title` | collections only | a structured or free-text role title |
| `isco_08` | collections | an ISCO-08 occupation chain |

## Validators the host provides

`person_name` and `text_phonetic_pair` validate text with the Laravel rules `name` and `international_phonetic_alphabet`. The add-on does not define either rule, so the host must register them. See [Host bindings](Host-bindings.md#validation-rules).

## person_name

Captures a legal name. Config options, all toggles:

| Option | Default | Effect |
| --- | --- | --- |
| `require_text` | on | The name parts require text. |
| `require_phonetic` | off | The phonetic parts are required. |
| `include_phonetic_instructions` | on | Shows the instructions for entering phonetic text. |
| `include_display_format` | on | Includes the display format chooser. When off, the stored `display_format` is cleared. |
| `include_nickname` | on | Includes the nickname part. |
| `include_phonetic` | on | Includes phonetic text. When off, every stored `phonetic_text` is cleared. |

Stored value: `first_name`, `middle_name`, `nickname` and `last_name`, each `{text, phonetic_text}`; the flags `no_middle_name`, `no_nickname` and `no_generational_suffix`; `generational_suffix`; and `display_format`.

An initial is stored without its period, because the `name` rule refuses `L.` on its own, and printed with one: a part that is one letter, or several single letters, prints each letter followed by a period (`L` as `L.`, `A B` as `A. B.`). The display formats, the display name computeds (`display_name_full`, `full_name` and their variations) and the preview in the display format field all do this. A stored value that still has its period prints one period, and longer parts and nicknames are unchanged. The display format made of the first and the middle initial prints both with periods and no space between them (`J.D. Vance`); the formats with one initial keep their space (`James D. Vance`, `J. David Vance`). When the first and the middle name are each one stored initial, every format that prints both prints them without a space (`J.L. "Sam" Vance`). The `full_name` texts, which a person with no display format chosen shows, the contact card and the merge screen's name print a name the same way. `legal_name_pairs` prints a part the same way in its `text`, which the Person structured data reads, while the stored field is unchanged.

On a public form the fieldtype renders through `resources/field-views/forms/fields/person_name.antlers.html`; a host copy of that view wins.

## person_name_display_format

Holds the chosen display format key beside a `person_name`. It is not offered in the blueprint editor. Its one option, `require_when_available` (default on), requires a format to be chosen once every name part the formats depend on is filled. The stored value is a string or `null`.

## person_name_pronunciation

Holds how each part of the legal name is said, beside a `person_name`. It is not offered in the blueprint editor and has no options. The Control Panel shows one row for each of the first, middle and last name: the legal text, read only, beside an editable phonetic input for it. The legal text is read live from the form, so a change to the legal name that is not saved yet shows in its row, and a generational suffix shows as a line under the rows. A screen reader announces each phonetic input with its name part and the legal text it belongs to, and a message about an invalid value shows under that input.

The stored value is the same as when the field was a group of three text fields: a map of `first_name`, `middle_name` and `last_name` to IPA symbols, with a part left out when it has none. Each part must hold IPA symbols only, or nothing. The legal text is never stored here.

A user who may not edit the Workday fields sees the rows in place of the legal name, which is hidden for them on an existing person so that no part shows twice. A user who may edit them sees the legal name as before, with the rows below it.

## text_phonetic_pair

A text input with a paired phonetic input. Options:

| Option | Default | Effect |
| --- | --- | --- |
| `text_label`, `phonetic_label` | empty | Labels for the two inputs. Empty, a public form uses "Text" and "Phonetic text", and the Control Panel uses "Text" and "Phonetic text (IPA)". |
| `quote_straight_on_text` | off | Shows straight double quotes as a decorative prefix and suffix on the text input. They are not stored. |
| `split_inputs` | on | Shows the two inputs side by side. |
| `border` | on | Draws a border around the pair. |
| `body_class` | `space-y-6` | Classes on the body element. |
| `require_text` | on | The text is required. |
| `require_phonetic` | off | The phonetic text is required. |
| `include_phonetic_instructions` | on | Shows the phonetic entry instructions. |
| `include_text` | on | Shows the text input. Off, only the phonetic input shows and the text is neither shown nor required; the stored `text` stays an empty string. |

Stored value: `{text, phonetic_text}`, both strings.

## role_title

Builds a role title in one of two modes, `structured` or `unstructured`, under one of four configurations: `faculty`, `academic_leadership`, `institutional_leadership` and `clinical_leadership`. The choices come from [`config/role_title.php`](Configuration.md#role_title). The scope inputs are offered under `academic_leadership`, `clinical_leadership` and `institutional_leadership`, not under `faculty`: a faculty row names its unit in its own `department` field, and a scope stored on a faculty row is cleared the next time the entry is saved.

A section or division chief is an `academic_leadership` title with `object` set to `section` or `division` and `role` set to `chief`. The `dean` role is offered by both `academic_leadership` and `institutional_leadership`: a dean of a college is an `academic_leadership` title linked to the college, and an associate or assistant dean takes the same `hierarchical_modifier` under either. The composed title and its schema.org occupation codes are the same under both.

| Option | Effect |
| --- | --- |
| `enabled_title_structures` | Which of the two modes the editor may use. |
| `default_title_structure` | The mode a new value starts in. Default `structured`. |
| `enabled_configurations` | Which configurations the editor may use. |
| `default_configuration` | The configuration a new value starts in. Hidden until more than one is enabled. |
| `required_unstructured_subfields` | Which unstructured subfields must be filled. |
| `scope_unit_row_link` | The handle of a sibling field naming the organizational unit the role belongs to. A linked scope unit must match it. On a field that enables `academic_leadership`, the unit must also have the `organization_role` the title's `object` takes (see below). On a field that enables `faculty`, the unit must have one of the four roles College, Department, Academic, Division, Academic or Campus (see below). |
| `border` | Draws a border. Default on. |

A structured value stores its parts; the composed title and the schema.org output are rebuilt each time the value is read, and are removed before saving. An unstructured value keeps the typed title and occupation rows.

Validation refuses:

- a typed scope that uses "in" without the article "the" ("A typed scope that uses \"in\" must use the article \"the\", or link a scope unit instead.");
- a linked scope unit that does not exist or is not an organizational unit;
- a linked scope unit with no public label, or combined with an object;
- a scope unit that differs from the row's own linked unit;
- on a field that enables `academic_leadership`, a row whose linked unit (the sibling named by `scope_unit_row_link`) has the wrong `organization_role` for the title's `object`: "Division, Academic" for `division` and `section`, "Program, Academic, Fellowship" for `fellowship_program`, "Program, Academic, Residency" for `residency_program`, and "Department, Academic", "College", "Campus", "Program, Academic" or "Program, Academic, Degree" for every other object and for no object. The leadership row's picker offers exactly those eight roles, so the message names the roles the object takes. A row with no linked unit passes this rule;
- on a field that enables `faculty`, a row whose linked unit has any role other than College, Department, Academic, Division, Academic or Campus, whatever the title's `object`: "The Academic Organizational Unit must have one of these roles: College, Department, Academic, Division, Academic, Campus." The picker offers exactly those four roles, so a program is neither offered nor saved. A row with no linked unit passes this rule;
- an O*Net-SOC code in an unstructured title's occupation rows that does not match the pattern `NN-NNNN.NN`: "The value must be a valid O*Net-SOC Occupation Code beginning with two digits, followed by a hyphen, four digits, a period and two digits (e.g., '11-1011.00', '13-2011.01')." An empty value passes.

The fieldtype cannot be rendered on a public form.

**Collapsed sets show the title.** A collapsed set in the `job_title` replicator reads as the title that visitors see (for example `vice chancellor for human resources`), followed by the department where the set has one. The words are composed on the server by the same code that composes the saved title, so the two cannot differ. After the editor changes a choice, the preview follows within a moment, before the entry is saved. A free-text title shows as typed, markup included as plain text, and an empty title shows nothing.

## isco_08

Selects an International Standard Classification of Occupations (ISCO-08) code through four tiers: major group, sub-major group, minor group and unit group. The stored value keeps the chosen tiers and a derived `value`; any `value` sent by the browser is ignored. With nothing selected the field stores an empty array. A required field fails with "Select a major group." and a value that is not an array fails with "The ISCO-08 field must be an object." The occupation lists come from the `uams-web/aether-enums` package.

## Where the add-on uses them

The `people` blueprint uses `person_name` (legal name and the alternate full name), `text_phonetic_pair` (nickname), `person_name_display_format` (preferred display format), `person_name_pronunciation` (name pronunciation) and `role_title` (each job title row). `isco_08` backs the occupation rows of an unstructured role title.
