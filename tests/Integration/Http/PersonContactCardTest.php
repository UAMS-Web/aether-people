<?php

declare(strict_types=1);

// cspell:ignore vcard Dont

use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\View;
use Statamic\Contracts\Data\Augmented;
use Statamic\Entries\Collection as EntryCollection;
use Statamic\Entries\Entry;
use Statamic\Facades\Antlers;
use Statamic\Facades\Collection;
use Statamic\Fields\Blueprint;
use Statamic\Fields\Value;
use Statamic\StaticCaching\Middleware\Cache;
use UAMSWeb\Aether\People\Entries\PersonEntry;
use UAMSWeb\Aether\People\Http\Controllers\PersonContactCardController;
use UAMSWeb\Aether\People\Support\PersonContactCard;
use UAMSWeb\Aether\People\Tags\PersonContactCardUrl;

covers(PersonContactCard::class, PersonContactCardController::class, PersonContactCardUrl::class);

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
        'email' => 'alex@example.test', 'email_public_query' => true, 'telephone' => '+1-501-555-0100',
        'telephone_mobile' => '+1-501-555-0101', 'fax' => '+1-501-555-0102',
        'location' => "Room 1, East; North\\South\nWing",
        'job_title' => ' Coordinator ', 'private_notes' => 'Confidential',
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
    expect($route->gatherMiddleware())->toContain('statamic.web');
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

    $unpublished = View::make('people.components._contact_card', ['id' => $person->id(), 'url' => '/people/alex-morgan'])->render();
    expect($unpublished)->not->toContain('Download contact card');
    $this->get($url)->assertNotFound();
});

it('leaves the email out of the card without a yes to showing it', function (array $answer): void {
    /** @var array<string, mixed> $answer */
    contactCardEntry([...$answer, 'email' => 'alex@example.test', 'telephone' => '+1-501-555-0100']);
    $card = $this->get('/people/contact-cards/people-example.vcf')->assertOk()->getContent();

    expect($card)->toContain('TEL;TYPE=WORK,VOICE:+1-501-555-0100')->not->toContain('EMAIL', 'alex@example.test');
})->with([
    'answered no' => [['email_public_query' => false]],
    'not answered' => [[]],
]);

it('never puts the primary UAMS email address on a card (UAMS-Web/aether-people#487)', function (array $public): void {
    /** @var array<string, mixed> $public */
    contactCardEntry([...$public, 'uams_email' => 'alex@uams.example.test']);

    $response = $this->get('/people/contact-cards/people-example.vcf')->assertOk();

    expect($response->getContent())->toContain('FN:Alex Rivera')
        ->not->toContain('alex@uams.example.test');
})->with([
    'with a public address' => [['email' => 'alex@example.test', 'email_public_query' => true]],
    'with no public address' => [[]],
]);

it('hides the link and denies downloads for people without a public profile', function (string $field, mixed $value): void {
    $person = contactCardEntry([$field => $value]);
    $profile = View::make('people.components._contact_card', ['id' => $person->id(), 'url' => '/people/alex-rivera'])->render();
    expect($profile)->not->toContain('Download contact card');
    $this->get('/people/contact-cards/people-example.vcf')->assertNotFound();
})->with([
    'editors only' => ['editors_only', true],
    'password' => ['password_protected', true],
    'protected' => ['protect', 'logged_in'],
    'listed only' => ['visibility_level', 'listed'],
    'references only' => ['visibility_level', 'references'],
    'withheld' => ['visibility_level', 'withheld'],
]);

it('downloads cards with Editors Only off and for entries that never stored it', function (?bool $stored): void {
    $visibility = $stored === null ? [] : ['editors_only' => $stored];
    contactCardEntry([...$visibility, 'title' => ' <b>Alex Rivera</b> ', 'location' => ' ']);
    $response = $this->get('/people/contact-cards/people-example.vcf')->assertOk();
    expect($response->getContent())->toBe(implode("\r\n", [
        'BEGIN:VCARD', 'VERSION:3.0', 'FN:Alex Rivera', 'N:Alex Rivera;;;;',
        'URL:'.url('/people/alex-rivera'), 'END:VCARD', '',
    ]));
})->with([
    'switched off' => [false],
    'not stored' => [null],
]);

it('folds a line only after exactly 75 bytes', function (): void {
    $name = str_repeat('a', 72);
    contactCardEntry(['title' => $name]);
    $response = $this->get('/people/contact-cards/people-example.vcf')->assertOk();
    expect($response->getContent())->toContain('FN:'.$name."\r\nN:".$name.";\r\n ;;;\r\nURL:");
    $person = contactCardEntry(['title' => $name.'a']);
    $person->saveQuietly();

    $response = $this->get('/people/contact-cards/people-example.vcf')->assertOk();
    expect($response->getContent())->toContain('FN:'.$name."\r\n a\r\n");
});

