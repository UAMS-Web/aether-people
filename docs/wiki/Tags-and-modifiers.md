Written against v0.11.1.

The Antlers tag the add-on registers. Statamic discovers it from `src/Tags/`. The clinical modifiers and query scope moved to `uams-web/aether-clinical`.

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
