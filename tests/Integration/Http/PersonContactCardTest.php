<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\View;
use Statamic\Entries\Collection as EntryCollection;
use Statamic\Entries\Entry;
use Statamic\Facades\Collection;
use Statamic\Fields\Blueprint;
use Statamic\StaticCaching\Middleware\Cache;
use UAMSWeb\Aether\People\Entries\PersonEntry;
use UAMSWeb\Aether\People\Http\Controllers\PersonContactCardController;
use UAMSWeb\Aether\People\Support\PersonContactCard;

covers(PersonContactCard::class, PersonContactCardController::class);

beforeEach(function (): void {
    isolateStacheAndBlueprintsIn('person-contact-card');
    foreach (['people', 'organizations'] as $handle) {
        $collection = mustBe(EntryCollection::class, Collection::make($handle), 'the collection');
        $collection->routes('/'.$handle.'/{slug}');
        $collection->save();
    }
});

/** @param array<string, mixed> $fields */
function contactCardEntry(array $fields = [], string $collection = 'people'): Entry
{
    $entry = $collection === 'people' ? new PersonEntry : new Entry;
    $entry->collection($collection);
    $entry->id($collection.'-example');
    $entry->slug('alex-rivera');
    $entry->published(true);
    $entry->data($fields + ['title' => 'Alex Rivera']);
    $entry->saveQuietly();

    return $entry;
}

it('downloads the file at the link rendered on a public profile', function (): void {
    $person = contactCardEntry([
        'email' => 'alex@example.test', 'telephone' => '+1-501-555-0100',
        'telephone_mobile' => '+1-501-555-0101', 'fax' => '+1-501-555-0102',
        'location' => "Room 1, East; North\\South\nWing",
        'job_title' => 'Coordinator', 'private_notes' => 'Confidential',
    ]);
    $url = '/people/contact-cards/people-example.vcf';
    $link = View::make('people.components._contact_card', ['id' => $person->id(), 'url' => $person->url()])->render();
    expect($link)->toContain('href="'.url($url).'"');
    $suppressed = View::make('people.components._contact_card', ['id' => $person->id(), 'url' => null])->render();
    expect(trim($suppressed))->toBe('');
    $response = $this->get($url)->assertOk()
        ->assertHeader('Content-Disposition', 'attachment; filename="alex-rivera.vcf"')
        ->assertHeader('Content-Type', 'text/vcard; charset=UTF-8');
    expect($response->headers->hasCacheControlDirective('no-store'))->toBeTrue();
    $router = app(Router::class);
    $route = $router->getRoutes()->match(Request::create($url));
    expect($router->gatherRouteMiddleware($route))->not->toContain(Cache::class);
    $card = $response->getContent();
    expect($card)->toStartWith("BEGIN:VCARD\r\nVERSION:3.0\r\n")->toEndWith("END:VCARD\r\n")
        ->toContain(
            'FN:Alex Rivera',
            'EMAIL;TYPE=INTERNET,WORK:alex@example.test',
            'TEL;TYPE=WORK,VOICE:+1-501-555-0100',
            'TEL;TYPE=CELL:+1-501-555-0101',
            'TEL;TYPE=WORK,FAX:+1-501-555-0102',
            'TITLE:Coordinator',
            'ADR;TYPE=WORK:;;Room 1\, East\; North\\\\South\nWing;;;;',
            'URL:'.url('/people/alex-rivera')
        )
        ->not->toContain('Confidential');
    $person->slug('alex-morgan');
    $person->set('email', 'morgan@example.test');
    $person->saveQuietly();
    $this->get($url)->assertOk()->assertSee('morgan@example.test')->assertSee('/people/alex-morgan')->assertDontSee('alex@example.test');
    $person->published(false);
    $person->saveQuietly();
    $this->get($url)->assertNotFound();
});

it('denies downloads for people without a public profile', function (string $field, mixed $value): void {
    contactCardEntry([$field => $value]);
    $this->get('/people/contact-cards/people-example.vcf')->assertNotFound();
})->with([
    'private' => ['status_and_visibility', 'private'],
    'pending' => ['status_and_visibility', 'pending'],
    'password' => ['password_protected', true],
    'protected' => ['protect', 'logged_in'],
    'suppressed' => ['profile_page_query', false],
]);

