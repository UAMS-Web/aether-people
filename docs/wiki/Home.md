`uams-web/aether-people` is a Statamic add-on for UAMS sites. It holds the `people` collection and its blueprints, the lenses that render one canonical person differently on each site, the fieldtypes for names and role titles, and the tools editors use to keep the collection clean.

This wiki holds the documentation: a walkthrough, guides by task, the reference and troubleshooting. The [README](https://github.com/UAMS-Web/aether-people#readme) keeps the requirements and installation.

## Getting started

- [Installation (README)](https://github.com/UAMS-Web/aether-people#installation): add the package to a Statamic install.
- [Walkthrough](Walkthrough.md): publish a researcher profile and see the checks behind it.

## Guides

- [Asking for missing information](Asking-for-missing-information.md): email a person a link to the form for what their profile lacks.
- [Merging duplicate people](Merging-duplicate-people.md): retire duplicates and redirect them to one entry.
- [Reviewing gender overrides](Reviewing-gender-overrides.md): decide whether an editor's gender value stands against Workday's.
- [Reviewing free-text fields of study](Reviewing-free-text-fields-of-study.md): approve or dismiss each free-text field of study.
- [Limiting an editor to their organizations](Limiting-an-editor-to-their-organizations.md): scope a user group to the people in certain organizations.

## Troubleshooting

- [Troubleshooting](Troubleshooting.md): one entry per symptom, with its cause and fix.

## Reference

- [Reference](Reference.md): the map of the reference pages below.
- [Configuration](Configuration.md): every config key and environment variable.
- [Lenses](Lenses.md): routes, gates and templates.
- [Fieldtypes](Fieldtypes.md): the five fieldtypes.
- [Tags and modifiers](Tags-and-modifiers.md): the two Antlers tags, the certification modifiers, the query scopes and the validation rules. The clinical modifiers and query scope moved to `uams-web/aether-clinical`.
- [Commands](Commands.md): the Artisan commands for role titles, department links and person names.
- [Computed fields](Computed-fields.md): the derived fields of people, organizations and recognition list series.
- [Control Panel tools](Control-Panel-tools.md): merge, widgets, permissions, editing scope and Workday locks.
- [Blueprints and fieldsets](Blueprints-and-fieldsets.md): the blueprints, tabs, fieldsets and views.
- [Host bindings](Host-bindings.md): what the host application supplies.

## Project

- [Project](Project.md): where the add-on is developed and how to report a problem.
