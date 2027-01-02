What the add-on adds to the Control Panel: the merge screen, the request for missing information, three dashboard widgets, the people editing scope and the locks on Workday-managed fields.

## Permissions

| Permission | Group | Allows |
| --- | --- | --- |
| `merge people entries` | People | Merging duplicate people, and seeing the duplicate people widget. |

The add-on uses these existing Statamic permissions as well: `edit people entries` (the gender overrides widget, the gender actions and the request for missing information) and `configure collections` (exempts a user from the editing scope and the Workday locks).

## Merge duplicate people

An action on the people listing, titled "Merge duplicates…", opens the merge screen for the selected entries. The bulk form needs two or more people entries selected, and the action needs `merge people entries`. The action is also offered on a single entry, where the screen has one candidate and a merge refuses to run.

| Method | Path under the Control Panel | Route name | Purpose |
| --- | --- | --- | --- |
| GET | `people/merge?ids=a,b,...` | `people-merge.show` | The reconciliation screen. |
| POST | `people/merge/preview` | `people-merge.preview` | A dry run that writes nothing. |
| POST | `people/merge/commit` | `people-merge.commit` | The merge. |

The add-on registers no navigation item for the screen. The steps are in [Merging duplicate people](Merging-duplicate-people.md).

### What a merge does

- Only entries in the people collection merge, and the survivor must be one of the selected entries.
- For each field, the survivor's value is kept if it has one, else the first candidate with a value. The editor can choose another source per field. Selecting an empty value clears the field.
- A merged person who holds credentials is always answered Yes to `credentials_query`, whatever the candidates' answers were. Otherwise the Control Panel would hide the credentials, and the next save would clear them.
- `id`, `slug`, `title`, `blueprint`, `date`, `published`, `updated_at`, `updated_by` and computed fields are never reconciled.
- The survivor is saved first. Then references to the retired entries are rewritten, redirects are written, and the retired entries are deleted without firing delete events.
- Each retired entry's URL gets a `301` redirect to the survivor's URL on the same site, or to the survivor's canonical URL when that site has none.

References and redirects are written through [host bindings](Host-bindings.md): the add-on never binds `EntryReferenceRepointer` or `MergeRedirectWriter` itself.

### Messages

| Message | Cause |
| --- | --- |
| Select at least two people entries to merge. | Fewer than two entries resolved. |
| Entry [id] is not a people entry and cannot be merged. | A selected entry is in another collection. |
| The survivor must be one of the selected people entries. | The survivor id is not among the candidates. |
| Unknown source entry [id] for field [handle]. | A field selection names an entry that is not a candidate. |
| You cannot merge ...: they are not linked to an organization you edit for. | A scoped editor selected people outside their organizations. |
| The merged ... must stay linked to an organization you edit for. Keep one of your organizations on a role or service line. | The merged result would leave a scoped editor's organizations. |
| People merge cannot run: no redirect writer is bound. | The host has not bound `MergeRedirectWriter`. Nothing is written. |

On the screen, "Merge these entries? The retired entries will be deleted. This cannot be undone." is the confirmation, and "People merged." the success message.

## Ask for missing information

An action on one person, titled "Ask for missing information", emails them a link to the form for what their entry lacks, and records the request apart from the entry. It is offered once `PEOPLE_INFORMATION_REQUEST_URL` is set. The steps, refusals and record are in [Asking for missing information](Asking-for-missing-information.md).

## Dashboard widgets

| Widget | Needs | Config | Shows |
| --- | --- | --- | --- |
| `DuplicatePeople`, titled "Potential Duplicate People" | `merge people entries` | `title`, `limit` (default 25) | Clusters of people who may be duplicates, each with a confidence and a link into the merge screen. |
| `WorkdayGenderOverrides`, titled "Gender Overrides to Review" | `edit people entries` | `title`, `limit` (default 25) | People whose gender was changed by an editor after Workday supplied another value. |
| `FieldOfStudyReviews`, titled "Free-Text Fields of Study to Review" | a super admin user | `title` | The number of unreviewed free-text fields of study out of all uses, with a link to the review page. |

A scoped editor sees only clusters whose members are all in their editable set, and only their own people in the gender list.

### When the lists are made

The duplicate search and the gender override list each read every person, which takes longer than a page may on a site with thousands of people. So neither widget searches while the dashboard loads. The `people:scan-dashboard-lists` command makes both lists and saves them with the time they were made, and the two widgets show the saved result and say how long ago it was made. Before the first scan they say "No scan has run yet."

