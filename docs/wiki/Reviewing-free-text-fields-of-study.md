A person's education row can keep a field of study that matches no term in the `fields_of_study` taxonomy. A super admin user reviews each of these uses and records whether free text is appropriate. Since v0.25.0.

It needs a super admin user. Other users see neither the widget nor the page, and the endpoint refuses them.

## Steps

1. Open the "Free-Text Fields of Study to Review" widget on the dashboard. It shows how many uses are unreviewed out of all uses, and links to the review page.
2. On the page, the list shows unreviewed uses first. Filter by Unreviewed, Approved, Dismissed or All, and sort by Value, Person or Most repeated. A count above 1 in the Uses column means that value appears on several rows, so a repeated value stands out. A reviewed row shows the name of the user who made the review under its state, then the date. A reviewer who no longer exists shows as the stored user id.
3. Open the person with the link on their name to see the education row in context.
4. Choose one action on the row:
   - Approve records that free text is appropriate for this value.
   - Dismiss records that it is not, so the row should be corrected: choose a term when one fits.
   - Clear returns the row to unreviewed.
5. The page confirms with "Review saved." and shows who made the review and when. If the text changed after the page was opened, nothing is saved and the page asks for a review of the new text.

## How a review behaves

- A review belongs to one education row and the value it was made on. Reordering, adding or removing other rows leaves it in place.
- Changing the free text on a reviewed row makes it unreviewed again. Clearing the text removes the row from the list.
- Deleting a person removes their reviews.
- A row with no `id` is listed without actions. Saving the entry in the Control Panel gives every row an `id`.
- The list is built from every people entry and cached for 300 seconds. Saving or deleting a people entry rebuilds it on the next read, so a dashboard load does not scan the entries.

## Reference

- [Control Panel tools](Control-Panel-tools.md#dashboard-widgets): the widget, its route names and where reviews are stored.
