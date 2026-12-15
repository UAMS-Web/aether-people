# People

A Statamic add-on (`uams-web/aether-people`) for the `people` collection and its lenses. It adds:

- the `people` and `people_groups` collections, with their blueprints and fieldsets;
- four lenses that give a person a public page (`academic`, `institutional`, `researcher`, `general`), and a registry other add-ons use to add one;
- five fieldtypes, computed fields, a `people_lens_url` tag and a recognition list query scope;
- a merge screen for duplicate people, two dashboard widgets, an editing scope for user groups, and Workday field locks.

Every area has a page in [the wiki](https://github.com/UAMS-Web/aether-people/wiki); its source is [`docs/wiki/`](docs/wiki/Home.md).

## Requirements

PHP 8.4 or later and Statamic 6.43.2 or later, matching `composer.json`. `tests/Unit/ReadmeTest.php` fails when these drift from it.

## Installation

```bash
composer require uams-web/aether-people
```

The service provider is discovered through `extra.laravel.providers`. The add-on's settings are in config files it merges itself, so the defaults work with no step. To change the role title scenarios, publish that file:

```bash
php artisan vendor:publish --tag=aether-people-role-title-config
```

The other settings (`people`, `people_lenses` and `researcher_profile`) are overridden in the host's own config or environment; see [Configuration](https://github.com/UAMS-Web/aether-people/wiki/Configuration).

## Downloadable contact cards

Public People profiles include a **Download contact card** link. Copy that link for a business card or QR code. Its path, `/people/contact-cards/{entry-id}.vcf`, stays the same when the profile is renamed. Each download contains the current public contact details. The card uses the first listed role with a title or public organization and keeps both fields tied to that role. A previously saved copy stays as downloaded. Removing the public profile disables future downloads.

## Development

Developing against a host application is covered in [the development guide](docs/DEVELOPMENT.md), and the Packagist and Marketplace steps in [the submission checklist](docs/SUBMISSION.md). `composer ci` runs the whole gate.

## Namespace

The add-on owns the `UAMSWeb\Aether\People` prefix, mapped to `src/`. A companion add-on, `aether-listings-management`, nests its namespace inside it (`UAMSWeb\Aether\People\ListingsManagement\`), so `src/` holds no directory named `ListingsManagement`.

## License

MIT. See [`LICENSE`](LICENSE).