it('rejects missing entries, other collections and site-wide protection', function (): void {
    contactCardEntry(collection: 'organizations');
    $this->get('/people/contact-cards/organizations-example.vcf')->assertNotFound();
    $this->get('/people/contact-cards/missing.vcf')->assertNotFound();
    contactCardEntry();
    config(['statamic.protect.default' => 'logged_in']);

    $link = View::make('people.components._contact_card', ['id' => 'people-example', 'url' => '/people/alex-rivera'])->render();
    expect($link)->not->toContain('Download contact card');
    $this->get('/people/contact-cards/people-example.vcf')->assertNotFound();
});

it('omits a contact card URL when the tag receives no entry ID', function (): void {
    $url = Antlers::parse('{{ person_contact_card_url }}', [], true);
    expect(trim((string) $url))->toBe('');
});

it('folds long Unicode fields without splitting characters or introducing properties', function (): void {
    $name = str_repeat('Zoë李', 27);
    contactCardEntry(['title' => $name, 'location' => "Office\r\nTEL:123\rAnnex"]);
    $response = $this->get('/people/contact-cards/people-example.vcf')->assertOk();
    $card = (string) $response->getContent();
    foreach (explode("\r\n", $card) as $line) {
        expect(strlen($line))->toBeLessThanOrEqual(75)->and(mb_check_encoding($line, 'UTF-8'))->toBeTrue();
    }
    expect(str_replace("\r\n ", '', $card))->toContain('FN:'.$name, 'N:'.$name.';;;;', 'Office\nTEL:123\nAnnex')
        ->not->toContain("\r\nTEL:", 'EMAIL', 'TITLE:', 'ORG:');
});

it('uses the displayed name and credentials and omits hidden employment details', function (): void {
    contactCardEntry(['name' => 'Research Office', 'title' => 'Internal label'], 'organizations');
    Collection::computed('people', 'display_name_full', fn (): array => ['text' => 'Alex Rivera']);
    Collection::computed('people', 'display_name_full_with_credentials', fn (): array => ['text' => 'Alex Rivera, PhD']);
    $person = contactCardEntry([
        'person_name' => ['first_name' => ['text' => 'Alex'], 'last_name' => ['text' => 'Rivera']],
        'job_title' => [
            ['type' => 'office', 'enabled' => false, 'title' => 'Retired Director'],
            ['type' => 'office', 'title' => ['value' => 'Research Director'], 'department' => 'organizations-example'],
            ['type' => 'office', 'title' => 'Research Director', 'department' => 'organizations-example'],
            ['type' => 'office', 'title' => '', 'department' => 'missing'],
            ['type' => 'office', 'title' => '    ', 'department' => 'people-example'],
        ],
    ]);
    $url = '/people/contact-cards/people-example.vcf';
    $response = $this->get($url)->assertOk();
    $properties = explode("\r\n", (string) $response->getContent());
    expect(array_values(array_filter($properties, static fn (string $line): bool => str_starts_with($line, 'TITLE:') || str_starts_with($line, 'ORG:'))))
        ->toBe(['TITLE:Research Director', 'ORG:Research Office']);
    $response->assertSee('FN:Alex Rivera\, PhD')->assertSee('N:Rivera;Alex;;;PhD');
    $person->set('person_name', ['first_name' => ['text' => 'Undisclosed'], 'last_name' => ['text' => 'Rivera']]);
    $person->saveQuietly();
    contactCardEntry(['title' => 'Internal Office', 'editors_only' => true], 'organizations');
    $this->get($url)->assertOk()->assertSee('N:Alex Rivera;;;;PhD')->assertDontSee('Undisclosed')->assertDontSee('ORG:');
});

it('exports only the first role with public details and keeps its title and organization together', function (bool $firstRoleHasDepartment): void {
    contactCardEntry(['name' => 'Research Office'], 'organizations');
    contactCardEntry(['job_title' => [
        ['title' => '', 'department' => 'missing'],
        ['title' => 'Research Director', 'department' => $firstRoleHasDepartment ? 'organizations-example' : null],
        ['title' => 'Visiting Lecturer', 'department' => $firstRoleHasDepartment ? null : 'organizations-example'],
    ]]);

    $response = $this->get('/people/contact-cards/people-example.vcf')->assertOk();
    $properties = explode("\r\n", (string) $response->getContent());
    $roles = array_values(array_filter($properties, static fn (string $line): bool => str_starts_with($line, 'TITLE:') || str_starts_with($line, 'ORG:')));
    expect($roles)->toBe($firstRoleHasDepartment ? ['TITLE:Research Director', 'ORG:Research Office'] : ['TITLE:Research Director']);
})->with(['first role has a department' => true, 'only the second role has a department' => false]);

it('exports a public organization when the selected role has no title', function (): void {
    contactCardEntry(['name' => 'Research Office'], 'organizations');
    contactCardEntry(['job_title' => [
        ['title' => '', 'department' => 'organizations-example'],
        ['title' => 'Visiting Lecturer'],
    ]]);

    $this->get('/people/contact-cards/people-example.vcf')->assertOk()
        ->assertSee('ORG:Research Office')->assertDontSee('TITLE:');
});

