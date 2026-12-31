A lens is a site-specific rendering of one canonical `people` entry. Every person is stored once, on the canonical site (`people_lenses.canonical_site`, default `default`), and each lens decides which sites show that person, at which URL, with which template, and whether the person qualifies.

## How a request is handled

1. For each lens and each distinct URL prefix of the sites where the lens is active, the add-on registers a route ahead of Statamic's catch-all.
2. On a request, the controller resolves the slug against the canonical site.
3. It renders the lens template only when the person is a published entry, "Editors Only" (`editors_only`) is off, `password_protected` is not `true`, the person's public visibility is Full, and the lens gate passes.
4. In every other case it hands the request to Statamic's normal front-end handling, so a real page at that URL still renders, and otherwise the response is a 404. An unpublished, Editors Only or password-protected person is never disclosed.

Listings leave out an Editors Only person for every reader, signed-in editors included: the People block, the people group page, the department rosters (`department_leadership`, `department_people`) and the organization lists of service line members, residents and fellows.

## Public visibility

The `visibility_level` field on a person sets how much of the public site shows them. One setting drives every surface:

| Surface | Full | Listed | References only | Withheld |
| --- | --- | --- | --- | --- |
| Profile page and every lens | yes | 404 | 404 | 404 |
| People block, group page, department rosters and organization lists | linked | name and title, unlinked; a People block can add a [public contact email](#contact-email) | left out | left out |
| Mentions in other content | linked | plain name | plain name | omitted |
| Site search, sitemap, JSON-LD, Find a Doc API (`searchable`) | yes | no | no | no |

A new person starts at Full. Changing the level does not unpublish the entry, and `clinical_profile_disable_query` still turns off the clinical provider lens alone within Full. Since the level replaced the "Create a profile page for this person?" switch (`profile_page_query`), `php please updates:run` moves each existing answer into it: a person without a profile page becomes Listed, and everyone else becomes Full. The contact email follows its own question, described next.

## Contact email

A person's contact email is left out of the public pages below until someone answers Yes to "Show the contact email publicly?" (`email_public_query`). No answer hides it, the same as No. The question appears once the entry has an email.

| Where | After a yes |
| --- | --- |
| General and institutional profile pages | shown |
| Contact card download | included |
| People block that lists email addresses | shown at Full and Listed |
| Clinical provider profile | never shown |

A template of the host's or another add-on's that prints `email` itself must check `email_public_query`.

## How a lens page is rendered

On success the page is rendered with the lens template inside the site layout, and its `permalink` is the lens URL, so each lens URL is its own canonical URL.

Two more things are set while the page renders:

- The person is the route's `data` parameter, as the entry of any other page is. `uams-web/aether-schema` reads it, so a lens page carries the person's structured data. A lens that is refused sets nothing, so the page that answers instead does not describe the person.
- `people_lens` holds the handle of the lens, such as `academic`, for the template and the layout. It is empty on every other page.

## The lenses

| Handle | Route | Template | Active on | Gate |
| --- | --- | --- | --- | --- |
| `academic` | `faculty/{slug}` | `people/academic/show` | every site | the site is a department hub whose organization has the role `department_academic` or `division_academic`, and the person is on that hub's roster |
| `institutional` | `staff/{slug}` | `people/institutional/show` | every site | the same test with the role `department_institutional` |
| `researcher` | `researcher/{slug}` | `people/researcher/show` | every site | any `researcher_profile.signals` field is non-empty, on any site |
| `general` | `people/{slug}` | `people/show` | no site until configured | none: every published, publicly visible person renders |

Notes:

- `sites` of `['*']` means every site. An empty list means the lens is registered but active nowhere, which is how `general` ships. Do not add the `default` site to `general`: it would shadow the native `/people/{slug}` rendering.
- A lens whose configuration lacks a non-empty `template` or `route` is skipped without an error.
- A lens whose `gate` is set but does not name a lens gate class, or whose `sites` is present but is not a list, is left out and a warning naming the lens, the setting and the value is written to the log. The other lenses are unaffected. A `gate` of `null` or no `gate` key means no gate, and no `sites` key means every site.
- The academic and institutional gates read the department hubs from the `organizations` collection and the `department_organization` field of the `uams_multisite_settings` global set. A site with no such global is no hub. See [Host bindings](Host-bindings.md).
- Lens templates live in `resources/views/people/`. A host copy of a view wins over the add-on's.
- Another add-on adds a lens by registering it with `PeopleLensRegistry`; `uams-web/aether-clinical` registers the `provider` lens (`provider/{slug}` on the `health` site) that way. A `people_lenses.lenses` entry for the same handle replaces the registration.

## Linking to a lens

In the Control Panel, the **Public pages** field in the sidebar of a people entry links to each page the person has. See [Control Panel tools](Control-Panel-tools.md#public-pages).

The `people_lens_url` tag builds the URL for a lens on the current site. See [Tags and modifiers](Tags-and-modifiers.md#people_lens_url).

## Previewing a lens

Live Preview on a people entry lists one target per lens, after the **Entry** target and named by the lens's `label` (see [Adding or changing a lens](#adding-or-changing-a-lens)). A lens another add-on registers appears with no other change, and a lens active on no site has no target. Each target opens the lens page on a site where the lens is active, as a full address, because the entry itself belongs to the canonical site. A lens on one site opens there. A lens on many sites, such as the academic and institutional lenses, opens on the first site whose gate admits the person, which is the department site that lists them, and on the first site when none does.

The page shows the unsaved values, including values computed from other fields. A person who has no public page through the lens is still shown, with a banner at the top that says why: **Unpublished**, **Editors Only**, **Password protected**, **Public visibility is** followed by the level, or **Not eligible** when the lens's gate refuses. Statamic lists targets per collection, so an editor can choose a lens the person has no page for, and the banner explains it. The banner appears only for a request that carries a valid preview token for that person. The same address without one, or with a token for another entry, answers as it does for the public: 404 for a person without the page.

A preview is never written to the page cache, because Statamic does not cache a request that carries a token. The preview frame can be on another host than the Control Panel, as the lens sites are. It then relies on the token being shared through the cache store, as for any Live Preview, and Statamic lets those sites frame it.

The address of each target is a value computed on the entry, `lens_preview_url_<handle>`, so it shows in the entry's values wherever those are listed. It is read only when the target list is built.

## Downloading a contact card

Choose **Download contact card** on a public People profile to save a `.vcf` file. The download URL is `/people/contact-cards/{entry-id}.vcf`. It uses the permanent entry ID, so it stays the same when the person's name or profile URL changes.

Each download uses the profile's current public contact details and includes its profile URL. The email is in the card only when [it was made public](#contact-email). The card takes the title and organization from the same role, using the first displayed role with either field. Since v0.17.1, the link appears only when the profile can serve the card. Profiles that are unpublished, Editors Only, protected, below Full public visibility, or disabled have no download link. A card saved to an address book stays as downloaded.

## Adding or changing a lens

Override `people_lenses.lenses` in the host's `config/people_lenses.php`. Each entry takes `template`, `gate` (a class implementing `UAMSWeb\Aether\People\Lenses\LensGate`, or `null`), `route` (a pattern containing `{slug}`) and `sites`. An entry may also take `label`, the name shown for the lens in the **Public pages** list of the entry editor (see [Control Panel tools](Control-Panel-tools.md#public-pages)). A lens with no `label` is named from its handle, so `clinical_provider` reads as Clinical Provider.

## Registering a lens from another add-on

An add-on adds a lens without editing the host's config by calling `register` on the lens registry while it boots, before the routes are read:

```php
use UAMSWeb\Aether\People\Lenses\PeopleLensRegistry;

$this->app->make(PeopleLensRegistry::class)->register('clinical', [
    'template' => 'clinical/show',
    'gate' => ClinicalLensGate::class,
    'route' => 'clinical/{slug}',
    'sites' => ['health'],
]);
```

The descriptor takes the same keys as a config entry and is checked the same way. Lenses are merged by handle:

- A `people_lenses.lenses` entry for the same handle replaces the registration as a whole, not key by key.
- Setting that entry to `false` disables the lens.
- Registering a handle a second time replaces the first registration.
- An empty handle throws an `InvalidArgumentException`.

The registration is held in memory, so `php artisan config:cache` neither stores nor drops it: the add-on registers on every boot.

Note that a host that sets `people_lenses.lenses` replaces the add-on's whole default list, because the config merges one level deep, so a host that lists its own lenses also lists any shipped lens it still wants.
