<?php

declare(strict_types=1);

use Statamic\Facades\Fieldset;
use Statamic\Statamic;
use UAMSWeb\Aether\PageBuilder\BlockRegistry;
use UAMSWeb\Aether\People\Actions\MergePeople;
use UAMSWeb\Aether\People\Fieldtypes\Isco_08;
use UAMSWeb\Aether\People\Fieldtypes\PersonName;
use UAMSWeb\Aether\People\Fieldtypes\PersonNameDisplayFormat;
use UAMSWeb\Aether\People\Fieldtypes\RoleTitle;
use UAMSWeb\Aether\People\Fieldtypes\TextPhoneticPair;

/**
 * The people blocks and the `people` Bard set, as the add-on offers them to the page builder (#183).
 *
 * Each entry keeps the display, icon and group it had in the host's own fieldsets, so the picker lists the
 * same entries once the host stops declaring them.
 *
 * @command  vendor/bin/pest tests/Integration/Boot/PageBuilderRegistrationTest.php
 */
it('registers the people blocks and the people set with the page builder', function (): void {
    $registry = app(BlockRegistry::class);

    expect($registry->handles(BlockRegistry::BLOCK))->toBe(['uamsweb_block_people'])
        ->and($registry->handles(BlockRegistry::SET))->toBe(['people']);
});

it('lists each entry under its own group with the display it had in the host', function (): void {
    $registry = app(BlockRegistry::class);
    $blocks = $registry->grouped(BlockRegistry::BLOCK);
    $sets = $registry->grouped(BlockRegistry::SET);

    expect(data_get($blocks, 'interactive.sets.uamsweb_block_people'))->toBe([
        'display' => 'People',
        'instructions' => 'List of people',
        'icon' => 'users',
        'fields' => [['import' => 'aether-people::uamsweb_block_people']],
    ])
        ->and(data_get($sets, 'interactive.sets.people'))->toBe([
            'display' => 'People',
            'icon' => 'users',
            'fields' => [['import' => 'aether-people::uamsweb_set_people']],
        ]);
});

it('registers only fieldsets the add-on serves', function (string $fieldset): void {
    expect(Fieldset::find($fieldset))->not->toBeNull();
})->with([
    'the people block' => ['aether-people::uamsweb_block_people'],
    'the people set' => ['aether-people::uamsweb_set_people'],
]);

it('registers only icons that Statamic has', function (): void {
    $registry = app(BlockRegistry::class);
    $icons = [];

    foreach ([BlockRegistry::BLOCK, BlockRegistry::SET] as $kind) {
        $entries = data_get($registry->grouped($kind), 'interactive.sets');

        foreach (is_array($entries) ? $entries : [] as $entry) {
            $icons[] = is_array($entry) ? ($entry['icon'] ?? null) : null;
        }
    }

    $icons[] = (new MergePeople)->icon;

    foreach ([Isco_08::class, PersonName::class, PersonNameDisplayFormat::class, RoleTitle::class, TextPhoneticPair::class] as $fieldtype) {
        $icons[] = (new $fieldtype)->icon();
    }

    $directory = dirname((string) new ReflectionClass(Statamic::class)->getFileName(), 2).'/resources/svg/icons';
    $missing = array_values(array_filter($icons, fn ($icon): bool => ! is_string($icon) || ! is_file("{$directory}/{$icon}.svg")));

    expect($icons)->not->toBeEmpty()
        ->and($missing)->toBe([]);
});
