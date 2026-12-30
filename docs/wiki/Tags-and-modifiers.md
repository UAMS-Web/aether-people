The Antlers tags, modifiers, query scopes and validation rules the add-on registers. Statamic discovers tags from `src/Tags/`. The clinical modifiers and query scope moved to `uams-web/aether-clinical`.

## people_lens_url

Builds the URL of a [lens](Lenses.md) for the current site.

| Parameter | Effect |
| --- | --- |
| `lens` | The lens handle, such as `provider`. |
| `slug` | The person's slug. When omitted, the tag reads `slug` from the current context. |

```antlers
{{ people_lens_url lens="provider" slug="leonard-mccoy" }}
```

On a site where the `provider` lens is active under the prefix `/health`, this prints `/health/provider/leonard-mccoy`. The slug is URL-encoded.

The tag prints nothing when the lens or slug is blank, the lens does not exist, or the lens is not active on the current site. It does not check the lens gate, so a link can point at a URL that answers 404 for a person who does not qualify.

## person_contact_card_url

Since v0.17.1, this tag returns the download URL for an eligible People profile. The `person` parameter takes the permanent entry ID. The tag returns an empty string when the ID is missing or the profile cannot serve a contact card.

```antlers
{{ $contact_card_url = { person_contact_card_url :person="id" } }}
{{ if $contact_card_url }}
    <a href="{{ $contact_card_url }}">Download contact card</a>
{{ /if }}
```

## Modifiers

Statamic discovers these from `src/Modifiers/`. They read a `certifications` row and its term's `credential_kind`.

| Modifier | Effect |
| --- | --- |
| `certification_kind` | The kind of a row or term: `board_certification`, `focused_practice_designation`, `certification` or `assessment_based_certificate`. |
| `certification_heading` | The heading a row prints, such as `Board Certification in Orthopaedic Surgery`. |
| `certifications_by_kind` | The rows ordered board, designation, certification, certificate, keeping entry order within a kind. |

## Query scopes

Statamic discovers these from `src/Scopes/`. Name one in a `query_scope` parameter.

| Scope | Effect |
| --- | --- |
| `board_certifications` | Board certification terms. Its alias `other_certifications` is the inverse. |
| `credential_type_certification` | Credential terms whose CTDL credential type a certification's kind accepts. |
| `people_in_groups` | People filed under one or more `people_groups` entries, given as `groups`. A missing or empty selection applies no constraint. |

## Validation rules

The add-on registers `board_certification_term`, `other_certification_term` and `credential_type_certification` (which takes the handle of the sibling kind field, as in `credential_type_certification:credential_kind`). A host that registers the same handles replaces them with its own.
