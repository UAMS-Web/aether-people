The Artisan commands the add-on registers. Statamic discovers them from `src/Commands/`.

| Command | Effect |
| --- | --- |
| `people:audit-department-role-links` | Reports `role_title` organization-link completeness for the Departmental News Hub people zone. |
| `role-title:collapse-scope-joiners` | Rewrites legacy `role_title` scope joiners to a preposition plus a separate article. Reads `--collection` (default `people`) and saves only with `--write`. |
| `role-title:link-scope-units` | Reports typed `role_title` scope units, and links the exact matches with `--write`. Reads `--collection`. |
| `content:split-person-names` | Moves each person's nickname, pronunciation and display format out of `person_name`. `--dry-run` reports without saving. |

Every command that writes is a report until `--write` is given (or, for `content:split-person-names`, until `--dry-run` is left off).
