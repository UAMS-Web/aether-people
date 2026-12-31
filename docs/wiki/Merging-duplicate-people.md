Two or more `people` entries describe the same person, and one should remain with the others redirected to it.

It needs the `merge people entries` permission, and the host must have bound `EntryReferenceRepointer` and `MergeRedirectWriter` (see [Host bindings](Host-bindings.md)).

## Steps

1. Find the duplicates. Either open the "Potential Duplicate People" widget on the dashboard and use the merge link on a cluster, or select two or more entries in the People listing and run the "Merge duplicates…" bulk action.
2. On the Merge People screen, choose the survivor. The survivor keeps its id, slug and public URL, and the other entries are retired and redirected to it.
3. Under Fields, review each field where the entries disagree (see [Reading the values](#reading-the-values)). The survivor's value is pre-selected when it has one, and otherwise the first entry with a value. Pick another source per field where needed. Choosing an empty value clears the field on the survivor. A yes to showing the contact email is kept only when it was given for the email the survivor ends up with.
4. Under Sites, review the redirects: each retired URL will redirect to the survivor on that site, or to its canonical URL.
5. Under Review and merge, select Preview. The preview applies the same checks as the merge and writes nothing. It shows the survivor, the number of fields taken from other entries, the references re-pointed, the items updated, the redirects and the entries retired. Changing a selection clears the preview.
6. Select Merge and confirm. The survivor is saved, references are rewritten, redirects are written and the retired entries are deleted. The screen reports "People merged."

A merge cannot be undone.

## Reading the values

Each value is shown the way its field shows it, never as stored data:

- A name shows the whole name first, then each part by label, with a pronunciation beside the part it belongs to.
- Related entries and terms show their titles. One that no longer exists shows its id with a note that it was not found.
- A select, radio or checkbox field shows the option labels, and a yes or no field shows Yes or No. A stored option that the field no longer offers shows as stored.
- A date shows as a written date, and rich text shows its text.
- An image shows a thumbnail and its file name, and a missing file shows the file name with a note.
- A set, grid or group shows its parts by label. A field with several items says how many there are and lists each one.
- A long value has a Show all control that opens the rest in place.

On a field that conflicts, the parts or items that set a value apart carry the word "differs" or "not in every entry" beside them, so the difference does not depend on color. When the values read the same and differ only in how they are stored, such as an empty phonetic spelling saved as an empty string in one entry and as nothing in another, the field says so.

Fields that are empty for every entry are hidden. The Show empty fields switch above the table shows them and says how many there are. A field where any entry has a value always shows, `false` and `0` included. Hiding a row changes nothing about what is sent or merged.

<img src="images/merge-people.jpg" alt="The Merge People screen for two made-up people, with a name, a Role/Title list, a long biography with Show all, and the Conflict and differs markers" width="800">

When the entries turn out to be different people, tick their pairs under Not duplicates on the Merge People screen instead. Nothing is merged, and the pair leaves the widget. See [Marking people as not duplicates](Control-Panel-tools.md#marking-people-as-not-duplicates).

## If the merge refuses

The messages are listed under [Merge duplicate people](Control-Panel-tools.md#messages). A user limited by the [people editing scope](Control-Panel-tools.md#people-editing-scope) can merge only people in their organizations, and the merged person must stay linked to one of them.

## Reference

- [Control Panel tools](Control-Panel-tools.md): the permission, routes, what a merge changes and how duplicates are detected.
- [Host bindings](Host-bindings.md): the two contracts a merge needs.
