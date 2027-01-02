One entry per symptom, as you meet it: the message or behavior, its cause, and the fix.

- [The add-on needs a host binding](#the-add-on-needs-a-host-binding)
- [A merge stops with "no redirect writer is bound"](#a-merge-stops-with-no-redirect-writer-is-bound)
- [A merge request fails with a binding resolution error](#a-merge-request-fails-with-a-binding-resolution-error)
- [A lens URL answers 404](#a-lens-url-answers-404)
- [people_lens_url prints nothing](#people_lens_url-prints-nothing)
- [A person cannot be saved or edited](#a-person-cannot-be-saved-or-edited)
- [A field comes back to its old value after saving](#a-field-comes-back-to-its-old-value-after-saving)
- [Fixed](#fixed)
  - [Typed characters are missing or read as markup](#typed-characters-are-missing-or-read-as-markup)
  - [An administrator's save clears the worker fields](#an-administrators-save-clears-the-worker-fields)
  - [A password-protected person without a profile page is not listed](#a-password-protected-person-without-a-profile-page-is-not-listed)
  - [A refused save answers with a server error](#a-refused-save-answers-with-a-server-error)
  - [A contact card link leads to a 404](#a-contact-card-link-leads-to-a-404)

## The add-on needs a host binding

Rendering research publications fails with:

```text
The add-on needs a host binding for <contract>, and none is bound. Bind it in the host.
```

**Cause:** the host has not bound `PublicationCitations`, and the add-on's default refuses to guess.

**Fix:** bind the named contract in the host. See [Host bindings](Host-bindings.md).

## A merge stops with "no redirect writer is bound"

The merge screen loads, and Preview or Merge fails with a message that begins:

```text
People merge cannot run: no redirect writer is bound.
```

**Cause:** the host has not bound `UAMSWeb\Aether\People\Contracts\MergeRedirectWriter`. The preview and the commit both refuse, answering 422, before anything is written.

**Fix:** bind a writer. A writer that writes nothing is a valid binding, and the add-on's `RedirectsGlobalWriter` writes to the `redirects` global set.

## A merge request fails with a binding resolution error

The merge screen or its preview and commit requests fail with an error from the container.

**Cause:** the host has not bound `EntryReferenceRepointer`. The merge service needs it, and the add-on never binds it.

**Fix:** bind `UAMSWeb\Aether\People\Contracts\EntryReferenceRepointer` in the host. See [Host bindings](Host-bindings.md).

## A lens URL answers 404

A URL such as `/researcher/<slug>` or `/faculty/<slug>` answers 404 although the person exists.

**Cause:** the request is handed to Statamic's normal routing whenever any check fails, and a 404 follows when no page exists there. The checks are: the lens exists and is active on this site; the person is a published entry on the canonical site; "Editors Only" (`editors_only`) is off; the person is not password protected; the person's public visibility (`visibility_level`) is Full; and the lens gate passes.

**Fix:** check each in turn. For `provider`, see the `uams-web/aether-clinical` wiki: that add-on registers the lens and decides eligibility. For `researcher`, confirm a [signal field](Configuration.md#researcher_profile) has a value. For `academic` and `institutional`, confirm the site is a department hub (its `uams_multisite_settings` global names a `department_organization`), and the person is on its roster.

## people_lens_url prints nothing

`{{ people_lens_url lens="provider" }}` renders an empty string.

**Cause:** the lens or slug is blank, the lens handle is unknown, or the lens is not active on the current site. The `provider` lens exists only where `uams-web/aether-clinical` is installed, and is active on the `health` site only by default.

**Fix:** pass `slug` explicitly where the context has none, check the handle against [Lenses](Lenses.md), and check the lens's `sites`.

## A person cannot be saved or edited

A save fails with:

```text
This person must stay linked to an organization you edit for. Add one of your organizations to a role or service line before saving.
```

**Cause:** the editor's user group is limited by the [people editing scope](Control-Panel-tools.md#people-editing-scope), and the saved person would link to none of the covered organizations.

**Fix:** add a covered organization to a role or service line on the person, or ask an administrator to change the person or the group's `organizations`.

The same scope produces "You cannot add or remove ...: they are not linked to an organization you edit for" when the editor saves a clinical collection entry that adds or removes an out-of-scope person, and a person missing from the listing altogether.

## A field comes back to its old value after saving

A change to the Workday name, a worker type, a Workday id, `uams_email` or `workday_gender` does not stick.

**Cause:** these fields are managed by Workday. For a user limited by the editing scope they are read-only, and a save restores the stored value. `trainee_type` is locked only when the entry's `workday_supplied` list names it.

**Fix:** change the value in Workday. The name the website shows (`person_name`), the nickname, pronunciation and display format fields, and `gender`, stay editable. See [Workday-managed fields](Control-Panel-tools.md#workday-managed-fields).

## Fixed

Problems fixed in a release stay here, with the release that fixed them, instead of being deleted.

### Typed characters are missing or read as markup

An ampersand, a quotation mark or an angle bracket typed in a plain text field was read as markup in the People block and the profile pages.

**Fixed in v0.29.0:** names, contact details, locations, short biographies and link texts print as typed. An HTML tag typed in one of these fields on purpose now shows as text.

### An administrator's save clears the worker fields

An administrator saved a person whose `uams_worker_query` was off, and `uams_worker_subtype`, `uams_employee_subtype` and `uams_workday_id` were gone afterwards.

**Fixed in v0.20.0:** the hidden fields keep their stored values.

### A password-protected person without a profile page is not listed

The People block and the people group page left out a person who was password protected, although the person had no profile page for the password to protect.

**Fixed in v0.20.0:** the person is listed. A person with a profile page and a password is still left out.

### A refused save answers with a server error

A save the [people editing scope](Control-Panel-tools.md#people-editing-scope) refused answered with HTTP 500, and the refusal was reported as a fault.

**Fixed in v0.19.0:** the answer is a 403 with the same message.

### A contact card link leads to a 404

A profile showed the contact card link although the card could not be downloaded.

**Fixed in v0.17.1:** the page and the download use the same check, so the link shows only when the download works.
