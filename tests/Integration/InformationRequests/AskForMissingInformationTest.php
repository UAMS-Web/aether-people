<?php

declare(strict_types=1);

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use Statamic\Auth\File\Role as StatamicRole;
use Statamic\Auth\File\User as FileStatamicUser;
use Statamic\Auth\UserGroup as StatamicUserGroup;
use Statamic\Contracts\Auth\RoleRepository as RoleRepositoryContract;
use Statamic\Contracts\Auth\UserGroupRepository as UserGroupRepositoryContract;
use Statamic\Entries\Entry as EntryItem;
use Statamic\Events\EntryDeleted;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Role;
use Statamic\Facades\User;
use Statamic\Facades\UserGroup;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use UAMSWeb\Aether\People\Actions\AskForMissingInformation;
use UAMSWeb\Aether\People\Contracts\PublishingReadiness;
use UAMSWeb\Aether\People\InformationRequests\ForgetInformationRequests;
use UAMSWeb\Aether\People\InformationRequests\InformationRequest;
use UAMSWeb\Aether\People\InformationRequests\InformationRequestKind;
use UAMSWeb\Aether\People\InformationRequests\InformationRequestRefused;
use UAMSWeb\Aether\People\InformationRequests\InformationRequests;
use UAMSWeb\Aether\People\InformationRequests\InformationRequestState;
use UAMSWeb\Aether\People\InformationRequests\InformationRequestStore;
use UAMSWeb\Aether\People\Mail\InformationRequestMail;
use UAMSWeb\Aether\People\Merge\PeopleMergeService;
use UAMSWeb\Aether\People\Merge\RedirectsGlobalWriter;
use UAMSWeb\Aether\People\ServiceProvider;
use UAMSWeb\Aether\People\Support\UnboundPublishingReadiness;
use UAMSWeb\Aether\People\Tests\Support\HostFakes;

covers(
    AskForMissingInformation::class,
    ForgetInformationRequests::class,
    InformationRequest::class,
    InformationRequestMail::class,
    InformationRequestState::class,
    InformationRequestStore::class,
    InformationRequests::class,
    PeopleMergeService::class,
    ServiceProvider::class,
    UnboundPublishingReadiness::class,
);

/**
 * The Control Panel action that asks a person for the information their entry lacks, and the record it
 * keeps (UAMS-Web/aether-people#486). Mail is faked throughout: nothing is sent.
 *
 * @command vendor/bin/pest tests/Integration/InformationRequests/AskForMissingInformationTest.php
 */
const INFORMATION_REQUEST_FORM = 'https://uams.example.test/my-profile';

beforeEach(function (): void {
    test()->withoutMiddleware(PreventRequestForgery::class);
    test()->withoutVite();
    Mail::fake();

    $directory = isolateStacheAndBlueprintsIn('information-requests');
    $this->requestDirectory = $directory;

    app(RoleRepositoryContract::class)->path($directory.'/roles.yaml');
    app(UserGroupRepositoryContract::class)->path($directory.'/groups.yaml');
    app()->instance(InformationRequestStore::class, new InformationRequestStore($directory.'/requests'));
    informationRequestReadiness(false);

    config([
        'statamic.editions.pro' => true,
        'statamic.revisions.enabled' => true,
        'statamic.revisions.path' => $directory.'/revisions',
        'people.information_request_url' => INFORMATION_REQUEST_FORM,
    ]);

    /** @var StatamicUserGroup $group */
    $group = UserGroup::make();
    $group->handle('cardiology_editors');
    $group->title('Cardiology editors');
    $group->data(['organizations' => ['org-cardiology']]);
    $group->save();

    foreach (['organizations', 'people'] as $handle) {
        Blueprint::addNamespace("collections.{$handle}", "{$directory}/blueprints/collections/{$handle}");
        $blueprint = Blueprint::makeFromFields([
            'title' => ['type' => 'text'],
            'department' => ['type' => 'entries', 'collections' => ['organizations']],
        ]);
        $blueprint->setHandle('entry');
        $blueprint->setNamespace("collections.{$handle}");
        $blueprint->save();

        $collection = Collection::make($handle);
        $collection->sites(['default']);
        $collection->revisionsEnabled($handle === 'people');
        $collection->save();
    }

    informationRequestEntry('org-cardiology', [], collection: 'organizations');
    informationRequestEntry('org-dermatology', [], collection: 'organizations');
});

