<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use UAMSWeb\Aether\People\Tests\Unit\Fixtures\Arch\UsesNetworkAndDebug;

/**
 * Structural rules for the add-on's `src/` (UAMS-Web/aether-people#252). Each rule is paired with a
 * control: a second case that asserts the rule's matcher sees a known violation, so a rule that
 * matches nothing fails rather than passing. `arch()` reads direct references only, so a class name
 * built in a string or reached by dynamic dispatch is not seen, and a name that resolves to no loaded
 * class or function (the host site's `App\` classes, which do not exist in this suite) is dropped, so
 * no rule here can forbid one. These rules do not count toward mutation testing.
 *
 * @command  vendor/bin/pest tests/Unit/ArchitectureTest.php
 */
arch('the add-on makes no network call and runs no process')
    ->expect('UAMSWeb\Aether\People')
    ->not->toUse([
        'GuzzleHttp',
        Http::class,
        'curl_init',
        'curl_exec',
        'fsockopen',
        'stream_socket_client',
        'exec',
        'shell_exec',
        'system',
        'passthru',
        'proc_open',
        'popen',
    ])
    ->ignoring('UAMSWeb\Aether\People\Tests');

arch('the add-on leaves no debug call or dead end in its source')
    ->expect('UAMSWeb\Aether\People')
    ->not->toUse(['dd', 'dump', 'var_dump', 'var_export', 'print_r', 'ray', 'die', 'eval'])
    ->ignoring('UAMSWeb\Aether\People\Tests');

// Controls: each matcher above sees a violation when one exists
arch('the network check sees a network function and a process function where one is called')
    ->expect(UsesNetworkAndDebug::class)
    ->toUse(['curl_init', 'shell_exec']);

arch('the debug check sees a debug function where one is called')
    ->expect(UsesNetworkAndDebug::class)
    ->toUse('var_dump');
