<?php

declare(strict_types=1);

use Illuminate\Support\Facades\View;
use Statamic\Fields\LabeledValue;
use UAMSWeb\Aether\People\Tests\Fixtures\HostStandIns\FormatPhoneStandIn;
use UAMSWeb\Aether\People\Tests\Fixtures\HostStandIns\SanitizeUrlStandIn;

/**
 * What the People block shows for one person at each visibility level (UAMS-Web/aether-people#468): the
 * heading links to a profile page only at Full, and below Full the item is the name and title as plain text.
 *
 * @command vendor/bin/pest tests/Integration/Views/PeopleBlockItemTest.php
 */
beforeEach(function (): void {
    // Stand in for the host's modifier, which the item's links go through
    app('statamic.modifiers')->put('sanitize_url', SanitizeUrlStandIn::class);
});

/**
 * The block item for a person at the given level, as the augmented select hands it to the view.
 *
 * @param  array<string, mixed>  $block  The block settings
 * @param  mixed  $emailPublic  The answer to showing the contact email
 */
function peopleBlockItem(?string $level, array $block = ['entry_link_query' => true, 'entry_link_url' => 'default', 'entry_link_target' => false], mixed $emailPublic = null): string
{
    return View::file(dirname(__DIR__, 3).'/resources/views/page_builder/_uamsweb_block_people_item.antlers.html', [
        'title' => 'Nyota Uhura',
        'url' => '/people/uhura',
        'visibility_level' => $level === null ? null : ['value' => $level, 'label' => ucfirst($level)],
        'job_title' => 'Officer',
        'email' => 'uhura@example.test',
        'email_public_query' => $emailPublic,
        'uams_email' => 'uhura@uams.example.test',
        'telephone' => '501-555-0100',
        'display_detail' => [['key' => 'position'], ['key' => 'email'], ['key' => 'telephone']],
        'block' => $block,
    ])->render();
}

it('links the heading and shows every chosen detail at Full', function (?string $level): void {
    $html = peopleBlockItem($level, emailPublic: new LabeledValue(true, 'Yes'));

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

it('adds only the contact email at Listed once it was made public', function (): void {
    $html = peopleBlockItem('listed', emailPublic: new LabeledValue(true, 'Yes'));

    expect($html)->toContain('Uhura', 'Officer', 'href="mailto:uhura@example.test"')
        ->not->toContain('href="/people/uhura"')
        ->not->toContain('501-555-0100');
});

it('shows no contact email in a block below Listed, whatever the answer', function (string $level): void {
    expect(peopleBlockItem($level, emailPublic: new LabeledValue(true, 'Yes')))->not->toContain('uhura@example.test');
})->with(['references', 'withheld']);

it('leaves the contact email out of a block without a yes', function (mixed $answer): void {
    $html = peopleBlockItem('full', emailPublic: $answer);

    // The other details still show, so the email alone is held back
    expect($html)->toContain('501-555-0100')->not->toContain('uhura@example.test');
})->with([
    'answered no' => [new LabeledValue(false, 'No')],
    'augmented with no answer' => [new LabeledValue(null, null)],
    'never stored' => [null],
]);

it('leaves the heading unlinked at Full when the block links no profiles', function (): void {
    $html = peopleBlockItem('full', ['entry_link_query' => false, 'entry_link_url' => 'default', 'entry_link_target' => false]);

    expect($html)->toContain('Uhura')->not->toContain('href="/people/uhura"');
});

it('passes a chosen profile address through the link modifier', function (): void {
    $html = View::file(dirname(__DIR__, 3).'/resources/views/page_builder/_uamsweb_block_people_item.antlers.html', [
        'title' => 'Nyota Uhura',
        'visibility_level' => ['value' => 'full', 'label' => 'Full'],
        'clinical_profile_url' => 'example:profile',
        'display_detail' => [['key' => 'website']],
        'block' => ['entry_link_query' => true, 'entry_link_url' => 'clinical_profile', 'entry_link_target' => false],
    ])->render();

    // Expect the modifier's placeholder in the heading and the website line
    expect($html)->toContain('href="#"')->not->toContain('example:profile');
});

it('prints the typed details as text, escaped once', function (bool $linked): void {
    // Render a person whose plain text fields hold typed markup and an entity
    $html = View::file(dirname(__DIR__, 3).'/resources/views/page_builder/_uamsweb_block_people_item.antlers.html', [
        'title' => 'Nyota<b>x</b>&amp;',
        'url' => '/people/uhura',
        'visibility_level' => ['value' => 'full', 'label' => 'Full'],
        'location' => 'Bridge<b>x</b>',
        'bio_short' => 'Officer<b>x</b>',
        'clinical_profile_url' => 'https://example.test/uhura',
        'clinical_profile_link_text' => 'Profile "one"',
        'display_detail' => [['key' => 'location'], ['key' => 'freehtml'], ['key' => 'website']],
        'block' => ['entry_link_query' => $linked, 'entry_link_url' => 'default', 'entry_link_target' => false],
    ])->render();

    // Expect each value as typed, with no tag of its own and the quotes printed as typed
    expect($html)->toContain('Nyota&lt;b&gt;x&lt;/b&gt;&amp;')
        ->toContain('Bridge&lt;b&gt;x&lt;/b&gt;')
        ->toContain('Officer&lt;b&gt;x&lt;/b&gt;')
        ->toContain('aria-label="Profile &quot;one&quot;, ')
        ->not->toContain('<b>')
        ->not->toContain('&amp;amp;');
})->with([
    'a linked heading' => [true],
    'an unlinked heading' => [false],
]);

it('prints the telephone lines of an institutional profile as text', function (): void {
    // Serve the host's partials and its telephone modifier
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');
    app('statamic.modifiers')->put('format_phone', FormatPhoneStandIn::class);

    $html = View::file(dirname(__DIR__, 3).'/resources/views/people/institutional/_profile.antlers.html', [
        'title' => 'Nyota Uhura',
        'telephone' => 'Office<b>x</b>',
        'telephone_mobile' => 'Mobile<b>x</b>',
        'fax' => 'Fax<b>x</b>',
    ])->render();

    // Expect each number as typed
    expect($html)->toContain('>Office&lt;b&gt;x&lt;/b&gt;</a>')
        ->toContain('>Mobile&lt;b&gt;x&lt;/b&gt;</a>')
        ->toContain('<dd>Fax&lt;b&gt;x&lt;/b&gt;</dd>')
        ->not->toContain('<b>');
});

it('names the department by its Schema Object, else by its own name (UAMS-Web/aether-people#504)', function (array $department, string $expected): void {
    $html = View::file(dirname(__DIR__, 3).'/resources/views/page_builder/_uamsweb_block_people_item.antlers.html', [
        'title' => 'Leonard McCoy',
        'job_title' => [['title' => 'Chair', 'department' => $department]],
        'display_detail' => [['key' => 'position']],
        'block' => ['entry_link_query' => false],
    ])->render();

    // The last two words are joined with a non-breaking space
    expect(str_replace(["\u{00A0}", '&nbsp;'], ' ', $html))->toContain('Chair</span> &mdash; '.$expected.'</p>');
})->with([
    'a Schema Object' => [['name' => null, 'schema_object' => ['name' => 'Starfleet Medical']], 'Starfleet Medical'],
    'a name of its own' => [['name' => 'Department of Surgery', 'schema_object' => null], 'Department of Surgery'],
]);
