<?php

declare(strict_types=1);

use Illuminate\Log\Events\MessageLogged;
use UAMSWeb\Aether\People\Lenses\Gates\ResearcherLensGate;
use UAMSWeb\Aether\People\Lenses\PeopleLensRegistry;

covers(PeopleLensRegistry::class);

// A left-out lens logs a warning, which these tests read instead of writing to a log file
beforeEach(function (): void {
    config()->set('logging.default', 'null');
});

/**
 * The warnings logged while the callback runs, each as its message and context.
 *
 * @return list<array{string, array<array-key, mixed>}>
 */
function loggedWarnings(callable $run): array
{
    $records = [];

    app('events')->listen(MessageLogged::class, static function (MessageLogged $event) use (&$records): void {
        if ($event->level === 'warning') {
            $records[] = [$event->message, $event->context];
        }
    });

    $run();

    return $records;
}

/**
 * Pins how the registry reads a lens row, so a malformed row is skipped rather than half-built.
 *
 * @command vendor/bin/pest tests/Integration/Lenses/PeopleLensRegistryMutationTest.php
 */

/**
 * A valid lens row, with the given overrides.
 *
 * @param  array<array-key, mixed>  $overrides
 * @return array<string, mixed>
 */
function lensRow(array $overrides = []): array
{
    return array_merge(['template' => 'people/x/show', 'route' => 'x/{slug}', 'gate' => null, 'sites' => ['*']], $overrides);
}

it('keys a lens by its handle even when the config keys it by number', function (): void {
    config()->set('people_lenses.lenses', [7 => lensRow()]);

    $registry = new PeopleLensRegistry;

    expect(array_keys($registry->all()))->toBe([7])
        ->and($registry->get('7')?->handle)->toBe('7');
});

it('lists only the rows that build, in config order', function (): void {
    config()->set('people_lenses.lenses', [
        'first' => lensRow(),
        'broken' => 'not a row',
        'second' => lensRow(['route' => 'y/{slug}']),
    ]);

    expect(array_keys((new PeopleLensRegistry)->all()))->toBe(['first', 'second']);
});

it('skips a row with an empty handle, however valid it is', function (): void {
    config()->set('people_lenses.lenses', ['' => lensRow()]);

    expect((new PeopleLensRegistry)->all())->toBe([]);
});

it('skips a row that is not an array', function (mixed $row): void {
    config()->set('people_lenses.lenses', ['x' => $row]);

    expect((new PeopleLensRegistry)->all())->toBe([]);
})->with(['string' => ['text'], 'null' => [null], 'int' => [3]]);

it('skips a row whose template or route is empty or not a string', function (array $override): void {
    config()->set('people_lenses.lenses', ['x' => lensRow($override)]);

    expect((new PeopleLensRegistry)->all())->toBe([]);
})->with([
    'empty template' => [['template' => '']],
    'empty route' => [['route' => '']],
    'numeric template' => [['template' => 5]],
    'numeric route' => [['route' => 5]],
    'missing template' => [['template' => null]],
    'missing route' => [['route' => null]],
]);

it('keeps a lens whose gate is a lens gate, or null, or absent', function (): void {
    config()->set('people_lenses.lenses', [
        'good' => lensRow(['gate' => ResearcherLensGate::class]),
        'null' => lensRow(['gate' => null]),
        'absent' => ['template' => 't', 'route' => 'r/{slug}'],
    ]);

    $all = (new PeopleLensRegistry)->all();

    expect($all['good']->gate)->toBe(ResearcherLensGate::class)
        ->and($all['null']->gate)->toBeNull()
        ->and($all['absent']->gate)->toBeNull();
});

it('leaves out a lens whose gate is not a lens gate and keeps the others (UAMS-Web/aether-people#490)', function (mixed $gate): void {
    config()->set('people_lenses.lenses', [
        'good' => lensRow(['gate' => ResearcherLensGate::class]),
        'bad' => lensRow(['gate' => $gate]),
    ]);

    expect(array_keys((new PeopleLensRegistry)->all()))->toBe(['good']);
})->with([
    'a class that is not a gate' => [stdClass::class],
    'a class that does not exist' => ['App\\Gates\\Deleted'],
    'an empty string' => [''],
    'a number' => [5],
    'an array' => [[ResearcherLensGate::class]],
]);

it('logs the lens, the setting and the value of a wrong gate or sites (UAMS-Web/aether-people#490)', function (string $setting, mixed $value, string $logged): void {
    config()->set('people_lenses.lenses', ['bad' => lensRow([$setting => $value])]);

    $warnings = loggedWarnings(static fn (): array => (new PeopleLensRegistry)->all());

    expect($warnings)->toHaveCount(1)
        ->and($warnings[0][0])->toContain($setting)
        ->and($warnings[0][1])->toBe(['lens' => 'bad', 'setting' => $setting, 'value' => $logged]);
})->with([
    'a missing gate class' => ['gate', 'App\\Gates\\Deleted', 'App\\Gates\\Deleted'],
    'a gate that is a number' => ['gate', 5, 'int'],
    'sites as a string' => ['sites', 'medicine', 'medicine'],
    'sites as null' => ['sites', null, 'null'],
]);

it('logs nothing for a lens with no gate, or a null gate, or an empty sites list', function (): void {
    config()->set('people_lenses.lenses', [
        'a' => ['template' => 't', 'route' => 'r/{slug}'],
        'b' => lensRow(['gate' => null, 'sites' => []]),
    ]);

    $warnings = loggedWarnings(static fn (): array => (new PeopleLensRegistry)->all());

    expect($warnings)->toBe([]);
});

it('leaves out a registered lens with a wrong gate or sites too (UAMS-Web/aether-people#490)', function (): void {
    config()->set('people_lenses.lenses', []);
    $registry = new PeopleLensRegistry;
    $registry->register('bad_gate', lensRow(['gate' => stdClass::class]));
    $registry->register('bad_sites', lensRow(['sites' => 'medicine']));
    $registry->register('fine', lensRow());

    expect(array_keys($registry->all()))->toBe(['fine'])
        ->and(array_keys($registry->activeOnSite('medicine')))->toBe(['fine']);
});

it('reduces an explicit sites list to its non-empty strings, reindexed', function (): void {
    config()->set('people_lenses.lenses', ['x' => lensRow(['sites' => ['health', '', 5, null, 'law']])]);

    expect((new PeopleLensRegistry)->get('x')?->sites)->toBe(['health', 'law']);
});

it('reads an absent sites key as every site', function (): void {
    config()->set('people_lenses.lenses', ['x' => ['template' => 't', 'route' => 'r/{slug}']]);

    expect((new PeopleLensRegistry)->get('x')?->sites)->toBe(['*']);
});

it('leaves out a lens whose sites is not an array (UAMS-Web/aether-people#490)', function (mixed $sites): void {
    config()->set('people_lenses.lenses', ['x' => lensRow(['sites' => $sites])]);

    expect((new PeopleLensRegistry)->get('x'))->toBeNull();
})->with([
    'a string' => ['health'],
    'null' => [null],
    'a number' => [3],
]);