afterEach(function (): void {
    File::deleteDirectory(mustBeString($this->requestDirectory, 'the test directory'));
});

/**
 * Bind a host check that answers every person the same.
 */
function informationRequestReadiness(bool $ready): void
{
    app()->instance(PublishingReadiness::class, new readonly class($ready) implements PublishingReadiness
    {
        public function __construct(private bool $ready) {}

        public function isReady(EntryItem $entry): bool
        {
            return $this->ready;
        }
    });
}

/**
 * Save an entry: by default an unpublished person in Cardiology with a UAMS address.
 *
 * @param  array<string, mixed>  $data
 */
function informationRequestEntry(string $id, array $data = [], bool $published = false, string $collection = 'people'): EntryItem
{
    /** @var EntryItem $entry */
    $entry = Entry::make();
    $entry->collection($collection);
    $entry->locale('default');
    $entry->id($id);
    $entry->slug($id);
    $entry->published($published);
    $entry->data([
        'title' => 'Christine Chapel',
        ...($collection === 'people' ? ['uams_email' => 'chapel@uams.example.test', 'department' => ['org-cardiology']] : []),
        ...$data,
    ]);
    $entry->saveQuietly();

    return $entry;
}

/**
 * A signed-in user in the Cardiology editors' group.
 *
 * @param  list<string>  $permissions
 */
function informationRequestEditor(array $permissions = ['view people entries', 'edit people entries']): FileStatamicUser
{
    $role = mustBe(StatamicRole::class, Role::make('information_request_role'), 'the role');
    $role->title('Editor');
    $role->permissions(['access cp', ...$permissions]);
    $role->save();

    $user = mustBe(FileStatamicUser::class, User::make(), 'the user');
    $user->id('kirk');
    $user->email('kirk@example.test');
    $user->assignRole('information_request_role');
    $user->addToGroup('cardiology_editors');
    $user->save();

    test()->actingAs($user);

    return $user;
}

/**
 * Run the action from the listing, as the Control Panel does.
 *
 * @param  string  ...$ids  The selected people.
 * @return TestResponse<Response>
 */
function runInformationRequest(string ...$ids): TestResponse
{
    return test()->postJson(mustBeString(cp_route('collections.entries.actions.run', ['people']), 'the action URL'), [
        'action' => 'ask_for_missing_information',
        'selections' => $ids,
        'values' => [],
    ]);
}

/**
 * A selection, as the action receives it.
 *
 * @return Illuminate\Support\Collection<int, mixed>
 */
function informationRequestSelection(mixed ...$items): Illuminate\Support\Collection
{
    return collect(array_values($items));
}

/**
 * A person's recorded requests.
 *
 * @return list<InformationRequest>
 */
function recordedRequests(string $id = 'chapel'): array
{
    return app(InformationRequestStore::class)->forEntry($id);
}

/**
 * Count the exceptions of the given classes that are reported from here on. Statamic takes over exception
 * handling in the Control Panel, so a report is read from the log.
 *
 * @param  class-string<Throwable>  ...$classes
 * @return Closure(): int The number reported so far.
 */
function informationRequestReportsOf(string ...$classes): Closure
{
    $reports = 0;

    Event::listen(MessageLogged::class, static function (MessageLogged $message) use (&$reports, $classes): void {
        $exception = $message->context['exception'] ?? null;

        foreach ($classes as $class) {
            $reports += $exception instanceof $class ? 1 : 0;
        }
    });

    return static function () use (&$reports): int {
        return $reports;
    };
}

