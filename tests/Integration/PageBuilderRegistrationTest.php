<?php

declare(strict_types=1);

use Statamic\Facades\Fieldset;
use UAMSWeb\Aether\PageBuilder\BlockRegistry;

/**
 * The people blocks and the `people` Bard set, as the add-on offers them to the page builder (#183).
 *
 * Each entry keeps the display, icon and group it had in the host's own fieldsets, so the picker lists the
 * same entries once the host stops declaring them.
 *
 * @command  vendor/bin/pest tests/Integration/PageBuilderRegistrationTest.php
 */
it('registers the people blocks and the people set with the page builder', function (): void {
    $registry = app(BlockRegistry::class);

    expect($registry->handles(BlockRegistry::BLOCK))->toBe(['uamsweb_block_people', 'uamsweb_block_fad_providers'])
        ->and($registry->handles(BlockRegistry::SET))->toBe(['people']);
});

it('lists each entry under its own group with the display it had in the host', function (): void {
    $registry = app(BlockRegistry::class);
    $blocks = $registry->grouped(BlockRegistry::BLOCK);
    $sets = $registry->grouped(BlockRegistry::SET);

    expect(data_get($blocks, 'interactive.sets.uamsweb_block_people'))->toBe([
        'display' => 'People',
        'instructions' => 'List of people',
        'icon' => 'user-multiple',
        'fields' => [['import' => 'aether-people::uamsweb_block_people']],
    ])
        ->and(data_get($blocks, 'uams_health.sets.uamsweb_block_fad_providers'))->toBe([
            'display' => 'Providers',
            'instructions' => 'Filtered list of providers',
            'icon' => 'user-avatar',
            'fields' => [['import' => 'aether-people::uamsweb_block_fad_providers']],
        ])
        ->and(data_get($sets, 'interactive.sets.people'))->toBe([
            'display' => 'People',
            'icon' => 'user-multiple',
            'fields' => [['import' => 'aether-people::uamsweb_set_people']],
        ]);
});

it('registers only fieldsets the add-on serves', function (string $fieldset): void {
    expect(Fieldset::find($fieldset))->not->toBeNull();
})->with([
    'the people block' => ['aether-people::uamsweb_block_people'],
    'the providers block' => ['aether-people::uamsweb_block_fad_providers'],
    'the people set' => ['aether-people::uamsweb_set_people'],
]);

it('lists the providers block by its order within the group', function (): void {
    $registry = app(BlockRegistry::class);

    // Neighbors one step either side of the providers block, named so that a tie on order sorts them the other way
    $registry->registerBlock('zz_before_providers', 'aether-people::uamsweb_block_people', ['display' => 'Zzz Before', 'group' => 'uams_health', 'order' => 39]);
    $registry->registerBlock('zz_after_providers', 'aether-people::uamsweb_block_people', ['display' => 'Aaa After', 'group' => 'uams_health', 'order' => 41]);

    $sets = data_get($registry->grouped(BlockRegistry::BLOCK), 'uams_health.sets', []);

    expect(is_array($sets) ? array_keys($sets) : [])
        ->toBe(['zz_before_providers', 'uamsweb_block_fad_providers', 'zz_after_providers']);
});
