<?php

declare(strict_types=1);

use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Statamic\Contracts\Globals\GlobalSet as GlobalSetContract;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Facades\GlobalSet;
use Statamic\Facades\Site;
use Statamic\Globals\Variables;
use Statamic\Sites\Site as SiteObject;
use UAMSWeb\Aether\People\Organizations\DepartmentHubResolver;

uses(MockeryPHPUnitIntegration::class);

/**
 * Coverage for the site to `organizations` bridge: the {@see DepartmentHubResolver} that reads the
 * per-site `department_organization` value from the host's `uams_multisite_settings` global, and the
 * `schema_subject` population audit.
 *
 * The cases are hermetic (Mockery over the global and the sites), so they run without any host content.
 */

/**
 * Mock the multisite global so `->in($handle)` returns a Variables mock whose
 * `department_organization` / `schema_subject` reads match the given per-site data.
 *
 * @param  array<string, array{department_organization?: mixed, schema_subject?: mixed}>  $sites
 */
function mockMultisiteGlobal(array $sites): void
{
    $set = Mockery::mock(GlobalSetContract::class);

    foreach ($sites as $handle => $data) {
        $variables = Mockery::mock(Variables::class);
        $variables->shouldReceive('get')->with('department_organization')->andReturn($data['department_organization'] ?? null);
        $variables->shouldReceive('get')->with('schema_subject')->andReturn($data['schema_subject'] ?? null);
        $set->shouldReceive('in')->with($handle)->andReturn($variables);
    }

    GlobalSet::shouldReceive('find')->with('uams_multisite_settings')->andReturn($set);
}

/** Build a Site mock exposing the given handle. */
function mockSite(string $handle): SiteObject
{
    $site = Mockery::mock(SiteObject::class);
    $site->shouldReceive('handle')->andReturn($handle);

    return mustBe(SiteObject::class, $site, 'the mocked site');
}

// -----------------------------------------------------------------------------
// Resolver: organizationId / organization / isHubSite
// -----------------------------------------------------------------------------

it('resolves a hub site to its stored organization id', function (): void {
    mockMultisiteGlobal([
        'medicine_anesthesiology' => ['department_organization' => ['org-anesthesiology']],
    ]);

    expect((new DepartmentHubResolver)->organizationId('medicine_anesthesiology'))
        ->toBe('org-anesthesiology');
});

it('returns null for a site with no department_organization (missing-link fallback)', function (): void {
    mockMultisiteGlobal([
        'plain_site' => ['department_organization' => []],
    ]);

    $resolver = new DepartmentHubResolver;
    expect($resolver->organizationId('plain_site'))->toBeNull();
    expect($resolver->isHubSite('plain_site'))->toBeFalse();
});

it('returns null when the multisite global set is missing', function (): void {
    GlobalSet::shouldReceive('find')->with('uams_multisite_settings')->andReturnNull();

    expect((new DepartmentHubResolver)->organizationId('medicine_anesthesiology'))->toBeNull();
});

it('resolves the organizations entry for a hub site', function (): void {
    mockMultisiteGlobal([
        'medicine_anesthesiology' => ['department_organization' => ['org-anesthesiology']],
    ]);

    $entry = Mockery::mock(Entry::class);
    $entry->shouldReceive('collectionHandle')->andReturn('organizations');
    EntryFacade::shouldReceive('find')->with('org-anesthesiology')->andReturn($entry);

    $resolver = new DepartmentHubResolver;
    expect($resolver->organization('medicine_anesthesiology'))->toBe($entry);
    expect($resolver->isHubSite('medicine_anesthesiology'))->toBeTrue();
});

it('returns null when the stored id points at a non-organizations entry', function (): void {
    mockMultisiteGlobal([
        'medicine_anesthesiology' => ['department_organization' => ['some-page']],
    ]);

    $entry = Mockery::mock(Entry::class);
    $entry->shouldReceive('collectionHandle')->andReturn('pages');
    EntryFacade::shouldReceive('find')->with('some-page')->andReturn($entry);

    expect((new DepartmentHubResolver)->organization('medicine_anesthesiology'))->toBeNull();
});

it('returns null when the stored organization id no longer resolves', function (): void {
    mockMultisiteGlobal([
        'medicine_anesthesiology' => ['department_organization' => ['org-deleted']],
    ]);

    EntryFacade::shouldReceive('find')->with('org-deleted')->andReturnNull();

    expect((new DepartmentHubResolver)->organization('medicine_anesthesiology'))->toBeNull();
});

// -----------------------------------------------------------------------------
// Resolver: schema_subject audit
// -----------------------------------------------------------------------------