/**
 * Record an earlier request.
 */
function earlierRequest(InformationRequestState $state, string $id = 'chapel'): InformationRequest
{
    $request = new InformationRequest('01earlier', $id, 'spock', '2026-12-01T10:00:00+00:00', InformationRequestKind::FirstIntake, $state, ['2026-12-04T10:00:00+00:00']);
    app(InformationRequestStore::class)->put($request);

    return $request;
}

it('emails the person at their UAMS address and records the request', function (): void {
    informationRequestEntry('chapel', ['email' => 'public@example.test']);
    informationRequestEditor();
    test()->travelTo('2026-12-27 10:00:00');

    runInformationRequest('chapel')->assertOk()->assertJson(['success' => true, 'message' => 'The request was sent.']);

    Mail::assertSentCount(1);
    Mail::assertSent(InformationRequestMail::class, static fn (InformationRequestMail $mail): bool => $mail->hasTo('chapel@uams.example.test')
        && ! $mail->hasTo('public@example.test')
        && $mail->personName === 'Christine Chapel'
        && $mail->formUrl === INFORMATION_REQUEST_FORM);

    $requests = recordedRequests();

    expect($requests)->toHaveCount(1)
        ->and($requests[0]->entryId)->toBe('chapel')
        ->and($requests[0]->by)->toBe('kirk')
        ->and($requests[0]->at)->toStartWith('2026-12-27T10:00:00')
        ->and($requests[0]->kind)->toBe(InformationRequestKind::FirstIntake)
        ->and($requests[0]->state)->toBe(InformationRequestState::Open)
        ->and($requests[0]->reminders)->toBe([]);
});

it('sets the reply address to the site setting, without the spaces around it', function (): void {
    config(['people.information_request_reply_to' => '  profiles@uams.example.test  ']);
    informationRequestEntry('chapel');
    informationRequestEditor();

    runInformationRequest('chapel')->assertJson(['success' => true]);

    Mail::assertSent(InformationRequestMail::class, static fn (InformationRequestMail $mail): bool => $mail->replyAddress === 'profiles@uams.example.test'
        && $mail->hasReplyTo('profiles@uams.example.test')
        && ! $mail->hasReplyTo('chapel@uams.example.test'));
});

it('sets no reply address and still sends when the site sets none', function (mixed $setting): void {
    config(['people.information_request_reply_to' => $setting]);
    informationRequestEntry('chapel');
    informationRequestEditor();

    expect(InformationRequests::replyTo())->toBeNull();

    runInformationRequest('chapel')->assertJson(['success' => true]);

    Mail::assertSentCount(1);
    Mail::assertSent(InformationRequestMail::class, static fn (InformationRequestMail $mail): bool => $mail->replyAddress === null && $mail->envelope()->replyTo === []);
    expect(recordedRequests())->toHaveCount(1);
})->with([
    'absent' => [null],
    'empty' => [''],
    'blank' => ['   '],
]);

it('refuses a reply address that is not an email address, with the reason shown, and neither sends nor records', function (mixed $setting): void {
    config(['people.information_request_reply_to' => $setting]);
    informationRequestEntry('chapel');
    informationRequestEditor();

    runInformationRequest('chapel')->assertOk()->assertJson([
        'success' => false,
        'message' => "This site's reply address for these emails is not an email address. Ask an administrator to correct `people.information_request_reply_to`.",
    ]);

    Mail::assertNothingSent();
    expect(recordedRequests())->toBe([]);
})->with([
    'no at sign' => ['profiles.uams.example.test'],
    'no domain' => ['profiles@'],
    'two addresses' => ['a@uams.example.test, b@uams.example.test'],
    'a list' => [['profiles@uams.example.test']],
    'a number' => [5],
]);

