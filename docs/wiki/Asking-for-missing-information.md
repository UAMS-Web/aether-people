An editor asks a person, by email, to fill in what their profile is missing. The email holds the person's name and a link to the form, and nothing else about them.

It needs edit access to the person. The [people editing scope](Limiting-an-editor-to-their-organizations.md) applies.

## Before the first request

The action is not offered until the host sets the form's address in `PEOPLE_INFORMATION_REQUEST_URL` (see [Configuration](Configuration.md#people)). The host also binds [`PublishingReadiness`](Host-bindings.md#contracts), which tells the add-on whether a person has everything publishing requires.

## Steps

1. Open the actions menu of one person, on the people listing or on the person's own page, and choose "Ask for missing information".
2. Confirm with "Send the request". The email goes to the person's primary UAMS email address, `uams_email`. The public contact address is never used in its place.
3. The page confirms with "The request was sent."

## When a request is refused

Nothing is sent or recorded when one of these messages appears.

| Message | Cause |
| --- | --- |
| This person is already published. The first request goes only to an unpublished person. | The person is published and never answered an earlier request. |
| This person already has everything needed to publish. | The entry passes its blueprint's validation. |
| This person has no UAMS email address, so there is nowhere to send the request. | `uams_email` is empty. |
| This person was already asked, and has not answered yet. | An earlier request is open or paused. |
| This person is withheld from the public site, so they are not asked for information. | The visibility level is Withheld. |
| A request to this person is already being sent. | Two editors, or two clicks, at the same moment. |
| The email could not be sent, so no request was recorded. Try again later. | The mail server refused the message. The site's log holds the error. |
| The record of earlier requests to this person cannot be read. Ask an administrator to check it. | A file of the record is damaged. The site's log holds the error. |
| Ask one person at a time. | The action was run on several people. |
| The add-on needs a host binding for ... | The host has not bound `PublishingReadiness`. |

## First and later requests

A request is a first intake until the person has answered one. After that it is a later request, which may also go to a published person.

## The record

Each request is one JSON file under `storage/statamic/aether-people/information-requests/<entry id>/`. It holds the entry, the user who sent it, the time, the kind (`first_intake` or `later`), the state (`open`, `answered`, `paused`, `cancelled` or `used_up`) and the time of each reminder. The entry and its revisions do not change.

Deleting a person deletes their requests. A merge of duplicate people gives the retired entry's requests to the one that stays.

This page's action creates only `open` requests. Reminders, and the other states, are not part of the add-on yet.

## Changing the email

The host replaces the email's text with its own `resources/views/vendor/aether-people/emails/information_request.blade.php` and `information_request_text.blade.php`. Both receive `$personName` and `$formUrl`. The sender is the site's default sender.
