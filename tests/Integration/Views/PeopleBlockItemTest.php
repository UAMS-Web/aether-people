<?php

declare(strict_types=1);

use Illuminate\Support\Facades\View;

/**
 * What the People block shows for one person at each visibility level (UAMS-Web/aether-people#468): the
 * heading links to a profile page only at Full, and below Full the item is the name and title as plain text.
 *
 * @command vendor/bin/pest tests/Integration/Views/PeopleBlockItemTest.php
 */

/**
 * The block item for a person at the given level, as the augmented select hands it to the view.
 *
 * @param  array<string, mixed>  $block  The block settings
 */
function peopleBlockItem(?string $level, array $block = ['entry_link_query' => true, 'entry_link_url' => 'default', 'entry_link_target' => false]): string
{
    return View::file(dirname(__DIR__, 3).'/resources/views/page_builder/_uamsweb_block_people_item.antlers.html', [
        'title' => 'Nyota Uhura',
        'url' => '/people/uhura',
        'visibility_level' => $level === null ? null : ['value' => $level, 'label' => ucfirst($level)],
        'job_title' => 'Officer',
        'email' => 'uhura@example.test',
        'uams_email' => 'uhura@uams.example.test',
        'telephone' => '501-555-0100',
        'display_detail' => [['key' => 'position'], ['key' => 'email'], ['key' => 'telephone']],
        'block' => $block,
    ])->render();
}

it('links the heading and shows every chosen detail at Full', function (?string $level): void {
    $html = peopleBlockItem($level);

    expect($html)->toContain('href="/people/uhura"', 'Officer', 'uhura@example.test', '501-555-0100')
        ->not->toContain('uhura@uams.example.test');
})->with([
    'full' => ['full'],
    'no stored level' => [null],
]);

it('shows only the name and title, unlinked, at Listed', function (): void {
    $html = peopleBlockItem('listed');

    expect($html)->toContain('Uhura', 'Officer')
        ->not->toContain('href=')
        ->not->toContain('uhura@example.test')
        ->not->toContain('501-555-0100');
});

it('leaves the heading unlinked at Full when the block links no profiles', function (): void {
    $html = peopleBlockItem('full', ['entry_link_query' => false, 'entry_link_url' => 'default', 'entry_link_target' => false]);

    expect($html)->toContain('Uhura')->not->toContain('href="/people/uhura"');
});