it('flags only hub sites missing a schema_subject', function (): void {
    mockMultisiteGlobal([
        // Hub, schema-complete — not flagged.
        'complete_hub' => ['department_organization' => ['org-a'], 'schema_subject' => ['schema-a']],
        // Hub, no schema_subject — flagged.
        'broken_hub' => ['department_organization' => ['org-b'], 'schema_subject' => []],
        // Not a hub — not audited even though schema_subject is empty.
        'plain_site' => ['department_organization' => [], 'schema_subject' => []],
    ]);

    Site::shouldReceive('all')->andReturn(collect([
        mockSite('complete_hub'),
        mockSite('broken_hub'),
        mockSite('plain_site'),
    ]));

    expect((new DepartmentHubResolver)->hubSitesMissingSchemaSubject())->toBe(['broken_hub']);
});

// -----------------------------------------------------------------------------
// Resolver: stored-value unwrapping and defensive paths (#1087)
// -----------------------------------------------------------------------------

it('unwraps a stored department_organization value to its single id', function (mixed $stored, ?string $expected): void {
    mockMultisiteGlobal(['the_site' => ['department_organization' => $stored]]);

    $resolver = new DepartmentHubResolver;

    expect($resolver->organizationId('the_site'))->toBe($expected)
        ->and($resolver->isHubSite('the_site'))->toBe($expected !== null);
})->with([
    'one-element array' => [['org-a'], 'org-a'],
    'first of several' => [['org-a', 'org-b'], 'org-a'],
    'integer in an array' => [[42], '42'],
    'bare string' => ['org-a', 'org-a'],
    'bare integer' => [7, '7'],
    'null' => [null, null],
    'empty string' => ['', null],
    'false' => [false, null],
    'empty array' => [[], null],
    'empty string in an array' => [[''], null],
    'false in an array' => [[false], null],
    'null in an array' => [[null], null],
    'nested array' => [[['org-a']], null],
]);

it('returns null when the site has no multisite-settings localization', function (): void {
    $set = Mockery::mock(GlobalSetContract::class);
    $set->shouldReceive('in')->with('orphan_site')->andReturnNull();
    GlobalSet::shouldReceive('find')->with('uams_multisite_settings')->andReturn($set);

    expect((new DepartmentHubResolver)->organizationId('orphan_site'))->toBeNull();
});

it('looks no entry up for a site that is not a hub', function (): void {
    mockMultisiteGlobal(['plain_site' => ['department_organization' => []]]);
    EntryFacade::shouldReceive('find')->never();

    expect((new DepartmentHubResolver)->organization('plain_site'))->toBeNull();
});

it('flags every broken hub in site order, past sites the audit skips', function (): void {
    // Each skipped shape comes before a flagged hub, so none may end the walk.
    $set = Mockery::mock(GlobalSetContract::class);
    $set->shouldReceive('in')->with('no_localization')->andReturnNull();

    foreach ([
        'first_broken' => ['org-a', []],
        'plain_site' => [[], []],
        'complete_hub' => [['org-c'], ['schema-c']],
        'second_broken' => [['org-b'], ['']],
    ] as $handle => [$organization, $subject]) {
        $variables = Mockery::mock(Variables::class);
        $variables->shouldReceive('get')->with('department_organization')->andReturn($organization);
        $variables->shouldReceive('get')->with('schema_subject')->andReturn($subject);
        $set->shouldReceive('in')->with($handle)->andReturn($variables);
    }

    GlobalSet::shouldReceive('find')->with('uams_multisite_settings')->andReturn($set);

    $nullHandle = Mockery::mock(SiteObject::class);
    $nullHandle->shouldReceive('handle')->andReturnNull();

    Site::shouldReceive('all')->andReturn(collect([
        new stdClass,
        mockSite(''),
        $nullHandle,
        mockSite('no_localization'),
        mockSite('first_broken'),
        mockSite('plain_site'),
        mockSite('complete_hub'),
        mockSite('second_broken'),
    ]));

    expect((new DepartmentHubResolver)->hubSitesMissingSchemaSubject())->toBe(['first_broken', 'second_broken']);
});

it('audits nothing when the multisite global set is missing', function (): void {
    GlobalSet::shouldReceive('find')->with('uams_multisite_settings')->andReturnNull();
    Site::shouldReceive('all')->never();

    expect((new DepartmentHubResolver)->hubSitesMissingSchemaSubject())->toBe([]);
});

it('audits nothing, without a warning, when the site list is not iterable', function (): void {
    $set = Mockery::mock(GlobalSetContract::class);
    $set->shouldNotReceive('in');
    GlobalSet::shouldReceive('find')->with('uams_multisite_settings')->andReturn($set);
    Site::shouldReceive('all')->andReturnNull();

    expect((new DepartmentHubResolver)->hubSitesMissingSchemaSubject())->toBe([]);
});
