<?php

declare(strict_types=1);

/**
 * The `people` collection, as code reads it (UAMS-Web/uams-statamic-archive#3180).
 *
 * Merged under the `people` key rather than the add-on's own `aether-people` key, because every
 * config key keeps its name in the move (UAMS-Web/uams-statamic#281). A host's own
 * `config/people.php` overrides these values.
 *
 * The handle is not configurable in practice: content, blueprints, templates and
 * `UAMS-Web/wordpress-importer` all name `people`, and no handle is renamed.
 */
return [
    'collection' => 'people',

    // The address of the form a person fills in, which the "Ask for missing information" email links to
    // (UAMS-Web/aether-people#486). A full URL. While it is empty, the action is not offered.
    'information_request_url' => env('PEOPLE_INFORMATION_REQUEST_URL'),

    // The address a reply to that email goes to (UAMS-Web/aether-people#532). A mailbox someone reads.
    // While it is empty, a reply goes to the site's default sender.
    'information_request_reply_to' => env('PEOPLE_INFORMATION_REQUEST_REPLY_TO'),

];
