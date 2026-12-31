<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Add-on configuration
|--------------------------------------------------------------------------
|
| Statamic merges this file into the application's config under the add-on's
| handle (the package name without its vendor: `aether-people`), so
| `config('aether-people.some_key')` reads it. The host publishes it
| to its own `config/` directory with:
|
|     php artisan vendor:publish --tag=aether-people-config
|
| Add each setting below.
|
| Give every setting a comment saying what it does and which values it takes,
| and a default that is safe to leave unset.
|
*/

return [

    /*
    | The scan behind the two people dashboard widgets (Potential Duplicate People and
    | Gender Overrides to Review). The widgets show the result the `people:scan-dashboard-lists`
    | command saved, so a page never reads every person while it loads.
    |
    | `schedule`: whether the add-on schedules the command. Set it to false to run the command
    |   yourself, from a scheduler of your own or by hand.
    | `cron`: when the scheduled command runs, as a cron expression. The default is hourly.
    */
    'dashboard_scans' => [
        'schedule' => true,
        'cron' => '0 * * * *',
    ],

];