it('rejects missing entries, other collections and site-wide protection', function (): void {
    contactCardEntry(collection: 'organizations');
    $this->get('/people/contact-cards/organizations-example.vcf')->assertNotFound();
    $this->get('/people/contact-cards/missing.vcf')->assertNotFound();
    contactCardEntry();
    config(['statamic.protect.default' => 'logged_in']);
    $this->get('/people/contact-cards/people-example.vcf')->assertNotFound();
});

it('folds long Unicode fields without splitting characters or introducing properties', function (): void {
    $name = str_repeat('Zoë李', 27);
    contactCardEntry(['title' => $name, 'location' => "Office\r\nTEL:123"]);
    $response = $this->get('/people/contact-cards/people-example.vcf')->assertOk();
    $card = (string) $response->getContent();
    foreach (explode("\r\n", $card) as $line) {
        expect(strlen($line))->toBeLessThanOrEqual(75)->and(mb_check_encoding($line, 'UTF-8'))->toBeTrue();
    }
    expect(str_replace("\r\n ", '', $card))->toContain('FN:'.$name, 'N:'.$name.';;;;', 'Office\nTEL:123')
        ->not->toContain("\r\nTEL:", 'EMAIL', 'TITLE:', 'ORG:');
});

it('uses the displayed name and credentials and omits hidden employment details', function (): void {
    contactCardEntry(['title' => 'Research Office'], 'organizations');
    Collection::computed('people', 'display_name_full', fn (): array => ['text' => 'Alex Rivera']);
    Collection::computed('people', 'display_name_full_with_credentials', fn (): array => ['text' => 'Alex Rivera, PhD']);
    $person = contactCardEntry([
        'person_name' => ['first_name' => ['text' => 'Alex'], 'last_name' => ['text' => 'Rivera']],
        'job_title' => [
            ['type' => 'office', 'title' => ['value' => 'Research Director'], 'department' => 'organizations-example'],
            ['type' => 'office', 'enabled' => false, 'title' => 'Retired Director'],
        ],
    ]);
    $url = '/people/contact-cards/people-example.vcf';
    $this->get($url)->assertOk()->assertSee('FN:Alex Rivera\, PhD')->assertSee('N:Rivera;Alex;;;PhD')
        ->assertSee('TITLE:Research Director')->assertSee('ORG:Research Office')->assertDontSee('Retired Director');
    $person->set('person_name', ['first_name' => ['text' => 'Undisclosed'], 'last_name' => ['text' => 'Rivera']]);
    $person->saveQuietly();
    contactCardEntry(['title' => 'Internal Office', 'status_and_visibility' => 'private'], 'organizations');
    $this->get($url)->assertOk()->assertSee('N:Alex Rivera;;;;PhD')->assertDontSee('Undisclosed')->assertDontSee('ORG:');
});

it('exports titles and departments from the directory role field types', function (): void {
    $blueprint = mustBe(Blueprint::class, Statamic\Facades\Blueprint::makeFromFields([
        'job_title' => [
            'type' => 'replicator',
            'sets' => ['roles' => ['sets' => ['office' => ['fields' => [
                ['handle' => 'title', 'field' => ['type' => 'role_title']],
                ['handle' => 'department', 'field' => ['type' => 'entries', 'collections' => ['organizations'], 'max_items' => 1]],
            ]]]]],
        ],
    ]), 'the contact card test blueprint');
    $blueprint->setHandle('person');
    $blueprint->setNamespace('collections.people');
    $blueprint->save();
    contactCardEntry(['title' => 'Research Office'], 'organizations');
    contactCardEntry(['blueprint' => 'person', 'job_title' => [[
        'type' => 'office', 'title' => ['mode' => 'unstructured', 'value' => 'Research Director'],
        'department' => 'organizations-example',
    ]]]);
    $this->get('/people/contact-cards/people-example.vcf')->assertOk()->assertSee('TITLE:Research Director')->assertSee('ORG:Research Office');
});