it('exports titles and departments from the directory role field types', function (int $departmentLimit): void {
    $blueprint = mustBe(Blueprint::class, Statamic\Facades\Blueprint::makeFromFields([
        'job_title' => [
            'type' => 'replicator',
            'sets' => ['roles' => ['sets' => ['office' => ['fields' => [
                ['handle' => 'title', 'field' => ['type' => 'role_title']],
                ['handle' => 'department', 'field' => ['type' => 'entries', 'collections' => ['organizations'], 'max_items' => $departmentLimit]],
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

    // Older imports can have plain text even when the collection uses the newer role field.
    contactCardEntry(['blueprint' => 'person', 'job_title' => 'Project Lead']);
    $this->get('/people/contact-cards/people-example.vcf')->assertOk()->assertSee('TITLE:Project Lead');
})->with(['one department' => 1, 'department list' => 2]);

it('preserves multiple credentials and punctuation in structured names', function (): void {
    Collection::computed('people', 'display_name_full', fn (): array => ['text' => 'Alex Rivera, Jr.']);
    Collection::computed('people', 'display_name_full_with_credentials', fn (): array => ['text' => 'Alex Rivera, Jr., PhD, RN']);
    contactCardEntry(['job_title' => ' ']);
    $response = $this->get('/people/contact-cards/people-example.vcf')->assertOk();
    expect($response->getContent())->toContain('FN:Alex Rivera\, Jr.\, PhD\, RN', 'N:Alex Rivera\, Jr.;;;;PhD\, RN')
        ->not->toContain('TITLE:');
});

it('uses a safe filename and omits a missing profile URL if an entry has incomplete metadata', function (mixed $absoluteUrl): void {
    $person = contactCardEntry();
    $entry = Mockery::mock($person);
    $entry->shouldReceive('absoluteUrl')->andReturn($absoluteUrl);
    $entry->shouldReceive('uri')->andReturn('/people/alex-rivera');
    $entry->shouldReceive('slug')->andReturn(null);
    Statamic\Facades\Entry::partialMock()->shouldReceive('find')->with('people-example')->andReturn($entry);

    $response = $this->get('/people/contact-cards/people-example.vcf')->assertOk()
        ->assertHeader('Content-Disposition', 'attachment; filename="contact.vcf"');
    expect($response->getContent())->not->toContain('URL:');
})->with(['null URL' => [null], 'empty URL' => ['']]);

it('uses the public display name when the alternate name is not a credential suffix', function (): void {
    Collection::computed('people', 'display_name_full', fn (): array => ['text' => 'Alex Rivera']);
    Collection::computed('people', 'display_name_full_with_credentials', fn (): array => ['text' => 'Alex Rivera (Guest)']);
    contactCardEntry();
    $response = $this->get('/people/contact-cards/people-example.vcf')->assertOk();
    expect($response->getContent())->toContain("N:Alex Rivera;;;;\r\n");
});

it('handles older role rows without a title or public organization name', function (): void {
    contactCardEntry(['title' => '', 'name' => ' '], 'organizations');
    contactCardEntry(['job_title' => [
        false,
        ['title' => 'Project Lead', 'department' => 'organizations-example'],
    ]]);
    $response = $this->get('/people/contact-cards/people-example.vcf')->assertOk();
    expect($response->getContent())->toContain("TITLE:Project Lead\r\n")->not->toContain('ORG:');
});

it('counts the continuation space within the next 75-byte line', function (): void {
    contactCardEntry(['title' => str_repeat('a', 146)]);
    $response = $this->get('/people/contact-cards/people-example.vcf')->assertOk();
    expect($response->getContent())->toContain('FN:'.str_repeat('a', 72)."\r\n ".str_repeat('a', 74)."\r\nN:");
});

it('skips unsupported objects in augmented role rows', function (): void {
    $person = Mockery::mock(contactCardEntry(['job_title' => [['title' => 'Project Lead']]]));
    $fields = Mockery::mock(Augmented::class);
    $fields->shouldReceive('get')->with('job_title')->andReturn(new Value([
        new ArrayObject(['title' => 'Unsupported role']),
        ['title' => 'Project Lead'],
    ]));
    $person->shouldReceive('augmented')->andReturn($fields);
    Statamic\Facades\Entry::partialMock()->shouldReceive('find')->with('people-example')->andReturn($person);

    $this->get('/people/contact-cards/people-example.vcf')->assertOk()
        ->assertSee('TITLE:Project Lead')->assertDontSee('Unsupported role');
});

it('splits the name into its parts when a lone initial prints with its period', function (string $middle, string $displayed): void {
    Collection::computed('people', 'display_name_full', fn (): array => ['text' => $displayed]);
    Collection::computed('people', 'display_name_full_with_credentials', fn (): array => ['text' => $displayed]);
    contactCardEntry([
        'person_name' => [
            'first_name' => ['text' => 'Alex'],
            'middle_name' => ['text' => $middle],
            'last_name' => ['text' => 'Rivera'],
        ],
    ]);

    $this->get('/people/contact-cards/people-example.vcf')->assertOk()->assertSee('N:Rivera;Alex;'.$middle.';;', false);
})->with([
    'a middle initial' => ['L', 'Alex L. Rivera'],
    'a middle initial with its period' => ['L.', 'Alex L. Rivera'],
]);
