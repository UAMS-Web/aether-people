The Antlers tags the add-on registers. Statamic discovers them from `src/Tags/`. The clinical modifiers and query scope moved to `uams-web/aether-clinical`.

## people_lens_url

Builds the URL of a [lens](Lenses.md) for the current site.

| Parameter | Effect |
| --- | --- |
| `lens` | The lens handle, such as `provider`. |
| `slug` | The person's slug. When omitted, the tag reads `slug` from the current context. |

```antlers
{{ people_lens_url lens="provider" slug="leonard-mccoy" }}
```

On a site where the `provider` lens is active under the prefix `/health`, this prints `/health/provider/leonard-mccoy`, or `/health/provider/leonard-mccoy/` on a site that turns on Statamic's trailing-slash setting. The slug is URL-encoded.

The tag prints nothing when the lens or slug is blank, the lens does not exist, or the lens is not active on the current site. It does not check the lens gate, so a link can point at a URL that answers 404 for a person who does not qualify.

## person_contact_card_url

Since v0.17.1, this tag returns the download URL for an eligible People profile. The `person` parameter takes the permanent entry ID. The tag returns an empty string when the ID is missing or the profile cannot serve a contact card.

```antlers
{{ $contact_card_url = { person_contact_card_url :person="id" } }}
{{ if $contact_card_url }}
    <a href="{{ $contact_card_url }}">Download contact card</a>
{{ /if }}
```
