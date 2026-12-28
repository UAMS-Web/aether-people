The add-on boots without a host binding, and refuses a missing one by name the first time it is needed. This page lists what the host application supplies. The decision behind it is recorded in the [decision log](https://github.com/UAMS-Web/aether-people/blob/main/docs/DECISIONS.md).

## Contracts

All contracts are in `UAMSWeb\Aether\People\Contracts`.

| Contract | Method | The host supplies | Without a binding |
| --- | --- | --- | --- |
| `PublicationCitations` | `enrichResearchPublicationSelectSets(array)` | Citation HTML for the selected publications, from a cache only, with no HTTP request. | The default binding throws `MissingHostBindingException`. |
| `PublishingReadiness` | `isReady(Entry)` | Whether a person passes the blueprint's validation, counting only the fields the Control Panel's display conditions show. | "Ask for missing information" is refused with the `MissingHostBindingException` message. |
| `EntryReferenceRepointer` | `repoint(array $idMap)`, `preview(array $idMap)` | Rewrites references to retired people entries in the host's blueprints, globals and terms, and returns a `ReferenceRepointSummary`. | A merge request fails with a container `BindingResolutionException`. The merge bulk action is still listed. |
| `MergeRedirectWriter` | `count(array $plan)`, `write(array $plan)` | Writes a redirect from each retired URL to the survivor. A writer that writes nothing is a valid binding. | A merge stops before writing anything: "People merge cannot run: no redirect writer is bound." |

`OrganizationDisplayName` and `DepartmentHubRoster` are not host contracts: the add-on owns the `organizations` collection, so it binds them to `OrganizationPublicLabelService` and `DepartmentHubPeopleRoster` itself, and a host supplies neither. A class that replaces the `DepartmentHubRoster` binding can also implement `DepartmentHubMembership` (`hasPerson(Entry $organization, string $personId)`), so an academic or institutional profile page checks one person instead of loading everyone. Without it the page reads `resolvePeople()`. For the same reason it binds the `uams-web/aether-shared` hub contracts, `DepartmentHubOrganizationLookup` to the hub resolver and `DepartmentHubPeopleLookup` to `DepartmentHubPeopleRoster`, so the posts add-on reads the hub without requiring this one. The hub resolver reads the `department_organization` field of the `uams_multisite_settings` global set, so a site with no such global is no hub and the academic and institutional lenses stay dormant on it.

`PublicationCitations` and `PublishingReadiness` are bound with `bindIf`, so the host's own binding replaces the add-on's refusing default. The add-on binds `EntryPolicy` to its `ScopedEntryPolicy`, which serves every collection registered with the editing scope. It binds `CollectionPolicy` and `CollectionTreeController` for the same scope.

The add-on registers `PersonEntry` as the entry class of the `people` collection, under the handle `people.collection` names, on the `uams-web/aether-shared` `EntryClassRegistry`. A host that builds each collection's entries from that registry builds `people` entries as `PersonEntry` without registering the class itself.

`MissingHostBindingException` reads: "The add-on needs a host binding for `<contract>`, and none is bound. Bind it in the host."

The add-on includes `RedirectsGlobalWriter`, an implementation of `MergeRedirectWriter` that appends rows to the `redirects` global set, one localization per site. It is not bound by default; a host binds it, or its own writer, in a service provider.

## Scoping another collection

Editing of `people` is [limited to the editor's organizations](Limiting-an-editor-to-their-organizations.md). Another add-on gives one of its collections the same limit by registering it from its service provider, naming the top-level blueprint fields that link an entry to an organization:

```php
use UAMSWeb\Aether\People\EditingScope\EditingScopeRegistry;

app(EditingScopeRegistry::class)->register('clinical_locations', ['organization']);
```

A named field is an `entries` field targeting `organizations`, or a replicator or Bard field holding one. Leave the list out to read every such field. The collection is then limited on view, edit, delete, and publish, in the Control Panel listing and its search, and on save. Reordering a structured collection is refused to a scoped user, so its collection page offers them no tree view. Where Statamic still loads the tree, such as in the entry picker, it holds only the entries in scope. A relationship sync rewrites the other entry without a save the scope sees, so declare each synced pair too, once per direction: `registerSync($source, $field, $target)`, where `$field` is a top-level field. A scoped user then cannot add or remove an out-of-scope entry of `$target` through `$field` when saving an entry. A revision's working copy is not checked, so a change made in one is applied when somebody publishes it. A collection that is not registered is left as Statamic decides. Do not bind another class over `Statamic\Policies\EntryPolicy`, `Statamic\Policies\CollectionPolicy`, or `Statamic\Http\Controllers\CP\Collections\CollectionTreeController`, which would replace this add-on's.

`UAMSWeb\Aether\People\EditingScope\EditingScope` answers questions about a registered collection: `mayActOn($user, $entry)` and `editableEntryIds($user, $collection)`. Both allow everything to a super user and to a holder of `configure collections`, and `editableEntryIds` throws for a collection that is not registered.

## Validation rules

`name` and `international_phonetic_alphabet` are Laravel validation rules that `person_name` and `text_phonetic_pair` apply. The host defines both.

## Blueprints and fieldsets

The `people` blueprint imports `aether-seo::uamsweb_entry_sitemap` from `uams-web/aether-seo`, so the host supplies no sitemap fieldset. Many of the blueprint's fields come from host `uamsweb_common` fieldsets. The ISCO-08 lists come from `uams-web/aether-enums`.

Blueprints for `people`, `people_groups`, `recognition_lists` and `organizations` are served from the add-on's `resources/collection-blueprints/`. A blueprint saved in the Control Panel is written to the host's `resources/blueprints/vendor/collections/<collection>/` and wins. Listing the add-on's blueprints needs the `statamic-blueprint-namespace-slash.patch` `statamic/cms` patch from the `uams-web/patches-statamic-cms` package: on Statamic 6.40.0 unpatched, a collection that lists blueprints from an added namespace fails with "Undefined array key 0".

## Views

A copy of a view in the host's `resources/views` wins over the add-on's. This covers the lens templates, the page-builder people block, the form field views and the search card.
