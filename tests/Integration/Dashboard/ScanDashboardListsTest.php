<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\PendingCommand;
use PHPUnit\Framework\Assert;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry;
use UAMSWeb\Aether\People\Commands\ScanDashboardLists;
use UAMSWeb\Aether\People\Dashboard\DashboardScans;
use UAMSWeb\Aether\People\ServiceProvider;

covers(ScanDashboardLists::class, DashboardScans::class, ServiceProvider::class);

/**
 * The scan behind the two people dashboard widgets (UAMS-Web/aether-people#543): the command that makes the saved
 * results, and the schedule that runs it. The widgets' own tests cover what they show.
 *
 * @command  vendor/bin/pest tests/Integration/Dashboard/ScanDashboardListsTest.php
 */

/**
 * Persist a person entry, bypassing save listeners.
 *
 * @param  array<string, mixed>  $data
 */
function scanDashboardPerson(string $id, string $slug, array $data): void
{
    /** @var Statamic\Entries\Entry $entry */
    $entry = Entry::make();
    $entry->collection('people');
    $entry->id($id);
    $entry->slug($slug);
    $entry->published(true);
    $entry->data($data);
    $entry->saveQuietly();
}

/**
 * The scheduled events that run the scan, from a scheduler built afresh.
 *
 * @return list<Event>
 */
function scanDashboardEvents(): array
{
    app()->forgetInstance(Schedule::class);

    return array_values(array_filter(
        app(Schedule::class)->events(),
        static fn (Event $event): bool => str_contains((string) $event->command, 'people:scan-dashboard-lists'),
    ));
}

beforeEach(function (): void {
    isolateStacheAndBlueprintsIn('scan-dashboard-lists');

    Cache::flush();

    $collection = CollectionFacade::make('people');
    $collection->title('People');
    $collection->routes('/people/{slug}');
    $collection->save();
});

it('saves both results and says how many it found', function (): void {
    scanDashboardPerson('a', 'jane-smith', ['person_name' => ['first_name' => ['text' => 'Jane'], 'last_name' => ['text' => 'Smith']], 'npi' => '1234567890']);
    scanDashboardPerson('b', 'jane-smith-2', ['person_name' => ['first_name' => ['text' => 'Jane'], 'last_name' => ['text' => 'Smith']], 'npi' => '1234567890']);
    scanDashboardPerson('c', 'nyota', ['gender' => 'Other', 'workday_gender' => 'Female', 'workday_gender_review' => true]);

    mustBe(PendingCommand::class, $this->artisan('people:scan-dashboard-lists'), 'the command')
        ->expectsOutput('Duplicate people: 1 cluster(s) saved.')
        ->expectsOutput('Gender overrides to review: 1 person(s) saved.')
        ->assertSuccessful();

    $scans = app(DashboardScans::class);

    expect($scans->duplicates())->toMatchArray(['items' => [['confidence' => 'high', 'signals' => ['identifier', 'name', 'slug'], 'ids' => ['a', 'b'], 'notes' => []]]])
        ->and($scans->genderOverrides())->toMatchArray(['items' => [['id' => 'c', 'title' => 'nyota']]]);
});

it('holds nothing before the first scan, and ignores a stored value that is not a result', function (): void {
    $scans = app(DashboardScans::class);

    expect($scans->duplicates())->toBeNull()
        ->and($scans->genderOverrides())->toBeNull();

    Cache::forever('aether-people.dashboard-scan.duplicates', 'not a result');
    Cache::forever('aether-people.dashboard-scan.gender-overrides', ['scanned_at' => 7, 'items' => []]);

    expect($scans->duplicates())->toBeNull()
        ->and($scans->genderOverrides())->toBeNull();
});

it('keeps a result with the time it was made and replaces it on the next scan', function (): void {
    scanDashboardPerson('c', 'nyota', ['gender' => 'Other', 'workday_gender' => 'Female', 'workday_gender_review' => true]);

    $this->travelTo(now()->setDate(2026, 12, 30)->setTime(9, 0));
    $first = app(DashboardScans::class);
    $first->scanGenderOverrides();

    $firstTime = $first->genderOverrides()['scanned_at'] ?? null;

    $this->travel(1)->hours();
    scanDashboardPerson('d', 'leonard', ['gender' => 'Other', 'workday_gender' => 'Male', 'workday_gender_review' => true]);
    $first->scanGenderOverrides();
    $second = $first->genderOverrides();

    expect($firstTime)->toBe('2026-12-30T09:00:00+00:00')
        ->and($second['scanned_at'] ?? null)->toBe('2026-12-30T10:00:00+00:00')
        ->and(array_column($second['items'] ?? [], 'id'))->toBe(['d', 'c']);
});

it('schedules the command hourly, without overlap, and takes the time from the config', function (): void {
    $events = scanDashboardEvents();

    expect($events)->toHaveCount(1)
        ->and($events[0]->expression)->toBe('0 * * * *')
        ->and($events[0]->withoutOverlapping)->toBeTrue();

    config(['aether-people.dashboard_scans.cron' => '*/15 * * * *']);

    expect(scanDashboardEvents()[0]->expression)->toBe('*/15 * * * *');

    config(['aether-people.dashboard_scans.cron' => '']);

    expect(scanDashboardEvents()[0]->expression)->toBe('0 * * * *');
});

it('does not schedule the command when the config turns the schedule off', function (mixed $value): void {
    config(['aether-people.dashboard_scans.schedule' => $value]);

    expect(scanDashboardEvents())->toBe([]);
})->with([
    'false' => [false],
    'zero' => [0],
]);

it('schedules the command when the setting is absent, because the schedule is on by default', function (): void {
    $config = config('aether-people');
    Assert::assertIsArray($config);
    Assert::assertIsArray($config['dashboard_scans']);
    unset($config['dashboard_scans']['schedule']);
    config(['aether-people' => $config]);

    expect(scanDashboardEvents())->toHaveCount(1);
});

it('names a person by title, then slug, then id, and by nothing when it has none', function (): void {
    $person = static function (?string $id, ?string $slug, array $data): Statamic\Entries\Entry {
        /** @var Statamic\Entries\Entry $entry */
        $entry = Entry::make();
        $entry->collection('people');

        if ($id !== null) {
            $entry->id($id);
        }

        if ($slug !== null) {
            $entry->slug($slug);
        }

        $entry->data($data);

        return $entry;
    };

    expect(DashboardScans::displayTitle($person('e1', 'ana-rivera', ['title' => 'Ana Rivera'])))->toBe('Ana Rivera')
        ->and(DashboardScans::displayTitle($person('e2', 'ana-rivera', ['title' => ''])))->toBe('ana-rivera')
        ->and(DashboardScans::displayTitle($person('e3', '', [])))->toBe('e3')
        ->and(DashboardScans::displayTitle($person(null, null, [])))->toBe('');
});

it('ignores a saved duplicate result made under earlier rules', function (): void {
    $scans = app(DashboardScans::class);
    $scans->scanDuplicates();

    expect($scans->duplicates())->not->toBeNull();

    $saved = Cache::get('aether-people.dashboard-scan.duplicates');
    Assert::assertIsArray($saved);

    // The number is pinned here, so a change to it is a deliberate edit of this test too
    expect($saved['rules'] ?? null)->toBe(2);

    foreach ([1, null] as $rules) {
        Cache::forever('aether-people.dashboard-scan.duplicates', [...$saved, 'rules' => $rules]);

        expect($scans->duplicates())->toBeNull();
    }

    unset($saved['rules']);
    Cache::forever('aether-people.dashboard-scan.duplicates', $saved);

    expect($scans->duplicates())->toBeNull();
});