- **Schedule.** The add-on runs the command hourly through Laravel's scheduler, which the host's cron must call each minute, and does not start a second run while one is going.
- **By hand.** Run `php artisan people:scan-dashboard-lists` to refresh both lists at once, for instance right after an import.
- **Settings.** In `config/aether-people.php`, `dashboard_scans.schedule` set to `false` stops the schedule, and `dashboard_scans.cron` takes another cron expression.
- **Between scans.** A widget reads each listed person again when it renders, so a person confirmed, changed, merged or deleted since the scan leaves the list at once. A person who becomes a duplicate or gets flagged appears at the next scan.

### How duplicates are detected

Detection only suggests; it never changes an entry. Two people join a cluster when they share any of these:

- an identifier: NPI, Epic SER id, or a Workday universal, employee, contingent worker or student id;
- an email address (trimmed, lowercased);
- a normalized first and last name;
- a phone number of at least seven digits, from `telephone` or `telephone_mobile`;
- a slug stem, the slug without a trailing `-N`.

A cluster needs two or more people and at least one signal shared by two or more of them. Confidence is:

- **high**: a shared identifier, or a shared email, or a shared name and phone;
- **medium**: a shared name and slug stem, or a shared phone;
- **low**: a shared name alone, or a shared slug stem alone.

Clusters sort by confidence, then by size.

**Different identifiers rule a pair out.** Two people who both have a value for the NPI or for one of the four Workday ids, and whose values differ, are different people and are never joined, whatever else they share. Each kind of id is compared only with itself (an employee id is never compared with a contingent worker id), an empty value on either side says nothing, and values that differ only in spaces, case, a number saved as text or leading zeros count as the same. The Epic SER id is never used to rule a pair out.

**A different suffix or middle name rules a pair out.** Two people with the same first and last name are different people when both have a generational suffix (Jr., III, IV) and the two differ, or when both have a middle name and the two do not fit each other. This holds whatever else they share, such as the slug, the phone number or the email address. An empty suffix or middle name on either side says nothing. An initial fits a middle name that starts with it, so `D`, `D.` and `Danielle` are the same, while `D` and `E`, or `D` and `Edward`, differ. Case, periods and extra spaces make no difference, so `Jr` and `Jr.` are the same suffix. A nickname in quotes inside a middle name is left out, so `E. "Chuck"` reads as `E.`. A first name that is itself an initial is compared like any other first name, so "G. Lawson Smith" and "G. Richard Smith" are not listed together. A degree or credential is not a suffix and is never compared.

The rule decides about pairs, not whole groups. When one person matches two others who differ from each other, all three are listed, because either could be the match. "Matched on" and the confidence count only the pairs the rule allows. When two people share one id and differ in another, the pair stays listed with a note such as "Same NPI, but different Workday employee ID", because one of the two ids is wrong or the person has a new one. The same holds for a suffix or middle name: two people who share an NPI, a Workday id or an Epic SER id stay listed, with a note such as "Same NPI, but different suffix", because one of the two names is probably wrong.

A saved scan made before this rule is not shown; the widget says "No scan has run yet" until the next scan.

### Marking people as not duplicates

Some people look alike and are different people. Mark them, and the list stops offering them.

- **On the widget**, choose **Not duplicates** on a row. A confirmation names the people. Every pair in the row is marked.
- **On the merge screen**, tick the pairs under **Not duplicates** and choose **Mark as not duplicates**. A group of three or more can have some pairs marked and others left.
- **Many at once**, with a file of entry ids, one group per line (ids separated by commas or spaces; blank lines and lines starting with `#` are skipped): `php artisan people:mark-not-duplicates groups.txt`. Add `--dry-run` to see how many pairs would be marked, and `--by=<user id or email>` to record who marked them. An id that is not a person is reported and skipped, the rest of its group is still marked, and the command exits with a failure. A pair marked already is left alone.

<img src="images/merge-people-not-duplicates.jpg" alt="The Not duplicates panel on the Merge People screen, with a ticked pair and the Mark as not duplicates button" width="800">

A mark changes no content: nothing is merged, retired or edited, and the people stay as they were. The mark names the other person, who marked it and when, and is kept in the data of the person whose entry id sorts first. A save from the Control Panel keeps it. Marking needs the same permission as a merge, and a user limited by the people editing scope can mark only pairs whose two people are both in their scope.

