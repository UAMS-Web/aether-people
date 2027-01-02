# Decision log

The canonical record of **why** this repository is the way it is: the reasoning and the **rejected alternatives** behind decisions that have closed. It is the guard against silently reopening a settled decision.

**Consult it before acting.** Before proposing a change, reopening a question, or picking an approach, check here first: the path under consideration may already be a decided-and-recorded one, or an explicitly rejected one. If it is, follow the record (or make the case to revisit it); do not quietly re-decide.

**When a seam closes, record the verdict in both places.** Capture the *what*, *why* and rejected alternatives **here** (the cross-ticket index) **and** in the GitHub issue's `## Decision` section (the per-ticket record), keeping the two in sync. This file does not replace the issue tracker, which stays the system of record for a single ticket's status.

See the [`design-decision-forks`](../.claude/rules/design-decision-forks.md) rule for how a fork is surfaced and driven to resolution before its verdict lands here.

## How to add an entry

Oldest first, one entry per closed decision, so **a new entry is appended to the end of the file**. Keep it terse; the issue carries the depth. Each entry is preceded by exactly one blank line, which `.claude/skills/decision-log/scripts/check-decision-log-order.mjs` enforces along with the date order. The file is marked `merge=union` in `.gitattributes`, so two branches that each append an entry merge without a conflict.

```markdown
## YYYY-MM-DD: <short decision title> (<#issue or area>)

**Decision.** <what was decided, in a sentence or two>

**Why.** <the reasoning that settled it>

**Rejected.** <the alternatives considered, and why each lost>

**Companion.** <link to the GitHub issue holding the full reasoning>
```

---

## 2026-10-31: Started from the add-on template (repository setup)

**Decision.** This repository started from `UAMS-Web/statamic-addon-template@197c764`, the template's `main` tip when it was created. It carries no synced files (`.agents/`, `.claude/`, `.cursor/`) and no `LICENSE`, and `composer.json` has no `license` field.

**Why.** The shared rules and skills reach a repository by onboarding it to the sync in `UAMS-Web/uams-claude-skills`, not by copying a snapshot that goes stale. The license waits on the general decision from UAMS legal in `UAMS-Web/uams-statamic#261`.

**Rejected.** Snapshotting the synced files into the template: every new add-on would begin with a stale copy that conflicts with its first sync pull request. Copying a license from an existing add-on: legal has not decided which license applies.

**Companion.** `UAMS-Web/uams-statamic#261`.

## 2026-11-12: Publish to Packagist on the MIT license (#39)

**Decision.** The add-on is listed on Packagist under the MIT license, with a `LICENSE` file reading `Copyright (c) 2026 University of Arkansas for Medical Sciences` and `"license": "MIT"` in `composer.json`, ahead of the general decision from UAMS legal.

**Why.** The package is already on Packagist and tagged, and a public listing needs a declared license. The choice follows `UAMS-Web/aether-redirects`. `UAMS-Web/uams-statamic#261` is open and no longer gates it.

**Rejected.** Waiting for the legal decision: it left the listing without a license, which the checklist treats as a prerequisite. A different license: MIT is the recorded choice for the sibling add-on, and diverging would need its own decision.

**Companion.** `UAMS-Web/aether-people#39`.

## 2026-11-16: Write merge redirects through a host-bound contract that the preview and the commit share (#98)

**Decision.** The people merge writes redirects through a contract the host binds, in the way the reference repointer is bound. The dry-run preview reads the same binding the commit uses, so it reports the count that would be written. A host with no binding is refused with a message that names the missing binding, and a host that wants no redirects binds an explicit no-op.

**Why.** The ported behavior lets the preview report the planned redirects without looking at the `redirects` global, while a commit with no global logs a warning, deletes the losing entries and reports no redirects. The operator sees a count that the commit does not honor, and the retired URLs return 404. A binding makes the dependency explicit, the preview and the commit then agree, and an unbound host fails before anything is deleted.

**Rejected.** Refusing a merge when the global is missing, with no contract: it fails closed but leaves a host that wants no redirects with no supported way to say so. Keeping the log-and-continue path and making only the preview report zero: the smallest change, but the operator can still commit and lose the URLs.

**Companion.** `UAMS-Web/aether-people#98`. The pull request that moved the merge into the add-on (`UAMS-Web/aether-people#99`) ports the site's behavior unchanged and is not affected.

## 2026-11-21: Boot without host bindings and refuse a missing contract by name at first use (#144)