it('records who sent the request, whatever kind of id their account has', function (): void {
    $person = informationRequestEntry('chapel');
    $action = new AskForMissingInformation;

    // Nobody signed in, then an account with a numeric id, as a database user has
    $action->run(informationRequestSelection($person), []);

    expect(recordedRequests()[0]->by)->toBe('');
    File::deleteDirectory(mustBeString($this->requestDirectory, 'the test directory').'/requests');

    informationRequestEditor()->id(7);
    $action->run(informationRequestSelection($person), []);
    expect(recordedRequests()[0]->by)->toBe('7');
});

it('leaves the entry and its revisions unchanged', function (): void {
    $path = mustBeString(informationRequestEntry('chapel')->path(), 'the entry file');
    $before = File::get($path);
    informationRequestEditor();

    runInformationRequest('chapel')->assertJson(['success' => true]);

    $entry = mustBe(EntryItem::class, Entry::find('chapel'), 'the person');

    expect(File::get($path))->toBe($before)
        ->and($entry->hasWorkingCopy())->toBeFalse()
        ->and(mustBe(Illuminate\Support\Collection::class, $entry->revisions(), 'the revisions')->all())->toBe([]);
});

it('refuses with the reason shown, and neither sends nor records', function (array $data, bool $published, bool $ready, string $reason): void {
    /** @var array<string, mixed> $data */
    informationRequestEntry('chapel', $data, $published);
    informationRequestReadiness($ready);
    informationRequestEditor();

    runInformationRequest('chapel')->assertOk()->assertJson(['success' => false, 'message' => $reason]);

    Mail::assertNothingSent();
    expect(recordedRequests())->toBe([]);
})->with([
    'published' => [[], true, false, 'This person is already published. The first request goes only to an unpublished person.'],
    'complete' => [[], false, true, 'This person already has everything needed to publish.'],
    'no UAMS address, public one filled in' => [['uams_email' => null, 'email' => 'public@example.test'], false, false, 'This person has no UAMS email address, so there is nowhere to send the request.'],
    'blank UAMS address' => [['uams_email' => '  '], false, false, 'This person has no UAMS email address, so there is nowhere to send the request.'],
    'withheld' => [['visibility_level' => 'withheld'], false, false, 'This person is withheld from the public site, so they are not asked for information.'],
]);

it('does not ask twice while a request waits', function (InformationRequestState $state): void {
    informationRequestEntry('chapel');
    earlierRequest($state);
    informationRequestEditor();

    runInformationRequest('chapel')->assertJson(['success' => false, 'message' => 'This person was already asked, and has not answered yet.']);

    Mail::assertNothingSent();
    expect(recordedRequests())->toHaveCount(1);
})->with([InformationRequestState::Open, InformationRequestState::Paused]);

it('asks again once the earlier request is over', function (InformationRequestState $state): void {
    informationRequestEntry('chapel');
    $earlier = earlierRequest($state);
    informationRequestEditor();

    runInformationRequest('chapel')->assertJson(['success' => true]);

    $requests = recordedRequests();

    expect($requests)->toHaveCount(2)
        ->and($requests[0])->toEqual($earlier)
        ->and($requests[1]->kind)->toBe(InformationRequestKind::FirstIntake);
})->with([InformationRequestState::Cancelled, InformationRequestState::UsedUp]);

it('sends a later request to a published person who answered before', function (): void {
    informationRequestEntry('chapel', published: true);
    earlierRequest(InformationRequestState::Answered);
    informationRequestReadiness(true);
    informationRequestEditor();

    runInformationRequest('chapel')->assertJson(['success' => true]);

    expect(recordedRequests()[1]->kind)->toBe(InformationRequestKind::Later);
});