**A marked pair comes back only for a new reason.** When the two come to share an identifier they did not share when marked (for example an NPI added to one of them), the pair is listed again with a note such as "Marked as not duplicates before, but now share the NPI". A pair that already shared an identifier when it was marked stays out.

<img src="images/not-duplicates-list.jpg" alt="The list of marked pairs, with who marked each, when, and the Put back and Review and merge actions" width="800">

**Undo.** **Pairs marked as not duplicates**, under the widget, lists every marked pair with who marked it and when. **Put back** removes a mark, and the pair may be listed again at the next scan. A person who is deleted loses their marks, and when a merge retires a person, their marks move to the person who survives.

The list reads the marks from the Stache's index of the `not_duplicates` key, so it does not load every person and costs about what another Control Panel page does. The first read after the Stache is cleared builds the index from every entry. Marks brought in as changed files are picked up when the Stache refreshes, as for any entry query.

## Public pages

The **Public pages** field, in the sidebar of a people entry, links to each page the person has on the public site, so an editor can open one without building its address by hand. It lists the general profile first, then one row per [lens](Lenses.md). A lens on more than one site has one link per site, named by site, and every link says it opens in a new tab.

A page the person does not have shows the reason in place of a link: **Unpublished**, **Editors Only**, **Password protected**, **Public visibility is** followed by the level, or **Not eligible** when the lens's own gate refuses. The rows use the same test as the lens route, so a link is shown only when the page would be served. A lens that is active on no site is left out, and a lens another add-on registers appears with no other change.