**Decision.** The add-on binds a default for `LocationRegions` and `PublicationCitations`, the two contracts the provider layer builds at boot, and each default refuses with a message naming the contract and `PEOPLE_PROVIDER_LAYER`. A host binding replaces it, whether bound before or after the add-on registers.

**Why.** A package that resolves host-supplied services while it boots fails every stock host, CI run and `composer require`, whatever the host uses the layer for. Refusing at first use matches the merge contracts (#98) and keeps the failure named instead of a container error.

**Rejected.** Turning the layer off in the host recipe only: the stock host boots but a real host missing a binding keeps the container error. A boot-time check that names the contracts: a better message, but the package still cannot boot without the host's bindings. Null-object defaults that return empty data: the package would work out of the box, but a missing binding would read as empty locations and citations.

**Companion.** `UAMS-Web/aether-people#144`.

## 2026-12-01: Remove the provider layer and the ten clinical person fields once aether-clinical serves them (#182)

**Decision.** The provider layer (the Find a Doc API, the eligibility computeds, listeners and scheduled job, the provider lens and its templates, the Find a Doc blocks) and the ten `uamsweb_common_fad` fields of the person blueprint leave this add-on in one reviewed pull request, after `uams-web/aether-clinical` serves them. The `people.features.provider_layer` flag is retired, because installing `aether-clinical` is the switch. The person-name, separation and search computeds stay.

**Why.** The provider layer is clinical code, and the same code in two add-ons would register each computed field, route and lens twice. The ruling of 2026-11-28 approved a single removal, ordered after the clinical add-on, so no release serves the layer from neither.

**Rejected.** Keeping the flag so a host could run either copy: the two copies would diverge and the flag would decide which one answers. Removing the provider fields in a separate release: the person blueprint would show fields no code serves in between. Retiring the `LocationRegions` contract in the same change: nothing in the add-on reads it now, but a host class may implement it, so the removal waits for its own ticket.

**Companion.** `UAMS-Web/aether-people#182`, with `UAMS-Web/aether-clinical#6` and `UAMS-Web/aether-clinical#9`.

## 2026-12-01: Retire the `LocationRegions` contract and keep the clinical computed-fieldset entries until aether-clinical declares them (#209)

**Decision.** The `LocationRegions` contract, its refusing default and its `bindIf` binding are removed, because nothing in this add-on reads it since the provider layer moved to `uams-web/aether-clinical`. The entries for `brand_organizations`, `regions`, `asp_filter`, `clinical_provider_profile_eligible_query` and `clinical_provider_entry` stay in `uamsweb_computed_person` for now.

**Why.** The contract has no reader, so the refusing default guards nothing. The fieldset entries are different: `aether-clinical` registers those computed values but declares no person-blueprint field for them, so removing the entries here would drop their read-only display in the Control Panel until the clinical add-on supplies its own.

**Rejected.** Removing the entries in the same change: the display disappears with nothing replacing it. Keeping the contract for hosts that implement it: a host class implementing a contract nothing calls is dead code, and the removal is a documented breaking change.

**Companion.** `UAMS-Web/aether-people#209`.

## 2026-12-02: Remove the clinical computed-fieldset entries from `uamsweb_computed_person` (#215)

**Decision.** The entries for `brand_organizations`, `regions`, `asp_filter`, `clinical_provider_profile_eligible_query` and `clinical_provider_entry` are removed from `uamsweb_computed_person`, and the host fieldset stand-ins that only they referenced are regenerated without them.

**Why.** `uams-web/aether-clinical` v0.2.0 declares the read-only person-blueprint fields for these five handles (`UAMS-Web/aether-clinical#31`), so the Control Panel display no longer depends on this add-on. This closes the part of #209 that the earlier entry kept.

**Rejected.** Keeping the entries as a fallback: a host with both add-ons would declare each field twice. A host on `aether-clinical` v0.1.0 loses the display until it updates; this add-on does not require `aether-clinical`, so that is accepted.

**Companion.** `UAMS-Web/aether-people#209`, `UAMS-Web/aether-clinical#31`.

## 2026-12-10: An assistant dean is an institutional leadership title (#292)

**Decision.** `chief` is offered by `academic_leadership`. `dean` stays in `institutional_leadership` only: an assistant dean is stored as `configuration: institutional_leadership`, `hierarchical_modifier: assistant`, `role: dean`.

**Why.** That form is already valid, composes as "assistant dean" and has its own schema.org rows, so it needs no new option.

**Rejected.** Adding `dean` to `academic_leadership`: one title would then have two stored forms, and an importer or a lens would have to read both.

**Companion.** `UAMS-Web/aether-people#292`.

## 2026-12-14: The `statamic/cms` floor is `^6.43.2` (#339)

**Decision.** `composer.json` requires `statamic/cms` `^6.43.2`, as in every repository of the organization.

**Why.** `uams-web/patches-statamic-cms` pins an exact 6.43 release and the version in use is on the 6.43 line or later, so the older releases the constraint allowed were not tested.

**Rejected.** Keeping `^6.35`: it promised releases that no install here runs.

**Companion.** `UAMS-Web/aether-people#339`.

## 2026-12-14: Pest runs a Windows leg and no macOS leg (#345)

**Decision.** The shared chain is called with `windows-jobs: pest`. Every other job stays on Linux.

**Why.** Windows and macOS are both development platforms. Three view tests failed on Windows while CI passed on Linux (#147), and no macOS-only failure is on record. The repository is public, so a leg costs wall time only.

**Rejected.** Linux only: it cannot catch the #147 class. Windows and macOS (`all-platform-jobs: pest`): a second added job with no recorded failure behind it.

**Companion.** `UAMS-Web/aether-people#345`, `UAMS-Web/aether-people#353`.

## 2026-12-14: A graduate assistant is a `student` trainee with a job title row (#336)

**Decision.** A graduate assistant is recorded as `trainee_type` `student` plus a `job_title` row saying they are a graduate assistant. `student` alone excludes the person from a clinical provider profile; the job title row does not.

**Why.** A graduate assistant is a student, so the trainee type already says what eligibility needs, and the title says what they do.

**Rejected.** A job title row alone: eligibility would have to read title text. A separate yes/no field (`UAMS-Web/uams-statamic#273` proposed one before `trainee_type` existed): it would repeat what `student` records.

**Companion.** `UAMS-Web/aether-people#336`, `UAMS-Web/aether-people#335`, `UAMS-Web/aether-clinical#183`, `UAMS-Web/UAMSWP-Find-a-Doc#1622`.

## 2026-12-22: A dean is offered to academic leadership as well (#420)

**Decision.** `dean` is offered by `academic_leadership` and stays offered by `institutional_leadership`. A deanship imported from a provider's administrative titles is an `academic_leadership` title linked to its college, which the leadership row's unit input offers since #415.

**Why.** About 10 production administrative-title rows are deanships (9 College of Medicine, 1 Regional Campuses). Kept as institutional leadership rows, they lose their college department.

**Supersedes.** The rejection in "An assistant dean is an institutional leadership title (#292)": one title now has two valid stored forms, and an importer or a lens reads both. The stored `configuration` says which one a row uses, and the composed title and its schema.org output are the same under both.

**Companion.** `UAMS-Web/aether-people#420`, `UAMS-Web/aether-wordpress-importer#1105`.

## 2026-12-25: A person's public visibility is one of four ordered levels (#468)

**Decision.** The `people` blueprint carries one `visibility_level` field that drives every public surface, replacing the separate toggles that each covered a different subset (`profile_page_query`, and the `searchable` and sitemap behavior that followed other fields). Decided 2026-10-20 in `UAMS-Web/uams-statamic-archive#3145`.

| Surface | 1 Full | 2 Listed | 3 References only | 4 Withheld |
| --- | --- | --- | --- | --- |
| Profile page and every lens | yes | no (404) | no | no |
| Listings, blocks, department hubs, provider directory | linked | name and title, unlinked | no | no |
| Bylines, mentions, speakers, recognition lists | linked | plain name | plain name | omitted |
| Site search, sitemap, JSON-LD, Find-a-Doc API | yes | no | no | no |

- A new entry starts at Full. An existing entry moves to Listed where `profile_page_query` was false and to Full otherwise, and `profile_page_query` is removed (the `MoveProfilePageQueryToVisibilityLevel` update script).
- Machine-readable output follows the profile page, so only Full is searchable, in the sitemap and in JSON-LD: each of those points at a profile URL.
- `clinical_profile_disable_query` stays as a finer control within Full. The separation window and the deprecated hidden field keep their current effect.
- A listing at Listed shows the name and title as plain text, and a contact email only where the contact-email visibility setting (`UAMS-Web/uams-statamic#272`) allows it.
- Limiting visibility is not unpublishing: the level never changes an entry's published status, and an entry at any level still needs every required field to publish.
- A person lowering their level takes effect at once, since it is a privacy request. A person raising it waits for an administrator, like their other changes (`UAMS-Web/uams-statamic-archive#3127`).

**Intake (`UAMS-Web/uams-statamic-archive#3144`, decided 2026-10-20).** What the intake collects depends on the level a person chooses.

| Level | Collect | Entry | Reminders |
| --- | --- | --- | --- |
| 1 Full, 2 Listed, 3 References only | every required question and the later requests | publishes once complete, shown as its level allows | continue |
| 4 Withheld | stop at the answer | stays a draft holding its Workday data | stop |

- The visibility question comes first in the form, so a Withheld answer ends it at once. No editor confirmation is needed, since lowering takes effect immediately and editors see the level on the entry.
- Raising the level waits for an administrator, and a Withheld draft that is raised is sent the intake again for what is missing.
- Data already collected when a published person lowers to Withheld is kept: the entry stays published and shows nowhere, and raising the level restores it.

**Rejected.**

- Independent toggles per surface: they reproduce today's mismatches, such as a person with no URL whose lens page still renders.
- Everything or nothing (two levels): it cannot express a person in their department's list without a profile page.
- Three levels without References only: it leaves no way to be credited in a byline while staying out of listings.
- Machine output following the listing: search results and JSON-LD would point at a page that does not exist.
- Keeping `profile_page_query` as a separate control: it would overlap Listed.
- Every change by the person waiting for review, or editors only: a request to appear less would wait on an administrator.
- Intake, a reduced question set for the limited levels: it needs relaxed required rules, and nothing internal needs a subset today.
- Intake, collecting everything at Withheld: it asks for data nothing would show or use.
- Intake, the visibility question last: a withheld person would answer everything first.
- Intake, clearing collected data on a later opt-out: raising the level again would mean collecting it again.

**Companion.** `UAMS-Web/aether-people#468`, `UAMS-Web/uams-statamic-archive#3145`, `UAMS-Web/uams-statamic-archive#3144`, `UAMS-Web/uams-statamic#272`, `UAMS-Web/uams-statamic#284`.

## 2026-12-27: A contact email nobody has answered for is hidden (UAMS-Web/uams-statamic#272)

**Decision.** The contact `email` is the person's own address. It shows on the public site only after a yes to `email_public_query`, and no answer hides it. After a yes it shows on the general and institutional profile pages, in the contact card download, and in a People block that lists email addresses, at Full and Listed. The clinical provider profile never shows it.

**Why.** Showing an address until someone says no would publish it without anyone choosing that, and a published address is hard to take back.

- An existing entry has no answer, so its email is hidden until someone answers yes. No update script answers for anyone.
- A merge of duplicate people keeps a yes only for the address it was given for.

**Rejected.** Showing the email until someone answers no.

**Companion.** `UAMS-Web/uams-statamic#272`, `UAMS-Web/aether-people#468`.

## 2027-01-02: Workday's name is kept apart from the name the website shows (UAMS-Web/aether-people#598)

**Decision.** Workday's name has its own read-only field, `workday_name` (first, middle and last name and suffix), which only the Workday sync writes. It shows on the entry only once it holds a name. The name the website shows, `person_name`, is editable by anyone who may edit the person. This replaces the `person_name` row of the decision on UAMS-Web/uams-statamic-archive#3130, which locked it.

**Why.** A locked name left no way to correct how the website shows a person, and no way to hold a name for a person who is not in Workday.

- `workday_name` is in the locked list, so a change to it is undone on save in entries, working copies and restored revisions.
- No public page, card, feed or structured data prints it.
- A merge of duplicate people keeps the survivor's `workday_name` and takes the other person's only when the survivor has none.
- The other locked fields stay locked: the Workday IDs, the worker and employee fields, `uams_email`, and the trainee type when Workday supplied it.

**Rejected.**

- Keeping the lock with exceptions for people outside Workday: each exception is another case to decide and to explain to an editor.
- A separate linked Workday record: it doubles every person and every merge.

**Follow-ups.** `UAMS-Web/aether-people#600` (Workday's name joins the alternate names), `UAMS-Web/aether-people#601` (nickname, pronunciation and display format back in the name field), `UAMS-Web/aether-people#602` (a switch for a gender other than Workday's).

**Companion.** `UAMS-Web/aether-people#598`, `UAMS-Web/aether-people#599`, `UAMS-Web/uams-statamic-archive#3130`.