it('refuses while another request to the same person is being sent', function (): void {
    informationRequestEntry('chapel');
    informationRequestEditor();
    $lock = Cache::lock('aether-people.information-request.chapel', 60);
    $lock->get();

    runInformationRequest('chapel')->assertJson(['success' => false, 'message' => 'A request to this person is already being sent.']);

    Mail::assertNothingSent();
    $lock->release();

    // The first send releases its own lock, so the second is refused for the open request instead
    runInformationRequest('chapel')->assertJson(['success' => true]);
    runInformationRequest('chapel')->assertJson(['message' => 'This person was already asked, and has not answered yet.']);
});

it('records nothing and tells the editor when the send fails', function (): void {
    // Statamic takes over exception handling in the Control Panel, so the report is read from the log
    $reports = 0;
    Event::listen(MessageLogged::class, static function (MessageLogged $message) use (&$reports): void {
        $reports += ($message->context['exception'] ?? null) instanceof TransportException ? 1 : 0;
    });
    informationRequestEntry('chapel');
    informationRequestEditor();

    // A real mailer over a transport that always fails: no message leaves the process
    $mailer = new MailManager(app());
    $mailer->extend('failing', static fn (): AbstractTransport => new class extends AbstractTransport
    {
        public function __toString(): string
        {
            return 'failing://';
        }

        protected function doSend(SentMessage $message): void
        {
            throw new TransportException('The mail server is down.');
        }
    });
    config([
        'mail.default' => 'failing',
        'mail.mailers.failing' => ['transport' => 'failing'],
        'mail.from' => ['address' => 'site@example.test', 'name' => 'Site'],
    ]);
    Mail::swap($mailer);

    runInformationRequest('chapel')->assertJson(['success' => false, 'message' => 'The email could not be sent, so no request was recorded. Try again later.']);

    expect(recordedRequests())->toBe([])
        ->and($reports)->toBe(1);
});

it('refuses rather than guess when an earlier record cannot be read', function (string $contents): void {
    $reports = informationRequestReportsOf(JsonException::class, ValueError::class);
    informationRequestEntry('chapel');
    earlierRequest(InformationRequestState::Open);
    File::put(mustBeString($this->requestDirectory, 'the test directory').'/requests/chapel/01earlier.json', $contents);
    informationRequestEditor();

    runInformationRequest('chapel')->assertJson(['success' => false, 'message' => 'The record of earlier requests to this person cannot be read. Ask an administrator to check it.']);

    Mail::assertNothingSent();
    expect($reports())->toBe(1);
})->with([
    'not JSON' => ['{'],
    'an unknown state' => ['{"id":"01earlier","entryId":"chapel","by":"","at":"","kind":"first_intake","state":"lost","reminders":[]}'],
]);

it('refuses by name when the host has not bound the publishing check', function (): void {
    app()->bind(PublishingReadiness::class, UnboundPublishingReadiness::class);
    informationRequestEntry('chapel');
    informationRequestEditor();

    expect(runInformationRequest('chapel')->assertJson(['success' => false])->json('message'))
        ->toContain(PublishingReadiness::class);

    Mail::assertNothingSent();
    expect(recordedRequests())->toBe([]);
});

it('is refused to anyone who may not edit the person', function (array $permissions, string $department): void {
    /** @var list<string> $permissions */
    informationRequestEntry('chapel', ['department' => [$department]]);
    informationRequestEditor($permissions);

    runInformationRequest('chapel')->assertForbidden();

    Mail::assertNothingSent();
    expect(recordedRequests())->toBe([]);
})->with([
    'may only view people' => [['view people entries'], 'org-cardiology'],
    'edits another organization' => [['view people entries', 'edit people entries'], 'org-dermatology'],
]);

it('asks one person at a time', function (): void {
    informationRequestEntry('chapel');
    informationRequestEntry('mccoy');
    informationRequestEditor();

    runInformationRequest('chapel', 'mccoy')->assertJson(['success' => false, 'message' => 'Ask one person at a time.']);

    Mail::assertNothingSent();
    expect((new AskForMissingInformation)->visibleToBulk(informationRequestSelection(Entry::find('chapel'), Entry::find('mccoy'))))->toBeFalse();
});