The rows are loaded after the editor opens, so the field adds no work to opening an entry, and they refresh after a save or a publish. An entry that is not saved yet has no rows. The field stores nothing, and an editor who may not view the entry gets no rows. The name shown for a lens is its `label` entry; see [Lenses](Lenses.md#adding-or-changing-a-lens).

## People editing scope

A user group can limit its members to the people linked to certain organizations.

- A user group's `organizations` field names the organizations its members may edit. The group covers each named organization and every organization below it in the `organizations` collection tree, never above. A top-level organization (a brand) covers nothing, and the validation rule `not_top_level_organization` refuses to select one: ":title is at the top of the organizations tree, so it would cover nearly everyone. Choose the college, institute, service line or department instead."
- A person is in scope when any organization they link to is covered. The add-on reads organization links from top-level `entries` fields and from fields inside replicator and Bard sets, not from grid, group or nested sets.
- Super users and users with `configure collections` are never scoped, and neither are imports and console runs, which have no signed-in user.
- For a scoped user the people listing and its search show only in-scope people. View, edit, delete and publish are refused outside the scope.
- In a registered collection with a tree, a scoped user also cannot put a new entry under an out-of-scope one (by creating, duplicating or localizing), and cannot delete an entry when Statamic would move an out-of-scope entry up the tree as a result.
- Saving is refused unless the person stays linked to an organization the editor covers: "This person must stay linked to an organization you edit for. Add one of your organizations to a role or service line before saving."
- When a scoped editor saves an entry in `clinical_locations`, `clinical_expertise`, `clinical_conditions`, `clinical_services`, `clinical_resources` or `recognition_lists`, they cannot add or remove a person outside their scope in the entry's people field (`physician_locations`, `clinical_providers` or `members`): "You cannot add or remove ...: they are not linked to an organization you edit for. Ask an administrator to change them." People already listed and unchanged do not block the save.
- Under revisions, both save rules above apply to a working copy as well, so a scoped user cannot store a change that publishing would carry out of scope.

## Moving the name fields

Until a person is moved, their nickname, name pronunciation and preferred display format can still be stored in the fields `nickname`, `name_pronunciation` and `name_display_format`, which the `person_name` field no longer shows. `php artisan people:move-name-fields` folds them into `person_name` and removes the three fields, and the same move runs as the `MoveNameFieldsIntoPersonName` update script with `php please updates:run`. Add `--dry-run` to list the people it would change and write nothing. A person with none of the three fields is left as stored, so the move can be run again. A person who holds one of them and has no `person_name` is listed and left as it is. Every name the website prints stays the same: the move stores what the readers already joined. Until a person is moved, a value in a separate field wins over the one in `person_name`.

## Workday-managed fields

For users the editing scope applies to, these fields are read-only, and any attempt to change them is undone on save:

- `workday_name`, `uams_worker_query`, `uams_worker_subtype`, `uams_employee_subtype`, `uams_workday_id`, `uams_email` and `workday_gender`, always;
- `trainee_type`, only when the entry's `workday_supplied` list names it.

`workday_name` holds the name Workday sent (first, middle and last name and suffix). It is shown, read-only and labeled as coming from Workday, only once it holds a name, and no public page, card, feed or structured data prints it. `person_name` is the name the website shows and stays editable for anyone who may edit the person, as do the nickname, pronunciation and display format fields and `gender`. In Merge People the surviving person keeps their own `workday_name`, and takes the other person's only when the survivor has none. Locked fields are restored to their stored values in entries, working copies and restored revisions, so a locked field cannot be given a first value either.

`uams_email` is the primary UAMS email address, for messages sent to the person. It is optional, and no page, block, contact card or search card of this add-on shows it. The public address is `email`, on the Contact Information tab.

### Gender overrides

`gender` is the editable value and `workday_gender` is Workday's last value. When a Workday sync calls `WorkdayGender::apply`:

- an empty Workday value changes nothing;
- `gender` follows Workday when it is empty or equals the previous Workday value;
- when the new Workday value differs from the previous `workday_gender` (a first sync counts, with no previous value) and `gender` does not already match it, the person is flagged for review.

While `gender` differs from `workday_gender`, the instructions of the `workday_gender` field begin with "Overridden: Gender above differs from the value in Workday." The widget lists flagged people with two actions, "Keep override" (the `confirm` route) and "Use Workday value" (the `take` route, which sets `gender` to Workday's value). Neither sends mail. See [Reviewing gender overrides](Reviewing-gender-overrides.md).

| Method | Path under the Control Panel | Route name |
| --- | --- | --- |
| POST | `people/workday-gender/{id}/confirm` | `people-workday-gender.confirm` |
| POST | `people/workday-gender/{id}/take` | `people-workday-gender.take` |

### Free-text fields of study

The `field_of_study_free_text` field of an education row holds a field of study that matches no `fields_of_study` term. The page behind the `FieldOfStudyReviews` widget lists every use, and a super admin user approves, dismisses or clears each. See [Reviewing free-text fields of study](Reviewing-free-text-fields-of-study.md).

Reviews are kept apart from the entries, one JSON file per person under `storage/statamic/aether-people/field-of-study-reviews/`, keyed by the education row `id`. Each review holds a hash of the reviewed value, the status (`approved` or `dismissed`), the user id and the time. The fields reviewed are a list in `FieldOfStudyFreeTextUses::FIELDS`, which holds `field_of_study_free_text` only; `specialty_free_text` and `degree_free_text` are deprecated and not reviewed.

| Method | Path under the Control Panel | Route name |
| --- | --- | --- |
| GET | `people/field-of-study-reviews` | `people-field-of-study-reviews.index` |
| POST | `people/field-of-study-reviews` | `people-field-of-study-reviews.review` |

The index takes `filter` (`unreviewed`, the default, `approved`, `dismissed` or `all`) and `sort` (`value`, the default, `person` or `count`). The review endpoint takes `entry`, `row`, `field` and `status` (`approved`, `dismissed` or `clear`), and records the value the entry holds when the request arrives.

## Update scripts

`CarryTraineeTypeOver` runs with `php please updates:run` (which `statamic:up` calls). It copies the old `resident_query` and `fellow_query` answers on every people entry into `trainee_type`, saving without firing events. It is safe to run again.

`MoveNameFieldsIntoPersonName` runs after an update too. It is the move described under [Moving the name fields](#moving-the-name-fields), saves without firing events and is safe to run again.

`MoveProfilePageQueryToVisibilityLevel` runs after an update too. It moves the old `profile_page_query` answer into `visibility_level` on every people entry that still holds it, without firing events, and is safe to run again. The mapping is on [Lenses](Lenses.md).

`AnswerCredentialsQuery` runs after an update. It answers Yes to `credentials_query` on every people entry that holds credentials and has no answer, so the Control Panel keeps showing them. An entry with no credentials stays unanswered. Run `php please updates:run 0.28.1 --package=uams-web/aether-people` after an import that writes `credentials` without the answer. The command needs a version, and any version runs this script. It is safe to run again.
