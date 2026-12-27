`PersonSubmissions` takes the changes a person sends in for their own entry. A form or endpoint in the site calls it, and that caller checks who the person is and that the values are valid. The add-on has no form of its own, and no Control Panel screen for these yet.

- `submit($entry, $values, $by)` saves the values as a working copy of the entry. The published entry does not change until an administrator publishes the working copy.
- It holds the submission instead when the entry already has a working copy, when the entry is unpublished, when revisions are off, or when the signed-in user does not edit for one of the person's organizations (see [People editing scope](Control-Panel-tools.md#people-editing-scope)). The open working copy is left as it is. The returned `PersonSubmission` says whether it is held.
- `bringIn($entry, $submissionId)` puts a held submission into a new working copy, on top of the entry as it is by then. It returns `false`, and the submission stays held, while the entry still cannot take a working copy.
- The [Workday-managed fields](Control-Panel-tools.md#workday-managed-fields) keep their stored values, whoever is signed in.

Submissions are kept apart from the entries, one JSON file each, in a directory per person under `storage/statamic/aether-people/submissions/`. A submission is stored before anything else happens to it. A held file is the only copy of what the person sent, so include that directory in the server's backups. A submission is removed once its working copy is published or discarded, and with its entry when that is deleted.