it('is offered on a person only, once the form has an address', function (): void {
    $action = new AskForMissingInformation;
    $person = informationRequestEntry('chapel');

    expect($action->visibleTo($person))->toBeTrue()
        ->and($action->visibleTo(Entry::find('org-cardiology')))->toBeFalse()
        ->and($action->visibleTo(null))->toBeFalse();

    foreach ([null, ' '] as $address) {
        config(['people.information_request_url' => $address]);

        expect($action->visibleTo($person))->toBeFalse()
            ->and(fn (): InformationRequest => app(InformationRequests::class)->send($person, ''))
            ->toThrow(InformationRequestRefused::class, 'This site has no form for people to fill in yet.');
    }
});

it('holds no personal data beyond the name', function (string $name, string $greeting): void {
    $mail = new InformationRequestMail($name, INFORMATION_REQUEST_FORM);

    $mail->assertHasSubject('Please complete your UAMS profile');
    $mail->assertSeeInHtml($greeting);
    $mail->assertSeeInText($greeting);
    $mail->assertSeeInHtml('href="'.INFORMATION_REQUEST_FORM.'"', false);
    $mail->assertSeeInText(INFORMATION_REQUEST_FORM);

    $text = View::make('aether-people::emails.information_request_text', ['personName' => $name, 'formUrl' => INFORMATION_REQUEST_FORM])->render();

    // No address of the person's, public or not
    expect($mail->render())->not->toContain('@')
        ->and($text)->not->toContain('@');
})->with([
    'named' => ["Miles O'Brien", "Hello Miles O'Brien,"],
    'no name' => ['', 'Hello,'],
]);

it('forgets the requests of a deleted person, and of nobody else', function (): void {
    $chapel = informationRequestEntry('chapel');
    informationRequestEntry('mccoy');
    earlierRequest(InformationRequestState::Open);
    earlierRequest(InformationRequestState::Open, 'mccoy');

    $chapel->delete();

    expect(recordedRequests())->toBe([])
        ->and(recordedRequests('mccoy'))->toHaveCount(1);
});

it('keeps a waiting request when a merge retires the duplicate it was sent for', function (): void {
    informationRequestEntry('chapel');
    informationRequestEntry('chapel-2');
    $earlier = earlierRequest(InformationRequestState::Open, 'chapel-2');

    new PeopleMergeService(HostFakes::entryReferenceRepointer(), new RedirectsGlobalWriter)->merge(['chapel', 'chapel-2'], 'chapel', []);

    $requests = recordedRequests();

    expect(recordedRequests('chapel-2'))->toBe([])
        ->and($requests)->toHaveCount(1)
        ->and($requests[0]->entryId)->toBe('chapel')
        ->and($requests[0]->id)->toBe($earlier->id)
        ->and($requests[0]->state)->toBe(InformationRequestState::Open)
        ->and($requests[0]->reminders)->toBe($earlier->reminders);
});

it('refuses an id that could name a file elsewhere', function (): void {
    expect(static fn (): array => app(InformationRequestStore::class)->forEntry('../chapel'))
        ->toThrow(InvalidArgumentException::class);
});

it('allows only a user who may edit a person the action is offered on', function (): void {
    $action = new AskForMissingInformation;
    $person = informationRequestEntry('chapel');
    $editor = informationRequestEditor();

    // The form has no address, so the action is not offered, whoever asks
    config(['people.information_request_url' => null]);
    expect($action->authorize($editor, $person))->toBeFalse();

    config(['people.information_request_url' => INFORMATION_REQUEST_FORM]);

    // Something that answers `can` with yes is still no user account
    $notAUser = new class
    {
        public function can(): bool
        {
            return true;
        }
    };

    expect($action->authorize($editor, $person))->toBeTrue()
        // @phpstan-ignore argument.type
        ->and($action->authorize($notAUser, $person))->toBeFalse()
        ->and($action->authorize(null, $person))->toBeFalse();
});

it('refuses a selection that holds no person', function (): void {
    expect(static fn (): string => new AskForMissingInformation()->run(informationRequestSelection('chapel'), []))
        ->toThrow(InformationRequestRefused::class, 'Ask one person at a time.');
});

it('keeps the requests of an entry that is not a person', function (): void {
    informationRequestEntry('chapel');
    earlierRequest(InformationRequestState::Open);
    earlierRequest(InformationRequestState::Open, 'org-cardiology');

    mustBe(EntryItem::class, Entry::find('org-cardiology'), 'the organization')->delete();

    // An event whose entry is not a Statamic entry is left alone, even when it names a person
    $other = Mockery::mock(Statamic\Contracts\Entries\Entry::class);
    $other->shouldReceive('collectionHandle')->andReturn('people');
    $other->shouldReceive('id')->andReturn('chapel');
    app(ForgetInformationRequests::class)->handle(new EntryDeleted($other));

    expect(recordedRequests('org-cardiology'))->toHaveCount(1)
        ->and(recordedRequests())->toHaveCount(1);
});

it('uses the form address and the person data without the spaces around them', function (): void {
    config(['people.information_request_url' => '  '.INFORMATION_REQUEST_FORM.'  ']);
    informationRequestEntry('chapel', ['uams_email' => ' chapel@uams.example.test ', 'title' => '  Christine Chapel  ']);
    informationRequestEditor();

    expect(InformationRequests::formUrl())->toBe(INFORMATION_REQUEST_FORM);

    runInformationRequest('chapel')->assertJson(['success' => true]);

    Mail::assertSent(InformationRequestMail::class, static fn (InformationRequestMail $mail): bool => $mail->hasTo('chapel@uams.example.test')
        && $mail->personName === 'Christine Chapel'
        && $mail->formUrl === INFORMATION_REQUEST_FORM);
});

it('greets a person with no title by no name', function (): void {
    informationRequestEntry('chapel', ['title' => null]);
    informationRequestEditor();

    runInformationRequest('chapel')->assertJson(['success' => true]);

    Mail::assertSent(InformationRequestMail::class, static fn (InformationRequestMail $mail): bool => $mail->personName === '');
});

it("holds a person's lock for two minutes", function (): void {
    $person = mustBe(EntryItem::class, informationRequestEntry('chapel'), 'the person');
    $lock = Cache::lock('aether-people.information-request.chapel', 120);
    Cache::partialMock()->shouldReceive('lock')->once()->with('aether-people.information-request.chapel', 120)->andReturn($lock);

    expect(app(InformationRequests::class)->send($person, 'kirk')->entryId)->toBe('chapel');
});

it('binds a publishing check that names itself until the host binds one', function (): void {
    app()->forgetInstance(PublishingReadiness::class);

    expect(app(PublishingReadiness::class))->toBeInstanceOf(UnboundPublishingReadiness::class);
});

it('leaves the files of a record it cannot read when a merge retires the duplicate, and reports them', function (): void {
    $reports = informationRequestReportsOf(JsonException::class, ValueError::class);
    informationRequestEntry('chapel');
    informationRequestEntry('chapel-2');
    earlierRequest(InformationRequestState::Open, 'chapel-2');
    $file = mustBeString($this->requestDirectory, 'the test directory').'/requests/chapel-2/01earlier.json';
    File::put($file, '{');

    new PeopleMergeService(HostFakes::entryReferenceRepointer(), new RedirectsGlobalWriter)->merge(['chapel', 'chapel-2'], 'chapel', []);

    expect(Entry::find('chapel-2'))->toBeNull()
        ->and(File::exists($file))->toBeTrue()
        ->and(recordedRequests())->toBe([])
        ->and($reports())->toBe(1);
});
